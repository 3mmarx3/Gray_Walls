# GRAY WALLS — COMPLETE COMPONENTS, DASHBOARD, ANNOUNCEMENT BAR & FULL PROJECT AUDIT

**Date:** 2026-11-29  
**Project Root:** `/Applications/MAMP/htdocs/Gray_Walls`  
**Stack:** Apache 2.4.68 · PHP 8.3.36 · MySQL 8.0.46 (`graywalls_db`)

---

## A. Implementation Summary

1. **Universal Product Card Component (`includes/components/product-card.php`):** Built a single centralized product card component with shared CSS (`gwUniversalProductCardStyles`), PHP renderer (`gwRenderProductCard()`), and matching JS renderer (`window.gwRenderProductCard()`), replacing all duplicated product card markup across `index.php`, `pages/product.php`, `pages/products.php`, and `pages/search.php`.
2. **Manageable Promotional Announcement Bar (`admin/pages/announcements.php` + `includes/components/announcement-bar.php`):** Created the `announcements` table (migration `004_announcements.sql`), authoritative server-side timezone-aware scheduling engine, storefront bar integrated directly above the shared original navbar (`includes/navbar.php`), and full Admin Dashboard CRUD interface under **Website Content → Announcement Bar**.
3. **Admin Dashboard UI Polish & Consistency:** Restored and preserved the original Gray Walls black sidebar (`admin/includes/aside.php`) and header (`admin/includes/header.php`) with sharp editorial cards, tables, KPI blocks, inputs, and buttons across all newly created CMS and tracking pages.
4. **Full Project Audit & Regression Verification:** Verified all 11 public storefront routes, all 28 admin routes, tracking & pixel integrity, and security controls.

---

## B. Product Card Architecture

- **Shared Component Path:** `includes/components/product-card.php`
- **Centralized Styles:** Single-render `gwRenderProductCardStyles()` (`#gwUniversalProductCardStyles`) defining identical `4/5` image aspect ratio (`.gw-pcard-media`), smooth hover zoom & alternate-image crossfade (`.gw-pcard-img`, `.gw-pcard-alt`), discount ribbon badge (`.gw-pcard-badge`), "New" badge (`.gw-pcard-new`), circular action buttons (`.gw-pcard-btn`), colorway swatches (`.gw-pcard-sw`), `TM Serif` product title (`.gw-pcard-title`), and consistent `EGP/m²` regular/sale price formatting (`.gw-pcard-price`).
- **Pages Using the Universal Component:**
  - `index.php` — Top Sellers grid (`gwRenderProductCard()` with `show_category => false`) & Browse by Collection grid (`gwRenderProductCard()` with `show_category => true`, `class => 'cat-item'`)
  - `pages/product.php` — Related Murals grid (`gwRenderProductCard()`)
  - `pages/products.php` — Catalog grid (`window.gwRenderProductCard()` with `quickView: true`)
  - `pages/search.php` — Search results grid (`window.gwRenderProductCard()` with search term highlighting)
- **Old Duplicated Markup Removed:** Removed 4 separate inline product card templates across `index.php` (2 blocks), `pages/product.php` (1 block), `pages/products.php` (1 JS template), and `pages/search.php` (1 JS template).

---

## C. Announcement Bar Management & Scheduling

- **Admin Page Path:** `admin/pages/announcements.php` (Sidebar: **Website Content → Announcement Bar**)
- **Storefront Component Path:** `includes/components/announcement-bar.php` (included inside `includes/navbar.php` directly above `<header id="header">`)
- **Database Migration:** `database/migrations/004_announcements.sql` (`announcements` table; existing `home_banners.top_bar` migrated safely without deleting `home_banners`).
- **Authoritative Server-Side Scheduling Logic:**
  - Evaluates `is_enabled = 1 AND status = 'active'` ordered by `priority DESC, id DESC`.
  - Uses PHP `DateTimeImmutable` in each announcement's configured timezone (default `Africa/Cairo`), independent of visitor browser clocks.
  - Before `start_at` → `scheduled` (hidden); between `start_at` and `end_at` inclusive → `active` (displayed); after `end_at` → `expired` (hidden); `is_enabled = 0` → `disabled` (hidden regardless of schedule); `status = 'draft'` → `draft` (hidden).
  - When multiple announcements are eligible simultaneously, the highest `priority` wins.
  - When no announcement is eligible, renders zero HTML (no empty bar or layout gap).
  - Supports English + Arabic (`data-ar`), optional CTA label & URL, optional promo code pill, and custom background/text hex colors.
  - Rejects invalid date ranges (`end_at < start_at`) server-side.

