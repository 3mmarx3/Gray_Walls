# Gray Walls — Wishlist / Favorites System Implementation & Verification Report

**Project Root:** `/Applications/MAMP/htdocs/Gray_Walls`  
**Runtime Verified:** MAMP Apache 2.4.68 (`http://localhost:8888/Gray_Walls/`), PHP 8.3.36, MySQL 8.0.46 (`graywalls_db` on `127.0.0.1:8889`)  
**Status:** Implemented & Verified (16/16 automated live E2E, security, ownership, and regression tests passed; 10/10 PHP syntax checks passed)

---

## A. Implementation Summary

A complete, database-backed, customer-scoped **Wishlist / Favorites** system has been implemented across the Gray Walls storefront, customer account, and admin dashboard while strictly preserving the existing editorial storefront and black-sidebar admin design language:

1. **Database & Service Layer**
   - Created `wishlists` table via migration `database/migrations/005_wishlists.sql` with `UNIQUE KEY uq_wishlist_user_product (user_id, product_id)` and cascading foreign keys to `users(id)` and `products(id)`.
   - Seeded `add_to_wishlist`, `remove_from_wishlist`, and `view_wishlist` events into `tracking_events`.
   - Left the legacy session-keyed `favorites` table intact (no destructive drops).
   - Added `includes/wishlist_service.php` with request-scoped caching (`gwGetWishlistProductIds`), `gwGetWishlistCount`, `gwGetWishlistProducts` (joining swatches and filtering out inactive/deleted products), `gwAddWishlistItem`, and `gwRemoveWishlistItem`.
2. **Secure JSON API**
   - Added `api/wishlist.php` supporting `GET` (`list`, `count`, `check`) and `POST` (`toggle`, `add`, `remove`).
   - Derives `$userId` strictly from `$_SESSION['gw_user']['id']`, enforces CSRF (`gwVerifyCsrf`), returns HTTP `401` with `auth_required: true` and open-redirect-safe `login_url?next=...` for guests, HTTP `403` for invalid CSRF, and HTTP `404` for nonexistent/inactive products.
3. **Global Storefront Integration**
   - **Shared Product Cards (`includes/components/product-card.php`):** Added `.gw-pcard-wish` heart toggle button (outline/filled `.is-saved` + `.is-loading`) to both PHP `gwRenderProductCard()` and JS `window.gwRenderProductCard()`, initialized from server/session wishlist state.
   - **Navbar (`includes/navbar.php`):** Added `#wishBtn` heart icon with live `#wishCnt` badge (hidden when `0`) between Account and Cart, mobile menu Wishlist link, and client bootstrap variables (`__GW_WISHLIST_IDS`, `__GW_WISHLIST_CSRF`, `__GW_WISHLIST_API`, `__GW_LOGGED_IN`).
   - **Global Controller (`includes/footer.php`):** Added centralized `[data-wish-id]` click handler (`window.__gwWishlistBound`) with `preventDefault`/`stopPropagation`, loading lock against rapid clicks, toast feedback (`window.gwShowToast`), multi-card UI synchronization, live `#wishCnt` badge updates, guest `401` login redirect with `?next=`, `gwTrack('add_to_wishlist' | 'remove_from_wishlist')`, and `gw:wishlistchange` custom event.
   - **Product Detail Page (`pages/product.php`):** Migrated `#favBtn` from legacy session `favorites` to `gwGetWishlistProductIds($pdo)` + `data-wish-id`, added `.fav-btn.is-saved` and `.fav-btn.is-loading` styles, and removed the duplicate inline click listener so only the centralized controller executes.
4. **Dedicated Wishlist Page & Clean Route**
   - Created `pages/wishlist.php` (plus `.htaccess` clean rewrite `wishlist.php` → `pages/wishlist.php`) using `storefront_header.php`, `storefront_footer.php`, and shared `gwRenderProductCard()`, with guest sign-in prompt, empty state with Shop CTA, live count (`#wishPageCount`), instant card removal via `gw:wishlistchange`, Quick Add to Cart, EN/AR bilingual support, and `view_wishlist` tracking.
