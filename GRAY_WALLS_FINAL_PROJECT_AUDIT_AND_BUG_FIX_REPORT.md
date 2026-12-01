# GRAY WALLS — FINAL PROJECT AUDIT & BUG FIX REPORT

**Project Root:** `/Applications/MAMP/htdocs/Gray_Walls`  
**Runtime Environment Verified:** MAMP Apache (`http://localhost:8888/Gray_Walls/`), PHP `7.4.33`, MySQL `8.0.46` (`graywalls_db`)  
**Audit Date:** 2026-12-01  
**Recovery Backup Location:** Pre-edit backups of all 16 modified source files were saved outside the project tree prior to making changes.

---

## A. Executive Summary

### Overall Project Condition
The Gray Walls codebase is a PHP/MySQL/Tailwind CSS storefront and admin dashboard with an established luxury editorial visual identity, bilingual English/Arabic support, custom wall-size pricing, cart/checkout, wishlist, and tracking architecture. However, direct inspection of the live codebase and runtime revealed **critical frontend JavaScript parse failures, CSS hover-triggered mega-menu bugs, missing backend search/filter integration, mobile header overflow, and PHP 7.4 / PDO runtime errors in the Admin Dashboard** that were not caught by earlier project reports.

### Main Issues Discovered
1. **Corrupted JS HTML-Entity Escape Helpers (Fatal JS `SyntaxError` Across Storefront):**
   - `pages/products.php`, `includes/components/product-card.php`, and `includes/navbar.php` all contained corrupted single-quote escape literals (`return ''';` and `"'":'''`) along with decoded HTML entities (`&`, `<`, `>`, `"`), causing uncaught JavaScript `SyntaxError`s on every storefront page.
   - This completely disabled **Products page filtering/sorting/search**, broke `window.gwRenderProductCard` so **`pages/search.php` displayed zero results**, and broke the **navbar search drawer, cart drawer, and mega-menu controls**.
2. **Navigation Bar Automatic Dropdown Opening & Mobile Header Overflow (`includes/navbar.php`):**
   - `.has-mega:hover .mega` and `.has-mega:focus-within .mega` opened full-width mega-menus instantaneously whenever the mouse crossed `Collections` or `Products`, while `.mega` lacked `pointer-events: none` when closed and `:focus-within` caused menus to stick open.
   - At mobile width (`375px`), the header overflowed horizontally, pushing `#menuBtn` off-screen (`x=409.68px`).
   - `includes/navbar.php` also assigned global `$catRows` and `$prodRows`, silently overwriting `$catRows` on `pages/search.php` and causing duplicate empty categories with `(0)` product counts.
3. **Products & Search Architecture Gaps (`pages/products.php`, `pages/search.php`):**
   - Neither page executed parameterized SQL filtering/search on the backend; both relied on client-side filtering of an unfiltered initial payload.
   - Neither page supported **minimum price filtering**, **material filtering**, **multi-select filtering**, or **real numbered pagination with URL persistence**.
   - On `pages/search.php`, "Reset All Filters" (`resetAll()`) mistakenly cleared `state.query`, violating the requirement that clearing filters must preserve the active search query.
   - Clicking `#gwClearSearch` re-opened `#gwOverlay`, obstructing clicks on results/pagination.
4. **Additional Project-Wide Bugs Discovered During Audit:**
   - **PHP 7.4 Fatal Incompatibilities in Admin:** `admin/pages/announcements.php` and `admin/tracking/test.php` used PHP 8.0 `match` expressions (fatal parse error on PHP 7.4.33), and `admin/pages/advertisements.php` used PHP 8.0 `str_starts_with()` (fatal undefined function error on PHP 7.4.33).
   - **PDO Mixed Parameter Crash in Admin Search:** `admin/pages/products.php`, `admin/pages/orders.php`, `admin/pages/emails.php`, and `admin/pages/customers.php` mixed positional (`?`) and named (`:lim`, `:off`) PDO parameters, causing `SQLSTATE[HY093]` whenever an admin searched.
   - **Empty Duplicate Categories & Relative Upload Paths:** `pages/categories.php` displayed 3 empty categories (`0 designs`) including as the featured hero card, and `pages/categories.php`, `pages/product.php`, and `pages/search.php` lacked `gwImgUrl()` base-path resolution for locally uploaded assets.

