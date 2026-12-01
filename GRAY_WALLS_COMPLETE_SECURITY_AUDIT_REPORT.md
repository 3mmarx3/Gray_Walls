# Gray Walls — Complete Security Audit, Vulnerability Remediation & Production Hardening Report

## 1. Executive Summary

A full-project security audit, vulnerability remediation, and production hardening pass was conducted on `/Applications/MAMP/htdocs/Gray_Walls` (PHP `7.4.33`, MySQL `8.0.46`, Apache/MAMP).

**Overall Security Status:** **Secure with remaining conditions**

All confirmed code-level Critical, High, Medium, and Low vulnerabilities discovered in this audit have been remediated and verified locally (`202/202` automated security & regression checks passing, zero regressions across Storefront, Custom Wall Designer, Product Offers, Cart, Checkout, Receipts, Tracking, and Admin Dashboard). Remaining conditions are hosting/production-environment controls (HTTPS/TLS termination, least-privilege production DB account, rotating local dev admin passwords, and optional authenticated proxy for `uploads/receipts/`).

---

## 2. Overall Security Assessment

- **Critical vulnerabilities found:** 1 (1 fixed)
- **High vulnerabilities found:** 4 (4 fixed)
- **Medium vulnerabilities found:** 3 (3 fixed)
- **Low vulnerabilities found:** 1 (1 fixed)
- **Total confirmed vulnerabilities fixed:** 9 / 9

---

## 3. Project Architecture & Scope Inspected

- **Total non-vendor PHP files inspected/scanned:** 102
- **Subsystems audited:**
  - Public storefront (`index.php`, `pages/*.php`, `includes/components/*.php`)
  - Authentication & user accounts (`auth/login.php`, `auth/register.php`, `auth/profile.php`, `admin/auth/login.php`, `admin/auth/logout.php`, `includes/session.php`)
  - Admin dashboard & permissions (`admin/index.php`, `admin/pages/*.php`, `admin/includes/page_access.php`, `admin/includes/csrf_helper.php`, `admin/includes/upload_helper.php`, `admin/api/tracking_api.php`, `admin/create_admin.php`)
  - Ecommerce & pricing (`includes/offer_service.php`, `includes/custom_design_service.php`, `includes/coupon_service.php`, `pages/cart.php`, `pages/checkout.php`, `pages/order_receipt.php`)
  - APIs (`api/custom_wall_cart.php`, `api/track_event.php`, `api/wishlist.php`, `admin/api/tracking_api.php`)
  - Tracking & Pixels (`includes/tracking/Tracking.php`, `includes/tracking/AuditService.php`, `includes/tracking/DiagnosticService.php`, `admin/tracking/*.php`)
  - Server & upload configuration (`.htaccess`, `uploads/`, `admin/pages/composer.json`, `config/`, `database/migrations/`)

---

## 4. Vulnerabilities Identified, Root Causes & Fixes Implemented

Full per-finding metadata is maintained in [`GRAY_WALLS_SECURITY_FINDINGS.md`](GRAY_WALLS_SECURITY_FINDINGS.md). Summary:

1. **`FIND-001` [CRITICAL] — Unauthenticated Admin Backdoor (`admin/create_admin.php`):**
   - *Root Cause:* Legacy setup script left inside `/admin/` reset `admin@graywalls.com` to a hardcoded password on any unauthenticated `GET` request.
   - *Fix:* Backed up outside web root and permanently removed `admin/create_admin.php` (verified `HTTP 404`).
2. **`FIND-002` [HIGH] — Customer Order Receipt IDOR (`pages/order_receipt.php`):**
   - *Root Cause:* `GET ?order=GW-...` loaded any order without verifying session, customer account, or admin ownership, exposing PII (name, phone, email, address) and uploaded payment receipts.
   - *Fix:* Added strict server-side ownership validation (`session_id`, `$_SESSION['gw_owned_orders']`, logged-in user email match, or authenticated admin) returning `HTTP 403` otherwise; recorded placed order numbers in `$_SESSION['gw_owned_orders']` in `pages/checkout.php`.
