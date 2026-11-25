#!/bin/sh
# Own disposable Compose installation only; tests use real HTTP and Messenger.
set -eu
cd "$(dirname "$0")/.."
[ "${BAZARAKI_TEST_INSTALLATION:-0}" = 1 ] || { echo 'Disposable installation acknowledgement required' >&2; exit 2; }
compose() { docker compose --env-file dev/.env -f dev/compose.yaml "$@"; }
config=dev/shop/config/packages/stpi_bazaraki_browser_tests.yaml
[ ! -e "$config" ] || { echo 'Browser test configuration already exists; review it first' >&2; exit 2; }
mkdir -p artifacts
worker_was_running=$(compose ps --status running -q worker)
browser_pid=
cleanup() {
 result=$?
 trap - EXIT HUP INT TERM
 if [ -n "$browser_pid" ]; then kill "$browser_pid" 2>/dev/null || true; fi
 if [ -z "$worker_was_running" ]; then compose --profile workers stop worker >/dev/null 2>&1 || true; else compose --profile workers up -d worker >/dev/null 2>&1 || result=1; fi
 if [ -f "$config" ] && cmp -s "$config" "$config_source"; then rm "$config"; compose exec -T app php bin/console cache:clear >/dev/null 2>&1 || result=1; fi
 rm -f "$config_source"
 exit "$result"
}
config_source=$(mktemp /tmp/stpi-bz-browser-config.XXXXXX)
trap cleanup EXIT HUP INT TERM
cat > "$config_source" <<'YAML'
# Owned StPiBazarakiIntegration disposable browser harness; never deploy.
shopware:
  admin_worker:
    enable_admin_worker: false
    enable_queue_stats_worker: false
    enable_notification_worker: false
YAML
cp "$config_source" "$config"
compose --profile workers stop worker >/dev/null
compose exec -T app php bin/console cache:clear >/dev/null
compose exec -T -e BAZARAKI_TEST_INSTALLATION=1 -e "BAZARAKI_BASE_URL=${BAZARAKI_BASE_URL:-http://app:8000}" app php custom/plugins/StPiBazarakiIntegration/tests/Integration/browser-users.php
browser() {
 if [ "${BAZARAKI_BROWSER_RUNNER:-docker}" = host ]; then
  : "${NODE_BIN:?Host Node executable required}" "${BAZARAKI_HOST_PRELOAD:?Host browser preload required}"
  "$NODE_BIN" -r "$BAZARAKI_HOST_PRELOAD" "$1"
 else
  compose --profile browser run --rm -e BAZARAKI_TEST_INSTALLATION=1 -e BAZARAKI_ASYNC_MANUAL_WORKER=1 browser "$1"
 fi
}
export BAZARAKI_ASYNC_MANUAL_WORKER=1
rm -f artifacts/e2e-async-jobs.json
browser tests/e2e/async-jobs.cjs &
browser_pid=$!
# Poll only sanitized status metadata. No browser routes or worker responses are mocked.
python3 - "$browser_pid" <<'PYTHON'
import json, pathlib, sys, time, os
pid=int(sys.argv[1]); report=pathlib.Path('artifacts/e2e-async-jobs.json')
for _ in range(240):
 try:
  data=json.loads(report.read_text())
  if data.get('status')=='failed': raise SystemExit('Async browser failed; inspect its sanitized artifact')
  if data.get('phase')=='worker_required': break
  if data.get('phase')=='cancellation_worker_required': raise SystemExit('Queued cancellation did not terminate immediately; inspect backend')
 except (FileNotFoundError,json.JSONDecodeError): pass
 try: os.kill(pid,0)
 except ProcessLookupError: raise SystemExit('Async browser exited before requesting worker')
 time.sleep(1)
else: raise SystemExit('Async browser did not request the worker within 240 seconds')
PYTHON
compose --profile workers up -d worker
wait "$browser_pid"
browser_pid=
for suite in run extended mapping-bulk editors-acl onboarding xml-profile; do browser "tests/e2e/$suite.cjs"; done
