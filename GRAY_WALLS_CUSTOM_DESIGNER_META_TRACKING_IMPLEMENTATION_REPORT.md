# Gray Walls — Custom Wall Designer Pricing Control, Meta Pixel Tracking Integration & About Us Removal Report

## 1. Existing System Inspection

- **Environment:** `/Applications/MAMP/htdocs/Gray_Walls`, PHP `7.4.33`, MySQL `8.0.46`, database `graywalls_db`, served at `http://localhost:8888/Gray_Walls/`.
- **Product Offers System (Preserved Intact):** `includes/offer_service.php`, `admin/pages/product_offers.php`, `product_offers` / `product_offer_products` / `product_offer_categories` tables, and `orders`/`order_items` offer snapshot columns were preserved without creating any competing pricing or discount engine.
- **Settings Architecture:** `admin/pages/site_settings.php` + `site_settings` key/value table already existed for global store configuration.
- **Tracking Architecture:** `includes/tracking/Tracking.php`, `includes/tracking/AuditService.php`, `includes/tracking/DiagnosticService.php`, `admin/tracking/settings.php`, `api/track_event.php`, and `tracking_settings` / `tracking_integrations` / `tracking_events` / `tracking_events_log` / `tracking_logs` tables already existed, with GTM, GA4, Meta Pixel, TikTok, Google Ads, Pinterest, and server-side CAPI scaffolding.
  - **Gaps identified during audit:**
    1. Meta Pixel `PageView` was passing spurious ecommerce parameters (`value: 0, currency: 'EGP', content_type: 'product'`) and had no single-fire guard or `<noscript>` fallback pixel image.
    2. Meta Pixel ecommerce payloads (`InitiateCheckout`, `Purchase`, `AddToCart`) lacked `num_items`, `content_ids` extraction from `items[]`, and formatted `contents: [{id, quantity, item_price}]`.
    3. `pages/product.php` `addCart()` did not dispatch `add_to_cart`.
    4. `pages/order_receipt.php` and `api/track_event.php` did not block `Purchase` events for cancelled/failed/rejected/refunded orders, did not pass a deterministic `event_id` (`gw_purchase_<order_number>`) for browser/CAPI deduplication, and `api/track_event.php` did not enforce authoritative DB `orders.grand_total` on server-side `purchase` events.
    5. `admin/tracking/settings.php` lacked a live Meta Pixel status badge and direct "Test Connection" shortcut.
- **About Us References:** Found in `includes/navbar.php` (desktop + mobile), `includes/footer.php` (Company column + bottom bar), `includes/tracking/AuditService.php`, `.htaccess`, and standalone `pages/about.php`.

---

## 2. Custom Wall Designer Pricing Implementation

- Extended `includes/custom_design_service.php` with:
  - `gwGetCustomDesignerPricingConfig(PDO $pdo)` — reads `custom_designer_pricing_enabled`, `custom_designer_price_per_m2`, and `custom_designer_currency` from `site_settings` (never hardcoded).
  - `gwResolveCustomDesignerRatePerM2(PDO $pdo, float $materialRatePerM2)` — returns the configured designer base price per `m²` when enabled, or seamlessly falls back to the selected material's `price_per_m2` when disabled.
- Updated `includes/components/custom-wall-designer.php` (shared by both Homepage `#calculator` and standalone `pages/customize.php`) to embed `CONFIG.customPricing` from DB and recalculate immediately on every width, height, material, safety margin, installation, or quantity change.

---

## 3. Dashboard Settings & Database Changes

- **SQL Migration:** [`GRAY_WALLS_CUSTOM_DESIGNER_SETTINGS_DB_CHANGES.sql`](GRAY_WALLS_CUSTOM_DESIGNER_SETTINGS_DB_CHANGES.sql) (idempotent `INSERT IGNORE` into `site_settings` — applied cleanly to `graywalls_db`):
  - `custom_designer_pricing_enabled` (`'1'`)
  - `custom_designer_price_per_m2` (`'690.00'`)
  - `custom_designer_currency` (`'EGP'`)