5. **Auth, Customer Profile & Admin Dashboard**
   - **`auth/login.php`:** Added open-redirect-validated `?next=` forwarding on JS login submission so guests prompted from Wishlist return to their intended page.
   - **`auth/profile.php`:** Added a "Wishlist" navigation item with live count badge (`#profileWishCount`) linking to `../pages/wishlist.php`.
   - **`admin/index.php`:** Added a "Wishlist Saves" KPI card displaying live total saved items, distinct customers with wishlists, and the top-favorited mural.

---

## B. Database Changes (`005_wishlists.sql`)

Executed via `database/run_migrations.php` (exit code `0`):

- **New Table `wishlists`:**
  - `id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY`
  - `user_id INT UNSIGNED NOT NULL` (FK → `users(id) ON DELETE CASCADE`)
  - `product_id INT UNSIGNED NOT NULL` (FK → `products(id) ON DELETE CASCADE`)
  - `created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP`
  - `UNIQUE KEY uq_wishlist_user_product (user_id, product_id)`
  - `KEY idx_wishlist_user (user_id)`, `KEY idx_wishlist_product (product_id)`
- **Tracking Events Seeded:** `add_to_wishlist`, `remove_from_wishlist`, `view_wishlist` in `tracking_events`.

---

## C. Functional Verification

All tests were executed live against `http://localhost:8888/Gray_Walls/` and MySQL `graywalls_db` using isolated temporary test customers (`Wishlist Tester A` and `Wishlist Tester B`), which were deleted after verification.

| Test Name | Expected | Actual | Status |
|---|---|---|---|
| PHP Lint (10 modified/created files) | 0 syntax errors | 10/10 files passed `php -l` | **PASS** |
| T0: Public pages & clean rewrite (`index`, `products`, `product`, `search`, `pages/wishlist`, `wishlist.php`, `cart`, `login`, `register`) | HTTP 200 & 0 PHP errors | All 9 routes returned HTTP 200, 0 PHP errors | **PASS** |
| T1: Guest `pages/wishlist.php` | HTTP 200 with Sign In prompt | HTTP 200, Sign In CTA linking to `auth/login.php` | **PASS** |
| T2: Guest `GET api/wishlist.php?action=list` | HTTP 401 + `auth_required: true`, `count: 0` | HTTP 401 `{"ok":false,"auth_required":true,"ids":[],"count":0}` | **PASS** |
| T3: Guest `POST api/wishlist.php` with `next` | HTTP 401 + `login_url` containing encoded `?next=` | HTTP 401 with `login_url: /Gray_Walls/auth/login.php?next=%2FGray_Walls%2Fpages%2Fproducts.php` | **PASS** |
| T4: Customer A login with `?next=` | HTTP 200 + safe `redirect` to `/Gray_Walls/pages/wishlist.php` | `{"ok":true,"redirect":"/Gray_Walls/pages/wishlist.php",...}` | **PASS** |
| T5: Customer A initial `pages/wishlist.php` | Empty state + 64-char CSRF token emitted | HTTP 200, `"Your Wishlist is empty"`, `csrfLen=64` | **PASS** |
| T6: Customer A adds Product 1 (`toggle`) | HTTP 200, `saved: true`, `count: 1`, 1 DB row | HTTP 200, `saved: true`, `count: 1`, `dbRows=1` | **PASS** |
| T7: Duplicate prevention (`add` Product 1 again) | No duplicate row, `count: 1` | `count=1`, `dbRows=1` | **PASS** |
| T8: Customer A adds Product 2 (`add`) | HTTP 200, `count: 2` | HTTP 200, `saved: true`, `count: 2` | **PASS** |
| T9: Cross-page persistence (`index`, `product`, `wishlist`, `profile`) | `#wishCnt` = 2, `is-saved` on product & home, both items on wishlist, `#profileWishCount` = 2 | All 4 pages verified synced (`idx=1 prod=1 wish=1 prof=1`) | **PASS** |
| T10: Invalid CSRF token | HTTP 403 `invalid_csrf` | HTTP 403 `{"ok":false,"error":"invalid_csrf"}` | **PASS** |
| T11: Nonexistent `product_id=999999` | HTTP 404 `product_not_found` | HTTP 404 `{"ok":false,"error":"product_not_found"}` | **PASS** |
| T12: Customer A removes Product 1 (`remove`) | HTTP 200, `saved: false`, `count: 1`, DB row deleted | HTTP 200, `dbRows=1` | **PASS** |
| T13: Customer B isolation & spoofed `user_id` attack | Customer B sees `count: 0`; POST remove with `user_id = Customer A` leaves Customer A's row intact | `B_count=0`, `A_row_intact=1` | **PASS** |
| T14: Admin dashboard (`admin/index.php`) | HTTP 200, 0 PHP errors, live Wishlist Saves KPI reflects DB customer count | HTTP 200, `Wishlist Saves` card rendered with exact live count | **PASS** |
| T15: Test data cleanup | 0 leftover test users/wishlist rows | `leftover=0` | **PASS** |