### Main Fixes Implemented
- Created a shared, 100% PDO-prepared-statement catalog/search engine (`includes/catalog_service.php`) used by both `pages/products.php` and `pages/search.php` (SSR + live JSON `?ajax=1` endpoint).
- Repaired all three corrupted JS escape helpers (`includes/components/product-card.php`, `includes/navbar.php`, `pages/products.php`).
- Rebuilt desktop and mobile dropdown behavior in `includes/navbar.php` to be click-triggered, accessible (`aria-expanded`, `aria-controls`), non-overlapping (`pointer-events: none` when closed), mobile-fit (`375px` viewport verified), and free of global variable shadowing.
- Implemented full multi-select Category, Material, Color, Room, Min/Max Price, Offers/Status, Sorting, and numbered Pagination with URL persistence on both `pages/products.php` and `pages/search.php`, while ensuring Search filter resets strictly preserve the active search query.
- Fixed all PHP 7.4 incompatibilities and mixed-PDO-parameter crashes across the Admin Dashboard, plus `pages/categories.php` and `pages/product.php`.

### Remaining Limitations (Non-Code External Assets)
- Static directories `fonts/`, `logo/`, and `assets/videos/` do not exist in `/Applications/MAMP/htdocs/Gray_Walls/` (verified prior to edits). Requests for those static font/logo/video files return HTTP 404 from Apache while the application's built-in fallbacks (`Georgia`/`Arial` system fonts, `.logo-fb` serif text fallback, and Unsplash poster images) render cleanly without JavaScript errors. Restoring those binary media folders requires the original asset files from external storage.

---

## B. Root Cause Analysis

### 1. Products Page Filtering Failure
- **Original Behavior:** Clicking any filter, sort option, price range, search input, or quick-action button on `pages/products.php` did nothing; URL parameters such as `?category=marble` rendered all products unfiltered.
- **Actual Root Cause:** Line 777 of `pages/products.php` contained `return ''';` inside `escHtml()` (from decoded HTML entities `'&#39;'` -> `'''`), causing a fatal JS `SyntaxError: Invalid or unexpected token` that aborted parsing of the entire page script. Additionally, initial SSR rendering did not filter by URL parameters, pagination did not exist beyond a non-resetting `Load More` slice, and min price, material filtering, and multi-select were absent.
- **Affected Files:** `pages/products.php`, `includes/catalog_service.php` (new).

### 2. Navigation Bar Automatic Dropdown Opening & Mobile Overflow
- **Original Behavior:** Moving the mouse across the top navigation bar immediately opened the full-width `Collections` or `Products` mega-menus, which could stay stuck open or re-trigger while closing; navbar drawers failed to work; at `375px` mobile width, `#menuBtn` overflowed off-screen.
- **Actual Root Cause:**
  1. `includes/navbar.php` line 224 used pure CSS `.has-mega:hover .mega, .has-mega:focus-within .mega` with 0ms delay and no `pointer-events: none` on closed `.mega` panels.
  2. `includes/navbar.php` line 659 contained `return ''';` inside `esc()`, crashing the entire navbar `<script>` block (breaking drawers, mega-menu interactions, and Escape handling).
  3. `includes/footer.php` registered overlapping `#searchBtn`/`#cartBtn` handlers.
  4. Unprefixed `$catRows` and `$prodRows` inside `includes/navbar.php` overwrote page-scoped variables in `pages/search.php`.
  5. Fixed desktop padding/gap and 40px `.ico` buttons + 30px `.logo-fb` totaled ~444px on a 375px viewport.
- **Affected Files:** `includes/navbar.php`, `includes/footer.php`.

