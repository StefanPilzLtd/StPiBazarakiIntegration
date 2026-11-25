#!/bin/sh
# Synthetic positive UI coverage in this plugin's disposable shop only.
# Never an official Shopware purchase test. Temporary services never enter the archive.
set -eu
cd "$(dirname "$0")/.."
[ "${BAZARAKI_TEST_INSTALLATION:-0}" = 1 ] || { echo 'Disposable installation acknowledgement required' >&2; exit 2; }
compose() { docker compose --env-file dev/.env -f dev/compose.yaml "$@"; }
config=dev/shop/config/packages/stpi_bazaraki_synthetic_purchases.yaml
provider=dev/shop/src/StPiBazarakiSyntheticPurchases.php
[ ! -e "$config" ] && [ ! -e "$provider" ] || { echo 'Synthetic purchase service already exists; review before running' >&2; exit 2; }
[ -f dev/shop/var/bazaraki-test-credentials.json ] || { echo 'Create owned synthetic browser users first' >&2; exit 2; }
worker_was_running=$(compose ps --status running -q worker)
cleanup() {
 result=$?
 trap - EXIT HUP INT TERM
 rm -f "$config" "$provider"
 compose exec -T app php bin/console cache:clear >/dev/null 2>&1 || result=1
 if [ "${BAZARAKI_BROWSER_RUNNER:-docker}" = host ]; then
  "$NODE_BIN" -r "$BAZARAKI_HOST_PRELOAD" tests/e2e/entitlement-reset.cjs || result=1
 else
  compose --profile browser run --rm -e BAZARAKI_TEST_INSTALLATION=1 browser tests/e2e/entitlement-reset.cjs || result=1
 fi
 if [ -n "$worker_was_running" ]; then compose --profile workers up -d worker >/dev/null 2>&1 || result=1; fi
 exit "$result"
}
trap cleanup EXIT HUP INT TERM
compose --profile workers stop worker >/dev/null
mkdir -p dev/shop/src artifacts
cat > "$provider" <<'PHP'
<?php declare(strict_types=1);
namespace App;
/** Disposable synthetic browser fixture. Never production or official IAP evidence. */
final class StPiBazarakiSyntheticPurchases implements \StPiBazarakiIntegration\Entitlements\PurchaseProvider
{
    public function __construct(private readonly \Doctrine\DBAL\Connection $connection) {}
    public function active(string $identifier): bool
    {
        if ($this->connection->fetchOne('SELECT DATABASE()') !== 'bazaraki') {
            throw new \RuntimeException('Synthetic purchase provider is restricted to the disposable bazaraki database');
        }
        return $identifier === 'advanced';
    }
}
PHP
cat > "$config" <<'YAML'
# Owned disposable synthetic browser test only. Never deploy.
services:
  App\StPiBazarakiSyntheticPurchases:
    autowire: true
  StPiBazarakiIntegration\Entitlements\PurchaseProvider:
    alias: App\StPiBazarakiSyntheticPurchases
YAML
compose exec -T app php bin/console cache:clear >/dev/null
if [ "${BAZARAKI_BROWSER_RUNNER:-docker}" = host ]; then
 : "${NODE_BIN:?Host Node executable required}" "${BAZARAKI_HOST_PRELOAD:?Host browser preload required}"
 BAZARAKI_SYNTHETIC_PURCHASES=1 "$NODE_BIN" -r "$BAZARAKI_HOST_PRELOAD" tests/e2e/premium-editors.cjs
else
 compose --profile browser run --rm -e BAZARAKI_TEST_INSTALLATION=1 -e BAZARAKI_SYNTHETIC_PURCHASES=1 browser tests/e2e/premium-editors.cjs
fi
