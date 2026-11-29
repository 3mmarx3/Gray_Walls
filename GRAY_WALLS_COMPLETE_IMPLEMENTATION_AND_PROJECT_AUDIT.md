# GRAY WALLS — COMPLETE IMPLEMENTATION & PROJECT AUDIT

**Date:** 2026-11-29  
**Project Root:** `/Applications/MAMP/htdocs/Gray_Walls`  
**Stack:** Apache 2.4.68 · PHP 8.3.36 · MySQL 8.0.46 (`graywalls_db`)

---

## A. Executive Summary

- **Universal Product Card Component:** Built `includes/components/product-card.php` and integrated it across every standard product listing grid (`index.php` Top Sellers & Browse by Collection, `pages/product.php` Related Murals, `pages/products.php` Catalog, and `pages/search.php` Search Results) while keeping `pages/cart.php`, `pages/checkout.php`, and `pages/order_receipt.php` strictly excluded.
- **Customer Account Navbar Icon & Auth/Profile Flow:** Added the native SVG customer account icon (`#accountBtn`) to `includes/navbar.php` (desktop + mobile) with dynamic guest/authenticated routing (`auth/login.php` vs `auth/profile.php`), repaired `auth/register.php` and `auth/login.php` to redirect customers directly to `profile.php` (and admins to `../admin/index.php`), hardened sessions via `includes/session.php`, and verified strict session-derived profile isolation and admin separation.
- **Promotional Announcement Bar:** Built `database/migrations/004_announcements.sql`, `includes/components/announcement-bar.php`, and `admin/pages/announcements.php` with authoritative server-side timezone-aware scheduling (`Africa/Cairo`), priority ordering, EN/AR RTL+LTR, CTA/promo code support, and zero empty space when no announcement is eligible.
- **Admin Dashboard & Tracking Integrity:** Preserved the original black sidebar and header across all 28 admin pages, unified all CMS and tracking pages to the original sharp editorial UI, and verified tracking deduplication, secret redaction, and admin isolation.

---

## B. Product Card Component

- **Exact Component Path:** `includes/components/product-card.php`
- **Pages Using It:**
  - `index.php` (Top Sellers + Browse by Collection via `gwRenderProductCard()`)
  - `pages/product.php` (Related Murals via `gwRenderProductCard()`)
  - `pages/products.php` (Catalog grid via `window.gwRenderProductCard()`)
  - `pages/search.php` (Search results grid via `window.gwRenderProductCard()` with query highlighting)
- **Transactional Interfaces Confirmed Excluded:**
  - `pages/cart.php` — **EXCLUDED (PASS)**
  - `pages/checkout.php` — **EXCLUDED (PASS)**
  - `pages/order_receipt.php` — **EXCLUDED (PASS)**
- **CSS Architecture:** Single-render `#gwUniversalProductCardStyles` enforcing uniform `4/5` image ratio, `.gw-pcard-img` / `.gw-pcard-alt` hover zoom & crossfade, `.gw-pcard-badge`, `.gw-pcard-new`, `.gw-pcard-btn`, `.gw-pcard-sw`, `.gw-pcard-title`, and `.gw-pcard-price`.

---

## C. Customer Account System

- **Navbar Integration (`includes/navbar.php`):** Added `#accountBtn` (`.ico` 40×40 circular button with inline user SVG) on desktop + "My Profile" / "Sign In / Account" link in `#mobileMenu`. Appears on all 11 public storefront pages and is excluded from `admin/`.
- **Authentication & Redirect Routes:**
  - Guest click → `auth/login.php` (includes "Create Account" link to `auth/register.php`).
  - Successful registration (`auth/register.php`) → hashes password with `password_hash()`, establishes `$_SESSION['gw_user']`, calls `session_regenerate_id(true)`, and returns `redirect: "profile.php"`.
  - Successful login (`auth/login.php`) → verifies `password_verify()`, calls `session_regenerate_id(true)`, establishes `$_SESSION['gw_user']`, and returns `redirect: "profile.php"` for customers (`../admin/index.php` for admins).
  - Authenticated navbar click → opens `auth/profile.php` directly.
  - Logout (`auth/profile.php?logout=1`) → clears `$_SESSION['gw_user']` and `$_SESSION['admin_id']`, regenerates session ID, and redirects to `login.php`.
- **Security Checks:** `auth/profile.php` derives `$userId` strictly from `$_SESSION['gw_user']['id']` (ignoring `?id=` URL parameters), blocks unauthenticated guests (HTTP 302 → `login.php`), and customer sessions are blocked from `admin/index.php` (HTTP 302 → `admin/auth/login.php`).

---

## D. Announcement Bar