### 3. Search Page Not Displaying Results
- **Original Behavior:** `pages/search.php` rendered an empty product grid (`#gwProductGrid`) regardless of query, with zero product cards displayed.
- **Actual Root Cause:** `pages/search.php` delegated card rendering to `window.gwRenderProductCard(...)` defined in `includes/components/product-card.php`. Line 189 of `includes/components/product-card.php` contained `"'":'''`, causing a fatal JS `SyntaxError` so `window.gwRenderProductCard` was `undefined` and `render()` threw a `TypeError` before inserting any cards or chips.
- **Affected Files:** `includes/components/product-card.php`, `pages/search.php`.

### 4. Search Page Filtering & Reset Bugs
- **Original Behavior:** Search filtering crashed alongside `render()`, had no backend SQL query endpoint, lacked min price, material filter, multi-select, and pagination, listed empty duplicate categories with `(0)` counts (caused by `navbar.php` clobbering `$catRows`), cleared `state.query` on "Reset All Filters", and left `#gwOverlay` open after clicking "Clear Search".
- **Actual Root Cause:** Client-only array filtering using narrow substring `indexOf`, unguarded `resetAll()` setting `state.query = ''`, `#gwClearSearch` calling `openSearchOverlay()`, and missing `catalog_service.php` backend integration.
- **Affected Files:** `pages/search.php`, `includes/catalog_service.php`, `includes/navbar.php`.

### 5. Admin Dashboard PHP 7.4 & PDO Search Crashes
- **Original Behavior:** `admin/pages/announcements.php` and `admin/tracking/test.php` failed with PHP 7.4 Parse Errors; `admin/pages/advertisements.php` failed on PHP 7.4 with undefined `str_starts_with()`; searching in Admin Products, Orders, Customers, or Emails threw PDO `SQLSTATE[HY093]`.
- **Actual Root Cause:** PHP 8.0 syntax (`match`, `str_starts_with`) in a PHP 7.4.33 MAMP environment, and mixing positional `?` search placeholders with named `:lim`/`:off` placeholders when `PDO::ATTR_EMULATE_PREPARES => false`.
- **Affected Files:** `admin/pages/announcements.php`, `admin/tracking/test.php`, `admin/pages/advertisements.php`, `admin/pages/products.php`, `admin/pages/orders.php`, `admin/pages/emails.php`, `admin/pages/customers.php`.

---

## C. Implemented Fixes

