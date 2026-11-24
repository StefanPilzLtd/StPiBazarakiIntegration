# Shopware Store compliance checklist

Review date: 24 November 2026. Current local target: Shopware 6.7.16.2 / PHP 8.4.19. An automated CLI check is not Store approval or a legal opinion. Source/archive evidence is summarized in the release report.

The native CLI check with `--full --store-compliance` was actually executed. The initial 33 findings were reduced by correcting deprecated Context usage, snippet/domain handling, repository iteration and ID criteria. The final run still has **14 `forbidLocalDiskWrite` errors and one warning** about the minimum PHP version being unknown for the new Core. Findings include `php://output` and temporary-file writes that may be false positives, alongside genuine filesystem design concerns. No ignore baseline or exclusions hide these findings. Store filesystem compliance remains an open gate.

Fresh Compose setup, native plugin installation/activation and CLI Administration compilation succeeded after fixes. Local verification passed 148 unit tests / 214 assertions, 70 native DAL assertions, 23 main browser checks and 20 extended browser checks. The additional mapping/bulk browser run passed 18 real checks, including actual persistence and viewer restrictions. Combined business coverage is 725/932 = 77.79%, below the required 90%; full runtime coverage is 794/1048 = 75.76%. No official Bazaraki or Shopware IAP wildcard tests were performed.

Primary sources:

- Quality guidelines: https://developer.shopware.com/docs/guides/development/testing/store/quality-guidelines.html
- Plugin architecture: https://developer.shopware.com/docs/guides/plugins/plugins/plugin-base-guide.html
- Official IAP: https://developer.shopware.com/docs/guides/plugins/plugins/in-app-purchases.html
- IAP concepts: https://developer.shopware.com/docs/concepts/framework/in-app-purchases.html
- Partner IAP / wildcard: https://docs.shopware.com/en/account-en/extension-partner/in-app-purchases
- Extension submission: https://docs.shopware.com/en/shopware-account/extension-partner/extensions/
- System requirements: https://developer.shopware.com/docs/guides/installation/system-requirements.html

| Requirement / relevance | Implementation | Test method / actual evidence | Open gate |
|---|---|---|---|
| Standalone plugin, metadata, namespace, composer dependencies | Own plugin class, vendor metadata, version, exact target, proprietary draft | Composer validation; fresh native installation/activation on 6.7.16.2 | Final licence approval; exact current archive lifecycle passed 11 checks /82 files |
| Native Administration / no storefront overhead | Native module/product tab, mapping-source/value-table UI and local bulk actions; no storefront JS/CSS | Native CLI build and 23 + 20 browser checks on 6.7.16.2 | Mapping/bulk 18 native browser checks passed; full UX/language/premium matrix open |
| Permission isolation | Dedicated ACL and protected DAL fields, no frontend-only IAP checks | Real USER_SCOPE bypass attempt, HTTP restricted-user tests | Review all scopes in final archive |
| Signed IAP / official checkout | Core service, reset/check at execution, native purchase store; sales disabled while catalogue absent | Real Basic denial plus test-only fixture scenarios | Manufacturer account, registration and official wildcard upgrade/downgrade |
| Reliable valid-feed basics remain free | Mapping, required attributes, stock, preview, validation, keys, safety | Unit and DAL tests | Complete confirmed Bazaraki transport |
| Security / privacy | No buyer data, telemetry, scraping or payment processing; hashed keys and local media handling; 30-day report cleanup on write/hourly, including disabled feeds | Threat model, unit/HTTP/DAL retention tests, dependency/secret scan | Cleanup requires active plugin and working scheduler/workers; merchant process during interruptions. Filesystem findings and final review remain open. |
| Lifecycle / retain data / own cleanup | Keep-data and full uninstall paths; no operator deletion requests | Current fresh 6.7.16.2 exact ZIP lifecycle:11 checks in 6 phases,82 exact files | Future version upgrades and full worker/lifecycle matrix remain open |
| Localization | DE/EN/EL snippets and merchant content | 164 matching snippet keys; real browser locales | Mapping/bulk 18 English checks passed; full locale matrix and final linguistic review open |
| Honest external service/cost disclosure | Bazaraki Business eligibility, separate fees, unavailable APIs declared | Reviewed Store drafts | Operator terms/costs/brand permission |
| Packaging | Source + compiled admin + icon, runtime files only | Current deterministic ZIP, CRC, checksum and exact fresh 6.7.16.2 archive lifecycle passed | Obtain full transport and Store release approval |
| Quality automation | Unit/PHPStan/lint/build/integration/E2E/audit/monitor workflows | Actual local results; full CLI executed, no analysis exclusions | 14 filesystem errors and one Core/PHP warning; 77.79% business coverage below 90%. GitHub App target access returns 404; no remote CI. |
| Store descriptions / media | Unpublished DE/EN/EL drafts, original icon, actual screenshots only | Current CLI metadata check and source evidence | Account field lengths, image dimensions/language availability |
| Store differentiation / partner contract | Distinct classifieds scope and native safety/IAP design | Bounded competitor analysis | Account review and any required STP contract |

The official account guide mentions contractual requirements, including a missing STP contract as a possible rejection reason. We have not verified Stefan Pilz Ltd's accepted agreements or whether this specific operator integration requires an additional Technology Partner contract. Ask Shopware QA using the concrete implementation/differentiation report; do not accept a contract automatically.

Public account documentation currently gives a 1 MB image upload maximum, five highlights, fifteen features, five keywords and one category. It distinguishes automated review, manual review, approval and publication. Final field-specific limits, artwork dimensions and Greek content support need validation in the authenticated account. No guess is presented as a Store constraint.

Store draft, free pricing model, group/tier registration, wildcard assignment and approval are still not performed. No paid offers, public preview or release are activated by this project.
