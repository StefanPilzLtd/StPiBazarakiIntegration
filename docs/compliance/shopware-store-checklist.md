# Shopware Store compliance checklist

Review date: 24 November 2026. An automated CLI check is not Store approval or a legal opinion. Source/archive evidence is summarized in the release report.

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
| Standalone plugin, metadata, namespace, composer dependencies | Own plugin class, vendor metadata, version, exact target, proprietary draft | Composer validation and actual installation | Final licence approval, exact archive test |
| Native Administration / no storefront overhead | Native module and product tab, no storefront JS/CSS | Official CLI compilation; browser and regression tests | Complete all planned UX / language flows |
| Permission isolation | Dedicated ACL and protected DAL fields, no frontend-only IAP checks | Real USER_SCOPE bypass attempt, HTTP restricted-user tests | Review all scopes in final archive |
| Signed IAP / official checkout | Core service, reset/check at execution, native purchase store; sales disabled while catalogue absent | Real Basic denial plus test-only fixture scenarios | Manufacturer account, registration and official wildcard upgrade/downgrade |
| Reliable valid-feed basics remain free | Mapping, required attributes, stock, preview, validation, keys, safety | Unit and DAL tests | Complete confirmed Bazaraki transport |
| Security / privacy | No buyer data, telemetry, scraping or payment processing; secure keys and local media handling | Threat model, unit/HTTP tests, dependency/secret scan | Final review and deployment/proxy assumptions |
| Lifecycle / retain data / own cleanup | Keep-data and full uninstall paths; no operator deletion requests | Fresh-install/lifecycle tests | Exact archive validation before publication |
| Localization | DE/EN/EL snippets and merchant content | Snippet parity; real browser locales | Native taxonomy labels and final linguistic review |
| Honest external service/cost disclosure | Bazaraki Business eligibility, separate fees, unavailable APIs declared | Reviewed Store drafts | Operator terms/costs/brand permission |
| Packaging | Source + compiled admin + icon, runtime files only | Deterministic ZIP, CRC, checksum, fresh archive install | Full transport release approval |
| Quality automation | Unit/PHPStan/lint/build/integration/E2E/audit/monitor workflows | Actual local results; no blanket analysis exclusions | Remote GitHub CI is not run until repository is created |
| Store descriptions / media | Unpublished DE/EN/EL drafts, original icon, actual screenshots only | Current CLI metadata check and source evidence | Account field lengths, image dimensions/language availability |
| Store differentiation / partner contract | Distinct classifieds scope and native safety/IAP design | Bounded competitor analysis | Account review and any required STP contract |

The official account guide mentions contractual requirements, including a missing STP contract as a possible rejection reason. We have not verified Stefan Pilz Ltd's accepted agreements or whether this specific operator integration requires an additional Technology Partner contract. Ask Shopware QA using the concrete implementation/differentiation report; do not accept a contract automatically.

Public account documentation currently gives a 1 MB image upload maximum, five highlights, fifteen features, five keywords and one category. It distinguishes automated review, manual review, approval and publication. Final field-specific limits, artwork dimensions and Greek content support need validation in the authenticated account. No guess is presented as a Store constraint.

Store draft, free pricing model, group/tier registration, wildcard assignment and approval are still not performed. No paid offers, public preview or release are activated by this project.
