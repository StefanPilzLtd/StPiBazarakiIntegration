# Official interface findings

Checked 24 November 2026. Statuses below describe evidence, not conjectured endpoint availability.

| Surface | Evidence | Authentication / permission | Result |
|---|---|---|---|
| Business XML | https://pro.bazaraki.com/ explicitly advertises bulk feed uploads | Business eligibility and per-merchant XML activation need confirmation | Publicly documented feature; no test account or import acceptance yet |
| Category attributes | https://www.bazaraki.com/business-xml-guide/ and eight selected category pages | Public documentation; reuse permission not stated | Eight local reviewed interoperability profiles |
| Locations | Same XML guide | Public documentation | `district` element and locality IDs documented; 549 IDs observed |
| XML validator | Homepage links https://www.bazaraki.com/checklink/ | Redirects anonymous visitors to login | Official validator exists; not used without account |
| Complete feed envelope / XSD | Not exposed in the reviewed public guide | Requested from Bazaraki | Missing. No default root/item/id/price/image tags invented |
| Status, moderation, analytics, leads, messages, promotion APIs, webhooks | No verified official public contract found | Must be expressly authorized | Unverified; no adapter implemented or sold |
| Business portal statistics and premium ads | Pro/help describe portal services | Merchant account | Website functionality is not an API contract |

## Reviewed categories

263 Laptops/notebooks; 101 Sofas; 94 Washing machines; 91 Refrigerators/freezers; 309 Tools/equipment; 163 Bicycles; 2282 Men's shoes; 81 TVs. The source URL and attribute definitions for each are in the machine-readable snapshot. The two request examples 1854 and 2364 concern vehicle categories, not general product profiles.

`condition` is required in these selected profiles (1 Used, 2 New). Bicycle `bike-type` and men's shoe `size` are additionally required. Other attributes are category-specific. Do not reuse a valid value from one category in another. These profiles have local validation tests, not official import acceptance.

## Unknown transport semantics

Root/listing elements, external identifier field/constraints, currency encoding, image containers/count/dimensions/size limits, title/body limits, contact fields, frequency, authentication support, timeouts, deletion/archive behavior, expiration, reactivation, fees, error codes, rate limits, sandbox and commercial rights are requested from the operator. No exact unknown limits are represented as official facts. Local 70/10,000 character limits and 512 MiB storage cap are conservative application policy.

The source pages have no declared schema version; `2026-11-24` denotes this local review. `FeedContract::bundled()` is deliberately incomplete. A production contract must be implemented in code, reviewed, tested against an operator-supplied sample and validated in a controlled unpublished import before the activation gate changes. Merchant settings cannot enable a fabricated XML transport.

No scraping of advertisements, private mobile/portal calls, API guesses or bot-protection bypasses were used. Third-party report formats have not been accepted as official API documentation.