| File | What Was Changed | Why & How It Works |
|---|---|---|
| `includes/catalog_service.php` *(new)* | Added shared catalog facets & parameterized SQL query service (`gwCatalogGetFacets`, `gwCatalogQuery`, `gwCatalogNormalizeSearch`, `gwCatalogNormalizeArabic`, `gwCatalogEscapeLike`). | Provides a single SQL-injection-safe, PHP 7.4–compatible backend query engine for both SSR and AJAX filtering, multi-word + Arabic/English search, sorting, and pagination across `products`, `categories`, `product_colorways`, `product_media`, and `materials`. |
| `includes/components/product-card.php` | Fixed JS `esc` HTML entity map (`&amp;`, `&lt;`, `&gt;`, `&quot;`, `&#39;`), cleaned PHP spacing, and honored `sale_price` fallback. | Eliminated the JS `SyntaxError` that broke `window.gwRenderProductCard` on `pages/search.php` and restored proper XSS escaping. |
| `includes/navbar.php` | Fixed JS `esc()`, removed CSS `:hover`/`:focus-within` mega-menu auto-opening, added click-controlled `.is-open` dropdowns with chevrons & ARIA attributes, set `pointer-events: none` on closed `.mega`, added mobile Collections accordion, fixed 375px mobile header layout, wired cart drawer promo apply button, and renamed `$catRows`/`$prodRows` to `$gwNavCatRows`/`$gwNavProdRows`. | Stops accidental dropdown opening on mouse hover/pass-over, restores Search/Cart drawers, prevents mobile `#menuBtn` overflow, and eliminates variable shadowing on pages that include `navbar.php`. |
| `includes/footer.php` | Guarded duplicate `#searchBtn`/`#cartBtn` listeners with `if (!window.__gwNavbarDrawersBound)`. | Prevents conflicting drawer/redirect event handlers when `navbar.php` is loaded. |
| `pages/products.php` | Replaced broken client-only script with `catalog_service.php` SSR + `?ajax=1` JSON filtering, fixed `escHtml()`, added Material filter, Min/Max Price inputs + slider, multi-select Category/Color/Room/Material, numbered Pagination (9/page) with URL persistence, and `gwUrl()`/`gwImgUrl()` asset paths. | Repairs all Products page filters, keeps URL & UI synchronized, resets pagination on filter change, and prevents SQL injection and invalid-parameter errors. |
| `pages/search.php` | Wired SSR + `?ajax=1` & `?ajax=suggest` to `catalog_service.php`, added Material filter, Min/Max Price, multi-select filters, numbered Pagination preserving `q` + filters, separated `resetFiltersOnly()` (preserves `state.query`) from `clearQueryOnly()`, closed `#gwOverlay` on `#gwClearSearch`, renamed `$catRows` to `$searchCategories`, and fixed asset URLs via `gwUrl()`/`gwImgUrl()`. | Restores full database-backed English & Arabic search results, connects all filters to the active search query, and ensures Clear All restores unfiltered search results instead of wiping the query. |
| `pages/categories.php` | Migrated to `includes/bootstrap.php` (`gwImgUrl`), filtered out empty categories (`INNER JOIN products ... HAVING COUNT(p.id) > 0`). | Prevents empty `0 designs` categories from appearing as featured collections and fixes local uploaded image paths. |
| `pages/product.php` | Migrated to `includes/bootstrap.php` (`gwImgUrl`/`gwVidUrl`) and added optional `?material=` pre-selection matching `materials.code`. | Fixes uploaded image/video paths under `/pages/` and honors material selection passed from catalog cards. |
| `admin/pages/announcements.php` | Replaced PHP 8 `match ($state)` with PHP 7.4 `switch`. | Eliminates fatal Parse Error on PHP 7.4.33. |
| `admin/tracking/test.php` | Replaced PHP 8 `match ($st)` with PHP 7.4 `switch`. | Eliminates fatal Parse Error on PHP 7.4.33. |
| `admin/pages/advertisements.php` | Replaced PHP 8 `str_starts_with(...)` with `strpos(...) === 0`. | Eliminates fatal undefined function error on PHP 7.4.33. |
| `admin/pages/products.php`, `admin/pages/orders.php`, `admin/pages/emails.php`, `admin/pages/customers.php` | Replaced mixed `?` + `LIMIT :lim OFFSET :off` bindings with consistent positional `LIMIT ? OFFSET ?`. | Fixes `SQLSTATE[HY093]` crashes when searching/filtering in Admin Dashboard tables. |

---

## D. Products Page (`pages/products.php`)

All product filters were repaired and verified live against `graywalls_db` (13 active products: 12 custom wall murals + 1 Material Swatch Kit):
- **Category filtering (single & multi-select):** Dynamically loaded active categories with real counts (`Nature & Botanical (4)`, `Abstract & Art (3)`, `Marble & Stone (2)`, `Kids (2)`, `Arabic Calligraphy (1)`, `Samples (1)`). Selecting `Marble & Stone` returns 2 murals; adding `Kids` returns 4 murals.
- **Material filtering:** Dynamically loaded from `materials` (`Non-woven`, `Peel & stick`, `Vinyl`, `Textured canvas`). Because Gray Walls prints custom murals to order on any of the 4 substrates (no `products.material_id` column in schema), filtering by material selects all custom murals (`sku <> 'GW-KIT'`, 12 items) and passes `&material=<code>` to `product.php` to pre-select that substrate.
- **Color & Room filtering (single & multi-select):** Selecting `Green` returns 3 murals; `Green + Blue` returns 5; combining `Green + Bedroom` narrows to `Misty Pines` and `Forest Calm`.
- **Min & Max Price filtering:** Both numeric Min/Max inputs and Max Price range slider work seamlessly (`690..750` returns 7 matching murals).
- **Combined filters, Sorting, Pagination & Reset:** Combining `nature + green + bedroom + nw + 600..700 + sale` returns 2 exact matches; sorting (`price-asc`, `price-desc`, `discount`, `newest`, `featured`) orders accurately; Pagination splits 13 items across Page 1 (9 items) and Page 2 (4 items, 0 overlap), persists filters in the URL, resets to Page 1 on filter changes, and `Reset All Filters` restores all 13 items cleanly.
- **Empty states & invalid parameters:** Contradictory filters (`kids + charcoal`) and SQL injection payloads (`' OR 1=1 --`, `max_price=-50`) safely return `0` results with the empty state UI and zero errors.