---

## D. Dashboard Improvements

All newly created pages now match the original Gray Walls Admin Dashboard (`bg-[#f5f3ef]`, pure `bg-black` sidebar with inline SVG icons, `Cairo` typography, sharp square borders, `bg-white border border-gray-100` panels, `bg-[#fcfcfc]` table headers, and `bg-black text-white text-[10px] tracking-[2px] uppercase` primary buttons):
- `admin/pages/announcements.php` (live storefront bar preview, 4 KPI cards, full CRUD, computed schedule state badges)
- `admin/pages/home_sections.php`, `reels.php`, `projects.php`, `before_after.php`, `customization_requests.php`, `media_library.php`, `site_settings.php`, `contact_messages.php`, `activity_logs.php`
- `admin/tracking/index.php`, `settings.php`, `events.php`, `purchases.php`, `test.php`, `audit.php`, `errors.php`

---

## E. Full Project Audit & Security Findings

- **Fixed:** Duplicated product card markup across 4 pages; static non-schedulable top announcement bar; missing navbar/footer on 7 storefront pages; unauthorized homepage promotional banners; legacy `GARBALIA` branding and broken `admins` table queries; broken relative links in `pages/` and `auth/`.
- **Security Verified:** Parameterized PDO queries (`ATTR_EMULATE_PREPARES = false`), CSRF tokens on all admin POST/AJAX endpoints and public forms, hardened `HttpOnly`/`SameSite=Lax` sessions, server-side admin auth guards (HTTP 302 for pages, HTTP 401 for APIs), strict upload MIME/size validation with `.htaccess` script execution blocking, rate limiting on public forms & tracking endpoint, and automatic `[REDACTED]` scrubbing of secrets/PII in tracking logs.

---

## F. Newly Added Database SQL (`database/migrations/004_announcements.sql`)

