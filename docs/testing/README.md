# Actual local evaluation evidence

Measured 24 November 2026 on runtime source `db444e2da780778022814a0ecc1e994f30b5a5e0`, Shopware 6.7.16.2/PHP 8.4.19. No official Bazaraki imports or Shopware wildcard purchases. No production or Store approval.

| Evidence | Actual scope |
|---|---|
| unit-summary.json / coverage.txt | 148 PHPUnit tests /214 assertions, actual Xdebug 3.5.0 |
| integration.json / integration-line-coverage.json | 70 native DAL/controller assertions, per-file source hashes |
| browser.json / browser-extended.json | 23 +20 real HTTP/native Admin checks; no route mocks |
| business-coverage.json | 77.79% business,75.76% full runtime; unchanged 90% gate FAILS |
| archive-lifecycle.json / archive.json | 11 checks in 6 phases, exact ZIP `9374a9e26c25d330459e5c4f84bdbad3c89fbfe37a21fcdce9908056a9434622` and all 82 installed files |
| phpstan.json / quality-summary.json / build.json | Bounded full-source PHPStan 8/style/ESLint/native build evidence |
| shopware-cli-full.json | Actual `--full --store-compliance`:14 filesystem errors and 1 warning, FAILS |
| composer-audit.json / npm-audit.json / core-composer-audit.json | Locked tool/npm/fresh Core 6.7.16.2 advisory snapshots |
| compose-config.json | Actual fresh Compose setup/build/native install, corrected environment/UID handling |
| gitleaks.json / gitleaks-history.json | Redacted source scan; history result is dated separately |
| performance.json | Earlier policy/synthetic XML streaming, not a full DAL/load/import benchmark |

The new mapping/bulk browser flow passed 18 real checks; see browser-mapping-bulk.json. Two test locators were corrected for native collapsed search/popover behaviour; no runtime fix or route mocks. The current 6.7.16.2 storefront comparison passed 27 inactive/29 active checks without order/account/mail; see storefront-inactive.json and storefront-active.json. Full local/official/premium/storefront matrices remain open.

Reproduction: `make setup build test-unit test-integration-coverage test-e 2 e test-storefront validate package`. Setup and build actually passed on fresh Compose after correcting errors. Do not describe this as a fully passing pipeline: full CLI filesystem validation and other gates fail. Native integration requires explicit `BAZARAKI_TEST_INSTALLATION=1` and isolated database `bazaraki`; archive tests require a separate fresh `bazaraki_archive` database and marker. Never run destructive fixtures against merchant data.

Coverage uses actual unit Clover plus native integration hits. `scripts/check-coverage.py artifacts/coverage.xml --integration artifacts/integration-line-coverage.json` verifies file hashes and exits 1 below 90%. No service exclusions or lower target.

Browser credentials are private random synthetic fixtures outside Git. Greek is an actual shop language; Core labels may fall back to English. Locale tests restore the synthetic administrator's profile. No order, account registration or mail is sent. ZIP contains no fixture credentials. Full CLI errors are retained rather than hidden by ignores.

The SBOM covers declared Core dependencies and locked development packages, not all OS/Core transitives. The official Compose asset digest and probe are retained in compose-config.json. Remote GitHub access still returns 404; no remote CI ran.
