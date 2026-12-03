# Local Cart V2 candidate — #185

Source baseline: main eb9f945f4b2b64c2de2e99c9085851512c7db749, Cart #173. Port of the previously accepted Drawer UI to the existing Shoptimizer child theme. No global theme switch, Checkout modification, live payment or WWW change.

## Install / rollback (not executed by this source commit)
Copy this directory to child theme `inc/byl-cart-v2/`, include `bootstrap.php` once in child functions.php after independent review and exact-head lint/tests. The Local-only module is off until `byl_local_cart_v2_enabled=yes`. Disable that option for immediate rollback. Native `/cart/?byl_native_cart=1` always remains available. No deployment to WWW or Dev permitted by this candidate.

Direct Cart uses a dedicated template, actual Woo Store API GET projected to necessary UI fields, no raw billing/shipping addresses or session/cart token in embedded snapshot, no duplicate initial browser GET. The header Drawer continues on-demand Woo GET, quantity/coupons use native Store API with both WP REST and Woo nonce; native AJAX add events open/refresh Drawer. No blanket disabling Woo fragments: accepted mutations request native header refresh. Existing theme option disabled per request only; Checkout retains old behavior. Thirty-day seller IDs may be cached for an hour, not personalized snapshots or prices. Existing legacy bundle callback retained on direct Cart; verify all other native/cart-only hook parity before enabling.

## C1 measured on Local, authenticated China Mac Chrome
Single old /cart/ navigation TTFB 3363ms (includes network), DOM interactive 4762ms, DOMContentLoaded 4899ms, load 6404ms, first-contentful paint 4388ms; 172 resources, ~1.69MB transfer, one observed fragment request at 4915ms lasting 445ms. Not a P95 result. Initial cart body showed two product rows. No business writes for timing.

## Acceptance / known limits
- Exact-head PHP lint and isolated mock JS regression. Then real Local desktop/mobile empty/nonempty, quantity/remove/coupon and fallback, bundle/coupon totals parity, add-to-cart, header count, existing Checkout handoff. No real payment/order/email/ERP activity.
- Real browser measure `byl-cart-usable`: navigation start or open intent to actual Woo response rendered and two animation frames; image completion, control interactivity and network errors separately verified. At least 20 runs per required cohort for p95, cold/warm, device/network recorded. A mock result or maintenance page HTTP 200 is NOT acceptance. <=1000ms is target, not achieved claim.
- Known blocker: historical slow PHP/TTFB and current source differences require profiling; this candidate does not assert subsecond performance. Legacy theme hook parity, responsive styling, image delivery, Woo REST authentication, direct template and native fallback all require live validation. Source only; no automatic deployment.
