# Bazaraki Listing Manager for Shopware 6 — 0.9.0

An independent, experimental Shopware plugin by **[Stefan Pilz Ltd](https://stefanpilz.ltd)**. Published under the [MIT License](LICENSE) so others can inspect, use and improve the implementation.

[Deutsch](README.de.md) · [Download 0.9.0](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/releases/tag/v0.9.0) · [Merchant guide](docs/merchant/en-GB/guide.md) · [Questions and development enquiries](https://stefanpilz.ltd)

> **Preview release: we do not have a complete, verified Bazaraki XML specification. No successful real Bazaraki import/update/removal has been demonstrated. This is not an official or certified Bazaraki integration and is not approved for production or the Shopware Store.**

## What this project does

The plugin prepares Shopware products as classified advertisements, validates the selected data and can generate a prebuilt XML feed using an explicitly confirmed merchant-supplied format. Bazaraki must separately enable XML importing for an eligible business account. Local generation is not proof that Bazaraki accepts, publishes, updates or removes an advertisement.

This repository is useful as an implementation to evaluate or extend. It is not a turnkey promise of live Bazaraki compatibility.

## Missing specification and Bazaraki support

We asked Bazaraki for the current XML specification, a complete accepted example, import/update/removal rules and a controlled development test. Their response confirmed XML import and updating for eligible business accounts. It also stated that no public or partner API is available for listing data, performance statistics, leads, messages, moderation or other platform functionality, and that automated collection is prohibited.

**That support response did not resolve the technical questions needed to finish interoperability.** It did not provide a complete XML sample/schema, field constraints, identifier matching, image rules, deletion/empty-feed semantics or a controlled test procedure. In that practical sense, the support received has not been sufficiently helpful to complete a verified integration. This describes the response received; it does not claim that no further documentation exists or that XML integration is impossible.

The public [Business XML guide](https://www.bazaraki.com/business-xml-guide/) provides category attributes, allowed values and locality identifiers. Our reviewed material does not establish the entire feed envelope and operational contract. We have no complete, operator-verified default feed schema or XSD. An XSD is optional if a complete accepted example and the necessary behavior rules are available.

The plugin therefore accepts a **merchant-provided XML profile per feed**. Confirmation is bound to the exact profile hash and is not operator certification. The examples in the tests deliberately use synthetic element names; they must never be copied into a live feed as if they were Bazaraki's specification. See [XML format profiles](docs/developer/xml-contract-profile.md) and [interface findings](docs/api/capabilities.md).

If you have an accepted Bazaraki feed example, current technical documentation or experience with business XML importing, please [contact Stefan Pilz](https://stefanpilz.ltd). Please redact credentials, feed keys, customer data and non-public business information before sharing anything. Do not publish another merchant's feed without permission.

## Implemented functionality

- Native Shopware Administration module, product-detail tab and an 18-step setup guide in German, English and Greek.
- Explicit product selection or dynamic product groups; local bulk inclusion, exclusion and sold flags.
- Category/attribute mapping from static values, custom fields and properties, with explicit value translations. Eight reviewed category profiles are included; this is not the full Bazaraki taxonomy.
- Native sales-channel gross EUR prices, stock/minimum-purchase/buffer checks, inheritance and an explicitly selected representative variant.
- Strictly validated, confirmed per-feed XML profiles, structure preview and streaming XML generation.
- Native Messenger background jobs with actual progress counts, cancellation, deduplication, bounded recovery and resumption of active jobs in the Administration.
- Immutable private feed artifacts, atomic pointer/job completion, verified readback, hashed bearer keys and token rotation.
- Last-valid-feed protection for failed, empty, invalid, duplicate or unusually reduced builds; periodic report/artifact cleanup.
- Separate backend ACL permissions, local CSV diagnostics and native signed Shopware IAP entitlement checks.
- Scoped listing rules, exact-decimal pricing, text templates, non-destructive image derivatives and manually entered cost scenarios, subject to the existing feature entitlements.

## What is not available

- No verified live Bazaraki import, update, removal, moderation or publication status.
- No order import, buyer-data collection, leads/messages synchronization, platform statistics or promotion automation.
- No scraping, private portal/mobile API calls or automated browser posting.
- No bundled Bazaraki account, XML activation, partner status, certification or permission to use trademarks.
- No registered purchasable IAP catalogue or completed official wildcard/purchase/upgrade/downgrade tests.
- No compatibility guarantee outside the exact target below, and no claim that every operational/security/locale matrix is complete.

## Requirements

| Requirement | Target / condition |
|---|---|
| Shopware | Self-hosted **6.7.16.2**; Composer constraints are intentionally exact |
| PHP | **8.4.x**, including BCMath, DOM, mbstring, XMLWriter and GD, plus normal Shopware requirements |
| Feed context | Gross-price sales channel in EUR, configured language and real eligible products |
| Processing | Shopware's native Messenger workers; scheduler for periodic generation/cleanup |
| Feed delivery | HTTPS and the same private filesystem/database available to the relevant application processes |
| Bazaraki | Merchant-owned eligible business account, XML enablement and the merchant's confirmed complete format |

Bazaraki business-account charges are separate from this code. Publishing the source under MIT does not supply a Shopware IAP entitlement or remove the existing runtime feature checks. Basic local preparation/validation and the Basic feed do not require a paid plugin offer; proposed premium features remain locked without a real entitlement. Do not buy a subscription based on an assumed Bazaraki API.

## Installation

Use an existing, explicitly disposable staging/test Shopware installation with the exact target version. Back up anything that matters. The release ZIP contains the plugin and compiled Administration assets, not a Shopware installation, database, test users or development dependencies.

1. Download `StPiBazarakiIntegration-0.9.0.zip` and its `.sha256` file from the [0.9.0 release](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/releases/tag/v0.9.0).
2. Verify the checksum, then upload the ZIP under **Extensions → My extensions** in Shopware and install/activate it.
3. Grant the appropriate Bazaraki permissions in Shopware's native role management. Use least privilege; configuration, listing edits, generation and confidential feed keys have distinct permissions.
4. Open **Catalogues → Bazaraki Listing Manager** and follow Setup.

Alternatively, extract the top-level `StPiBazarakiIntegration` directory to `custom/plugins/` of the test shop and run from that shop's root:

```sh
php bin/console plugin:refresh
php bin/console plugin:install --activate StPiBazarakiIntegration
php bin/console assets:install
php bin/console cache:clear
```

A previous private `1.0.0` candidate is numerically newer than `0.9.0`. This is a new public preview label, not a tested downgrade/migration path from that private candidate. Do not force a downgrade of an existing shop; evaluate 0.9.0 in a separate already available disposable test installation.

## Configure a feed

1. Create your merchant account label and an actual location; choose the gross EUR sales channel and listing language.
2. Select a dynamic product group or explicitly opt products in. An empty selection never silently selects the whole catalogue.
3. Map categories and required attributes; provide truthful condition data and suitable product images. Review representative variants and available stock.
4. Preview and run local validation. A queued job is only accepted work; wait for its actual completed result and fix the reported errors.
5. Obtain the complete accepted XML format from Bazaraki or your authorized merchant documentation. Configure its root/item/field/image/attribute element names and explicitly confirm the exact profile. A source URL is provenance only and is never downloaded or treated as verification.
6. Confirm account/import eligibility, product ownership and image review before enabling generation. Enabling local delivery does not grant operator permission.
7. Generate the feed and give its confidential URL to Bazaraki only through your authorized import process. Agree on a controlled test that avoids unintended public advertisements or charges.

Do not infer remote removal from a local sold/excluded flag, missing product, disabled feed or uninstall. Bazaraki's actual handling of these events still needs confirmation. The removal guard holds a risky rebuild rather than assuming remote behavior.

## Background jobs, feed keys and data

Configure Shopware's normal background processing. The Administration polls an active job and shows actual processed/valid/invalid/excluded counts, not an invented percentage or ETA. Cancelling before final saving preserves the previous feed; cancellation after the commit boundary is explicitly rejected. Reloading resumes active work and never turns an old result into a new validation.

Feed URLs contain bearer secrets. Keep them out of public issues, screenshots and logs; configure the web server/proxy/APM to redact the entire feed path. Rotation revokes the old key. GET serves only a verified prebuilt artifact; it does not build on demand or collect Bazaraki data.

The plugin sends no manufacturer telemetry and imports no buyer/customer/order data. Terminal local reports are retained for 30 days when processing runs. Cleanup requires an active plugin and functioning workers/scheduler; active jobs remain until resolved. Current/previous artifacts are retained and older unreferenced artifacts are collected after 24 hours. Keep-data uninstall preserves plugin data; full uninstall removes only its tables/private feed artifacts. Optimized media copies remain merchant-managed Shopware assets. See [privacy and retention](docs/security/privacy.md).

## Development and verification

Reuse available local tools and an already suitable test Shopware installation. Do not run `make setup` or start the legacy Compose environment just to read or package this project. Those optional scripts allocate substantial resources and require deliberate operator authorization. Never point native fixtures at a merchant shop.

With PHP 8.4, Composer, Node 24, project development dependencies and the existing Shopware autoloader available:

```sh
# From the plugin directory; this does not create containers or a database.
SHOPWARE_ROOT=/absolute/path/to/existing/test-shop php dev/tools/vendor/bin/phpunit -c phpunit.xml
npm run lint
python3 scripts/check-snippets.py
python3 -m unittest discover -s tests/Tools -p 'test_*.py'
python3 scripts/package.py
```

Use the native Shopware CLI for Administration builds/technical validation when changing runtime/UI code; see [development instructions](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/dev/README.md). The committed compiled Administration is included in release packages. Native database/browser suites have explicit disposable-fixture guards and must be run sequentially in an authorized test environment. They are not required to download or inspect the plugin.

The last recorded full runtime acceptance was **25 November 2026**: 382 Unit tests / 1,259 assertions, 245 native checks, 223 Administration browser checks, 68 Storefront checks, 94.84% business-logic coverage and complete Store-CLI validation. These are historical local results, not a successful live Bazaraki import, a new full test of this 0.9.0 packaging change or a remote-CI claim. See [test evidence](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/docs/testing/README.md) and [the historical report](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/docs/release-report-1.0.0.md). The 100k synthetic-product benchmark belongs to an earlier source snapshot and is not a current-source performance guarantee.

For the 0.9.0 preparation on **2 December 2026**, the 382 Unit tests / 1,259 assertions were rerun successfully using the existing local runtime. ESLint, matching translation keys, seven coverage-tool integrity tests, metadata checks, package checks and secret scans are recorded in the [public preview report](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/blob/main/docs/public-preview-0.9.0.md). No new containers or full Shopware copies were created.

The scheduled documentation monitor is disabled and its scheduled workflow is removed from this public preview. Quality CI is manual-only; publishing this repository does not start a recurring monitoring service or establish production readiness. No new Docker environment is necessary to use the source or packaged plugin.

## Contributing and known gaps

Useful contributions include an operator-accepted complete feed example, documented update/removal behavior, additional carefully sourced category mappings, further native compatibility/locale/media/worker tests and fixes with reproducible cases. Keep synthetic examples clearly marked. Preserve backend ACL/IAP checks and last-valid-feed safeguards. Do not add guessed official fields, scraping or hidden portal endpoints.

Open an [issue](https://github.com/StefanPilzLtd/StPiBazarakiIntegration/issues) for a reproducible technical problem or propose a pull request. Include versions, sanitized error codes and whether a result was local, synthetic or operator-confirmed. For questions, an accepted XML example, commercial assistance or private information, contact **[Stefan Pilz Ltd — stefanpilz.ltd](https://stefanpilz.ltd)**. Support is by enquiry; no response time, certification or publication guarantee is promised. For related Shopware 6 development and integration services, see the [English services overview](https://stefanpilz.ltd/en/).

## License and names

Original project code and documentation are provided under the [MIT License](LICENSE), copyright © 2026 Stefan Pilz Ltd. Shopware and its dependencies retain their own licenses. Bazaraki/Shopware names and third-party material are not relicensed by this project; no partnership, trademark permission or rights to third-party taxonomy content are granted. The small reviewed interoperability snapshot is not the full platform database. See [third-party notices](THIRD-PARTY-NOTICES.md).