3. **`FIND-003` [HIGH] — Missing/Bypassable Brute-Force Rate Limiting (`auth/login.php`, `auth/register.php`, `admin/auth/login.php`):**
   - *Root Cause:* Customer login/registration had zero rate limiting; admin login relied solely on `$_SESSION['gw_admin_attempts']` (bypassable by clearing cookies) and included a legacy plaintext password comparison fallback.
   - *Fix:* Enforced IP+account-backed `gwRateLimit()` on `auth/login.php` (10/15m), `auth/register.php` (10/hr), and `admin/auth/login.php` (5/15m), and removed the plaintext password comparison fallback after verifying all DB users use 60-character `$2y$` bcrypt hashes.
4. **`FIND-004` [HIGH] — Missing CSRF Protection on Account Forms (`auth/profile.php`, `auth/login.php`, `auth/register.php`):**
   - *Root Cause:* `POST action=update_profile`, `login`, and `register` did not validate CSRF tokens.
   - *Fix:* Added `gwCsrfToken()` + `gwVerifyCsrf()` server-side checks returning `HTTP 403` on missing/invalid tokens.
5. **`FIND-005` [HIGH] — Unprotected Upload Directories & Legacy Upload Handler (`uploads/`, `admin/includes/upload_helper.php`, `index.php`):**
   - *Root Cause:* `uploads/` and `uploads/receipts/` lacked `.htaccess` script-execution and directory-listing blocks; `index.php` legacy calculator upload did not enforce max size or `getimagesize()`.
   - *Fix:* Created hardened `uploads/.htaccess` and updated `uploads/custom/.htaccess` + `pommy_protect_upload_directory()` (`Options -Indexes`, Apache 2.4+2.2 `<FilesMatch>` blocking `.php`/`.phtml`/`.phar`/`.html`/`.htm`/`.svg`/scripts, `nosniff`), and added `10MB` size cap + `getimagesize()` validation in `index.php`.
6. **`FIND-006` [MEDIUM] — Error Display Enabled (`index.php`):**
   - *Root Cause:* `ini_set('display_errors', '1')` and `display_startup_errors` exposed stack traces and server paths.
   - *Fix:* Disabled `display_errors` and `display_startup_errors`, enabled `log_errors = '1'`.
7. **`FIND-007` [MEDIUM] — Missing Security Headers & Exposed Sensitive Paths (`.htaccess`, `includes/session.php`):**
   - *Root Cause:* Root `.htaccess` lacked `Options -Indexes`, sensitive directory/file blocks (`config/`, `database/`, `.git/`, `.vscode/`, `composer.json`, `composer.lock`, `*.md`, `*.bak`), and HTTP security headers (`mod_headers` is also off in local MAMP).
   - *Fix:* Hardened `.htaccess` and added PHP-level security headers in `includes/session.php` (`X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy: strict-origin-when-cross-origin`, `Permissions-Policy`, `Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none';`, conditional `HSTS` on HTTPS, and `header_remove('X-Powered-By')`).
