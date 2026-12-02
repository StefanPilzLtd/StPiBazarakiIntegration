# Development with existing tools and an authorized test installation

**Public preview 0.9.0.** Reuse available PHP/Node/dependencies and an existing suitable disposable Shopware 6.7.16.2 installation. Do not recreate deleted plugin test stacks, allocate persistent test volumes or duplicate Shopware installations without explicit authorization. Never substitute a merchant shop. The legacy Compose commands below are optional historical tooling, not automatic prerequisites; they create containers/storage and require a deliberate operator decision. No new containers were used for preparing this public preview.

The documentation monitor is disabled and its scheduled workflow removed. Quality Actions is manual-only. Remote CI is optional and is not required for local completion or operation.

The development target is exact Shopware **6.7.16.2 / PHP 8.4**. Production and Store approval are separate gates. Use only this disposable environment, never an existing merchant installation. The Basic public feed remains disabled until the complete official Bazaraki transport contract and controlled import process are implemented and approved.

## Host tools and pinned CLI

The current setup supports **Linux x86_64** explicitly. It requires Docker with Compose v2, Python 3, `curl`, `sha256sum`, `tar`, `mktemp` and normal POSIX shell utilities. Dependency downloads need network access to official GitHub releases and Shopware Composer/npm sources. PHP 8.4 and Node 24 are supplied by the development image; standalone host builds also need compatible PHP and Node installations.

`sh scripts/setup.sh --prepare-only` prepares ignored development files and the project-local CLI without starting Docker, touching a database or building assets. It creates or upgrades `dev/.env` with private permissions and a persistent random `BAZARAKI_APP_SECRET`. An existing suitable application secret from `dev/shop/.env.local` is preserved when adding the new variable to an older setup. Repeated preparation preserves the environment and secrets. Compose explicitly injects this value as `APP_SECRET`, overriding image placeholders. Never print or commit these files.