- **Admin Dashboard UI:** Extended [`admin/pages/site_settings.php`](admin/pages/site_settings.php) with a dedicated **Custom Wall Designer Pricing** section (preserving the Gray Walls Admin Dashboard layout, Cairo font, sidebar, `pommy_require_page_access`, and `pommy_require_csrf('POST')`):
  - Enable / Disable selector (`Enabled` vs `Disabled — Use Material Prices`)
  - Base Price per Square Meter (`m²`) input with server-side validation (`numeric`, `> 0`, `<= 100,000`)
  - Currency field (`EGP`)
  - Live status badge showing current configured price and example `300 × 250 cm = 7.50 m²` calculation.

---

## 4. Area & Billable-Area Calculation Logic

All existing Gray Walls measurement rules are preserved:
- **Actual Wall Area (`net_area_m2`):** `(width_cm × height_cm) / 10000` (e.g., `300 × 250 cm = 7.50 m²`).
- **Billable Area (`bill_area_m2`):** `safety_margin ? net_area_m2 × 1.10 : net_area_m2` (e.g., `7.50 m²` without margin, `8.25 m²` with `+10%` safety margin).
- **Panels:** `max(1, ceil(width_cm / 95))`.
- **Installation:** Optional `+120 EGP / m²` on billable area (free when total wall quantity `>= 2`).
- **Original Subtotal:** `round(effective_rate_per_m2 × bill_area_m2 × quantity, 2)`.

---

## 5. Existing Offer Engine Integration

- `gwHandleCustomWallAddToCart()` in `includes/custom_design_service.php`, `pages/cart.php`, and `pages/checkout.php` all pass the resolved Custom Designer rate (`effectiveRatePerM2`) and `billArea` directly into the existing **`gwOfferEvaluateWallItem()`** in `includes/offer_service.php`.
- Example verified end-to-end: `500 EGP/m² × 7.50 m² = 3,750.00 EGP` original → `10%` active offer (`>= 3 m²`) = `−375.00 EGP` → `3,375.00 EGP` final subtotal.

---

## 6. Cart & Checkout Integration

- `pages/cart.php` (`recalculateCartRow()`, `buildCartPayload()`, and JS item rate display) and `pages/checkout.php` (`loadCartItems()`, `computeTotals()`) authoritatively resolve `gwResolveCustomDesignerRatePerM2()` for custom wall designs (`is_custom_design = 1`), ignoring any client-submitted prices.
- Complete snapshots (`rate_per_m2`, `rate_source`, `designer_base_price`, `width_cm`, `height_cm`, `net_area_m2`, `bill_area_m2`, `original_subtotal`, `offer_discount`, `applied_offer`, `final_subtotal`, `total_price`) are stored in `cart_items.custom_config_json` and persisted immutably in `orders` and `order_items` at checkout. Historical orders remain completely unaffected when the admin later changes the Custom Wall Designer price.

---

## 7. Meta Pixel Configuration

- Verified and enhanced **3. Meta Pixel & Conversions API** inside [`admin/tracking/settings.php`](admin/tracking/settings.php):
  - Separate **Meta Pixel ID (Browser Pixel)** and **Conversions API Access Token (Server Only — Never Exposed to Frontend)**.
  - Live status badge (`Active`, `Configured (Disabled)`, `Not Configured`), Browser Pixel / Server CAPI toggles, optional Test Event Code, and direct **Test Connection** link to `admin/tracking/test.php`.
  - Stored in `tracking_settings` (`is_secret = 1` for `meta_capi_token`) and synchronized with `tracking_integrations`.

---

## 8. Implemented Tracking Events

