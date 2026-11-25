# Administration completion, 25 November 2026

The final complete `scripts/test-admin-browser.sh` run exited 0 on Shopware 6.7.16.2 / PHP 8.4.19 after the final MappingEntity permission-check fix. It used native HTTP, real Shopware users/roles, actual DAL persistence and the native Messenger worker. The local host runner selected matching Playwright 1.58.0 / Chromium 145.0.7632.6 and headless mode. No HTTP routes were mocked. This is local evidence, not an assertion that the Docker browser or remote CI ran.

| Suite | Passed checks |
| --- | ---: |
| Queued jobs, cancellation, resume and worker completion | 30 |
| Main administration and native Basic guards | 23 |
| German/Greek locales and viewer/product-detail access | 20 |
| Attribute mappings and bulk product selection | 18 |
| Restricted editors, read revocation and account/location editing | 51 |
| Guided setup, persisted identity and new-feed reset | 38 |
| Merchant-provided XML profile, preview, fingerprint binding and review gates | 23 |
| **Complete Basic harness** | **203** |

A separate positive premium run passed **20 checks** for native rule add/edit/remove, actual ProductCatalog rule effects, cost/margin/rounding/bounds pricing, supported template variables and product text/price overrides. This used an explicitly synthetic purchase provider confined to the ignored disposable application's configuration and source directory, with a strict `bazaraki` database guard. It is not an official Shopware IAP purchase or wildcard test. The distributable plugin has no test-provider switch.

The temporary provider class and configuration were removed, the cache was cleared, and **four actual HTTP reset checks passed**: native login, restored Basic entitlements, pricing preview 403 and template preview 403. The final 203-check Basic harness then passed with the original native provider. Feed configuration, product overrides, temporary attributes and synthetic profile data were restored by the browser tests. The normal browser-harness configuration was also removed.

The merchant UI now exposes the implemented feed/profile settings, explicit merchant approval/image/ownership review, delivery control, category/location price and text rules, all implemented price limits, supported template-preview variables, and product-specific overrides. DE/EN/EL each contain 329 matching nonempty snippet keys. Feed selection updates the form identity; token rotation is bound to that identity. Editing an XML format invalidates its prior confirmation. Saving or reviewing a format never enables feed delivery automatically.

The browser tests found and verified the fix for a real MappingEntity update failure caused by evaluating a nonexistent `settings` field before resource-specific permission handling. The baseline login harness was also corrected to use an explicit locale, current native notification controls and observable in-progress artifacts. Earlier failed attempts are not counted as successful runs.

Screenshots `store/assets/screenshots/xml-profile-top-en-GB.png` and `xml-profile-preview-en-GB.png` are genuine 1440×1000 native viewport captures, visually checked after capture. They show synthetic template data, contain no confidential feed URL or token, and do not establish an accepted Bazaraki import. The earlier oversized scroll-element capture is rejected and must not be used as a Store screenshot.

Detailed results and current runtime source hashes: `docs/testing/evidence/browser-finalization.json`, `browser-xml-profile.json`, `browser-premium-editors.json` and `browser-native-entitlement-reset.json`. New XML/premium workflows assert no browser page errors; a global console-warning audit is not claimed.

## Bounded Administration console audit

An additional native host-browser audit observed six views: login, Core dashboard, plugin overview, setup with an unsaved synthetic XML preview and the visible rule controls, native Basic plans, and the native product-detail plugin tab. It captured every `console.warn`, `console.error`, `pageerror`, `requestfailed` and HTTP response ≥400 from page creation through one second after each ready view. Intentional browser teardown is outside the collection window. No configuration was saved, feed key rotated, purchase triggered or synthetic IAP provider installed.

The actual result is **one console warning at the native Shopware login**, zero console errors, zero page errors, zero failed requests and zero HTTP ≥400 responses. The warning says that `MtCheckbox`'s `checked` prop is deprecated. The installed Shopware 6.7.16.2 login template, `vendor/shopware/administration/Resources/app/administration/src/module/sw-login/view/sw-login-login/sw-login-login.html.twig:103–104`, uses `<mt-checkbox v-model:checked="rememberMe">`. The plugin source uses neither `mt-checkbox` nor a checked binding. No warning or error was recorded while visiting the other five audited views. No vendor code was modified.

This does not establish globally warning-free behavior across all locales, paid runtime interactions, sessions or browsers. Redacted event messages, resource locations, per-view scopes and source evidence are in `docs/testing/evidence/admin-console-audit.json`. The capture deliberately omits request headers, bodies, cookies and authentication storage.