The installer pins [Shopware CLI 0.21.0](https://github.com/shopware/shopware-cli/releases/tag/0.21.0), Linux x86_64 asset:

- URL: `https://github.com/shopware/shopware-cli/releases/download/0.21.0/shopware-cli_Linux_x86_64.tar.gz`
- SHA-256: `87aa5675526fd76c7804e9aa1f80289eb752863c22ed21af7152e8c6e2066f1d`
- Executable: ignored `dev/bin/shopware-cli`; the downloaded archive is cached in the same ignored directory and rechecked before extraction on every setup.

`scripts/build-admin.sh` resolves `SHOPWARE_CLI_BIN`, then the project-local executable, then `shopware-cli` on `PATH`. It rejects versions older than 0.21.0. `PHP_BIN` can select the PHP executable for host builds. Use `sh scripts/build-admin.sh --check-toolchain` to check CLI availability/version without modifying compiled assets. The extension configuration sets actual PHP linting to 8.4; no check is ignored to work around the older CLI's missing Core-to-PHP map entry. `make validate` uses the pinned executable, the CLI's complete default validation and explicit Store-compliance mode.

## Setup and commands

Run `make setup` to prepare the toolchain, start the dedicated database and install the exact Shopware skeleton into ignored `dev/shop`. Local overrides belong in private `dev/shop/.env.local`; the generic Composer `.env` is not used as the database configuration. Setup refreshes and installs/activates the plugin, then runs only its non-destructive migrations with `database:migrate --all StPiBazarakiIntegration`. Native installation skips an already installed plugin; migration tracking makes repeated migration runs idempotent. Setup does not reinstall or erase the database.

Use `make start`, `make build`, `make workers` and `make stop` for the application, native Administration build, optional scheduler/queue workers and shutdown. Worker services are not started by basic setup. PHP's built-in webserver is a development convenience. The image tag is maintained upstream; record its actual digest and PHP/Node versions for a formal build. No Core or sibling-project source files should be edited.

Test targets run in the dedicated `bazaraki` database and may replace synthetic fixtures. Run database/browser targets sequentially:

- `make test-unit`: PHPUnit suite.
- `make test-integration` / `make test-integration-coverage`: native DAL/controller fixtures, optionally with measured Xdebug hits.
- `make test-storage`: creates the integration fixture, then checks native private Flysystem storage and database publication locks using two real connections. The script accepts only the acknowledged disposable database and disabled synthetic feed, and restores its owned test artifacts.
- `make test-e2e`: recreates synthetic users, then runs main, extended locale/product-detail, mapping/bulk, restricted-editor ACL and guided-onboarding browser tests in that order.
- `make test-onboarding` runs the guided setup and new-feed reset checks. `make test-editors-acl`: prepares fresh native fixtures/users and runs the restricted-editor ACL script independently. It uses temporary roles/users and restores edited fixture names.
- `make test-storefront`: compares disabled and enabled plugin behavior and restores activation.
- `make test`: unit, storage, full browser sequence and storefront checks.

Destructive native fixtures and the mapping/editor browser scripts receive `BAZARAKI_TEST_INSTALLATION=1` explicitly. Browser tests use a visible browser under Xvfb and random runtime-only credentials; passwords are not printed. Do not run them against real users or merchant data. The CI integration job declares the storage target and full browser sequence, and uploads their artifacts even on failure. This configuration is not evidence of a successful remote workflow; actual GitHub CI runs require separately authorized manual execution and suitable account/environment resources.

`make test-live` checks prerequisites and reports missing operator or IAP access. It never publishes synthetic ads or buys licences. There is no production mock API. The synthetic XML contract belongs only to test fixtures. `make package` creates an evaluation ZIP; it does not grant production approval.

## Local Store-resource generator

`scripts/generate-store-resources.py` additionally needs the Python **Markdown** package (including its bundled `tables` and `fenced_code` extensions) and the **`rsvg-convert`** executable from librsvg. The inspected toolchain uses Markdown 3.11.2 and rsvg-convert 2.63.3; record these versions when regenerating evidence. Python's other generator imports are standard-library modules; PyYAML is not required because the extension configuration is emitted as JSON valid in YAML 1.2.

Run `python3 scripts/generate-store-resources.py` from a suitably provisioned host after reviewing the maintained merchant/Store drafts and capturing any intended real screenshots. It rewrites generated DE/EN/EL HTML, local metadata, the extension configuration, the 256px icon and available mapping/listing screenshots in `src/Resources/store`. Review its diff, then rebuild and validate before packaging. The generator performs no upload and is not part of a no-mutation toolchain check.

Do not commit `.env`, runtime credentials, DB volumes, request tokens or feed keys. `make stop` retains data. Explicit volume removal is a separate destructive operation; the environment does not reset merchant data automatically.

## Recorded browser fallback

The final local set of all five Admin suites (149 checks) passed on the host against the actual updated native HTTP server. Earlier main and guided-onboarding checks also passed in Docker/Xvfb. Repeated extended Chromium runs in that VM ended with `Page crashed`; they did not yield a successful full `make test-e2e` exit. All six suites were run under the final background-processing source against the native HTTP server and final assets using host Playwright 1.58.0 with its matching cached Chromium 145.0.7632.6, headless. No route mocks were introduced. The evidence records each suite's actual environment; it does not describe the fallback as the Docker image or a remote CI run.

For a comparable host run install a matching Playwright/browser pair outside this repository, set `NODE_PATH`, `BAZARAKI_BASE_URL` and `BAZARAKI_FIXTURE_DIR`, and force only Chromium's `headless` launch option with a Node preload. Keep the test scripts and native HTTP requests unchanged. Run one database-mutating suite at a time and restore plugin activation after Storefront tests. The recorded fallback is a bounded local verification, not proof that every host/browser combination works.

## Isolated native catalog measurement

`tests/Integration/performance.php` requires the explicit disposable marker, acknowledgement and separate database `bazaraki_performance`. Its default fixture mode writes through the DAL; optional `BAZARAKI_PERFORMANCE_FIXTURE=clone` copies one native fully indexed seed using test-only SQL. Clone fixture growth is explicitly not a DAL write/indexing benchmark. Actual timed reads, validation and publication always use the real sales-channel DAL, ProductCatalog, FeedBuilder, private Flysystem and complete XML readback with a synthetic test-only contract. There is no runtime contract override. Stages checkpoint all metrics and source hashes; owned fixtures are cleaned in `finally`. Never run this helper against merchant data. See the final measurement's fixture shape, warm-cache policy and shared-host limits before interpreting its timings.

`make test-e2e` runs the real queued-job browser suite before the existing Administration suites. Its guarded harness temporarily disables the Core Admin worker only in the ignored disposable application, stops the dedicated Compose worker, verifies queued/resume/cancel behavior, and starts the real native worker when the browser requests it. It restores the test configuration and previous worker state. No routes are mocked. The guided onboarding test now also needs this worker. Optional host browser execution uses `BAZARAKI_BROWSER_RUNNER=host`, explicit `NODE_BIN` and `BAZARAKI_HOST_PRELOAD`, plus matching Playwright/Chromium and the normal base URL/fixture-directory variables; this is a local test fallback, not a distributable runtime adapter. After an external Administration build, run native `assets:install` before testing so the disposable application's copied assets match the new manifest.

`make test-queue` uses dedicated native Doctrine queues for real message and failure-transport checks, then tests recovery and atomic completion across three native DBAL sessions. `make test-queue-coverage` measures the latter helper in-process with Xdebug. It does not attribute child worker execution to the coverage process. The unchanged 90% business gate merges unit, DAL, storage and this measured queue-recovery evidence, validating each runtime source hash.
