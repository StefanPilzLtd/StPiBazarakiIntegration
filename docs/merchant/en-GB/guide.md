# Merchant guide

**Development build 1.0.0. No production release or operator approval.** XML generation and HTTPS delivery use an explicitly confirmed per-feed merchant format. A complete default Bazaraki schema and controlled import acceptance remain unconfirmed.

## Accounts and prerequisites

Bazaraki Pro advertises business XML importing. Confirm your own account's eligibility, supported goods/categories, XML activation, costs, refresh schedule and removal behavior with Bazaraki. Do not create a developer test account as a fictitious retailer. Identity, SMS, terms, payment and contract steps belong to the authorized account holder. Official sources: https://pro.bazaraki.com/, https://www.bazaraki.com/help/, https://www.bazaraki.com/about/rules/.

The current local test target is self-hosted Shopware 6.7.16.2 and PHP 8.4. Required extensions include BCMath, DOM, mbstring, XMLWriter and GD. No wider version range is claimed. Native Shopware IAP was introduced in 6.6.9.0; this does not establish plugin compatibility with 6.6. No additional storefront scripts, checkout changes or payment integration are installed.


Local validation and later XML generation require Shopware's background processing to be configured and running reliably. Ask the shop administrator to check this. Without a working background worker, an accepted job remains Waiting; it is not a completed validation report. Scheduled updates later also require Shopware's scheduler.

## Installation and permissions

Use a staging shop and the exact reviewed ZIP. Install/activate through Shopware's extension management, then grant the necessary Bazaraki privileges in native roles. Viewer, configuration, accounts, locations, feeds, mappings, listing edits, generation, token management, pricing, templates, media, analytics, exports and plans are distinct capabilities. Grant purchase access only to authorized staff. Choose individual capabilities in the Bazaraki additional-permissions group. Account and location editors load the selected record; choose New before creating another one. Editors clear old values on feed/product changes and lock saving after a failed load until a successful reload. System administrators retain normal Shopware permissions.

## Setup in Shopware

Open Catalogues → Bazaraki Listing Manager → Setup. The assistant guides you through 18 selectable steps with Back/Next navigation. It distinguishes saved local settings, preview and local validation from pending operator checks. It does not confirm a business account, XML permission or import. Choose New feed to begin a new form; saved feeds remain intact. Create a merchant label, then choose the actual locality from documented IDs. Never choose an invented branch. Choose a gross-price EUR sales channel and a configured listing language. Save one Basic feed. Choose a dynamic product group or explicitly opt products in through their Bazaraki product-detail tab. An empty group selection never silently exports all products. Basic has no artificial product-count cap.

Configure and confirm the merchant XML format in the feed editor, then confirm merchant account/import approval, ownership and image review before activation. See XML format and activation below. Give the feed URL to Bazaraki only as part of an authorized import procedure.

## Category and attribute mapping

Map a Shopware category to one reviewed Bazaraki profile. The current profiles cover laptops, sofas, washing machines, refrigerators/freezers, tools, bicycles, men's shoes and televisions. A local profile is not an officially accepted category integration. Required fields are marked with an asterisk. Values must belong to the selected category: condition is not guessed; bicycles also need bike type and shoes need size. Unknown or ambiguous mappings are invalid.

For each attribute, the mapping screen lets you choose a static official value, a product custom field or a property group. For custom fields and properties, add value-table rows that connect a source value or property option to the appropriate official target value. Existing mappings can be loaded and edited. The dedicated Administration API supports the same explicit sources. It never evaluates expressions or automatically invents a manufacturer, model, colour, size or state. Review mappings when the dated taxonomy snapshot changes. Automatic taxonomy downloads are not enabled without operator permission.

## Product selection, used goods and variants

In a product's Bazaraki tab choose the feed, opt in/out, mark sold locally, choose the category and supply mandatory values. Used goods need accurate condition data and original images of their actual state. A product family may use one explicitly selected representative variant. Parent placeholders and automatically duplicated size/colour variants are not independent advertisements. No re-posting to reset expiry or improve visibility is performed.

Stock, minimum purchase and a nonnegative safety buffer determine physical availability. Inactive, sold or insufficient-stock goods are locally invalid. Original Shopware stock and prices are never changed. One family/item must not be duplicated across feeds or locations. Review sold goods in Bazaraki separately; local sold status is not proof of remote deactivation.

With listing-edit permission, Products & listings lets you select up to 100 products per operation and locally include, exclude or mark them sold. This is a per-operation limit, not a cap on the entire selected assortment. The action preserves other product settings and changes neither Shopware stock nor existing Bazaraki advertisements. When a dynamic product group is configured, its rules still determine candidates; individual actions are local overrides. Local exclusion remains available after a downgrade for the Basic feed the account is still entitled to use. Deleted products cannot be reactivated.

## Preview, validation and feed safety

Products & listings is paginated and searchable. Preview the actual selected product text, price, official attributes, local state and validation codes. Required checks are free. Description HTML is converted to plain text; links, contact details, prohibited title phrases and the Bazaraki name in descriptions are rejected. Do not put contact information or misleading promotional words in photos. Ownership and visual truth still require human review.

A completed local validation report shows selected, valid and invalid counts. A ready local record is not a published, moderated or paid Bazaraki advertisement. Export a local CSV diagnostic report if required; dangerous formula prefixes are escaped. Reports never contain feed tokens.

Generation uses streaming batches, a database lock and a transactional pointer to immutable objects in Shopware’s private filesystem. Normal downloads verify the entire file before serving a snapshot. Empty, failed, duplicate or unusually reduced output cannot replace the previous valid artifact. Invalid selected goods hold publication rather than silently changing existing ads. No production import or remote deletion behavior has yet been tested.