---

## E. Navigation Bar (`includes/navbar.php`)

- **Dropdown Issue & Root Cause:** Pure CSS `.has-mega:hover .mega` and `:focus-within` opened full-width mega-menus automatically whenever the pointer moved across the top bar, while missing `pointer-events: none` on closed panels and a JS `SyntaxError` (`return ''';`) prevented proper closing and drawer control.
- **Final Verified Behavior:**
  - **Desktop:** Moving the pointer across `Collections`, `Products`, and other nav links **never** opens any dropdown automatically. Clicking `Collections` opens `#gwMegaMenu`; clicking `Products` closes `#gwMegaMenu` and opens `#gwProductsMegaMenu`; clicking outside, clicking another link, or pressing `Escape` closes the active dropdown immediately. All navigation links (including `All →` / `View all products →` inside dropdowns and native Ctrl/Cmd/Middle-click on triggers) remain clickable. Sticky header scroll shrinking (`85px` -> `68px` with `.shrunk`) is preserved.
  - **Mobile (`375x812`):** Header fits cleanly within `375px` (`#menuBtn` right edge at `363px`). Tapping `#menuBtn` opens `#mobileMenu`; tapping `#gwMobileCatsToggle` expands/collapses the Collections submenu cleanly with touch interactions and zero hover dependency.

---

## F. Search System (`pages/search.php`)

- **Backend Search Engine (`includes/catalog_service.php`):** Parameterized SQL search (`?ajax=1` and `?ajax=suggest`, plus SSR initial render) queries `name_en`, `name_ar`, `short_desc_en`, `short_desc_ar`, `story_title_en/ar`, `story_desc_en/ar`, `sku`, `slug`, `color_key`, `rooms`, `categories.name_en/ar/slug`, `product_colorways.name_en/ar`, and `materials.name_en/ar/code`.
- **Input Handling:** Case-insensitive, collapses extra whitespace, supports multi-word token matching, Arabic normalization (`أ/إ/آ` -> `ا`, `ة` -> `ه`, `ى` -> `ي`), safely escapes `LIKE` wildcards (`%`, `_`) and special/HTML characters, handles empty queries (full catalog) and zero-result queries cleanly, and returns distinct products with no duplicates.
- **Frontend Rendering:** Repaired `window.gwRenderProductCard` in `includes/components/product-card.php` renders search results in the native Gray Walls card design with search-term highlighting, correct images (`gwImgUrl`), valid product links, wishlist hearts, Buy Now, Quick Preview, and Add to Bag.
- **Search Filtering & Pagination:** Category, Material, Color, Room, Min/Max Price, Season Offer, New Arrivals, and Sorting all combine cleanly on top of the active search query (`q`). Clicking `Reset All Filters` / `Clear All` clears only the active filters while **preserving the search query**. Clicking `Clear Search` clears `q` and closes `#gwOverlay` immediately. Numbered pagination preserves both `q` and all active filters across pages via URL query parameters.

---

## G. Complete Project Audit (Other Genuine Issues Found & Fixed)

