# Actual local evaluation evidence

Measured 24 November 2026 on source commit `46bd6350d1d133c099c464d1488826d4e2394856`, Shopware 6.7.16.1, PHP 8.4.19. No official Bazaraki imports or Shopware wildcard purchases were performed. No production or Store approval is implied.

| Evidence | Scope |
|---|---|
| `unit-summary.json` | Actual PHPUnit 11.5.58 run: 126 tests, 154 assertions |
| `integration.json` | 34 actual native DAL/controller assertions against the isolated `bazaraki` database |
| `browser.json` | 23 actual HTTP/native-login/UI checks, no route mocks |
| `browser-extended.json` | 20 actual DE/EL/profile/Viewer/product-detail checks, no route mocks |
| `storefront-inactive.json`, `storefront-active.json` | 27 inactive + 29 active native storefront checks; matching headings, canonical URL, gross price, cart and checkout entry; no order/account/mail |
| `coverage.txt` | PHPUnit-only coverage from Xdebug 3.5.0; this text does not include native integration hits |
| `integration-line-coverage.json` | Actual Xdebug integration statement hits and source hashes |
| `business-coverage.json` | Verified merged unit/integration hits: 66.22% business, 64.74% full runtime; 90% gate FAILS |
| `archive-lifecycle.json` | 11 native lifecycle checks in six phases plus exact ZIP SHA and all 81 installed files |
| `archive.json` | CRC/content/SHA result of the same final evaluation ZIP |
| `quality-summary.json`, `phpstan.json`, `build.json`, `shopware-cli.json` | Actual bounded quality/static/native-build/local CLI checks |
| `gitleaks.json`, `gitleaks-history.json` | Redacted scan of Git-visible source and existing local history; no findings |
| `composer-audit.json`, `npm-audit.json` | Dependency-advisory snapshot for the locked tool dependencies |
| `performance.json` | Policy validation plus synthetic-contract XML streaming; NOT a DAL/export/import benchmark |

Reproduction is prepared through `make setup build test-unit test-integration-coverage test-e2e test-storefront validate package`. The Compose setup from zero has not yet been run as one complete pipeline; the actual measurements used separate isolated containers and a fresh Core installation. Never invoke destructive fixture tests against a merchant database. Integration tests require `BAZARAKI_TEST_INSTALLATION=1` and database `bazaraki`; archive tests require a separate `bazaraki_archive` installation with its disposable marker.

For coverage, run PHPUnit with Xdebug and `--coverage-clover artifacts/coverage.xml`, then the actual `tests/Integration/coverage.php`. Merge using:

```sh
python3 scripts/check-coverage.py artifacts/coverage.xml --integration artifacts/integration-line-coverage.json
```

The merge validates integration source SHA-256 values. It exits 1 below the unchanged 90% target. Do not lower the target, exclude services or treat synthetic transport/purchase fixtures as official tests.

Browser fixtures create synthetic users with private random passwords outside Git. Greek is explicitly configured as an actual language in the synthetic shop; native Core labels may fall back to English. The tests perform native password re-verification to change only the synthetic administrator’s own profile locale and restore it to English afterwards. Screenshots retain development notices and contain synthetic data. No credentials, feed secrets or private verification links are part of these committed evidence files.

The final archive was built after the native UI, catalog identity, mapping-pagination and fractional-cent price-bound fixes. Its SHA-256 is `f2233d800aca15b1c9be6c8d9885b2cd118ea9ab3fb5d2e1e2e8e1ccf523af36`. These results remain a partial local evaluation; see the 66-point checklist and release report for internal incomplete work and external account/contract prerequisites.

Fresh setup records the invoking host UID/GID for the app/worker/scheduler container and uses temporary Composer/npm cache directories. This avoids relying on the image’s default UID matching the CI runner. Existing `dev/.env` files without these fields retain the image-compatible 1000:1000 fallback; set `BAZARAKI_UID`/`BAZARAKI_GID` explicitly if the host differs. The host creates the artifacts directory before container tests. The full fresh Compose pipeline remains unverified; do not interpret this configuration fix as a remote-CI success.

`compose-config.json` records actual Compose configuration validation with the [official Docker Compose v5.8.0 asset](https://github.com/docker/compose/releases/tag/v5.8.0), its verified official SHA-256 and the UID 1001 tool probe. The dependency SBOM covers declared Shopware packages and locked Composer/npm development packages; host Core transitive packages, OS/container inventories and externally downloaded verification tools require separate environment inventories.