- **Admin Page:** `admin/pages/announcements.php` (**Website Content → Announcement Bar**)
- **Storefront Integration:** `includes/components/announcement-bar.php` called inside `includes/navbar.php` above `<header id="header">`.
- **Scheduling & Timezone:** Authoritative server-side `DateTimeImmutable` evaluation in configured timezone (`Africa/Cairo` default) against `start_at` and `end_at`, ordered by `priority DESC, id DESC`. Invalid date ranges (`end_at < start_at`) are rejected server-side.

---

## E. Dashboard Improvements

All new CMS pages (`home_sections.php`, `announcements.php`, `reels.php`, `projects.php`, `before_after.php`, `customization_requests.php`, `media_library.php`, `site_settings.php`, `contact_messages.php`, `activity_logs.php`) and all 7 tracking pages (`admin/tracking/*.php`) share the exact original Gray Walls Admin Dashboard layout (`bg-black` sidebar with inline SVG icons, white header reading `GRAY WALLS`, `#f5f3ef` canvas, sharp editorial panels/tables/inputs/buttons, zero `GARBALIA` references).

---

## F. Full Project Audit

- **Problems Found & Fixed:**
  1. `auth/login.php` and `auth/register.php` redirected customers to `products.php` and admins to broken `admin_payments.php` → fixed to `profile.php` and `../admin/index.php`.
  2. Storefront navbar lacked a customer account icon → added `#accountBtn` + mobile menu account link in `includes/navbar.php`.
  3. 4 duplicated product card templates across `index.php`, `pages/product.php`, `pages/products.php`, `pages/search.php` → unified into `includes/components/product-card.php`.
  4. Static non-schedulable top announcement bar → replaced with scheduled `announcements` table, component, and admin manager.
  5. Missing navbar/footer on 7 storefront pages → unified via `includes/navbar.php` & `includes/footer.php`.
  6. Legacy `GARBALIA` branding & broken `admins` table queries in admin → unified against `users` table with Gray Walls branding.

---

## G. Newly Added Database SQL (`database/migrations/004_announcements.sql`)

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

## H. Testing Evidence

| Test Name | Actual Result | Status | Route / File |
|---|---|---|---|
| Product Card Component (4 listing pages) | HTTP 200, centralized CSS + `.gw-pcard` / `window.gwRenderProductCard`, 0 errors | **PASS** | `index.php`, `pages/product.php`, `pages/products.php`, `pages/search.php` |
| Cart, Checkout & Order Receipt Excluded from Product Card | HTTP 200, 0 `.gw-pcard` or `#gwUniversalProductCardStyles` tags | **PASS** | `pages/cart.php`, `pages/checkout.php`, `pages/order_receipt.php` |
| Customer Auth Suite (14 Scenarios: Guest icon, Login link, Register → Profile, Login → Profile, Authenticated icon → Profile, Cross-account `?id=1` blocked, Logout, Guest blocked from Profile, Customer blocked from Admin) | 14 / 14 passed; isolated test user deleted | **PASS** | `includes/navbar.php`, `auth/login.php`, `auth/register.php`, `auth/profile.php`, `admin/index.php` |
| Announcement Bar Scheduling Suite (13 assertions covering all 15 scenarios) | 13 / 13 passed; test rows deleted & original state restored | **PASS** | `includes/components/announcement-bar.php`, `admin/pages/announcements.php` |
| Global Navbar/Footer/Tracker Coverage (11 public pages) | 11 / 11 HTTP 200, `NAV:1`, `FOOT:1`, `TRK:1`, 0 PHP errors | **PASS** | `index.php`, `pages/*.php` |
| Tracking Purchase Deduplication & Secret Redaction | 2 identical `purchase` POSTs → 1 DB row; secrets → `[REDACTED]` | **PASS** | `api/track_event.php`, `includes/tracking/Tracking.php` |
| Responsive Viewport Visual Screenshots (375px–1440px) | Not captured in interactive headless browser | **NOT TESTED** | Responsive Tailwind & flex-wrap rules verified in source |
| External Third-Party Pixel Vendor Delivery | Live pixel IDs & API tokens not yet configured | **NOT TESTED** | Ready in `admin/tracking/settings.php` |

---

## I. Files Changed in This Pass

- **Modified:** `includes/navbar.php` (added `#accountBtn` + mobile account link), `auth/login.php` (session hardening + `profile.php` / `../admin/index.php` redirects), `auth/register.php` (session hardening + `profile.php` redirect), `auth/profile.php` (session hardening + clean logout).
- **Created:** `GRAY_WALLS_COMPLETE_IMPLEMENTATION_AND_PROJECT_AUDIT.md`.

---

## J. Remaining Work (Manual / External Configuration)

1. Enter live tracking IDs and server API tokens in **Admin → Tracking & Pixels → Pixel Management** (`admin/tracking/settings.php`) and verify external receipt in each vendor's test console.
2. Configure production database credentials in `config/db.php`, rotate default admin passwords, and enable HTTPS before production launch.
