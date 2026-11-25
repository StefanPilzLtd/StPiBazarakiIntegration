#!/bin/sh
set -eu
plugin_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
cd "$plugin_dir"
case "${1:-}" in
 '') prepare_only=0 ;;
 --prepare-only) prepare_only=1 ;;
 *) echo 'Usage: scripts/setup.sh [--prepare-only]' >&2; exit 2 ;;
esac
if [ "$#" -gt 1 ]; then
 echo 'Usage: scripts/setup.sh [--prepare-only]' >&2
 exit 2
fi
# The pinned native executable is used inside the Linux development container and CI.
if [ "$(uname -s)" != Linux ] || [ "$(uname -m)" != x86_64 ]; then
 echo 'This development toolchain currently supports Linux x86_64 only.' >&2
 exit 1
fi
python3 - <<'PYS'
from pathlib import Path
import os,re,secrets
root=Path('dev');root.mkdir(exist_ok=True)
Path('artifacts').mkdir(exist_ok=True)
(root/'shop').mkdir(exist_ok=True)
p=root/'.env'
if p.is_symlink():
 raise SystemExit('Refusing a symlinked development environment file.')
lines=p.read_text().splitlines() if p.exists() else []
values=dict(line.split('=',1) for line in lines if '=' in line and not line.lstrip().startswith('#'))
updates={}
for key,value in {'BAZARAKI_DB_PASSWORD':secrets.token_hex(24),'BAZARAKI_HTTP_PORT':os.environ.get('BAZARAKI_HTTP_PORT','8178'),'BAZARAKI_UID':str(os.getuid()),'BAZARAKI_GID':str(os.getgid())}.items():
 if not values.get(key): updates[key]=value
if not re.fullmatch(r'[A-Za-z0-9_-]{32,}',values.get('BAZARAKI_APP_SECRET','')):
 # Preserve the earlier generated local secret when upgrading an existing development setup.
 local=root/'shop/.env.local'
 local_values=dict(line.split('=',1) for line in local.read_text().splitlines() if '=' in line and not line.lstrip().startswith('#')) if local.is_file() else {}
 previous=local_values.get('APP_SECRET','')
 updates['BAZARAKI_APP_SECRET']=previous if re.fullmatch(r'[A-Za-z0-9_-]{32,}',previous) else secrets.token_hex(32)
for key,value in updates.items():
 found=False
 for index,line in enumerate(lines):
  if line.startswith(key+'='):
   lines[index]=key+'='+value
   found=True
 if not found: lines.append(key+'='+value)
if updates or not p.exists(): p.write_text('\n'.join(lines)+'\n')
p.chmod(0o600)
PYS
cli_version=0.21.0
cli_sha=87aa5675526fd76c7804e9aa1f80289eb752863c22ed21af7152e8c6e2066f1d
cli_dir="$plugin_dir/dev/bin"
if [ -L "$cli_dir" ]; then
 echo 'Refusing a symlinked development tool directory.' >&2
 exit 1
fi
mkdir -p "$cli_dir"
cli_archive="$cli_dir/.shopware-cli-$cli_version-linux-amd64.tar.gz"
cli_temp=$(mktemp -d "${TMPDIR:-/tmp}/stpi-bazaraki-cli.XXXXXX")
cli_candidate=''
cleanup_cli() {
 rm -rf "$cli_temp"
 if [ -n "$cli_candidate" ]; then rm -f "$cli_candidate"; fi
}
trap cleanup_cli 0 HUP INT TERM
if [ -L "$cli_archive" ]; then
 echo 'Refusing a symlinked development CLI archive.' >&2
 exit 1
fi
if [ ! -f "$cli_archive" ] || ! printf '%s  %s\n' "$cli_sha" "$cli_archive" | sha256sum --check --status; then
 curl --fail --location --silent --show-error --retry 3 "https://github.com/shopware/shopware-cli/releases/download/$cli_version/shopware-cli_Linux_x86_64.tar.gz" --output "$cli_temp/archive.tar.gz"
 printf '%s  %s\n' "$cli_sha" "$cli_temp/archive.tar.gz" | sha256sum --check --status
 mv "$cli_temp/archive.tar.gz" "$cli_archive"
fi
tar -xzf "$cli_archive" -C "$cli_temp" shopware-cli
cli_candidate=$(mktemp "$cli_dir/.shopware-cli.XXXXXX")
cp "$cli_temp/shopware-cli" "$cli_candidate"
chmod 0755 "$cli_candidate"
mv -f "$cli_candidate" "$cli_dir/shopware-cli"
cli_candidate=''
cleanup_cli
trap - 0 HUP INT TERM
if [ "$prepare_only" -eq 1 ]; then
 exit 0
fi
docker compose --env-file dev/.env -f dev/compose.yaml up -d db
# Composer needs an empty staging directory; never overwrites an existing installation.
if [ ! -f dev/shop/composer.json ]; then
 docker compose --env-file dev/.env -f dev/compose.yaml run --rm --no-deps --entrypoint /bin/sh app -c '/usr/local/bin/composer create-project shopware/production:6.7.16.2 /tmp/bazaraki-production --no-scripts --no-interaction && cp -a /tmp/bazaraki-production/. /var/www/html/'
fi
python3 - <<'PYS'
from pathlib import Path
values=dict(line.split('=',1) for line in Path('dev/.env').read_text().splitlines() if '=' in line and not line.lstrip().startswith('#'))
# Composer supplies a generic .env; isolate this development database in .env.local.
p=Path('dev/shop/.env.local')
if (not p.exists() or p.stat().st_size == 0) and not Path('dev/shop/install.lock').exists():
 p.write_text('APP_ENV=dev\nAPP_URL=http://localhost:'+values['BAZARAKI_HTTP_PORT']+'\nAPP_SECRET='+values['BAZARAKI_APP_SECRET']+'\nDATABASE_URL=mysql://root:'+values['BAZARAKI_DB_PASSWORD']+'@db:3306/bazaraki\nMAILER_DSN=null://null\nMESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=false\nSHOPWARE_ES_ENABLED=0\nSHOPWARE_ES_INDEXING_ENABLED=0\n')
 p.chmod(0o600)
PYS
docker compose --env-file dev/.env -f dev/compose.yaml up -d app
if [ ! -f dev/shop/install.lock ]; then
 docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/php bin/console system:install --basic-setup --force --no-ansi
fi
docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/php bin/console plugin:refresh
docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/php bin/console plugin:install --activate StPiBazarakiIntegration
# Existing installs must also discover new non-destructive migrations for this plugin alone.
docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/php bin/console database:migrate --all StPiBazarakiIntegration
docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/composer --working-dir=custom/plugins/StPiBazarakiIntegration/dev/tools install --no-interaction --prefer-dist