1. **Admin Announcements Page Crash (`admin/pages/announcements.php`):** Replaced PHP 8 `match` with `switch` for PHP 7.4 compatibility — verified rendering (`LEN=38179`).
2. **Admin Tracking Diagnostics Crash (`admin/tracking/test.php`):** Replaced PHP 8 `match` with `switch` for PHP 7.4 compatibility — verified rendering (`LEN=31966`).
3. **Admin Advertisements PHP 7.4 Fatal (`admin/pages/advertisements.php`):** Replaced 4 `str_starts_with()` calls with `strpos(...) === 0` — verified rendering (`LEN=66100`).
4. **Admin Search PDO Crashes (`admin/pages/products.php`, `orders.php`, `emails.php`, `customers.php`):** Replaced mixed positional `?` and named `:lim`/`:off` PDO placeholders with positional `LIMIT ? OFFSET ?` — all 4 admin search queries verified live under PHP 7.4.33.
5. **Categories Page Empty Hero Card (`pages/categories.php`):** Filtered out 3 empty categories with `0` active products and fixed uploaded image URL resolution via `gwImgUrl()`.
6. **Product Detail Media Resolution (`pages/product.php`):** Updated `imgUrl()` and `vidUrl()` to use `gwImgUrl()` / `gwVidUrl()` and added `?material=` pre-selection support.

---

## H. Database Changes

**No database schema or data modifications were required or executed.**  
All existing tables, columns, foreign keys, indexes, product records, user accounts, orders, and uploaded assets in `graywalls_db` were preserved intact.

---

## I. Testing Results

| Test | Result | Evidence |
|---|---|---|
| PHP 7.4 syntax lint (all project PHP files) | **PASS** | Ran `/Applications/MAMP/bin/php/php7.4.33/bin/php -l` across all non-vendor `.php` files: `0` syntax errors (previously 2 parse errors in `admin/pages/announcements.php` and `admin/tracking/test.php`). |
| Inline JS syntax check (14 storefront/auth pages) | **PASS** | Extracted and checked all inline `<script>` blocks via `node --check` from live HTTP 200 responses: `0` JS syntax errors across all 14 pages. |
| Products filtering (category, material, color, room, min/max price, sort, empty, invalid/SQLi) | **PASS** | Verified via live JSON API (`13/13` assertions passed) and live browser (`1280x800`): `marble` -> `2`, `marble+kids` -> `4`, `vinyl` -> `12`, `green` -> `3`, `690..750` -> `7`, `price-asc` -> ascending `[250..850]`, SQLi payload -> `0` safely; `0` console errors. |
| Combined filters & multi-select | **PASS** | Live API (`nature+green+bedroom+nw+600..700+sale` -> `2`: `Forest Calm`, `Misty Pines`) and live browser (`Green + Bedroom + Price: Low to High` -> `2`: `Misty Pines 640`, `Forest Calm 690`, URL `?color=green&room=bedroom&sort=price-asc`). |
| Products pagination & Reset All | **PASS** | Live browser & API: Page 1 shows `9` of `13`, Page 2 shows `4` (`0` overlap, URL `?page=2`), changing filter resets to Page 1, `#gwDesktopReset` restores `13` total (`9` on Page 1). |
| Navigation dropdown (desktop hover, click toggle, outside click, scroll shrink) | **PASS** | Live browser (`1280x800` on `index.php`): hovering `Collections` & `Products` kept menus closed (`isVisible=false`); clicking `Collections` opened `#gwMegaMenu`; clicking `Products` switched to `#gwProductsMegaMenu`; clicking outside closed it; scrolling 300px shrank header (`85px` -> `68px`). |
| Search results (English, partial, case/spaces, Arabic, Arabic normalization, material, special chars, empty, zero) | **PASS** | Live API (`11/11` assertions) & live browser (`search.php`): `forest` -> `1` (`Forest Calm`), `  FoReSt   CaLm  ` -> `1`, `رخام` -> `2` (`Calacatta Gold`, `Obsidian Vein`), `افق برونزي` -> `1`, `%_'"<script>` -> `0`, empty -> `13`, `0` console errors. |
| Search filtering & Clear All preserves query | **PASS** | Live browser (`search.php`): searched `wall` (`7 results`), applied `Nature & Botanical` + `Green` (`3 results`, input kept `wall`), clicked `#gwDesktopReset` -> restored `7 results` while `#gwSearchInput` preserved `wall`; category counts displayed `(4)`, `(3)`, `(2)`, `(2)`, `(1)`, `(1)`. |
| Search pagination & Clear Search | **PASS** | Live API (`q=wall`, p1=5, p2=2, 0 overlap) & live browser: `#gwClearSearch` cleared to `13 results` and closed `#gwOverlay`; clicking Page `2` loaded 4 items and updated URL to `?page=2`. |
| Cart regression | **PASS** | Live HTTP session test: `POST pages/products.php` (`action=add_to_cart`, `product_id=1`) returned `{"ok":true,"cart_count":1}`; `POST pages/cart.php` (`action=clear_cart`) returned `{"ok":true,"items":[]}`; `pages/cart.php` & `pages/checkout.php` HTTP 200 with 0 PHP/JS errors. |
| Wishlist regression | **PASS** | Live HTTP test: `GET api/wishlist.php?action=count` returned `{"ok":true,"authenticated":false,"count":0}`; `pages/wishlist.php` HTTP 200 with 0 PHP/JS errors; heart buttons render with synced state. |
| Admin regression (dashboard, search queries, PHP 7.4 pages) | **PASS** | Executed 8 authenticated PHP 7.4.33 runtime checks (`admin/index.php`, `products.php?search=forest`, `orders.php?search=GW`, `customers.php?search=amr`, `emails.php?search=gmail`, `announcements.php`, `advertisements.php`, `tracking/test.php`): `8/8 PASS`, valid HTML output, zero Fatal/PDO errors. |
| Responsive behavior (Desktop `1280x800` & Mobile `375x812`) | **PASS** | Live browser at `375x812` on `pages/products.php`: `#menuBtn` fits on-screen (`x=329, w=34`, right edge `363px <= 375px`), direct click toggles `#mobileMenu`, `#gwMobileCatsToggle` expands/collapses Collections submenu, `#gwToggleFilter` opens/closes bottom filter sheet cleanly; `0` console errors. *(Tablet viewport breakpoint shares the `<1024px` mobile bottom-sheet / menu CSS rules; tested directly at 375px and 1280px.)* |