## Background validation and generation

Start local validation explicitly from Overview. The job is first accepted for background processing. **Accepted does not mean completed or successful.** You can open other screens and continue working. XML generation uses the same process for enabled feeds with a confirmed format and merchant review flags.

The Background processing card shows Waiting, Processing, Completed locally, Stopped with an error or Cancelled. During processing it displays actual checked, valid, invalid and excluded product counts once those counts are available. It does not invent a percentage or estimated completion time. A job that keeps waiting needs an administrator to check Shopware background processing; repeatedly clicking does not replace a running worker.

Active job status is checked approximately every two seconds. Use Refresh processing status to check again, especially after a connection error. A failed status request is never treated as success. Reloading or returning to the feed resumes tracking of a job that is still active. An old completed job is not reused as a fresh validation after reloading. Changing the feed or leaving the page does not automatically cancel its background job.

Cancel processing explicitly requests cancellation. A running job stops at the next safe checkpoint between product batches; Cancellation requested may remain visible until it stops. A new build cancelled or failed before completion does not replace the last valid feed. Changes to saved plugin configuration or product selection invalidate the corresponding old validation; start local validation again afterwards.

Only a completed result from the current job for the selected feed can update the assistant's local validation step. Review its errors and make sure the product selection is not empty. A cancelled, failed or waiting job does not confirm valid current data. Even successful local completion does not confirm Bazaraki import, approval, publication or the absence of platform charges.

## Feed URL and automation

Token rotation requires the separate secrets privilege. The URL is a bearer secret and appears once; rotation immediately revokes the previous key. Store it securely and configure web-server/proxy/APM logging to redact the entire feed path. Production requires HTTPS. A normal feed request only reads a prebuilt file; it never regenerates the catalogue or contacts external services. Disabled delivery returns an unsuccessful response, never an empty successful feed.

The hourly local scheduled task queues builds only for enabled feeds. Configure Shopware's own worker and scheduler. A shared database lock and execution-time entitlement checks remain active. A successful local task says nothing about when Bazaraki retrieves or moderates the file.

## Plans, pricing, text and images

Basic permanently includes every requirement for a valid compliant feed. Proposed Professional features are text templates, exact-decimal price rules and local image copies. Proposed Advanced adds multiple local accounts/locations and merchant-cost scenarios, subject to Bazaraki permission. These offers are not yet registered or sold. The official Shopware checkout must supply actual pricing and terms. There is no separate payment server or manufacturer licence key.

Templates use supplied product variables only and never evaluate code. Price rules support fixed/percentage adjustments, cost/margin floors, rounding and explicit bounds; they affect the prospective ad only. Local image optimization reads the Shopware public filesystem, creates a derivative and preserves the original. It does not remove watermarks, add logos or invent product views. No private media or URL downloads are processed.

Local cost scenarios distinguish merchant-entered costs from platform data. Bazaraki views, messages, inquiries, promotions and fees are not automatically retrieved. Lead management remains unavailable without an official authorized interface. Do not purchase it based on an assumed API.

## Upgrade, downgrade, cancellation and errors

Use the official Shopware licence refresh and account controls. Real wildcard tests are still required. On entitlement loss, dependent work stops and configurations are preserved. A feed depending on a lost paid feature is held at its last valid version; do not assume it continues to update stock. Review existing ads in Bazaraki. An unaffected Basic feed remains independent of premium purchases with a confirmed merchant XML format.

For invalid data, correct the indicated category, condition, location, text, price or media issue and validate again. For excessive removals, compare the selected assortment and the previous snapshot before changing limits. Never replace a missing data source with an empty feed. Consult the release report for known blockers instead of retrying unconfirmed live imports.

## Privacy and uninstall

No manufacturer tracking, buyer data, order import or messaging synchronization is included. Configuration and local code/count reports are stored in the merchant installation. When a new report is saved, reports older than 30 days for that feed are deleted. The scheduled hourly task also clears expired reports for every configured feed, including disabled feeds. This requires an active plugin and successfully running Shopware scheduler and queue workers. During operational interruptions, while the plugin is disabled or after keep-data uninstall, the merchant must arrange retention and deletion. Scheduled artifact cleanup retains current/previous good versions; other unreferenced objects are removed after 24 hours, including deleted feeds. An unreadable manifest pauses cleanup for that feed. Keep-data uninstall preserves configuration, full uninstall removes only plugin tables and private feed artifacts. Optimized media copies remain merchant-managed Shopware media. Disabling/uninstalling removes feed availability and stops jobs; it does not prove remote withdrawal. Contact Bazaraki for already published advertisements.

Support: https://stefanpilz.ltd/kontakt. Share versions and anonymized codes; never send passwords, signed claims, private phone data or complete feed URLs in public tickets.


Sold, explicitly excluded and unavailable products are tracked as local exclusions; invalid available products hold a rebuild. Any reduction is additionally protected by the removal threshold. A completely empty selection never replaces the last valid feed. In particular, removal of the final sold item must be resolved manually with the operator. These local states do not confirm remote deletion.

Cancellation is available until final saving begins. Once completion has started, cancellation is rejected and status tracking continues until the result is available.

## XML format and activation

Open XML format in the feed editor. Enter the root, item, six mandatory scalar fields, image and attribute element names from your merchant template. Enter its source and version, inspect the structure preview and explicitly confirm the format. The server binds confirmation to its exact hash; every format change requires confirmation again. Source references are stored only and never fetched or treated as official validation. Confirm business import access, ownership and photograph review, enable and save the feed, then generate it. Only an enabled feed with a confirmed profile can generate and deliver XML over HTTPS. No Bazaraki API key is needed for XML delivery. Bazaraki must enable the business import; local success does not establish acceptance.
