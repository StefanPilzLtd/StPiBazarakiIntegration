# Actual verification evidence

Current local target: Shopware 6.7.16.2 / PHP 8.4.19. The maintained [delivery report](../release-report-1.0.0.md) distinguishes current-source checks, historical measurements and external approvals. No official Bazaraki import, Shopware wildcard purchase, production approval or Store approval is claimed.

| Current evidence | Scope |
|---|---|
| unit-summary.json | Entire final PHPUnit suite:382tests/1259assertions, Xdebug3.5.0 |
| variants-pricing.json | 28native inheritance/stock/price/rule/XML-configuration checks; premium provider confined to test process |
| merchant-feed.json | 15native container-wired generation/private-storage/GET/HEAD/ETag/token/last-good checks; synthetic profile and HTTPS Request objects, no TLS network/import |
| archive-final-2026-11-25.json | Exact final ZIP:100files, 12lifecycle checks in6phases, separate freshly prepared database, no checkout-source fallback |
| shopware-cli-full.json | CLI0.21 full default Store-compliance validation; zero findings/tool errors, no exclusions or baseline |
| composer-audit.json / npm-audit.json / core-composer-audit.json | Actual locked tool/npm/Core snapshots; no advisories at check time |
| gitleaks.json / gitleaks-history.json | Current Git-visible files and existing16-commit history, redacted zero-finding scans |
| private-github-access-2026-11-25.json / github-remote-2026-11-25.json | Private repository creation/read-back and real Actions billing/branch-protection account rejection |
| operator-response-2026-11-25.json | Manufacturer-supplied operator correspondence; not independent mailbox authentication |

Current-source native coverage, HTTP field-right and full browser reruns passed:245native checks,203Basic+20premium browser checks,4native entitlement-reset checks,94.84%business/92.99%full-runtime coverage. Current evidence is in native-finalization.json and browser-finalization.json. Storefront comparison passed33inactive+35active checks. Historical benchmark/upgrade artifacts retain their own source hashes.

Run database-mutating targets sequentially in the owned disposable shop only. Reproduction: `make setup build test-unit test-integration-coverage test-variants-coverage test-field-acl test-merchant-feed-coverage test-storage-coverage test-queue test-queue-coverage test-e2e test-premium-admin test-storefront validate package`. Premium editor tests use a temporary provider under ignored test-shop configuration, remove it on exit and restore the native IAP service; they are not official purchases.

The coverage gate remains90% for all business services/controllers/queues/lifecycle. Merge actual Unit Clover and five independent native hit reports with `scripts/check-coverage.py`; every report must match current PHP file hashes and pass. Duplicate hits cannot inflate coverage; seven tool tests verify integrity. No worker-child or browser PHP hits are inferred.

Random credentials, keys and app secrets stay in ignored files. No tests/development providers enter the distributable ZIP. Host Playwright fallback and Docker failures are recorded with their actual environment. Dependency/pattern scans do not constitute a complete penetration test. Performance up to100,000products remains an explicitly historical, synthetic native-DAL/feed measurement rather than official import acceptance or a new benchmark of changed code.

The bounded console audit observed one native Shopware-login MtCheckbox deprecation, zero console/page/request/HTTP errors and no additional warnings in the other five inspected views. See `admin-console-audit.json`; global warning absence is not claimed.
