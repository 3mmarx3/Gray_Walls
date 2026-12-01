# Gray Walls — Independent Security Validation Report

## 1. Validation Scope & Methodology

This independent validation audited `/Applications/MAMP/htdocs/Gray_Walls` directly against source code, live MySQL (`graywalls_db`), live HTTP responses (`http://localhost:8888/Gray_Walls/`), and isolated customer/admin test sessions—without relying on claims from prior reports.

All 59 non-vendor PHP files under `admin/` (50 directly reachable endpoints + 9 helper/auth/config files), all public storefront/auth/API routes, `uploads/` directories, `.htaccess` files, and `admin/pages/composer.lock` were independently inspected and tested.

---

## 2. Independent Verification of Prior Security Fixes

| Prior Finding | Independent Live Result |
| --- | --- |
| `FIND-001` (`admin/create_admin.php` removed) | **CONFIRMED** — File absent; `GET /admin/create_admin.php` returns HTTP `404`. |
| `FIND-002` (`pages/order_receipt.php` IDOR) | **CONFIRMED** — Unauthenticated and cross-customer (Customer B) requests return HTTP `403`; legitimate owner (Customer A) returns HTTP `200`. |
| `FIND-003` & `FIND-004` (Auth rate limit & CSRF) | **CONFIRMED** — Missing CSRF on `auth/login.php`, `auth/register.php`, `api/custom_wall_cart.php` returns HTTP `403`; all 3 DB users use 60-char `$2y$` bcrypt hashes; plaintext fallback removed. |
| `FIND-005` (Upload directory protection) | **PARTIAL → NOW FIXED** — `uploads/` directory listing was blocked (`403`), **but** individual customer payment receipts under `uploads/receipts/rcpt_*.png` were still directly accessible by URL (`IND-FIND-001`, fixed below). |
| `FIND-006` (`display_errors` off) | **CONFIRMED** — `index.php` sets `display_errors = 0`, `log_errors = 1`. |
| `FIND-007` (Headers & sensitive paths) | **CONFIRMED (HTTP Localhost)** — All 9 sensitive paths return `403`; `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, and `CSP` (`frame-ancestors 'self'; base-uri 'self'; object-src 'none';`) emitted via `includes/session.php`. Note: CSP does **not** restrict `script-src` (inline scripts remain allowed). |
| `FIND-008` (Hardened session cookies) | **PARTIAL → NOW FIXED** — Storefront/auth/admin login were hardened, **but** 16 admin pages (`admin/index.php` + 15 `admin/pages/*.php`) still called bare `session_start()` (`IND-FIND-003`, fixed below). |
| `FIND-009` (`Cache-Control: no-store`) | **CONFIRMED & EXTENDED** — Extended to `admin/index.php`, all 15 newly hardened admin pages, and `api/receipt.php`. |

---

## 3. New Vulnerabilities Discovered & Remediated

### `IND-FIND-001` [HIGH] — Direct Public URL Access to Customer Payment Receipts (`uploads/receipts/*`)
- **Root Cause:** `uploads/.htaccess` disabled directory listing and script execution, but allowed direct HTTP downloads of `.jpg`, `.png`, `.webp`, and `.pdf` customer transfer receipts inside `uploads/receipts/`.
- **Fix Applied:**
  1. Created [`uploads/receipts/.htaccess`](uploads/receipts/.htaccess) denying all direct HTTP access (`Require all denied` / `Deny from all`).
  2. Created authenticated download proxy [`api/receipt.php`](api/receipt.php) enforcing strict ownership (`admin`/`super_admin`, matching `session_id`, `$_SESSION['gw_owned_orders']`, or logged-in customer email), `realpath()` containment inside `uploads/receipts/`, `finfo` MIME allowlist (`image/jpeg`, `image/png`, `image/webp`, `application/pdf`), and `Cache-Control: no-store, private`.
  3. Updated [`pages/order_receipt.php`](pages/order_receipt.php), [`admin/pages/order_details.php`](admin/pages/order_details.php), [`admin/pages/admin_payments.php`](admin/pages/admin_payments.php), and [`auth/profile.php`](auth/profile.php) to serve receipts exclusively through `api/receipt.php?order=...`.
- **Live Test Evidence:**
  - `GET /uploads/receipts/rcpt_*.png` → **HTTP `403`**
  - Unauthenticated `GET /api/receipt.php?order=<orderA>` → **HTTP `403`**
  - Cross-customer (Customer B) `GET /api/receipt.php?order=<orderA>` → **HTTP `403`**
  - Legitimate owner (Customer A) `GET /api/receipt.php?order=<orderA>` → **HTTP `200`** (`Content-Type: image/png`, `Cache-Control: no-store`)

### `IND-FIND-002` [MEDIUM] — Missing CSRF on `admin/api/tracking_api.php` (`process_queue`) & Raw Exception Exposure
- **Root Cause:** `case 'process_queue':` accepted POST requests without `pommy_require_csrf()`, and the global `catch (Throwable $e)` returned raw `$e->getMessage()` in JSON responses.
- **Fix Applied:** Added `pommy_require_csrf('POST', true)` to `process_queue` and replaced raw exception text with `'Internal server error'`.

### `IND-FIND-003` [MEDIUM] — 16 Admin Pages Bypassing Hardened Session Bootstrap
- **Root Cause:** `admin/index.php` and 15 `admin/pages/*.php` files called bare `session_start()` instead of `includes/session.php`, omitting `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `Cache-Control: no-store`, and HTTP security headers on direct entry. Additionally, `admin/index.php` checked only `role === 'admin'` (excluding `super_admin`).
- **Fix Applied:** Replaced bare `session_start()` with `includes/session.php` + `Cache-Control: no-store` across all 16 files and aligned `admin/index.php` to allow `['admin', 'super_admin']`.
- **Live Test Evidence:** `GET /admin/index.php` and `GET /admin/pages/orders.php` verified issuing `HttpOnly`, `SameSite=Lax`, and `Cache-Control: no-store`.

### `IND-FIND-004` [MEDIUM — Informational / Dependency] — PHP Runtime & Composer Dependency Version Mismatch
- **Root Cause:** `admin/pages/composer.lock` pins `phpoffice/phpspreadsheet 5.10.0` (requires PHP `^8.2`) and `psr/simple-cache 3.0.0` (requires PHP `>=8.0.0`), while local MAMP runs **PHP `7.4.33`** (EOL). `composer` CLI is not installed locally, so `composer audit` could not run offline.
- **Remediation Required:** Upgrade production runtime to PHP `8.2+` (recommended) or align `phpspreadsheet` to a PHP-compatible version, and run `composer audit` in CI before launch.

---

## 4. Actual Tests Executed & Pass/Fail Results

| Suite | Assertions | Passed | Failed | Scope |
| --- | --- | --- | --- | --- |
| PHP `7.4.33` Lint (21 touched files) | 21 | 21 | 0 | Syntax check across all new/modified PHP files |
| `test_independent_validation.php` | 15 | 15 | 0 | All 50 admin endpoints unauth (`302`/`401`), regular Customer B privilege escalation denied, direct receipt URL `403`, cross-customer IDOR `403`, owner receipt `200`, hardened admin session cookies |
| `test_security_suite.php` | 42 | 42 | 0 | Backdoor `404`, receipt IDOR `403`, CSRF `403`, HTTP headers, 9 sensitive paths `403`, upload rejection, SQLi/XSS probe, 10 storefront regression routes |
| `test_product_offers.php` | 72 | 72 | 0 | Square-meter pricing, all 4 offer scopes, caps, dates, non-stacking, checkout DB snapshots, immutability |
| `test_designer_meta_about.php` | 88 | 88 | 0 | Custom Designer dynamic pricing (`500`/`600`), offers integration, Meta Pixel/GTM/GA4 across all storefront pages, `Purchase` dedup + cancelled guard, About Us `404` |
| **TOTAL** | **238** | **238** | **0** | **100% pass, zero regressions, temporary test records cleaned** |

---

## 5. What Could Not Be Verified Locally

- **HTTPS / TLS & HSTS:** Local MAMP runs HTTP; `Secure` cookie flag and `Strict-Transport-Security` header must be verified on production HTTPS.
- **`composer audit`:** `composer` CLI is not installed on this local host.
- **Live Meta Events Manager CAPI Receipt:** No live Meta Pixel ID or CAPI access token was provided.
- **Live Payment Gateway Webhooks:** No online payment gateway is integrated yet (manual receipt transfer flow only).
