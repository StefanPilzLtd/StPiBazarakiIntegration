#!/bin/sh
# Explicit dedicated queues in this plugin's disposable Compose installation.
set -eu
cd "$(dirname "$0")/.."
[ "${BAZARAKI_TEST_INSTALLATION:-0}" = 1 ] || { echo 'Disposable installation acknowledgement required' >&2; exit 2; }
queue_exec() {
 docker compose --env-file dev/.env -f dev/compose.yaml exec -T \
  -e BAZARAKI_TEST_INSTALLATION=1 \
  -e 'MESSENGER_TRANSPORT_DSN=doctrine://default?auto_setup=false&queue_name=stpi_bazaraki_test' \
  -e 'MESSENGER_TRANSPORT_FAILURE_DSN=doctrine://default?auto_setup=false&queue_name=stpi_bazaraki_test_failed' app php "$@"
}
helper=custom/plugins/StPiBazarakiIntegration/tests/Integration/queue.php
queue_exec "$helper" prepare
queue_exec bin/console messenger:consume async --limit=3 --time-limit=30 --memory-limit=256M
queue_exec "$helper" check
queue_exec "$helper" prepare-failure
queue_exec bin/console messenger:consume async --limit=1 --time-limit=30 --memory-limit=256M
queue_exec "$helper" check-failure
queue_exec custom/plugins/StPiBazarakiIntegration/tests/Integration/queue-reliability.php