---

## J. Final Project Status

### FIXED AND VERIFIED
- **Products Page Filtering, Multi-Select, Min/Max Price, Material Filter, Sorting, Pagination & URL Persistence** (`pages/products.php`, `includes/catalog_service.php`).
- **Navigation Bar Automatic Dropdown Opening Fix (Desktop Click-Controlled Mega-Menus + Mobile Touch Menu + 375px Header Fit + Cart/Search Drawers)** (`includes/navbar.php`, `includes/footer.php`).
- **Search Page Results Display, Database-Backed EN/AR Search, Search Filtering, Query-Preserving Filter Reset & Pagination** (`pages/search.php`, `includes/components/product-card.php`, `includes/catalog_service.php`).
- **Admin Dashboard PHP 7.4 Compatibility & Search PDO Parameter Fixes** (`admin/pages/announcements.php`, `admin/pages/advertisements.php`, `admin/tracking/test.php`, `admin/pages/products.php`, `admin/pages/orders.php`, `admin/pages/emails.php`, `admin/pages/customers.php`).
- **Categories Page Empty-Category Filtering & Product Media Path Resolution** (`pages/categories.php`, `pages/product.php`).

### FIXED BUT NOT FULLY VERIFIED
- None for core functional scope. *(Note: Authenticated customer Wishlist toggle write-flow and full Checkout order submission were not executed to avoid writing test user/order records into live `graywalls_db`, though guest/read endpoints and cart add/clear were verified live.)*

### NOT FIXED
- None among verified code bugs.

### NOT TESTED
- Interactive tablet-specific viewport (`768x1024`) in browser automation (shares the exact `@media (max-width: 1023px)` layout rules verified at `375x812`).
- Authenticated customer checkout order submission and admin write/delete CRUD mutations (intentionally skipped to preserve live database records per preservation rules).

### REQUIRES EXTERNAL CONFIGURATION
- **Missing Static Binary Assets:** `/Applications/MAMP/htdocs/Gray_Walls/fonts/`, `/logo/`, and `/assets/videos/` folders are absent from disk and return HTTP 404 when requested. Supplying the original brand font (`.woff2`), logo (`.svg`/`.png`), and promo video (`.mp4`) files into those directories will eliminate static asset 404s.
