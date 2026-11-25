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
    V --> G[Confirmed per-feed XML format and merchant review gate]
    G --> E[Entitlement checks at execution]
    E --> X[Streaming XMLWriter]
    X --> L[Removal / duplicate guard]
    L --> A[Private immutable objects then transactional pointer]
```

The bundled format remains incomplete. `FeedContract::fromSettings()` loads a bounded, strictly validated merchant-provided profile; explicit confirmation is tied to its server-calculated hash. A changed profile cannot publish with stale confirmation. This allows real generation through normal services without DI overrides or code edits, while never representing merchant provenance as operator verification. Source URLs are not fetched. Synthetic profiles in tests prove mechanics only; operator import acceptance remains a release gate. See [format profiles](xml-contract-profile.md).

Basic selection never defaults to the entire catalogue without an explicit product group. Gross EUR calculated prices are used, not raw database base prices. Out-of-stock and sold products are locally invalid. One representative variant per family is required; parent placeholders with children are not independently advertised. No automatic reactivation, remote status assertion or stock mutation occurs.

Mapping sources: static official value, allowlisted custom-field name with explicit value translation, or property-group UUID with explicit option-ID translation. Conflicting category/attribute mappings block readiness. No eval, nested property expressions or data invention. Template output is validated by the same free policy rules. Price strategies use BCMath; originals and Shopware prices are untouched.

## Entitlements and downgrade

`ShopwareInAppPurchaseAdapter` delegates to the official Core service, which validates signed claims/domain/expiry. Reset cached claims before paid checks in long-running processes. `professional` includes templates/pricing/images; `advanced` adds multi-account and local scenario analytics. Lead management always fails closed without an official interface. No `.env` flag, query switch or private runtime licence server exists.

When a previously configured paid action loses entitlement, hold its last valid feed and preserve configuration. Do not silently strip premium values and publish changed ads. An unaffected Basic feed can still be validated/generated with its confirmed merchant XML format. Official wildcard purchase/upgrade/downgrade behavior remains an external release gate.

## Tasks and operations

Admin validation and generation return HTTP 202 after cheap preflight and durable enqueue. `FeedJobs` dispatches `GenerateFeedMessage(jobId)` through native Shopware Messenger; the hourly task uses the same enqueue service. Existing `stpi_bz_build` rows hold bounded `job_*` states, progress and sanitized results, so no additional job table is required. GET status and POST cancel require the generation ACL and exact feed/job binding. Accepting a job never marks validation complete or proves an operator import.

A separate native DBAL connection makes progress and cancellation visible while publication holds its transaction. Short feed-row locks deduplicate active jobs of the same kind; worker claims use random fenced leases, a 900-second lease window and heartbeat at start, each 500 products and the final precommit checkpoint. Expired leases can be claimed again, up to three claims; live duplicate deliveries are deferred until lease expiry and terminal deliveries do no work. Unconfirmed dispatches are recovered by enqueue/status requests or the scheduler, and expired running jobs can be redispatched without flooding status polling. Configuration/selection writes invalidate active jobs within their transaction. Workers recheck activation, current entitlements, configuration and cancellation; cancellation before final saving keeps the previous valid feed. An atomic internal commit barrier rejects later cancellation with HTTP 409 `job_commit_in_progress`; the pointer and completed job result then share the same physical database transaction. A history/response failure after commit does not turn an already completed publication into a failed job. Build-lock contention is retried at most three claims; permanent failures are marked failed and sent to native failure handling. The final failure subscriber handles exhausted delivery without overwriting a newer live lease. Shopware's normal durable transport and worker operation are required; no global transport, retry or consumer configuration is replaced. Job progress is product counts, not a predicted duration. A stopped worker leaves a queued job visible until processing or explicit cancellation.

CLI `stpi:bazaraki:feed UUID` remains a synchronous dry-run by default; `--publish` requires the same gates. Native queue integration and direct builder performance are separate evidence scopes.

Dedicated authenticated API prefix `/api/_action/stpi-bazaraki/`. Inspect controller Route attributes for ACL and verbs. Public read route is `/stpi-bazaraki/feed/{uuid}/{one-time-key}.xml`; it reads only an existing artifact, requires HTTPS and never generates data. Reverse proxy configuration must avoid key logging.

## Testing and release

Use the isolated `dev` environment only. The integration smoke script refuses any DB name except `bazaraki` and requires an explicit test flag. Unit fixtures simulate entitlement answers and a synthetic XML envelope; they never establish official licences or import behavior. Package script excludes tests/dev/docs/secrets and generates a SHA-256 checksum. Reinstall the exact generated archive in a fresh database and repeat the smoke/browser/lifecycle checks before claiming archive compatibility. Broader 6.6/6.7/PHP/MySQL compatibility requires actual evidence.

Publication holds the plugin database row with `FOR UPDATE NOWAIT` for the entire build transaction, shared with configuration writes. Immutable XML and JSON objects use `shopware.filesystem.private`; the seventh internal table `stpi_bz_feed_artifact` atomically switches the manifest pointer on commit. Independent connections cannot publish competing feeds concurrently. Failed writes leave the previous pointer intact. Workers must share the same database and private filesystem adapter. GET requests verify the size and SHA-256 into a bounded temporary snapshot before serving bytes; HEAD/304 check metadata without generating a feed. Scheduled garbage collection preserves current/previous versions, retains other objects for 24 hours, and conservatively keeps a whole feed when its current manifest is unreadable. No local path from a filesystem adapter is required.

Native sales-channel lookups can omit deleted or invisible explicit selections. The catalogue preserves diagnostic placeholders for these IDs instead of silently losing them. Sold/unavailable/excluded states are deliberate local exclusions; other invalid rows hold publication. Empty/mass removal safeguards still apply. The first retained account/feed/location defines Basic scope; every operation checks additional scopes against current native entitlements.

Exports use a native ID-only stream query with no exact total and a binary UUID cursor. Detail hydration is restricted to each selected batch of at most 500 IDs and retains native sales-channel prices/visibility. One sales-channel context is reused per traversal, while entitlements are rechecked per batch. Manual selection reads scalar IDs once and loads the same bounded detail batches. The UI retains its separate page/count contract. Catalog reads are not a database-wide snapshot of concurrent merchant product edits.
