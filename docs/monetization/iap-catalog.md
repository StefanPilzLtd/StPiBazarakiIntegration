# IAP catalogue — unregistered draft

Checked 2026-11-24: https://developer.shopware.com/docs/guides/plugins/plugins/in-app-purchases.html; https://developer.shopware.com/docs/concepts/framework/in-app-purchases.html; https://docs.shopware.com/en/account-en/extension-partner/in-app-purchases.

IAP starts with Shopware 6.6.9.0. This is a feature minimum, not a tested plugin compatibility promise. The plugin currently targets only the exact local 6.7.16.2/PHP 8.4 combination pending all release tests.

Proposed launch: one required subscription group `bazaraki-plans`, alternative identifiers `professional` and `advanced`. One active tier per group; production upgrade immediately, downgrade next billing cycle. Annual terms are available for free extensions. Official wildcard downgrades differ and can apply immediately, so ordinary local mocks are not equivalent.

| Identifier | Intended scope | Proposed monthly | Optional annual, no discount | Registration |
|---|---|---:|---:|---|
| basic | All valid-feed prerequisites, one account/feed/location; no product cap | Free | Free | Free base extension not registered |
| professional | Templates, pricing, image derivatives | EUR 19.90 | EUR 238.80 | Not registered / not purchasable |
| advanced | Professional plus multiple local accounts/locations and local cost scenarios | EUR 39.90 | EUR 478.80 | Not registered / not purchasable |

Separate add-on identifiers `listing-optimizer` (9.90), `advanced-pricing` (9.90), `multi-account` (14.90), `analytics` (9.90), `lead-management` (14.90) remain internal proposals. Do not activate cross-group add-ons alongside tiers until Shopware confirms a reliable overlap/exclusion/migration model. Hiding a button alone cannot prevent double billing. At launch, sell only alternative plan tiers. Do not sell leads or remote analytics without authorized official interfaces. `image-optimization` is an internal feature, not a separately registered offer.

No price is rendered as confirmed shop pricing. Core checkout supplies price/taxes/terms. `checkoutCatalogRegistered` is false; no paid checkout can be started. Backend checks use only `InAppPurchase::isActive('StPiBazarakiIntegration', identifier)`, never local catalogue flags. The documented native refresh endpoint is offered only when the installed official routing actually provides it. This Core-only test baseline does not provide that route, so refresh is disabled with a clear notice. Official Store/account components and permissions must be verified before enabling purchases.

Before wildcard testing: authenticated Extension Partner account, free extension registration, group/tier identifiers, assignment of the extension to manufacturer-owned wildcard, ownership of both extension and IAP, permission to manage wildcard environments. Run real Basic/Pro/Advanced/expiry/upgrade/downgrade/cancel/invalid-token tests. No real paid purchase or price activation is authorized. No wildcard results are currently claimed.

Downgrade preserves configuration and pauses dependent builds with last-good artifacts held. Review remote ads manually because stale availability remains commercially significant and deletion semantics are unconfirmed. Never fabricate success by replacing Shopware's signed claims. Local PHP server owners can modify their source; native IAP does not remove that fundamental limit.