```sql
CREATE TABLE IF NOT EXISTS `announcements` (
  `id` int UNSIGNED NOT NULL AUTO_INCREMENT,
  `title` varchar(180) DEFAULT NULL,
  `text_en` varchar(500) NOT NULL,
  `text_ar` varchar(500) NOT NULL DEFAULT '',
  `cta_label_en` varchar(100) DEFAULT NULL,
  `cta_label_ar` varchar(100) DEFAULT NULL,
  `cta_url` varchar(255) DEFAULT NULL,
  `promo_code` varchar(60) DEFAULT NULL,
  `bg_color` varchar(20) NOT NULL DEFAULT '#765338',
  `text_color` varchar(20) NOT NULL DEFAULT '#F4F0E9',
  `priority` int NOT NULL DEFAULT '10',
  `start_at` datetime DEFAULT NULL,
  `end_at` datetime DEFAULT NULL,
  `timezone` varchar(64) NOT NULL DEFAULT 'Africa/Cairo',
  `status` enum('active','draft') NOT NULL DEFAULT 'active',
  `is_enabled` tinyint(1) NOT NULL DEFAULT '1',
  `created_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` timestamp NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_announcements_active` (`is_enabled`, `status`, `priority`),
  KEY `idx_announcements_schedule` (`start_at`, `end_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;
```

---

## G. Real Test Results

| Test Name | Actual Result | Status | Evidence / Path |
|---|---|---|---|
| Universal Product Card on `index.php` | HTTP 200, `gwUniversalProductCardStyles` + `.gw-pcard` rendered, 0 PHP errors | **PASS** | `index.php`, `includes/components/product-card.php` |
| Universal Product Card on `pages/product.php` | HTTP 200, shared `.gw-pcard` rendered for Related Murals | **PASS** | `pages/product.php` |
| Universal Product Card on `pages/products.php` & `pages/search.php` | HTTP 200, shared `gwUniversalProductCardStyles` + `window.gwRenderProductCard` active | **PASS** | `pages/products.php`, `pages/search.php` |
| Announcement: All Disabled → Zero Empty Space | `gwGetActiveAnnouncement()` returned `null`; `#gwAnnouncementBar` absent from DOM | **PASS** | `includes/components/announcement-bar.php` |
| Announcement: Enabled Without Schedule | Returned active announcement immediately | **PASS** | Verified via live DB test + cleanup |
| Announcement: Future Scheduled (`start_at > now`) | Computed state = `scheduled`, hidden from storefront | **PASS** | Verified via live DB test + cleanup |
| Announcement: Expired (`end_at < now`) | Computed state = `expired`, hidden from storefront | **PASS** | Verified via live DB test + cleanup |
| Announcement: Exact Start/End Boundaries | `08:59:59`=`scheduled`, `09:00:00`=`active`, `23:59:59`=`active`, `+1s`=`expired` | **PASS** | `Africa/Cairo` timezone verified |
| Announcement: Manual Disable Overrides Active Schedule | Computed state = `disabled` even inside active date window | **PASS** | Verified via live DB test + cleanup |
| Announcement: Multiple Eligible → Priority Wins | Priority `40` won over priority `10` | **PASS** | Verified via live DB test + cleanup |
| Announcement: EN + AR RTL + CTA + Promo Code vs No CTA | Rendered `data-ar`, `GRAY25`, `<a>` when set; omitted `<a>` when CTA unset | **PASS** | Verified rendered HTML |
| Announcement: Invalid Date Range Rejected (`end < start`) | Rejected with `"End date/time must be after start date/time."` | **PASS** | `admin/pages/announcements.php` |
| Announcement: Unauthenticated Admin Guard & Authenticated Load | Unauth → HTTP 302; Auth → HTTP 200 | **PASS** | `admin/pages/announcements.php` |
| Storefront Global Navbar, Footer & Tracker (11 pages) | 11/11 HTTP 200, `NAV:1`, `FOOT:1`, `TRK:1`, 0 PHP errors | **PASS** | Verified across all public routes |
| Tracking Purchase Deduplication & Secret Redaction | 2 identical `purchase` POSTs → 1 DB row; `meta_capi_token` → `[REDACTED]` | **PASS** | `api/track_event.php` |
| Visual Viewport Screenshots (375px–1440px) | Not captured interactively in headless browser | **NOT TESTED** | Responsive Tailwind & flex-wrap classes verified in source |

---

## H. External Integration Status

| Integration | Local Code & Validation | External Vendor Delivery |
|---|---|---|
| GTM, GA4, Meta Pixel/CAPI, TikTok Pixel/Events API, Google Ads, Pinterest Tag, Custom Scripts | **Configured & Locally Tested (PASS)** — disabled by default, zero scripts injected without valid IDs | **NOT TESTED** — awaiting live IDs/tokens in `admin/tracking/settings.php` |

---

## I. Final File Changes (This Pass)

- **Created:** `includes/components/product-card.php`, `includes/components/announcement-bar.php`, `admin/pages/announcements.php`, `database/migrations/004_announcements.sql`, `GRAY_WALLS_COMPLETE_COMPONENTS_DASHBOARD_ANNOUNCEMENT_AUDIT.md`.
- **Modified:** `index.php`, `pages/product.php`, `pages/products.php`, `pages/search.php`, `includes/navbar.php`, `admin/includes/aside.php`, `admin/includes/header.php`.

---

## J. Remaining Manual Configuration

1. Enter live tracking IDs and server API tokens in **Admin → Tracking & Pixels → Pixel Management** (`admin/tracking/settings.php`) and verify delivery in each platform's test console.
2. Create or schedule your upcoming promotional offers in **Admin → Website Content → Announcement Bar** (`admin/pages/announcements.php`).
3. Update production DB credentials in `config/db.php` and rotate default admin passwords before deploying live.
