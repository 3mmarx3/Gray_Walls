# GRAY WALLS — COMPLETE CUSTOM WALL DESIGN SYSTEM IMPLEMENTATION & VERIFICATION REPORT

**Date:** 2026-12-01  
**Project Root:** `/Applications/MAMP/htdocs/Gray_Walls`  
**Runtime Verified:** MAMP Apache + PHP `7.4.33` + MySQL `8.0.46` (`graywalls_db`)  
**Status:** Implemented and Verified End-to-End

---

## 1. Executive Summary

The Gray Walls homepage **"Measure & Estimate Your Wall"** studio (`#calculator`) and the standalone **`pages/customize.php`** page have been unified into a single shared, production-ready **Custom Wall Design & Ordering System** connected end-to-end across:

1. **Homepage Customizer (`index.php`)** — preserves its exact editorial visual identity while upgrading all controls, custom artwork upload, live pricing, quantity, design notes, and cart persistence.
2. **Standalone Customizer (`pages/customize.php`)** — renders the exact same shared Custom Wall Design Studio component (`includes/components/custom-wall-designer.php`) with URL prefill support (`?product_id=&w=&h=&material_id=`), while retaining the existing bespoke design consultation inquiry form (`customization_requests`) below it.
3. **Dedicated Secure Server-Side Pricing & Cart Endpoint (`api/custom_wall_cart.php` + `includes/custom_design_service.php`)** — validates CSRF, dimensions, materials, quantities, and uploaded image files (MIME, extension, `getimagesize()`, 10MB cap), ignores any client-submitted prices, computes authoritative totals from MySQL `materials`, and saves each customized design as a distinct row in `cart_items`.
4. **Shopping Cart (`pages/cart.php`) & Cart Drawer (`includes/navbar.php`)** — displays distinct customized wall designs with **"Custom Wall Design"** badges, unique design codes (`GW-DES-YYMMDD-XXXXXX`), uploaded artwork thumbnails, exact dimensions, net/billed area, panel counts, safety margin status, zoom/notes, quantity updates, undo restoration, and reload persistence.
5. **Checkout (`pages/checkout.php`) & Order Receipt (`pages/order_receipt.php`)** — displays full custom design specifications and preview images in Order Summary, recalculates totals server-side, and persists an immutable custom design snapshot inside `order_items` within the existing database transaction.
6. **Admin Dashboard Order Management (`admin/pages/orders.php` & `admin/pages/order_details.php`)** — highlights orders containing custom wall designs with a clear badge, fixes broken links to `order_details.php`, and repairs `admin/pages/order_details.php` against the real `graywalls_db` schema with a dedicated **Custom Wall Design Details** production panel, full-size artwork inspection modal, direct download link for customer uploads, and print-ready production sheet.

---

## 2. Git Safety & Pre-Edit Backups

- Inspected `git status` before making any edits; preserved 100% of existing uncommitted modifications and untracked uploads.
- Never executed destructive Git commands (`git reset --hard`, `git restore`, `git clean`).
- Created full pre-edit backups outside the project directory at:
  `/Users/3mmarx3/.gemini/antigravity/brain/422e0225-efb0-436a-a22f-7176ac237e2d/scratch/backups_custom_design/`
  covering `index.php`, `pages/customize.php`, `pages/cart.php`, `pages/checkout.php`, `pages/order_receipt.php`, `includes/navbar.php`, `admin/pages/orders.php`, and `admin/pages/order_details.php`.

---

## 3. Root Causes Identified During Inspection

