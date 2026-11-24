# Privacy and retention

Data controller: the merchant determines the product selection and publication. Stefan Pilz Ltd receives no automatic telemetry or listing copy. Bazaraki receives only a deliberately enabled public feed after interface approval; merchant must arrange the applicable terms and notices. No messages, buyer records, phone contacts, orders or customer profiles are imported.

Stored plugin data: merchant label/reference, account/feed UUIDs, selected channel/language/product-group IDs, locality IDs, mappings, explicit listing overrides, local validation counts, build hashes and hashed feed keys. No Bazaraki credentials are needed or invented for URL import. Do not enter secrets or contact information in labels or product descriptions. Native Shopware IAP uses the merchant's existing Shopware Account mechanisms; payment details are not processed by the plugin.

Local build reports retain 30 days per feed. Feed artifacts keep the current and immediately previous valid version; older unreferenced artifacts are removed after one day. Configuration remains during disable and keep-user-data uninstall. Full uninstall removes plugin tables and its `files/stpi-bazaraki` directory only. Merchant product/catalogue data is retained. Optimized copies in Shopware's media library are merchant assets; remove them through normal media management when no longer needed.

Disabling/uninstalling stops new queue execution, scheduled generation and feed delivery. It does not prove remote withdrawal and sends no deletion request. The merchant must review existing Bazaraki advertisements and their expiry/availability in the operator account. Do not assume feed absence deletes or pauses ads.

Data-subject requests concerning the Bazaraki platform must follow the merchant/operator procedures. No platform data-protection certification, GDPR audit completion or DPA acceptance is asserted. Final legal texts and taxonomy/media reuse permissions remain manufacturer/operator decisions before public distribution.
