# Gray Walls — Production Security Checklist

## 1. Completed in Code & Verified Locally

- [x] **Admin Backdoor Removed:** `admin/create_admin.php` deleted (`HTTP 404` verified).
- [x] **Order Receipt IDOR Closed:** `pages/order_receipt.php` enforces session/account/admin ownership (`HTTP 403` verified for unauthorized access).
- [x] **Session Cookie Hardening:** `includes/session.php` enforces `HttpOnly`, `SameSite=Lax`, `use_strict_mode=1`, `use_only_cookies=1`, and `Secure` on HTTPS across storefront, auth, checkout, and admin entry points.
- [x] **Authentication Brute-Force & CSRF Protection:** IP+account `gwRateLimit()` and CSRF token validation enforced on `auth/login.php`, `auth/register.php`, `auth/profile.php`, and `admin/auth/login.php`; legacy plaintext password fallback removed.
- [x] **Sensitive Cache Controls:** `Cache-Control: no-store, no-cache, must-revalidate, private` added to admin, auth, profile, checkout, and receipt pages.
- [x] **Upload Directory & Validator Hardening:** `uploads/.htaccess` and `uploads/custom/.htaccess` disable directory indexing and script/HTML/SVG execution; `pommy_secure_upload_image()` and `index.php` enforce MIME, `getimagesize()`, extension allowlist, random names, and `10MB` limit.
- [x] **HTTP Security Headers & Sensitive Path Blocks:** `.htaccess` and `includes/session.php` enforce `Options -Indexes`, block `config/`, `database/`, `.git/`, `.vscode/`, `.sql`, `.md`, `composer.json`, `composer.lock`, and emit `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, and `CSP` (`frame-ancestors 'self'`).
- [x] **Error Display Disabled:** `index.php` sets `display_errors = 0` and `log_errors = 1`.
- [x] **Authoritative Ecommerce Pricing & Tracking Security:** Server-side calculation enforced for Custom Wall Designer pricing, Product Offers, Coupons, Cart, and Checkout; `meta_capi_token` never exposed to frontend HTML; `Purchase` deduplication and cancelled-order rejection enforced in `api/track_event.php`.

---

## 2. Requires Production Hosting / Environment Configuration

- [ ] **Enable HTTPS / TLS (Valid Certificate + HTTP→HTTPS Redirect):** Required so `Secure` session cookies and `Strict-Transport-Security` (`HSTS`) activate automatically.
- [ ] **Configure Least-Privilege Production MySQL Account:** Replace local MAMP `root` DB credentials with a dedicated production DB user granted only `SELECT, INSERT, UPDATE, DELETE` on `graywalls_db` (and store credentials via environment variables or outside web root).
- [ ] **Rotate Admin Credentials:** Change all dev/test admin passwords in `users` to strong unique production passwords.
- [ ] **PHP Runtime Configuration (`php.ini`):** Confirm `display_errors = Off`, `expose_php = Off`, `log_errors = On` pointing to a non-public log path, and `upload_max_filesize` / `post_max_size` sized appropriately (e.g. `12M`).
- [ ] **Apache / LiteSpeed Configuration:** Confirm `AllowOverride All` is enabled for `.htaccess` (or mirror `.htaccess` deny/header rules in the virtual host) and enable `mod_headers`.
- [ ] **Database Backups:** Schedule automated encrypted off-server MySQL backups stored outside the public web root.
- [ ] **Dependency Security Audit:** Run `composer audit` inside `admin/pages/` in CI/CD before production release.

---

## 3. Requires External Provider Verification

- [ ] **Meta Pixel & Conversions API:** Enter production Meta Pixel ID (and optional CAPI Access Token + Test Event Code) in `admin/tracking/settings.php`, then verify live receipt and deduplication in **Meta Events Manager → Test Events**.
- [ ] **GTM & GA4:** Enter production `GTM-XXXXXXX` / `G-XXXXXXXXXX` IDs in `admin/tracking/settings.php` and verify via Google Tag Assistant / GA4 DebugView.
- [ ] **Online Payment Gateway (If Added Later):** Implement server-side webhook signature verification, replay protection, and server-verified payment status before marking orders paid.

---

## 4. Not Implemented (Optional Future Hardening)

- [ ] **Authenticated Proxy for `uploads/receipts/`:** Moving uploaded customer transfer receipts outside the public web root and streaming them through an authenticated PHP endpoint.
- [ ] **Password Reset Flow:** Email-based single-use expiring password reset token workflow for customer accounts (not currently present in the application).
- [ ] **Strict Nonce-Based CSP:** Refactoring inline `<script>` / `<style>` blocks into external files or per-request nonces to tighten `script-src` beyond `frame-ancestors`/`base-uri`/`object-src`.
