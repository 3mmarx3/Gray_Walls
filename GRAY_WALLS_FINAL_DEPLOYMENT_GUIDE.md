# Gray Walls — Final Production Deployment Guide

## 1. Pre-Deployment Preparation

1. **Snapshot Existing Production State (Rollback Safety):**
   - Export full production MySQL dump (`mysqldump --single-transaction --routines --triggers graywalls_db > backup_pre_deploy.sql`) stored **outside** the public web root.
   - Archive existing web root (`tar -czf graywalls_code_backup.tar.gz /path/to/public_html`) outside the public web root.
2. **Verify Runtime Version:**
   - Provision **PHP `8.2+`** (required by `phpoffice/phpspreadsheet 5.10.0` and `psr/simple-cache 3.0.0`; all 102 project PHP files linted cleanly on PHP `8.2.35` with `0` errors).
3. **Create Least-Privilege Production MySQL User (Run on Production DB Server Only — Do NOT Run on Dev):**
   ```sql
   CREATE USER 'graywalls_app'@'localhost' IDENTIFIED BY '<STRONG_UNIQUE_PASSWORD>';
   GRANT SELECT, INSERT, UPDATE, DELETE ON `graywalls_db`.* TO 'graywalls_app'@'localhost';
   FLUSH PRIVILEGES;
   ```
   *(If running schema migrations during deployment, run them with a separate privileged migration account, never with the runtime `graywalls_app` account.)*

---

## 2. Database Migration Order

Apply these additive SQL migrations in order (all idempotent / non-destructive):
1. `GRAY_WALLS_CUSTOM_DESIGN_DATABASE_CHANGES.sql`
2. `GRAY_WALLS_STOREFRONT_REFINEMENT_DB_CHANGES.sql`
3. `GRAY_WALLS_PRODUCT_OFFERS_DATABASE_CHANGES.sql`
4. `GRAY_WALLS_CUSTOM_DESIGNER_SETTINGS_DB_CHANGES.sql`

After applying migrations, **do not leave `.sql` dumps publicly readable** (already blocked by root `.htaccess`, and ideally remove SQL dumps from the deployed web root).

---

## 3. Production Environment Configuration

Configure database credentials via Apache/LiteSpeed virtual host `SetEnv` directives (or PHP-FPM `env[...]` pool settings) so production credentials are **never committed to Git or hardcoded in `config/db.php`**:

```apache
SetEnv GW_DB_HOST 127.0.0.1
SetEnv GW_DB_PORT 3306
SetEnv GW_DB_NAME graywalls_db
SetEnv GW_DB_USER graywalls_app
SetEnv GW_DB_PASS <STRONG_UNIQUE_PASSWORD>
```

---

## 4. Web Server & PHP Hardening Steps

1. **Enable HTTPS / TLS:** Install valid TLS certificate and force `HTTP → HTTPS` redirect. Once served over HTTPS, `includes/session.php` automatically activates `Secure` session cookies and `Strict-Transport-Security: max-age=31536000; includeSubDomains`.
2. **Apache / LiteSpeed Modules:** Enable `mod_rewrite`, `mod_headers`, and `AllowOverride All` (or copy the deny rules from `.htaccess`, `uploads/.htaccess`, and `uploads/receipts/.htaccess` into the vhost config).
3. **`php.ini` Settings:**
   - `display_errors = Off`
   - `display_startup_errors = Off`
   - `log_errors = On`
   - `error_log = /var/log/php/graywalls_error.log` (outside public web root)
   - `expose_php = Off`
   - `upload_max_filesize = 12M`
   - `post_max_size = 16M`
4. **File Permissions:**
   - Code files: `0644`, directories: `0755`
   - Writable upload directories (`uploads/custom`, `uploads/receipts`, `uploads/products`, `uploads/banners`, `uploads/categories`, `uploads/reviews`): `0755` owned by web-server user.
5. **Upload Missing Production Media:** Ensure brand logos (`logo/gray-walls-logo-charcoal.svg`, `logo/gray-walls-logo-cream.svg`, `logo/gray-walls-G-charcoal.png`) and video assets (`assets/videos/hero.mp4`, `assets/videos/reel-3.mp4`) exist on production.

---

## 5. Post-Deployment Verification Smoke Tests (Production)

Run these checks immediately after cutover:
1. **Rotate Admin Passwords:** Sign in to `/admin/auth/login.php` and update all admin passwords in `users`.
2. **Verify Sensitive Path Blocks:**
   - `GET /uploads/receipts/<any_file>` → must return **`403`**
   - `GET /uploads/` → must return **`403`**
   - `GET /config/db.php` → must return **`403`**
   - `GET /admin/create_admin.php` → must return **`404`**
   - `GET /pages/about.php` → must return **`404`**
3. **Verify HTTPS Security Headers:** Inspect `curl -I https://<domain>/index.php` for `Strict-Transport-Security`, `X-Content-Type-Options: nosniff`, `X-Frame-Options: SAMEORIGIN`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy`, and `Set-Cookie` with `Secure; HttpOnly; SameSite=Lax`.
4. **Configure Live Tracking:** Open `/admin/tracking/settings.php`, enter production Meta Pixel ID / GTM / GA4 IDs (and optional Meta CAPI Access Token + Test Event Code), save, and verify live receipt in Meta Events Manager Test Events.
5. **Configure Custom Wall Designer Base Price & Offers:** Set production price per `m²` in `/admin/pages/site_settings.php` and active promotions in `/admin/pages/product_offers.php`.

---

## 6. Rollback Procedure

If a critical issue occurs during deployment:
1. Put a temporary maintenance response on the vhost.
2. Restore the previous web-root archive (`graywalls_code_backup.tar.gz`).
3. Only if schema rollback is required, restore `backup_pre_deploy.sql` (note: all 4 new migrations are purely additive and backwards-compatible with existing orders/products, so code rollback alone is normally sufficient).
4. Restart PHP-FPM / Apache and verify `/index.php` and `/admin/auth/login.php`.
