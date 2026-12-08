# BYL Cyber Week 2026 — WWW Top Bar V2.3 / One-Command OFF Runbook

**Development status:** CLOSED — 2026-12-08 (Asia/Singapore). **Production campaign:** left unchanged, NOT disabled by this documentation commit.

**Future Owner command (send as a single chat message):**

```text
执行 BYL-CYBER-WEEK-2026-OFF
```

The command authorizes the assistant to **disable this Cyber Week 2026 campaign only** on the live BeYourLover WWW store, using the checked identifiers and the rollback procedure below. It does **not** authorize other campaigns, plugin installations, theme changes, historical order edits or checkout code changes.

## Current real-world implementation (read 2026-12-08)

- Site: `https://www.beyourlover.com`.
- **Top-bar component**: native WordPress block widget **`block-7`** currently in active widget area **`header-1`** ("Below Header"). Source of the exact WWW V2.3 widget is archived in [CYBER-WEEK-2026-WWW-TOP-BAR-V2.3.widget.html](./CYBER-WEEK-2026-WWW-TOP-BAR-V2.3.widget.html).
- **Navigation item**: classic WP menu item **ID `43223`** (title **Cyber Week**), menu **ID `652`**, custom link `https://www.beyourlover.com/best-sellers/`, class `byl-cyber-week-menu`, currently `publish`. Desktop and mobile menus render it.
- **WooCommerce coupon**: existing **`BFCM26`**, **post ID `42670`**, discount type **percentage**, amount **20**, **individual use only**, current expiry **2026-12-11 23:59 in the website's UTC timezone**. Verify these exact values again before any future change; do not assume they remain unchanged.
- The bar uses a full-screen-width burgundy gradient (`#9B3749` brand), but the *inner content* is limited to the site's header width (max 1170px, mobile ~15px side padding). On mobile, show **CYBER WEEK / EXTRA 20% OFF / BFCM26**; countdown uses **total HH:MM:SS, no days**. It hides on downward scroll, reappears on upward scroll, and can be dismissed for a session.
- Bar excluded on Cart, Checkout and Woo order-payment / order-confirmation pages; present on Home, product/category, Best Sellers and blog. Existing checkout, customer data and plugin/price logic are out of scope.
- The **unused `.header-widget-region` slot** is collapsed only while `block-7` is its only widget. Do not leave a blank burgundy stripe.
- A JavaScript expiry guard hides the bar and menu at **2026-12-11 23:59:59 UTC** while the widget code is running. Important: *removing the widget alone also removes that JavaScript*, so the menu must be disabled separately.

## When Owner sends the OFF command

1. **Gate / read-back:** Identify the target site and the three exact records above, verify the current installed widget content and whether any newer changes have been made. Use site-approved and authorized WordPress operations. If backend UI operation is necessary, the dedicated **007windows** device via formal BYL DC is the only approved machine (per site `AGENTS.md`). Never silently switch to another host. Record prior states and back up the widget source and coupon/menu configuration before writes.
2. **Disable menu entry (reversible):** Change *only* the Cyber Week menu item `43223` from `publish` to `draft` using WordPress menu item edit API, or equivalent authorized native menu operation. Retain item ID, label, URL, class and menu 652. If the native API does not support draft, stop and use an Owner-approved reversible alternative rather than deleting unrelated menu items.
3. **Disable floating promo widget (reversible):** Move **`block-7`** from `header-1` to **`wp_inactive_widgets`** through native widgets API (do not delete or mutate its stored HTML/CSS/JS). Ensure `header-1` no longer renders an empty promotional stripe; don't hide other widgets or alter global layout.
4. **Disable coupon (reversible):** If `BFCM26` is still published/applicable, set **only coupon 42670** to `draft` (or use the native WooCommerce disable/expiry control if the current environment exposes it). Leave percentage amount 20, individual-use restrictions and historical usage/orders unchanged. Recheck validity from a read-only guest-cart application test; no real purchase or payment.
5. **After-write verification:** Confirm on **WWW** that there is **no Cyber Week banner** on Home, product, category, blog and Best Sellers (mobile & desktop); there is **no Cyber Week menu item**; no empty burgundy bar; existing main menu, Best Sellers landing page, Cart/Checkout and other coupons remain working; `BFCM26` no longer applies. Refresh or purge only the necessary page cache if stale, preserving cache enablement. Record all actual PASS/FAIL and the time.
6. **Audit:** Add closeout evidence to this runbook or a dated GitHub note. If authorization/access/verification fails, report **BLOCKED/partial** and what remains. Do not claim OFF PASS without read-back.

This is a **future instruction**, not an automation and not an executable shell command. A subsequent user message containing the exact command is the explicit request to run the OFF workflow with the tools then available.

## Re-enable / rollback (requires a new explicit Owner request)

- Move widget `block-7` back to `header-1`; revert menu item `43223` to `publish`; restore Woo coupon status only after approving **a new unexpired validity window** (the 2026 deadline must not be extended without approval).
- Check no duplicate banner/menus, verify design and functional behavior, and purge stale caches if needed.
- Do not reinstate Cyber Week automatically just because the development branch was closed.

## Source / authority boundaries

This file and the adjacent HTML file are **WWW legacy-site records**, not runtime code to be installed onto Dev/new Website V3. BYL Website V3 has separate Dev-first governance and full-cutover boundaries. The purpose of this entry is searchable GitHub history and a safe, repeatable shutdown procedure for the existing live 2026 campaign.

**Short status phrase for conversations:** `Cyber Week V2.3 development CLOSED; WWW campaign left active until expiry or BYL-CYBER-WEEK-2026-OFF.`
