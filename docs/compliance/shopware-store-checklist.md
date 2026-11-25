# Shopware Store compliance checklist

Review date: 25 November 2026. Exact local target: Shopware 6.7.16.2 / PHP 8.4.19. Automated validation passed; authenticated Store/manual QA and production approval remain open.

Pinned Shopware CLI **0.21.0** ran its complete default validation with explicit Store-compliance mode and PHP 8.4. The final report has **zero findings**, no ignored checks and no baseline. The earlier local-disk findings were resolved through native private Flysystem storage, transactional database pointers/locks, bounded temporary streams, native media handling and streamed CSV; they were not suppressed. Built-in, ESLint, PHP CS Fixer, PHPStan, Prettier and Stylelint checks ran. Storefront Twig was skipped because this extension supplies no Storefront templates. [Original result](../testing/evidence/shopware-cli-full.json).

| Requirement | Implemented and actually verified | Remaining gate |
|---|---|---|
| Standalone package/metadata | Native install, exact Core/PHP target, own namespace, 100 exact ZIP files | Manufacturer licence/pricing approval |
| Native Administration | Mapping, product tab, account/location editing, 18-step guided setup, per-feed XML format and premium rule editors; final browser rerun recorded in release report | Complete premium/locale/error matrix and linguistic review |
| ACL | 16 granular permission controls, dependencies, real restricted users and read/write 403 recovery | Full negative scope matrix |
| Signed IAP | Native Core service and fail-closed Basic checks; no runtime test entitlement flag | Manufacturer catalog, wildcard, actual upgrade/downgrade |
| Free valid-feed basics | Selection, category/attribute validation, stock, preview, keys and feed safety | Complete confirmed Bazaraki contract and merchant permission |
| Private storage | Native filesystem, cross-feed transactional publication lock, verified snapshots, safe orphan cleanup; 30 native storage assertions | Broader multi-node/adapter and worker/retry matrix |
| Lifecycle | 7 native candidate-update checks, 12 checks in six lifecycle phases; external private files preserved | Future public version upgrades and full worker lifecycle |
| Localization | 329 matching snippet keys DE/EN/EL; actual DE/EL browser checks and generated merchant HTML | Complete language/premium review and account language support |
| Security/privacy | Hashed keys, no buyer imports/telemetry, 30-day reports, private artifact GC, dependency/secret scans | Full security review; active scheduler/workers required for periodic cleanup |
| Quality | 382 tests/1259 assertions, 79 DAL +30 storage +73 queue/recovery checks; 94.84% business and 92.99% full-runtime coverage; PHPStan 8 and full CLI green | Remote CI blocked by GitHub account billing; private repository exists |
| Storefront | Inactive/active native comparison, no plugin Storefront JS/CSS | Complete checkout/payment/reverse-proxy/cache matrix |
| Graphics/descriptions | Own 256px icon, actual mapping/listing screenshots, generated DE/EN/EL HTML and schema-valid local metadata | Authenticated field/image checks, contracts and final copy review |
| Service disclosure | No invented API/partnership; operator fees and unavailable capabilities disclosed | Operator terms, transport, taxonomy rights and brand permission |

Primary review sources remain the [quality guidelines](https://developer.shopware.com/docs/guides/development/testing/store/quality-guidelines.html), [plugin guide](https://developer.shopware.com/docs/guides/plugins/plugins/plugin-base-guide.html), [IAP guide](https://developer.shopware.com/docs/guides/plugins/plugins/in-app-purchases.html), [partner IAP account guide](https://docs.shopware.com/en/account-en/extension-partner/in-app-purchases) and [extension submission guide](https://docs.shopware.com/en/shopware-account/extension-partner/extensions/). Their account-specific application has not been confirmed in an authenticated manufacturer account. No contract, paid offer, public preview, upload or release was activated.

See the [development report](../release-report-1.0.0.md) for exact package, browser fallback, measured workload and remaining internal/external limits. The CLI result is a technical check, not Store approval or a legal opinion.
