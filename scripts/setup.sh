#!/bin/sh
set -eu
plugin_dir=$(CDPATH= cd -- "$(dirname -- "$0")/.." && pwd)
cd "$plugin_dir"
python3 - <<'PYS'
from pathlib import Path
import secrets,os
root=Path('dev');root.mkdir(exist_ok=True)
Path('artifacts').mkdir(exist_ok=True)
(root/'shop').mkdir(exist_ok=True)
if not (root/'.env').exists():
 password=secrets.token_hex(24)
 (root/'.env').write_text('BAZARAKI_DB_PASSWORD='+password+'\nBAZARAKI_HTTP_PORT='+os.environ.get('BAZARAKI_HTTP_PORT','8178')+'\nBAZARAKI_UID='+str(os.getuid())+'\nBAZARAKI_GID='+str(os.getgid())+'\n')
 (root/'.env').chmod(0o600)
PYS
docker compose --env-file dev/.env -f dev/compose.yaml up -d db
# Composer needs an empty staging directory; never overwrites an existing installation.
if [ ! -f dev/shop/composer.json ]; then
 docker compose --env-file dev/.env -f dev/compose.yaml run --rm --no-deps --entrypoint /bin/sh app -c '/usr/local/bin/composer create-project shopware/production:6.7.16.2 /tmp/bazaraki-production --no-scripts --no-interaction && cp -a /tmp/bazaraki-production/. /var/www/html/'
fi
python3 - <<'PYS'
from pathlib import Path
import secrets
values=dict(line.split('=',1) for line in Path('dev/.env').read_text().splitlines() if '=' in line)
# Composer supplies a generic .env; isolate this development database in .env.local.
p=Path('dev/shop/.env.local')
if (not p.exists() or p.stat().st_size == 0) and not Path('dev/shop/install.lock').exists():
 p.write_text('APP_ENV=dev\nAPP_URL=http://localhost:'+values['BAZARAKI_HTTP_PORT']+'\nAPP_SECRET='+secrets.token_hex(32)+'\nDATABASE_URL=mysql://root:'+values['BAZARAKI_DB_PASSWORD']+'@db:3306/bazaraki\nMAILER_DSN=null://null\nMESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=false\nSHOPWARE_ES_ENABLED=0\nSHOPWARE_ES_INDEXING_ENABLED=0\n')
 p.chmod(0o600)
PYS
docker compose --env-file dev/.env -f dev/compose.yaml up -d app
if [ ! -f dev/shop/install.lock ]; then
 docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/php bin/console system:install --basic-setup --force --no-ansi
fi
docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/php bin/console plugin:refresh
docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/php bin/console plugin:install --activate StPiBazarakiIntegration
docker compose --env-file dev/.env -f dev/compose.yaml exec -T app /usr/local/bin/composer --working-dir=custom/plugins/StPiBazarakiIntegration/dev/tools install --no-interaction --prefer-dist
