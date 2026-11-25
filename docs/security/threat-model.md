# Threat model and security architecture

```mermaid
flowchart LR
    A[Authorized administrator] -->|Shopware OAuth and ACL| C[Dedicated configuration controllers]
    C -->|Validated fields and SYSTEM_SCOPE| D[(Plugin DAL tables)]
    P[(Selected Shopware catalog)] --> M[Batch mapper and policy validation]
    D --> M
    I[Shopware verified IAP claims] --> G[Feature guard at execution]
    G --> M
    M --> B[Dry run / controlled build]
    B --> S[Private immutable artifacts and atomic manifest]
    Z[Bazaraki importer] -->|HTTPS secret URL| F[Read-only feed endpoint]
    F --> S
```

Boundaries: browser to Shopware API, administrator privileges to protected DAL state, merchant selection to public feed, local media storage to derivative files, Shopware signed claims to paid execution, importer to prebuilt artifacts. No manufacturer telemetry or application-owned payment server.

| Threat | Control | Evidence / remaining limit |
|---|---|---|
| DAL/Sync API bypass of IAP | WriteProtected(SYSTEM_SCOPE) on all configuration fields; dedicated controllers elevate only after checks | Real integration test attempts USER_SCOPE create |
| Unauthorized administration | Separate viewer, configuration, account, feed, mapping, listing, generate, token, price, template, media, analytics, export, plans privileges | HTTP negative tests required; native OAuth enforced by Shopware |
| Licence expiry in worker | Core InAppPurchase reset/check at paid execution; no runtime test adapter | Unit expiration test; official wildcard pending |
| Token disclosure | 256-bit random token, SHA-256 digest at rest, one-time response, no-store, no report inclusion | Rotation test; merchant must suppress URL access logs at proxy |
| XXE/injection | XMLWriter escapes values; XML inspection uses LIBXML_NONET; no arbitrary imported XML | Unit round-trip and malicious-tag tests |
| SSRF | No remote fetch of user URLs; media reads configured public Flysystem only | URL validation is defense for feed contents, not DNS proof |
| Private image leak / decompression bomb | Private media rejected, 20 MiB and 20 MP guards; copied local derivative, original never modified | GD unit tests; manual visible-content review remains necessary |
| XSS | Vue text interpolation; no v-html; text templates never evaluate code | Browser tests and code review |
| SQL injection | DAL and bound DBAL parameters; fixed table allowlists | No user SQL identifiers |
| Mass deletion / partial writes | Never replace with empty, duplicate, failed or excessive-removal snapshot; shared database row lock, immutable private objects and transactional pointer | Unit failure-preservation/lock tests and native two-connection checks; real import semantics still missing |
| CSV formula injection | Prefix dangerous leading formula markers including whitespace | Parameterized tests |
| Shop impact | No storefront JS/CSS, no checkout listeners or outgoing storefront requests | Storefront regression verification required |

A PHP plugin cannot prevent an administrator with arbitrary server-code access from modifying its source. No encryption/obfuscation or private licence service is claimed to solve that limitation.

Feed URL keys are bearer secrets. Use HTTPS, restrict access to token actions, rotate on exposure, disable path/query logging for `/stpi-bazaraki/feed/`, redact proxy/APM logs and avoid analytics on those requests. This is deployment guidance; the plugin cannot configure every merchant proxy. Configuration dumps and support reports must never include a token.

## Background processing

Persisted jobs are bound to one feed and require the generation ACL for read/cancel. Native Messenger dispatch is followed by current worker-side preflight; HTTP acceptance grants no publication permission. Separate DBAL sessions and fenced leases prevent stale workers from writing job status. Cancellation and configuration changes are checked at batch boundaries and before pointer publication. An atomic commit barrier rejects cancellation after final saving begins; job completion and the private pointer share one physical database commit. Unconfirmed dispatch and expired running jobs are recovered through status/enqueue/scheduler processing, while live duplicate deliveries are deferred. Duplicate deliveries are idempotent; exhausted or permanent failure is visible locally and uses native failure handling. The private feed pointer remains transactional. A worker crash can delay recovery until native transport redelivery and lease expiry; processing requires an operational durable queue. The direct large-catalogue benchmark does not establish worker-crash recovery time or production throughput.
