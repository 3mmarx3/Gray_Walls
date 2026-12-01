# Gray Walls — Production Environment Requirements

## 1. PHP Runtime & Composer Dependency Compatibility

| Package (`admin/pages/composer.lock`) | Installed Version | Required PHP | Advisory Status (`composer audit`) |
| --- | --- | --- | --- |
| `phpoffice/phpspreadsheet` | `5.10.0` | `^8.2` | 0 advisories |
| `psr/simple-cache` | `3.0.0` | `>=8.0.0` | 0 advisories |
| `composer/pcre` | `3.4.0` | `^7.4 \|\| ^8.0` | 0 advisories |
| `markbaker/complex` | `3.0.2` | `^7.2 \|\| ^8.0` | 0 advisories |
| `markbaker/matrix` | `3.0.1` | `^7.1 \|\| ^8.0` | 0 advisories |
| `maennchen/zipstream-php` | `3.2.2` | `n/a` | 0 advisories |

- **Mandatory Production PHP Version:** **PHP `8.2+`** (e.g., `8.2.x` or `8.3.x`).
- **Why:** Although the core Gray Walls codebase passes syntax lint on both PHP `7.4.33` (`102/102` files, `0` errors) and PHP `8.2.35` (`102/102` files, `0` errors), PHP `7.4` is End-of-Life and `phpoffice/phpspreadsheet 5.10.0` strictly requires PHP `^8.2`.
- **Required PHP Extensions:** `pdo_mysql`, `fileinfo`, `gd` (for `getimagesize()`), `mbstring`, `json`, `curl`, `openssl`, `zip`, `xml`.

---

## 2. Database Requirements

- **Engine:** MySQL `8.0+` (verified on MySQL `8.0.46`, `utf8mb4_unicode_ci`).
- **Environment Variables Supported by `config/db.php`:**
  - `GW_DB_HOST`
  - `GW_DB_PORT`
  - `GW_DB_NAME`
  - `GW_DB_USER`
  - `GW_DB_PASS`
- **Minimum Runtime Privileges:** `SELECT, INSERT, UPDATE, DELETE` on `graywalls_db.*` ONLY (no `DROP`, `ALTER`, `SUPER`, `FILE`, or `GRANT OPTION`).

---

## 3. Web Server & Security Header Requirements

- **Server:** Apache `2.4+` or LiteSpeed with `mod_rewrite`, `mod_headers`, and `AllowOverride All`.
- **Enforced `.htaccess` Controls (Verified Locally):**
  - Root `.htaccess`: `Options -Indexes`, blocks `config/`, `database/`, `.git/`, `.vscode/`, `.sql`, `.env`, `.log`, `.ini`, `.sh`, `.bak`, `.md`, `composer.json`, `composer.lock`.
  - `uploads/.htaccess` & `uploads/custom/.htaccess`: `Options -Indexes`, blocks `.php`, `.phtml`, `.phar`, `.cgi`, `.pl`, `.sh`, `.html`, `.htm`, `.svg`, sets `X-Content-Type-Options: nosniff`.
  - `uploads/receipts/.htaccess`: denies **all** direct HTTP requests (`Require all denied` / `Deny from all`).
- **Effective HTTP Headers (Emitted via `includes/session.php` + `.htaccess`):**
  - `X-Content-Type-Options: nosniff` (Verified locally)
  - `X-Frame-Options: SAMEORIGIN` (Verified locally)
  - `Referrer-Policy: strict-origin-when-cross-origin` (Verified locally)
  - `Permissions-Policy: geolocation=(), microphone=(), camera=(), payment=()` (Verified locally)
  - `Content-Security-Policy: frame-ancestors 'self'; base-uri 'self'; object-src 'none';` (Verified locally; inline scripts remain permitted for Tailwind CDN & storefront scripts)
  - `Strict-Transport-Security: max-age=31536000; includeSubDomains` (Implemented in code; **requires production HTTPS verification**)
  - `Cache-Control: no-store, no-cache, must-revalidate, private` on admin, auth, profile, checkout, receipt, and `api/receipt.php` (Verified locally)

---

## 4. Receipt Storage Assessment

- **Current Location:** `uploads/receipts/` (inside web root, protected by `uploads/receipts/.htaccess` returning `HTTP 403` on direct URL access and streamed exclusively via authenticated `api/receipt.php`).
- **Safety Assessment:** Safe when `AllowOverride All` is enabled on Apache/LiteSpeed (verified `403` locally on direct URL). If migrating to Nginx or a host ignoring `.htaccess`, you **must** add an explicit server-block `location ^~ /uploads/receipts/ { deny all; }` rule or relocate `uploads/receipts/` outside the public web root.
