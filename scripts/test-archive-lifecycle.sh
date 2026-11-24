#!/bin/sh
# Run inside a disposable Shopware runtime after installing the exact ZIP.
set -eu
: "${BAZARAKI_TEST_INSTALLATION:?Set to 1 only in an isolated test environment}"
: "${BAZARAKI_ARCHIVE_ROOT:?Dedicated fresh archive test shop}"
: "${BAZARAKI_SOURCE_ROOT:?Development plugin root containing tests}"
[ "$BAZARAKI_TEST_INSTALLATION" = 1 ]
[ "$(cat "$BAZARAKI_ARCHIVE_ROOT/.bazaraki-disposable")" = bazaraki_archive ]
cd "$BAZARAKI_ARCHIVE_ROOT"
check_phase() { php "$BAZARAKI_SOURCE_ROOT/tests/Integration/archive-check.php" "$1"; }
check_phase installed
php bin/console plugin:deactivate StPiBazarakiIntegration >/dev/null
check_phase inactive
php bin/console plugin:activate StPiBazarakiIntegration >/dev/null
php bin/console plugin:uninstall --keep-user-data StPiBazarakiIntegration >/dev/null
check_phase retained
php bin/console plugin:install --activate StPiBazarakiIntegration >/dev/null
check_phase reinstalled
php bin/console plugin:uninstall StPiBazarakiIntegration >/dev/null
check_phase removed
php bin/console plugin:install --activate StPiBazarakiIntegration >/dev/null
check_phase fresh
