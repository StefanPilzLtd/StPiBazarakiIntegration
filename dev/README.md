# Isolated development environment

Requires Docker Compose, Python 3 and network access to the official Shopware Composer/NPM dependencies. Run `make setup` once. It generates random development secrets in ignored `dev/.env` and `dev/shop/.env`, starts a dedicated database, installs exact Shopware 6.7.16.1 and the plugin. No existing merchant installation is used. The Basic feed deliberately remains disabled until the official Bazaraki transport contract is supplied.

Use `make start`, `make build`, `make test-unit`, `make test-integration`, `make test-e2e`, `make stop`. Browser tests use a visible browser under Xvfb and synthetic users with random runtime-only credentials. `make workers` starts optional queue/scheduler services. Basic setup does not enable workers or outgoing Bazaraki calls. Local PHP's built-in server is a development convenience, not the supported production webserver.

`make test-live` verifies prerequisites and exits with a clear blocker. It never publishes synthetic advertisements or buys licences. There is intentionally no production-activatable mock API. The synthetic XML transport contract belongs exclusively to PHPUnit fixtures. Obtain a controlled unpublished test procedure and official IAP wildcard first.

Only the dedicated `bazaraki` database is accepted by destructive fixture scripts. Setup and test-user commands never print passwords. Do not commit `.env`, runtime credential files, DB volumes, request tokens or feed keys. To reset this environment explicitly use Compose's volume lifecycle yourself; `make stop` never removes data.

The image tag is upstream-maintained. Record an image digest and lock PHP/Node/tool versions for a formal release build. Core Composer and NPM locks plus archive checks are retained as evidence. CI outcomes cannot be claimed until a private remote is created and actual workflow runs complete.