| # | Area | Actual Root Cause Found |
|---|------|-------------------------|
| 1 | Homepage Calculator Redirect | `index.php` redirected to `'cart.php'` at root after adding to cart, causing a **404 Not Found** because the storefront cart lives at `pages/cart.php`. |
| 2 | Duplicated / Disconnected `pages/customize.php` | `pages/customize.php` previously rendered only a static lead-inquiry form and had no interactive wall preview, measurement studio, pricing engine, or cart ordering flow. |
| 3 | Fragile Custom Data Storage | `index.php` crammed `Custom Image: ... \| Zoom: ...` into `cart_items.note` (VARCHAR 255). Typing an order note on `pages/cart.php` executed `UPDATE cart_items SET note = ? WHERE session_id = ?`, wiping out custom upload paths and zoom metadata. |
| 4 | Lost Custom Specifications on Order Placement | `order_items` had no columns for `is_custom_design`, `custom_design_code`, `custom_design_name`, `custom_image_path`, `safety_margin`, `custom_config_json`, or `item_note`. Custom uploads and crop/margin specs were lost upon checkout. |
| 5 | Broken Relative Upload Paths on `pages/` | `pages/checkout.php` saved uploaded receipts to `__DIR__ . '/uploads/receipts'` (`pages/uploads/receipts/`) instead of project-root `uploads/receipts/`, and relative `uploads/...` paths failed to resolve from `/pages/` without `gwImgUrl()`/`gwUrl()`. |
| 6 | Broken Admin Order Details Page | `admin/pages/orders.php` linked rows to `../../order_receipt.php` (404) and `../../admin_payments.php` (404), while `admin/pages/order_details.php` contained broken legacy code querying non-existent tables (`payments`, `admins`, `shipping_details`) and a non-existent class (`GarbaliaTracking`). |

---

## 4. Database Schema Changes

