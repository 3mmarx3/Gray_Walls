# Gray Walls — Complete Admin Authorization Matrix

**Total PHP files under `admin/` (excluding `vendor/`):** 59 (50 directly reachable endpoints + 9 auth/config/include helpers)
**Live Unauthenticated Probe Result:** **50 / 50** reachable admin endpoints rejected unauthenticated requests (`302` redirect to `admin/auth/login.php` or `401` JSON).
**Live Regular-Customer Escalation Probe Result:** Authenticated `role=customer` account rejected (`302`/`401`) on tested admin pages and APIs.

> **Important Architectural Note:** In `admin/includes/page_access.php`, `pommy_require_page_access()` enforces authenticated `admin` or `super_admin` role server-side for every call, and currently grants wildcard `['*']` permissions to all active `admin`/`super_admin` users (binary admin vs customer boundary rather than granular RBAC per sub-permission).

| Endpoint / File | Type | Auth Enforced | Role Required | CSRF on State Change | Hardened Session & `no-store` | Live Unauth Result |
| --- | --- | --- | --- | --- | --- | --- |
| `admin/index.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/api/tracking_api.php` | JSON API | `pommy_require_page_access(..., true)` | `admin`, `super_admin` | Yes (`pommy_require_csrf` on `process_queue`, `retry_purchase`, `toggle_integration`) | Yes (`session.php`) | `401` |
| `admin/pages/abandoned_carts.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | N/A (read-only) | Yes (`page_access.php`) | `302` |
| `admin/pages/activity_logs.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | N/A (read-only) | Yes (`page_access.php`) | `302` |
| `admin/pages/add_product.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/admin_payments.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/admins.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/advertisements.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/analytics.php` | Page | Inline role check | `admin`, `super_admin` | N/A (read-only) | Yes (`session.php`) | `302` |
| `admin/pages/announcements.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/before_after.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/categories.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/category_products.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/contact_messages.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/coupons.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/customer_profile.php` | Page | Inline role check | `admin`, `super_admin` | N/A (read-only) | Yes (`session.php`) | `302` |
| `admin/pages/customer_reviews.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/customers.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/customization_requests.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/edit_product.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/emails.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/export_excel.php` | Export | `pommy_require_page_access` | `admin`, `super_admin` | N/A (GET export) | Yes (`page_access.php`) | `302` |
| `admin/pages/export_orders.php` | Export | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/home_sections.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/manage_top_bar.php` | Page | `pommy_require_super_admin` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/manual_order.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/media_library.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/order_details.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`bootstrap.php`) | `302` |
| `admin/pages/orders.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/product_offers.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/products.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/projects.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/reels.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/shipping.php` | Page | Inline role check | `admin`, `super_admin` | Yes (`hash_equals`) | Yes (`session.php`) | `302` |
| `admin/pages/site_settings.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/pages/tracking*.php` (8 wrappers) | Wrappers | Delegate to `admin/tracking/*` & `admin/api/tracking_api.php` | `admin`, `super_admin` | Delegated | Delegated | `302` / `401` |
| `admin/tracking/index.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | N/A | Yes (`page_access.php`) | `302` |
| `admin/tracking/settings.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/tracking/events.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | Yes (`pommy_require_csrf`) | Yes (`page_access.php`) | `302` |
| `admin/tracking/purchases.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | N/A | Yes (`page_access.php`) | `302` |
| `admin/tracking/errors.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | N/A | Yes (`page_access.php`) | `302` |
| `admin/tracking/audit.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | N/A | Yes (`page_access.php`) | `302` |
| `admin/tracking/test.php` | Page | `pommy_require_page_access` | `admin`, `super_admin` | N/A | Yes (`page_access.php`) | `302` |
| `admin/auth/login.php` | Auth | Public login endpoint | Public | Yes (`hash_equals`) + IP/email rate limit | Yes (`bootstrap.php`) | `200` (expected) |
| `admin/auth/logout.php` | Auth | Public logout endpoint | Public | Session destroy + cookie clear | Yes (`session.php`) | `302` (expected) |
| `admin/config/db.php` & `admin/includes/*.php` (7 files) | Helpers | Library includes (no direct state mutations) | Internal | N/A | Protected | Internal |
