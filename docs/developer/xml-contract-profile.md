# XML format profiles

Each feed can store its own XML format supplied by its merchant. No code or container customization is needed. The saved profile controls the envelope, item, scalar field tags, attribute container and image elements. The extension streams the resulting XML into private immutable storage, with the existing atomic publication, duplicate-item, validation, entitlement and removal safeguards.

The public [Bazaraki XML guide](https://www.bazaraki.com/business-xml-guide/) documents category attributes, locality identifiers and title stop words. A fresh review on 25 November 2026 found no complete transport envelope or image/scalar field example in that page or category 263; see [the source observations](../api/public-xml-contract-review-2026-11-25.json). The bundled profile therefore remains incomplete. The official [XML checker](https://www.bazaraki.com/checklink/), linked from Bazaraki Help, requests sign-in when visited anonymously. No checker submission or merchant import was performed.

The following is an explicitly **synthetic example for local tests**, not a Bazaraki schema or accepted feed. Replace every transport name with the merchant's confirmed template before operating a real feed:

```json
{
  "version": "synthetic-only-1",
  "source": "urn:stpi:synthetic-only",
  "root": "test_items",
  "item": "test_item",
  "fields": {
    "externalId": "test_id",
    "category": "test_category",
    "title": "test_title",
    "description": "test_description",
    "price": "test_price",
    "district": "district",
    "currency": "test_currency"
  },
  "imagesContainer": "test_images",
  "image": "test_image",
  "attributesContainer": "test_attributes"
}
```

Store this object in `feed.settings.xmlContract`. The six scalar source fields `externalId`, `category`, `title`, `description`, `price` and `district` are mandatory; `currency` is optional. Other source fields are rejected. `attributesContainer` defaults to the publicly documented `attrs`; supply it explicitly when the merchant template requires another name. Element names accept 1–64 ASCII letters, digits, underscores or hyphens, and cannot start with a digit. Paths, namespace prefixes, raw XML and template code are rejected. Sibling names must be distinct. Names are written through XMLWriter and text is escaped.

Profiles are limited to 8,192 JSON bytes, version labels to 100 bytes and source references to 512 bytes. Source references accept HTTP(S) or URNs with no credentials or whitespace. They are stored only as provenance: the extension never downloads or executes them. A reference to a Bazaraki URL does not certify a profile. No operator-verification field can be submitted by a caller.

Saving a profile is separate from confirming it. An authorized administrator must explicitly confirm that its names match the merchant's Bazaraki template. ConfigurationService then persists `xmlContractConfirmed=true` and the server-calculated `xmlContractConfirmedHash`. `FeedContract::fromSettings()` requires the flag and matching SHA-256 of the normalized profile. Changing any names, field order, version or source invalidates the old confirmation; resave with a fresh explicit confirmation. The normalized shape fixes top-level property order and supplies the default attribute container, while preserving scalar field order because that is the output XML order.

Status is always `provenance=merchant_provided` and `operatorVerified=false` for this path. Confirmation means the merchant accepts the chosen format; it does not grant a Bazaraki business account, import access, publication, official certification or an IAP entitlement. Feed activation still requires the account, ownership and photograph review flags and the existing native entitlement checks. An incomplete or unconfirmed profile cannot publish; failures preserve the last valid artifact.

`FeedContractTest` verifies the missing bundled envelope, forged verification flags, invalid names, credentials in references, incomplete fields, collisions, changed confirmation hashes and an XML round-trip using only fictitious transport tags.