| Storefront Event (`gwTrack`) | Meta Pixel Event | Trigger & Parameters |
| --- | --- | --- |
| `page_view` | `PageView` | Fires once per public storefront page load (`window.__gwPageViewFired` guard) + `<noscript>` pixel fallback. |
| `view_item` | `ViewContent` | `pages/product.php` (`content_ids`, `content_type`, `content_name`, `value`, `currency: 'EGP'`). |
| `search` | `Search` | `pages/search.php` (`search_string`, `currency: 'EGP'`). |
| `add_to_cart` | `AddToCart` | `index.php`, `pages/products.php`, `pages/product.php`, `pages/wishlist.php`, `pages/cart.php`, `custom-wall-designer.php` (`content_ids`, `content_type`, `content_name`, `value`, `num_items`, `currency: 'EGP'`). |
| `begin_checkout` | `InitiateCheckout` | `pages/checkout.php` (`value`, `currency: 'EGP'`, `num_items`, `content_ids`, `contents`). |
| `add_payment_info` | `AddPaymentInfo` | `pages/checkout.php` payment method selection. |
| `purchase` | `Purchase` | `pages/order_receipt.php` only for valid non-cancelled/non-failed orders (`event_id: 'gw_purchase_<order_number>'`, `transaction_id`, authoritative final discounted `value`, `currency: 'EGP'`, `num_items`, `content_ids`, `contents`). |
| `generate_lead` / `form_submit` | `Lead` | `pages/contact.php` successful contact submission, homepage newsletter submission. |
| `click_whatsapp` / `contact` | `Contact` | Global WhatsApp click listener across storefront pages. |

---

## 9. Deduplication & Server-Side Tracking Status

- **Browser + Server Deduplication:** Both browser `fbq('track', ..., {eventID: eventId})` and server-side Meta CAPI (`event_id`) share the exact same `event_id`. For `Purchase`, a deterministic `gw_purchase_<order_number>` ID is used alongside `localStorage` guard + server-side `GrayWallsTracking::isPurchaseAlreadyTracked()` check in both `pages/order_receipt.php` and `api/track_event.php`.
- **Order Eligibility & Value Enforcement:** `api/track_event.php` verifies the order exists in `orders`, rejects `cancelled`/`canceled`/`failed`/`refunded`/`rejected` orders, and overwrites `value` with the authoritative DB `orders.grand_total`.
- **Meta CAPI Readiness:** Server-side dispatch (`GrayWallsTracking::dispatchServerEvents`) sends enriched `custom_data` and `event_source_url` to Graph API `v19.0` when `server_side_enabled = 1`, `meta_capi_enabled = 1`, and valid `meta_pixel_id` + `meta_capi_token` are configured. **Meta server receipt was NOT tested against a live Meta Ads account** because no real production Pixel ID or CAPI access token was provided.

---

## 10. About Us Removal

- Removed About Us links from desktop navbar (`includes/navbar.php`), mobile navigation drawer (`includes/navbar.php`), and footer (`includes/footer.php`).
- Updated `includes/tracking/AuditService.php` (replaced `pages/about.php` with `pages/wishlist.php`).
- Updated `.htaccess` to remove `about` from the rewrite rule.
- Removed standalone `pages/about.php` (backed up outside the project directory). Both `/Gray_Walls/pages/about.php` and `/Gray_Walls/about.php` now cleanly return **HTTP 404** with Gray Walls' custom 404 page.

---

## 11. Files Created & Modified

### Created
- [`GRAY_WALLS_CUSTOM_DESIGNER_SETTINGS_DB_CHANGES.sql`](GRAY_WALLS_CUSTOM_DESIGNER_SETTINGS_DB_CHANGES.sql)
- [`GRAY_WALLS_CUSTOM_DESIGNER_META_TRACKING_IMPLEMENTATION_REPORT.md`](GRAY_WALLS_CUSTOM_DESIGNER_META_TRACKING_IMPLEMENTATION_REPORT.md)

### Modified
- [`admin/pages/site_settings.php`](admin/pages/site_settings.php)
- [`includes/custom_design_service.php`](includes/custom_design_service.php)
- [`includes/components/custom-wall-designer.php`](includes/components/custom-wall-designer.php)
- [`pages/cart.php`](pages/cart.php)
- [`pages/checkout.php`](pages/checkout.php)
- [`includes/tracking/Tracking.php`](includes/tracking/Tracking.php)
- [`includes/tracking/AuditService.php`](includes/tracking/AuditService.php)
- [`admin/tracking/settings.php`](admin/tracking/settings.php)
- [`api/track_event.php`](api/track_event.php)
- [`pages/product.php`](pages/product.php)
- [`pages/order_receipt.php`](pages/order_receipt.php)
- [`includes/navbar.php`](includes/navbar.php)
- [`includes/footer.php`](includes/footer.php)
- [`.htaccess`](.htaccess)

### Removed
- `pages/about.php` (backed up outside the project before removal)

---

## 12. Actual Tests & Results

