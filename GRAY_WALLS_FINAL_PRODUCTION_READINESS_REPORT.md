# Gray Walls — Final Production Readiness Report

## 1. Final Production Readiness Verdict

**Verdict:** **READY FOR PRODUCTION WITH MANDATORY HOSTING/DEPLOYMENT CONDITIONS**

At the **application code level**, Gray Walls has been independently validated across all 50 admin endpoints, customer data boundaries, uploaded receipt privacy, session cookies, CSRF protection, upload validation, server-side square-meter pricing, Product Offers, Custom Wall Designer, Checkout/Orders, and Meta Pixel/GTM/GA4 tracking—passing **238 / 238** live security and regression checks with **0 failures**.

However, Gray Walls **MUST NOT** be exposed to public internet traffic until the mandatory production hosting conditions below are completed on the live server.

---

## 2. Summary of Verified Application Controls

- **Admin Boundary (50/50 endpoints):** Every admin page and API rejects unauthenticated and regular-customer (`role=customer`) access (`302`/`401`), enforces CSRF on all state-changing actions (including `admin/api/tracking_api.php` `process_queue`), and issues hardened `HttpOnly` + `SameSite=Lax` + `Cache-Control: no-store` headers.
- **Customer Data & Receipt Privacy:** Direct public URLs under `uploads/receipts/` are denied (`HTTP 403`). Receipts are served exclusively through [`api/receipt.php`](api/receipt.php) with strict ownership verification (`HTTP 403` for unauthenticated and cross-customer requests; `HTTP 200` for legitimate owner/admin) and `realpath()` path-traversal containment.
- **Ecommerce Integrity:** Product Offers (`includes/offer_service.php`), Custom Wall Designer DB pricing (`site_settings`), Coupons (`includes/coupon_service.php`), Cart, Checkout, and immutable order snapshots (`orders`, `order_items`) all recalculate authoritatively server-side and ignore browser-tampered values.
- **Tracking & Secret Isolation:** `meta_capi_token` and all tracking secrets never appear in frontend HTML/JS; `Purchase` events enforce order existence, non-cancelled status, authoritative DB `grand_total`, and browser/server `event_id` deduplication.

---

## 3. Mandatory Production-Only Configuration Requirements (Must Complete Before Go-Live)

1. **PHP Runtime Upgrade (`PHP 8.2+`):** Local MAMP runs EOL PHP `7.4.33`, while `admin/pages/composer.lock` already includes `phpoffice/phpspreadsheet 5.10.0` (`^8.2`). Deploy on supported PHP `8.2+` (or align `phpspreadsheet` to the production PHP version) and run `composer audit` in CI.
2. **HTTPS / TLS & HSTS Verification:** Provision a valid TLS certificate and force HTTP→HTTPS redirection so `Secure` session cookies and `Strict-Transport-Security` activate automatically, then verify both headers over live HTTPS.
3. **Least-Privilege Production Database Account:** Replace local MAMP `root` MySQL credentials with a dedicated production DB user granted only `SELECT, INSERT, UPDATE, DELETE` on `graywalls_db`, stored via environment variables or outside the web root.
4. **Admin Credential Rotation:** Rotate all local development admin passwords in `users` before opening the site to the public.
5. **Apache / LiteSpeed Configuration:** Confirm `AllowOverride All` (so root `.htaccess`, `uploads/.htaccess`, and `uploads/receipts/.htaccess` are enforced—verify `GET /uploads/receipts/<file>` returns `403` on production!) and enable `mod_headers`, `display_errors = Off`, and `expose_php = Off`.
6. **External Tracking Verification:** Enter real production Meta Pixel ID / GTM / GA4 IDs (and optional Meta CAPI Access Token) in `admin/tracking/settings.php` and confirm live event receipt and deduplication in Meta Events Manager Test Events.

---

## 4. Residual Risks (Accepted / Post-Launch Roadmap)

- **Effective CSP Policy:** Current CSP enforces `frame-ancestors 'self'; base-uri 'self'; object-src 'none';` (clickjacking and plugin protection) while permitting inline scripts required by Tailwind CDN and existing storefront templates. Refactoring inline scripts to external files/nonces is recommended for a future hardening phase.
- **Granular Admin RBAC:** `admin/includes/page_access.php` currently enforces a binary `admin`/`super_admin` vs `customer` boundary (`['*']` for all admins). If multiple staff tiers with restricted permissions are added later, enforce per-permission lookups in `pommy_require_page_access()`.
- **Pre-existing Missing Local Media Assets:** Local MAMP copy had 404s for 5 static logo/video files (`gray-walls-logo-charcoal.svg`, `gray-walls-logo-cream.svg`, `gray-walls-G-charcoal.png`, `hero.mp4`, `reel-3.mp4`); verify production media assets are uploaded during deployment.
