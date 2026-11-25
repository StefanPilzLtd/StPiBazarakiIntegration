# Listing price and text rules

The feed stores up to 200 rules in `settings.rules`. Each rule has a unique UUID, integer `priority` from -1000 to 1000, at least one `categoryId` or `locationId`, and one or more `priceRule`, `titleTemplate`, `descriptionTemplate` actions. Category IDs refer to Shopware categories, location IDs to saved locations belonging to the feed account. A feed is already scoped to its selected sales channel, language and product group.

Resolution runs independently for each action: feed default → location → category → category plus location → explicit product listing override. Scope outranks priority; the larger priority wins within a scope. Conflicting values tied at the winning scope and priority stop generation with `ambiguous_listing_rule`, preserving the previous valid artifact. UUID ordering never decides a merchant price. Explicit product overrides replace the corresponding lower-level action.

A selected price rule applies once to the actual native calculated gross EUR price. Rules do not stack, change Shopware product prices, or invent Bazaraki fees. The existing exact decimal, margin, rounding and minimum/maximum checks remain in force. Text templates use the existing allowlisted variables without evaluating code.

```json
{
  "rules": [
    {
      "id": "11111111111111111111111111111111",
      "priority": 10,
      "categoryId": "22222222222222222222222222222222",
      "priceRule": {"percent": "5", "fixed": "2.50"},
      "titleTemplate": "{{ name }}"
    }
  ]
}
```

The IDs above are fictitious examples. Current native Shopware IAP access is checked at configuration and execution time. Saved premium settings remain after entitlement expiry, but execution is blocked. Feed/listing editors additionally need the `prices` or `templates` permission to add, change or remove corresponding actions, including scoped rules; those permissions do not replace IAP access.

The guarded native regression scripts are `tests/Integration/variants-pricing.php`, `field-acl.php`, and `merchant-feed.php`. They test actual native DAL inheritance, physical stock thresholds, native gross price inputs, HTTP field permissions and the container-wired feed path. Premium logic uses an explicitly test-process provider only in the variants script. No provider is replaced in the service container. Merchant XML profiles in those scripts deliberately use synthetic names and do not establish Bazaraki acceptance.