8. **`FIND-008` [MEDIUM] — Raw `session_start()` Bypassing Cookie Hardening (`index.php`, `admin/auth/login.php`, `pages/cart.php`, `pages/checkout.php`, `pages/order_receipt.php`):**
   - *Root Cause:* Entry scripts called bare `session_start()` before loading `includes/session.php`, omitting `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, and `Secure` flags.
   - *Fix:* Replaced bare `session_start()` calls with `includes/session.php` / `includes/bootstrap.php`.
9. **`FIND-009` [LOW] — Missing `Cache-Control: no-store` on Sensitive Pages:**
   - *Fix:* Added `Cache-Control: no-store, no-cache, must-revalidate, private` and `Pragma: no-cache` on `admin/includes/page_access.php`, `admin/auth/login.php`, `auth/login.php`, `auth/register.php`, `auth/profile.php`, `pages/checkout.php`, and `pages/order_receipt.php`, and hardened `auth/profile.php?logout` to clear the session cookie and destroy the session.

---

## 5. Files Modified, Created & Removed

- **Created:** `uploads/.htaccess`, `GRAY_WALLS_COMPLETE_SECURITY_AUDIT_REPORT.md`, `GRAY_WALLS_SECURITY_FINDINGS.md`, `GRAY_WALLS_PRODUCTION_SECURITY_CHECKLIST.md`
- **Modified:** `.htaccess`, `uploads/custom/.htaccess`, `includes/session.php`, `index.php`, `auth/login.php`, `auth/register.php`, `auth/profile.php`, `admin/auth/login.php`, `admin/includes/page_access.php`, `admin/includes/upload_helper.php`, `pages/cart.php`, `pages/checkout.php`, `pages/order_receipt.php`
- **Removed:** `admin/create_admin.php` (backed up outside web root)

---

## 6. Domain-by-Domain Audit Findings

- **Database & SQL Injection:** 0 unsafe dynamic SQL concatenations with request inputs found across 102 PHP files; PDO prepared statements used consistently. Local MAMP uses `root` DB account — production MUST use a dedicated least-privilege DB user.
- **Authentication & Sessions:** All users in `users` use bcrypt (`$2y$`, length 60). Session fixation prevented (`session_regenerate_id(true)` on login/registration), `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, and HTTPS `Secure` flag enforced centrally via `includes/session.php`. Password reset workflow is not currently implemented in the project.
- **Admin Authorization:** All admin pages and `admin/api/tracking_api.php` enforce `pommy_require_page_access()` / admin role checks; unauthenticated requests redirect (`302`) or return `401` JSON.
- **XSS & CSRF:** Contextual escaping (`e()` / `htmlspecialchars(..., ENT_QUOTES, 'UTF-8')` and `escHtml()` in JS) verified; reflected XSS probe on `pages/search.php` escaped cleanly. CSRF enforced across admin forms, custom wall API, and now customer login, registration, and profile updates.
- **File Uploads:** `pommy_secure_upload_image()` enforces extension allowlist, `finfo` MIME validation, `getimagesize()`, random filenames, `10MB` limit, and `.htaccess` directory protection. Tested rejecting `.php` and PHP disguised as `.jpg`.
- **Payment, Cart & Checkout:** Server-side recalculation verified for product prices, Custom Wall Designer DB rate (`500/600 EGP/m²`), safety margins, offers, coupons, and immutable order snapshots. Payment relies on manual transfer receipt upload + admin review (no live payment-gateway webhooks configured yet).
- **Tracking Security:** `meta_capi_token` and all `SECRET_KEYS` remain strictly server-side (`0` secrets exposed in frontend HTML). `api/track_event.php` enforces rate limiting, server-side `Purchase` deduplication, cancelled/failed order rejection, and authoritative DB `orders.grand_total`.
- **Dependencies:** `admin/pages/composer.json` requires `phpoffice/phpspreadsheet: ^5.10`. Run `composer audit` in production CI prior to release.

---

## 7. Security Tests Executed & Actual Results

- **PHP `7.4.33` Lint:** All modified PHP files passed (`0` errors).
- **Security Verification Suite (`test_security_suite.php`):** **42 / 42 PASSED** (backdoor 404, receipt IDOR 403, admin auth 302/401, CSRF 403s, `HttpOnly` + `SameSite=Lax`, all 5 HTTP security headers, `no-store` cache headers, 9 blocked sensitive paths returning 403, `.php` & disguised `.jpg` upload rejection, SQLi/XSS search probe safe, 10 storefront regression routes returning 200 with 0 PHP errors).
- **Product Offers & Checkout Regression Suite (`test_product_offers.php`):** **72 / 72 PASSED**.
- **Custom Designer Pricing, Meta Pixel & About Us Regression Suite (`test_designer_meta_about.php`):** **88 / 88 PASSED**.
- **Total:** **202 / 202 PASSED**, **0 FAILED**.
- **Not Executed:** Live HTTPS/TLS HSTS check (local MAMP runs HTTP), live Meta Events Manager CAPI receipt check (no production credentials), live `composer audit` against Packagist advisories, and live payment gateway webhook signature verification (no gateway integrated).

---

## 8. Remaining Risks & Production Recommendations

1. Enforce HTTPS/TLS at the production web server / CDN so `Secure` cookies and `Strict-Transport-Security` activate automatically.
2. Replace local MAMP `root` MySQL credentials with a least-privilege production DB user (`SELECT, INSERT, UPDATE, DELETE` only) and store credentials outside the web root or in server environment variables.
3. Rotate all admin passwords before production launch and ensure no default/dev accounts remain active.
4. Consider moving `uploads/receipts/` outside the public web root behind an authenticated PHP download endpoint so direct receipt filenames cannot be fetched without session/admin authentication.
5. Enable Apache `mod_headers` on production so static assets also receive `.htaccess` security headers, and configure a stricter nonce-based CSP if inline scripts are later refactored into external files.