---

## D. Security Verification

- **Authentication & Ownership:** `api/wishlist.php` reads the customer identity exclusively from `$_SESSION['gw_user']['id']` (`gwCurrentCustomerId()`). Client-supplied `user_id` fields are ignored (verified in T13).
- **CSRF Protection:** All mutating `POST` requests require a valid session CSRF token verified via `gwVerifyCsrf()` (`hash_equals`); invalid tokens return HTTP `403` (verified in T10).
- **Open-Redirect Protection:** Both `api/wishlist.php` and `auth/login.php` reject `?next=` values containing `://` or starting with `//`.
- **SQL Injection Prevention:** All queries in `includes/wishlist_service.php` and `api/wishlist.php` use PDO prepared statements with bound parameters.
- **Data Integrity:** `UNIQUE KEY (user_id, product_id)` prevents duplicate rows; foreign keys with `ON DELETE CASCADE` clean up automatically if a user or product is deleted; inactive/deleted products are excluded from wishlist display and rejected on add (`404`).

---

## E. Visual Verification

- **Automated DOM/Markup Verification:** Verified live rendered HTML across `index.php`, `pages/products.php`, `pages/product.php`, `pages/wishlist.php`, `auth/profile.php`, and `admin/index.php` (heart button placement, `.is-saved` states, `#wishCnt` badge, `#profileWishCount`, and sharp editorial `Wishlist Saves` admin KPI card).
- **Live Browser Screenshot Capture (Desktop/Mobile/RTL):** **NOT TESTED** in this pass (verified via HTTP/DOM/cURL and MySQL rather than headless browser screenshots).

---

## F. Remaining Issues

- **None blocking.** Visual browser inspection across mobile viewports and RTL toggle can be performed manually in Chrome/Safari if desired, as screenshot capture was not run in this pass.
- The legacy `favorites` table (0 active references in product detail or cards) remains untouched in the database for backwards safety and can be dropped in a future cleanup migration if desired.

---

## G. Changed Files

- **Created:**
  - `database/migrations/005_wishlists.sql`
  - `includes/wishlist_service.php`
  - `api/wishlist.php`
  - `pages/wishlist.php`
  - `GRAY_WALLS_WISHLIST_IMPLEMENTATION_REPORT.md`
- **Modified:**
  - `includes/components/product-card.php`
  - `includes/navbar.php`
  - `includes/footer.php`
  - `pages/product.php`
  - `auth/login.php`
  - `auth/profile.php`
  - `admin/index.php`
  - `.htaccess`