A non-destructive additive migration was created and applied to live `graywalls_db` via:
- [`GRAY_WALLS_CUSTOM_DESIGN_DATABASE_CHANGES.sql`](file:///Applications/MAMP/htdocs/Gray_Walls/GRAY_WALLS_CUSTOM_DESIGN_DATABASE_CHANGES.sql)

### Columns Added (100% Existing Data Preserved)
- **`cart_items`**:
  - `is_custom_design TINYINT(1) NOT NULL DEFAULT 0`
  - `custom_design_code VARCHAR(40) NULL`
  - `custom_design_name VARCHAR(180) NULL`
  - `custom_image_path VARCHAR(255) NULL`
  - `custom_config_json TEXT NULL`
  - Index `idx_cart_custom_design (is_custom_design, custom_design_code)`
- **`order_items`**:
  - `is_custom_design TINYINT(1) NOT NULL DEFAULT 0`
  - `custom_design_code VARCHAR(40) NULL`
  - `custom_design_name VARCHAR(180) NULL`
  - `custom_image_path VARCHAR(255) NULL`
  - `safety_margin TINYINT(1) NOT NULL DEFAULT 1`
  - `custom_config_json TEXT NULL`
  - `item_note VARCHAR(255) NULL`
  - Index `idx_order_items_custom (order_id, is_custom_design)`

All pre-existing rows (20 `cart_items`, 4 `order_items`, 3 `orders`) remained intact after migration.

---

## 5. Files Created & Modified

### New Files Created
1. [`includes/custom_design_service.php`](file:///Applications/MAMP/htdocs/Gray_Walls/includes/custom_design_service.php) — Catalog loader, authoritative server-side pricing formula, secure artwork upload & custom cart persistence (`gwHandleCustomWallAddToCart`), config parser (`gwParseCustomConfig`), and preview image resolver (`gwResolveCustomPreviewImg`).
2. [`api/custom_wall_cart.php`](file:///Applications/MAMP/htdocs/Gray_Walls/api/custom_wall_cart.php) — Dedicated JSON POST endpoint for adding customized wall designs to the shopping cart.
3. [`includes/components/custom-wall-designer.php`](file:///Applications/MAMP/htdocs/Gray_Walls/includes/components/custom-wall-designer.php) — Shared reusable Custom Wall Designer Studio component (exact homepage visual identity, draggable wall resize handles, interactive pan/zoom cropper, custom artwork upload, live pricing, quantity, design notes, EN/AR support, inline status banner with View Cart & Checkout links).
4. [`GRAY_WALLS_CUSTOM_DESIGN_DATABASE_CHANGES.sql`](file:///Applications/MAMP/htdocs/Gray_Walls/GRAY_WALLS_CUSTOM_DESIGN_DATABASE_CHANGES.sql) — Additive SQL migration script.

### Existing Files Updated
1. [`index.php`](file:///Applications/MAMP/htdocs/Gray_Walls/index.php) — Replaced inline `#calculator` HTML/CSS/JS with `gwRenderCustomWallDesigner()`, preserving section ordering, visibility classes, and bilingual toggle integration (`window.gwCustomStudioRefreshLang`).
2. [`pages/customize.php`](file:///Applications/MAMP/htdocs/Gray_Walls/pages/customize.php) — Replaced primary top section with the same shared `gwRenderCustomWallDesigner()` component (supporting `?product_id=&w=&h=&material_id=`) and retained the bespoke consultation inquiry form below.
3. [`pages/cart.php`](file:///Applications/MAMP/htdocs/Gray_Walls/pages/cart.php) — Added custom design badge, unique code, uploaded artwork preview & link, accurate safety margin label, zoom/note display, synchronized `custom_config_json` on live cart edits, preserved custom metadata in Undo (`restore_item`), and prevented `save_note` from overwriting custom item notes.
4. [`includes/navbar.php`](file:///Applications/MAMP/htdocs/Gray_Walls/includes/navbar.php) — Updated slide-out cart drawer to display custom design badges, codes, custom names, and uploaded artwork thumbnails.
5. [`pages/checkout.php`](file:///Applications/MAMP/htdocs/Gray_Walls/pages/checkout.php) — Loaded and rendered full custom design specs & previews in Order Summary, enforced server-side recalculation, normalized receipt upload directory to project root (`uploads/receipts/`), and saved immutable custom design snapshots to `order_items` inside the existing DB transaction.
6. [`pages/order_receipt.php`](file:///Applications/MAMP/htdocs/Gray_Walls/pages/order_receipt.php) — Added custom design badges, codes, preview thumbnails, safety margin/zoom/note details, and project-root URL resolution via `gwUrl()`.
7. [`admin/pages/orders.php`](file:///Applications/MAMP/htdocs/Gray_Walls/admin/pages/orders.php) — Added `custom_items_count` query, **"Custom Design (N)"** badge in order rows, View Details action button, and fixed links to `order_details.php?id=...` and `admin_payments.php`.
8. [`admin/pages/order_details.php`](file:///Applications/MAMP/htdocs/Gray_Walls/admin/pages/order_details.php) — Rebuilt against the real `graywalls_db` schema matching Gray Walls Admin Dashboard design, displaying clear **Custom Wall Design Details** (badges, design code, base product, clickable preview lightbox, download customer artwork link, material & rate, dimensions, net & billed area, panels, safety margin, installation, zoom/crop, source page, notes), status updates, payment receipt preview, and print-ready production sheet.

---

## 6. Pricing & Business Logic Rules Preserved

- **Bounds:** Width `50–1500 cm`, Height `50–800 cm`, Quantity `1–20`.
- **Net Area:** `(width_cm × height_cm) / 10000` m².
- **Billed Print Area:** `safety_margin ? net_area × 1.1 : net_area` m².
- **Panels:** `max(1, ceil(width_cm / 95))`.
- **Material Rate:** Authoritative `materials.price_per_m2` from MySQL (Non-woven `690`, Peel & stick `640`, Vinyl `750`, Textured canvas `850`).
- **Installation:** Optional `+120 EGP / m²` (automatically becomes **Free** in Cart & Checkout when order contains 2+ walls).
- **Anti-Tampering:** Server recalculates all unit rates, billed areas, installation totals, deposit amounts, and grand totals independently from database values.

---

## 7. Security Audit

- **CSRF Protection:** `api/custom_wall_cart.php` enforces `gwVerifyCsrf()` (`403 Forbidden` verified on invalid token). `admin/pages/orders.php` and `admin/pages/order_details.php` enforce CSRF on all POST mutations.
- **SQL Injection Prevention:** All queries use PDO prepared statements with positional `?` placeholders (`ATTR_EMULATE_PREPARES => false` safe, PHP 7.4 compatible).
- **File Upload Security:** Custom artwork uploads use `pommy_secure_upload_image()` (`uploads/custom/`, max `10MB`, strict extension + `finfo` MIME + `getimagesize()` validation, randomized filenames, `.htaccess` script-execution denial). Verified spoofed PHP file renamed `.jpg` is rejected with HTTP `422`.
- **XSS Prevention:** All dynamic outputs escaped via `e()` in PHP and `escHtml()` in JS.
- **Admin Access Control:** `admin/pages/orders.php` and `admin/pages/order_details.php` verify authenticated `admin` / `super_admin` session (`$_SESSION['gw_user']`).

---

## 8. End-to-End Verification Matrix

| Test | Scenario | Expected Result | Observed Evidence | Status |
|------|----------|-----------------|-------------------|--------|
| **Lint** | PHP `7.4.33` syntax check on all 11 created/modified PHP files | 0 syntax errors | `php -l` passed on all 11 files (`ALL_PHP_LINT_OK`) | **PASS** |
| **JS Check** | `node --check` on inline scripts (`index.php`, `customize.php`, `cart.php`, `checkout.php`) | 0 JS syntax errors | All extracted inline scripts passed `node --check`; live browser observed **0 JS console errors** | **PASS** |
| **Security** | Bad CSRF, out-of-bounds dimensions (`10 cm`), spoofed `.jpg` PHP file, client price tampering (`total_price=1`) | Rejected (`403`/`422`); tampered price ignored | Observed `403`, `422`, `422`; server enforced authoritative `10,335.60 EGP` | **PASS** |
| **Test A** | Homepage `#calculator` configure (`420×270 cm`, Vinyl, Install ON, Zoom `125%`, note) & add to cart | Live updates, distinct `GW-DES-...` saved, cart badge increments | Browser added `GW-DES-261201-014CA8` (`10,852.38 EGP`), cart badge `0 → 1` | **PASS** |
| **Test B** | Standalone `pages/customize.php` visual match + configure 2nd design (`300×250 cm`, Canvas, Margin OFF) + PNG upload test | Identical studio UI, 2nd distinct design saved separately, uploaded PNG accessible | Browser added `GW-DES-261201-801847` (`6,375 EGP`), cart badge `1 → 2`; HTTP upload test saved `uploads/custom/custom_wall_...png` (HTTP `200 OK`) | **PASS** |
| **Test C** | `pages/cart.php` shows both custom items separately, qty increment + reload persistence | Separate rows with badges/codes/specs; qty persists after reload | Both items rendered separately; incrementing `Misty Pines` persisted as `Your Cart (03)` (`22,106 EGP`) across reload | **PASS** |
| **Test D & E** | Mixed cart (2 custom + 1 standard) on `pages/checkout.php` -> real COD order placement -> DB & Receipt check | Transactional insert into `orders` + `order_items`, cart cleared, receipt displays specs | Placed real order `GW-261201-30B83` (`orders.id=4`, `21,060.00 EGP`); verified 3 `order_items` rows (`is_custom_design=1,1,0`), `custom_config_json` snapshots, and HTTP `200` on `pages/order_receipt.php?order=GW-261201-30B83` | **PASS** |
| **Test F** | Admin Dashboard `orders.php` & `order_details.php?id=4` | Shows Custom Design badge on orders list and full Custom Wall Design Details panel on order details | Rendered cleanly with 0 PHP errors; verified `Custom Design (2)` badge, `order_details.php?id=4` link, and all 16 custom & standard detail fields | **PASS** |
| **Test G** | Regression check on storefront routes (`index`, `customize`, `products`, `product`, `cart`, `checkout`, `wishlist`, `login`) | HTTP `200`, 0 PHP errors | All 8 routes returned HTTP `200` with zero PHP warnings/notices/fatals | **PASS** |
| **Responsive** | Horizontal overflow & layout check on `index.php`, `customize.php`, `cart.php` across `1440, 1280, 1024, 768, 430, 390, 375, 320` | `0px` horizontal overflow, clean layout | `scrolledX === 0`, `overflowDetected: false` across all 8 widths on all 3 pages | **PASS** |

---

## 9. QA Test Data & Non-Blocking Notes

1. **Local QA Test Order Kept for Admin Inspection:** Order **`GW-261201-30B83`** (`orders.id = 4`, customer `QA Custom Wall Tester`, 2 Custom Wall Designs including 1 uploaded PNG + 1 Standard Material Swatch Kit) was placed locally during end-to-end verification and can be inspected directly at `admin/pages/order_details.php?id=4` (and deleted via the Admin Orders delete button whenever desired).
2. **Pre-Existing Missing Static Assets (Unrelated to Custom Design Changes):** `logo/gray-walls-logo-charcoal.svg`, `logo/gray-walls-logo-cream.svg`, `logo/gray-walls-G-charcoal.png`, `assets/videos/hero.mp4`, and `assets/videos/project-2.mp4` are absent on disk (pre-existing). Graceful typography/image fallbacks render with 0 JS console errors.
3. **Minor Responsive Observation:** On `320px` narrow mobile screens on `pages/cart.php`, the step-3 label `"WhatsApp Proof"` clips slightly at the right edge without causing horizontal page scroll.