### Code Implementation & Automated Verification (`88/88 PASSED`)
- **PHP `7.4.33` Lint:** All 13 modified PHP files passed with `0` syntax errors.
- **Custom Designer Pricing & Offers:** Verified `500 EGP/m²` DB setting load, `300×250 cm = 7.50 m²` (`3,750 EGP` net / `4,125 EGP` with `+10%` margin), `10%` offer (`−375 EGP` → `3,375 EGP`), tampered client `total_price=1` ignored, real isolated order placed (`3,375 EGP`), dynamic dashboard price update to `600 EGP/m²` immediately reflected on `pages/customize.php`, and historical order `grand_total` remained immutable at `3,375.00 EGP`.
- **Tracking & Security:** Verified Meta Pixel `fbq('init', ...)` + GTM + GA4 rendered across all 10 tested public storefront routes, `meta_capi_token` never exposed in frontend HTML, `Purchase` recorded with authoritative DB `grand_total` (`3,375.00`), duplicate `Purchase` deduplicated, cancelled order skipped, disabled Meta Pixel emits no `fbq`, and `GrayWallsAuditService::scanAll()` passed all 11 storefront pages.
- **About Us Removal:** Verified `GET /pages/about.php` and `GET /about.php` return HTTP `404`, and zero references to `about.php` remain in the storefront codebase.

### Browser Event Verification (`http://localhost:8888/Gray_Walls/`, 1440×900 & 390×844)
- **About Us:** 0 links in desktop nav, mobile drawer (`390×844`), or footer; `/pages/about.php` rendered the custom 404 page (`HTTP 404`).
- **Custom Designer + Cart + Checkout:** On `pages/customize.php` with `500 EGP/m²` and `10% OFF 3+ m²`, entering `300×250 cm` (margin unchecked) displayed `7.50 m²`, `500 EGP`, struck-through `3,750 EGP`, `−375 EGP`, and `3,375 EGP`; adding to cart matched `pages/cart.php` and `pages/checkout.php` (`Print Subtotal: 3,750 EGP`, `Product Offers: -375 EGP`, `Total: 3,375 EGP`); mobile `390×844` had zero horizontal overflow.
- **Browser Meta Pixel Beacons Verified (Network):** Observed live browser requests to `fbevents.js` (HTTP 200), single `PageView` (`ev=PageView`), `AddToCart` (`ev=AddToCart&cd[currency]=EGP&cd[value]=3375`), and `InitiateCheckout` (`ev=InitiateCheckout&cd[currency]=EGP&cd[value]=3375`), with **0 JavaScript console errors**.
- **Cleanup Confirmed:** Temporary QA offer, test Pixel ID, QA order, and cart items removed (`product_offers = 0`, `tracking_settings = 0`, `orders = 4`, `order_items = 7`, `custom_designer_price_per_m2 = 690.00`).

---

## 13. Remaining Configuration Requirements

To go live with Meta Ads tracking:
1. Open **Admin Dashboard → Tracking & Pixels → Pixels & Integrations** (`admin/tracking/settings.php`).
2. Enter your real **Meta Pixel ID** and check **Browser Pixel**, then click **Save All Settings**.
3. (Optional) To enable server-side **Conversions API (CAPI)** deduplication, paste your Meta CAPI Access Token, check **Server CAPI** and **Server-Side Tracking Engine**, optionally add a Meta Events Manager **Test Event Code**, save, and verify receipt inside Meta Events Manager Test Events.
4. To set your production Custom Wall Designer base price, open **Admin Dashboard → Website & SEO Settings** (`admin/pages/site_settings.php`), update **Custom Wall Designer Pricing**, and click **Save Designer Price**.

---

## 14. Unresolved Issues

- **Meta Server Receipt:** Not verified against Meta Events Manager because no live Meta Pixel ID / CAPI access token was provided (code implementation and browser Pixel network beacons were verified).
- **Pre-existing Missing Static Assets (Out of Scope):** Live browser network logs noted pre-existing 404s for `logo/gray-walls-logo-charcoal.svg`, `logo/gray-walls-logo-cream.svg`, `logo/gray-walls-G-charcoal.png`, `assets/videos/hero.mp4`, and `assets/videos/reel-3.mp4` on this local MAMP copy.
