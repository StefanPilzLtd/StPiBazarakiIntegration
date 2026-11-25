# Actual local evaluation evidence

Recorded 25 November 2026 on runtime source `128e7f896dc9c4714df0deaba13afdb31e66bbac`, exact Shopware 6.7.16.2 / PHP 8.4.19. No official Bazaraki imports, Shopware wildcard purchases, production approval or Store approval.

| Evidence | Actual scope |
|---|---|
| unit-summary.json / coverage.txt | 309 PHPUnit tests /1142 assertions, measured Xdebug 3.5.0 |
| integration.json / integration-line-coverage.json | 79 native DAL/controller assertions and per-file runtime hashes |
| storage-integration.json / storage-line-coverage.json | 30 native private-Flysystem/transaction/snapshot assertions, two genuine DB connections |
| queue-integration.json / queue-reliability.json / queue-line-coverage.json | 44 real Messenger/deadletter +29 native three-session commit/recovery checks; measured in-process coverage only |
| browser-async-jobs.json | 30 actual queued/resume/cancel/ACL/worker-completion browser checks |
| business-coverage.json | 94.37% business /92.26% full runtime; unchanged 90% gate passes |
| browser.json | 23 main checks, host Playwright 1.58.0 / Chromium 145 headless |
| browser-extended.json / browser-mapping-bulk.json / browser-editors-acl.json | 20 +18 +51 checks, host Playwright 1.58.0 / matching Chromium 145.0.7632.6 headless |
| browser-onboarding.json | 38 checks, eighteen steps, genuine local milestones, feed reset and viewer 403; host headless |
| browser-docker-crash.json | Preserved failed Docker extended attempt; repeated `Page crashed`, cause not established |
| storefront-inactive.json / storefront-active.json | **33 inaktive +35 aktive Checks bestanden**, einschließlich Kategorie/Suche, Preis, Canonical, Warenkorb und Checkout-Einstieg; keine Bestellung/Kontoanlage/E-Mail |
| archive-lifecycle.json / archive.json | 7 unpublished-candidate native update checks +12 lifecycle checks in six phases, all 99 installed files byte-exact |
| phpstan.json / quality-summary.json / build.json | Full-source PHPStan 8, 89 PHP files style-clean, actual native CLI build, 268 matching locale keys |
| shopware-cli-full.json / shopware-cli.json | CLI 0.21.0 complete default validation with Store-compliance and PHP 8.4: zero findings, no excluded checks/baseline |
| composer-audit.json / npm-audit.json / core-composer-audit.json | Locked development/npm/Core advisory snapshots; zero advisories at check time |
| compose-config.json | Actual isolated setup/build/native install, pinned CLI and persistent private app secret; no complete Docker/remote pipeline claim |
| gitleaks.json / gitleaks-history.json | Redacted current-source and Git-history scans, zero findings |
| performance-native.json | 100/1.000/10.000/50.000/100.000 Produkte durch echte native Sales-Channel-DAL, ProductCatalog, FeedBuilder und private Flysystem-Ablage; alle Stufen mit vollständigem XML-/Hash-/Zeigerrücklesen bestanden, eigene Fixtures bereinigt. SQL-geklonte einfache Testprodukte aus einem nativ indexierten Seed; kein DAL-Schreib-/Vollindexierungs-, Varianten-, Multi-Feed-, Worker- oder offizieller Importbenchmark. |
| performance-native-cleanup.json | Final runtime/report hashes, byte-identical checkpoint and independently verified fixture/private/public-file zero counts |
| performance-native-offset-baseline.json | Preserved earlier offset/count runtime measurements through 50k; 100k interrupted and cleaned before implementing native keyset selection |
| performance.json | Historical synthetic policy/XML streaming only; not current native DAL/load/import evidence |
| performance-native-interrupted.json | Earlier all-DAL fixture run deliberately stopped after 10k to replace slow fixture setup; incomplete metrics are null, not invented |
| performance-native-clone-schema-rejected.json | Initial clone fixture schema guard failure before stages, cleanup passed; preserved diagnostic, not a successful measurement |

The final evaluation ZIP SHA-256 is `ca258392d184a88202ccdbab1eb84113af9914b038dc5c58c9aff0fa53f0946c`. Archive acceptance uses extracted ZIP source in a separate fresh Core/database, not development checkout. Updating two unpublished candidates with the same 1.0.0 label is a bounded regression test, not a guarantee for future public version upgrades.

All six final Admin suites (180 checks) passed in the same host browser. Earlier main/onboarding runs passed in Docker. Repeated extended runs crashed the VM's browser, so the full Docker `make test-e2e` invocation is not recorded as passed. All six suites were run under the final background-processing source via a host preload changing only Chromium's headless launch option. All suites use native HTTP and actual ACL/users/DAL, with no route mocks. Each result records its real environment. Full premium, locale, variant, multi-node/worker-failure, checkout/payment and reverse-proxy/cache matrices remain open. No order, account registration or email was sent by the Storefront checks.

Reproduction targets: `make setup build test-unit test-integration-coverage test-storage-coverage test-queue test-queue-coverage test-e2e test-storefront validate package`; run DB-mutating targets sequentially. Native integration requires `BAZARAKI_TEST_INSTALLATION=1` and the disposable `bazaraki` DB. Archive and performance helpers additionally require their distinct exact DB names and disposable markers. Never run fixtures against merchant installations. `dev/README.md` describes actual fallback scope and test preparation; configured CI is not evidence that remote CI ran.

Merge measured coverage with `python3 scripts/check-coverage.py artifacts/coverage.xml --integration artifacts/integration-line-coverage.json --integration artifacts/storage-line-coverage.json --integration artifacts/queue-line-coverage.json`. Every independently collected report must pass and match current runtime SHA-256 values. Hits are merged by logical OR; duplicated inputs cannot inflate coverage. `python3 -m unittest discover -s tests/Tools -v` exercises seven gate-integrity cases. No services are excluded to lower the denominator.

Random synthetic credentials, application secrets and feed keys remain in ignored private files; they are not printed or packaged. Locale tests restore the synthetic administrator's profile. The SBOM covers 149 components including development dependencies, not a full OS/Core-transitive inventory. Security patterns and dependency/secret scans do not establish a complete penetration test. Authenticated Store/Bazaraki/IAP access and private GitHub access remain missing; no remote CI or public release is claimed.

Coverage merges unit, native DAL, private storage and three-session queue-recovery evidence with source hashes. Worker child-process hits are not inferred. The guarded browser harness runs the real worker only after proving queued/cancel/resume behavior; its initial missing-assets failure was corrected with native assets installation before the final complete run.
