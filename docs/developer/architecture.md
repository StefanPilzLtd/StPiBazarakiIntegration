# Architecture and developer guide

Independent namespace and package. No dependency on Skroutz or BestPrice plugins. Those local projects were inspected: they supplied comparable strict-PHP, feed and native IAP concepts, but are themselves concurrent development work. Their presence is not evidence of testing or certification.

## Model

`stpi_bz_account` owns `stpi_bz_location` and `stpi_bz_feed`. A feed references real Shopware channel, language and optional product stream. `stpi_bz_mapping` is unique per feed/category; `stpi_bz_listing_override` is unique per feed/product; `stpi_bz_build` stores bounded diagnostic codes/counts. UUIDs, indexes, foreign keys and versioned migrations are in `src/Core/Content` and `src/Migration`. Controlled writes use SYSTEM_SCOPE after custom ACL and validation. Generic DAL writes cannot bypass paid checks.

## Data pipeline

```mermaid
flowchart TD
    S[Explicit selection or dynamic group] --> P[SalesChannelRepository: bounded ID and detail batches of 500]
    P --> R[Calculated gross EUR price and inherited data]
    R --> C[Unambiguous category / mapped attributes]
    C --> V[Stock, variants, media and listing policy]
    V --> D[Free local preview / dry run]
    V --> G[Official complete contract and merchant review gate]
    G --> E[Entitlement checks at execution]
    E --> X[Streaming XMLWriter]
    X --> L[Removal / duplicate guard]
    L --> A[Private immutable objects then transactional pointer]
```

Public generation is currently blocked by the deliberately incomplete `FeedContract::bundled()`. Do not bypass it with guessed fields. Synthetic transport fixtures exist only under tests. A complete official operator-supplied sample, required limits, XML validator result and nonpublic import must precede a transport implementation/release.

Basic selection never defaults to the entire catalogue without an explicit product group. Gross EUR calculated prices are used, not raw database base prices. Out-of-stock and sold products are locally invalid. One representative variant per family is required; parent placeholders with children are not independently advertised. No automatic reactivation, remote status assertion or stock mutation occurs.

Mapping sources: static official value, allowlisted custom-field name with explicit value translation, or property-group UUID with explicit option-ID translation. Conflicting category/attribute mappings block readiness. No eval, nested property expressions or data invention. Template output is validated by the same free policy rules. Price strategies use BCMath; originals and Shopware prices are untouched.

## Entitlements and downgrade

`ShopwareInAppPurchaseAdapter` delegates to the official Core service, which validates signed claims/domain/expiry. Reset cached claims before paid checks in long-running processes. `professional` includes templates/pricing/images; `advanced` adds multi-account and local scenario analytics. Lead management always fails closed without an official interface. No `.env` flag, query switch or private runtime licence server exists.

When a previously configured paid action loses entitlement, hold its last valid feed and preserve configuration. Do not silently strip premium values and publish changed ads. An unaffected Basic feed can still be validated/generated once the external contract is implemented. Official wildcard purchase/upgrade/downgrade behavior remains an external release gate.

## Tasks and operations

Scheduled task `stpi_bazaraki.generate_feeds` dispatches `GenerateFeedMessage` for enabled configurations. Handlers recheck activation and entitlements; database row locks serialize publication and configuration changes across feeds. Shopware Messenger provides retry/failure transport. Permanent configuration errors must be diagnosed before retrying; no global consumer settings are overwritten. CLI `stpi:bazaraki:feed UUID` is dry-run by default; `--publish` requires the same gates.

Dedicated authenticated API prefix `/api/_action/stpi-bazaraki/`. Inspect controller Route attributes for ACL and verbs. Public read route is `/stpi-bazaraki/feed/{uuid}/{one-time-key}.xml`; it reads only an existing artifact, requires HTTPS and never generates data. Reverse proxy configuration must avoid key logging.

## Testing and release

Use the isolated `dev` environment only. The integration smoke script refuses any DB name except `bazaraki` and requires an explicit test flag. Unit fixtures simulate entitlement answers and a synthetic XML envelope; they never establish official licences or import behavior. Package script excludes tests/dev/docs/secrets and generates a SHA-256 checksum. Reinstall the exact generated archive in a fresh database and repeat the smoke/browser/lifecycle checks before claiming archive compatibility. Broader 6.6/6.7/PHP/MySQL compatibility requires actual evidence.

Publication holds the plugin database row with `FOR UPDATE NOWAIT` for the entire build transaction, shared with configuration writes. Immutable XML and JSON objects use `shopware.filesystem.private`; the seventh internal table `stpi_bz_feed_artifact` atomically switches the manifest pointer on commit. Independent connections cannot publish competing feeds concurrently. Failed writes leave the previous pointer intact. Workers must share the same database and private filesystem adapter. GET requests verify the size and SHA-256 into a bounded temporary snapshot before serving bytes; HEAD/304 check metadata without generating a feed. Scheduled garbage collection preserves current/previous versions, retains other objects for 24 hours, and conservatively keeps a whole feed when its current manifest is unreadable. No local path from a filesystem adapter is required.

Native sales-channel lookups can omit deleted or invisible explicit selections. The catalogue preserves diagnostic placeholders for these IDs instead of silently losing them. Sold/unavailable/excluded states are deliberate local exclusions; other invalid rows hold publication. Empty/mass removal safeguards still apply. The first retained account/feed/location defines Basic scope; every operation checks additional scopes against current native entitlements.

Exports use a native ID-only stream query with no exact total and a binary UUID cursor. Detail hydration is restricted to each selected batch of at most 500 IDs and retains native sales-channel prices/visibility. One sales-channel context is reused per traversal, while entitlements are rechecked per batch. Manual selection reads scalar IDs once and loads the same bounded detail batches. The UI retains its separate page/count contract. Catalog reads are not a database-wide snapshot of concurrent merchant product edits.
