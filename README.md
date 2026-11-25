# Bazaraki Listing Manager for Shopware 6

Independent integration by Stefan Pilz Ltd, Cyprus. Technical plugin: `StPiBazarakiIntegration`; target release: `1.0.0`; private repository: `StefanPilzLtd/StPiBazarakiIntegration`.

**Development build. Not approved for production or Store submission.** The public Bazaraki XML guide confirms category attributes and district IDs, but does not establish the entire transport envelope or import/deletion semantics. A merchant-provided XML format can now be configured and explicitly confirmed per feed, enabling generation and HTTPS delivery through the normal services. No complete default Bazaraki schema or official import acceptance is claimed. No guessed XML tags, unofficial API, scraping, customer-order import or paid advertising automation is included.

Implemented: native Shopware administration, guided setup and product-detail tab; explicit product selection, local bulk inclusion/exclusion/sold flags and dynamic groups; eight reviewed category profiles; administration controls for static/custom-field/property mappings and value tables; actual stock and gross EUR sales-channel prices; representative variants; policy validation; token rotation; protected DAL configuration; exact-decimal pricing; templates; local image derivatives; signed Shopware IAP entitlement checks; native Messenger validation/generation with progress, cancellation and recovery; scheduled feed infrastructure; immutable private Flysystem artifacts, a transactional pointer, verified downloads, scheduled cleanup and removal safeguards. Local CSV diagnostics are free. Remote ad status remains unknown.

Read [merchant documentation](docs/merchant/en-GB/guide.md), [architecture](docs/developer/architecture.md), [API findings](docs/api/capabilities.md), [release evidence](docs/release-report-1.0.0.md), and [work checklist](docs/project-checklist.md).

## Development

The reproducible environment is in `dev/`. Run `make setup`, `make start`, `make install`, `make build`, `make test-unit`, `make test-integration`, and `make test-e2e`. Use only its synthetic database. Actual deployment requires HTTPS. No developer licence adapter is distributed in the runtime plugin.

Production compatibility is **not** claimed. The current local target is Shopware 6.7.16.2 / PHP 8.4; other versions require their own successful integration and archive tests. Core version constraints are intentionally exact. This target is not a production release or a claim that all acceptance tests are complete.

Terminal local build/job reports older than 30 days are removed on report writes and by the hourly scheduled task, including for disabled feeds. Queued/running jobs remain until resolved. The periodic cleanup requires an active plugin and working Shopware scheduler/queue workers. During interruptions or after keep-data uninstall, the merchant must provide an appropriate retention process; see [privacy and retention](docs/security/privacy.md).

All Bazaraki names belong to their respective rights holders. This is not an official Bazaraki product. Manufacturer: https://stefanpilz.ltd.
