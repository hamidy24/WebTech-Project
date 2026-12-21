# BRUTBOX & CO. — Backend Audit & Migration Report

**Date:** December 2, 2026  
**Project:** BRUTBOX & CO. Men's Essentials Storefront & Control Center  
**Architecture:** Multi-Page HTML5 + CSS3 + Vanilla ES6 JS Frontend · Dual-Parity Backend (**PHP 8.x MVC + MySQL 8.4/MariaDB PDO** for Apache/XAMPP production + **Node.js/Express/SQLite** preview server on port 3000)

---

## 1. Phase 0 Project Audit

### HTML Pages & Asset Mapping (16 Pages)
| Page | Primary Scripts | Primary Stylesheets | Role |
| :--- | :--- | :--- | :--- |
| `public/index.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `main.js` | `style.css` | Hero, category tiles, featured showcase |
| `public/products.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `main.js` | `style.css` | Live filtered/sorted catalog |
| `public/product-details.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `main.js` | `style.css` | Colour-linked gallery, matrix stock, specs, reviews |
| `public/cart.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `main.js` | `style.css`, `cart.css` | Bag editor & coupon preview |
| `public/checkout.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `main.js` | `style.css`, `checkout.css` | Authenticated Demo Mode checkout + saved addresses |
| `public/receipt.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `main.js` | `style.css`, `receipt.css` | Print-ready 80 mm / invoice receipt |
| `public/track-order.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `main.js` | `style.css` | Order tracking lookup (`BB-1042` / tracking + last 4 digits) |
| `public/login.html` | `store-logic.js`, `admin-core.js`, `main.js` | `style.css`, `auth.css` | Customer sign-in (`?next=` redirect aware) |
| `public/signup.html` | `store-logic.js`, `admin-core.js`, `main.js` | `style.css`, `auth.css` | Customer registration (`?next=` redirect aware) |
| `public/account.html` | `store-logic.js`, `admin-core.js`, `main.js` | `style.css`, `account.css` | Profile, saved addresses, wishlist, order history |
| `public/admin-login.html` | `store-logic.js`, `admin-core.js`, `admin.js` | `admin.css` | First-run admin setup & 3-slot login |
| `public/admin.html` | `store-logic.js`, `catalog-data.js`, `admin-core.js`, `product-studio.js`, `admin.js` | `admin.css` | 9-panel Admin Control Center & Database Explorer |
| `public/about.html`, `contact.html`, `faq.html`, `size-guide.html` | `store-logic.js`, `admin-core.js`, `main.js` | `style.css` | Brand story, DB-backed contact form, FAQ, sizing chart |

### Browser Storage Classification (Server DB vs. Client UI-Only)
| Storage Key | Scope | Classification | Notes |
| :--- | :--- | :--- | :--- |
| `brutbox_cart_v1` | `localStorage` | **Client UI Cart Cache** | Validated & priced authoritatively server-side on `POST /api/v1/orders` & `/cart/validate`. |
| `brutbox_wishlist_v1` | `localStorage` | **Synced to Server** | Persisted to MySQL `users.wishlist_json` when signed in (`PUT /api/v1/account/wishlist`). |
| `brutbox_theme_v1` | `localStorage` | **Client UI Preference** | Light/dark theme preference. |
| `brutbox_checkout_draft_v1` | `sessionStorage` | **Client Form Convenience** | Ephemeral checkout form input retention. |
| `brutbox_checkout_idem_v1` | `sessionStorage` | **Idempotency Token** | Prevents accidental double orders across retries (`clientOrderToken`). |
| `brutbox_last_order_v1` | `sessionStorage` | **Receipt Fallback Cache** | Authoritative receipt snapshot is fetched from `GET /api/v1/orders/receipt?order=...`. |
| *Catalog, Categories, Studio Master Data, Drafts, Users, Orders, Coupons, Reviews, Messages, Admin Sessions, Logs* | **Removed from Client Trust** | **Server Database Only** | Stored exclusively in MySQL / SQLite behind `BBServer` API calls. |

### Category Slug Compatibility & Normalization
- Existing storefront slugs (`underwear`, `bow-ties`, `pocket-squares`, `socks`, `wallets`, `eyeglass-cases`) are preserved across both `database/seed.sql` and `src/server/db.ts` alongside the 8 core product types (`boxer-briefs`, `cotton-trunks`, `crew-socks`, `eyeglass-case`, `no-show-socks`, `pocket-square`, `silk-bow-tie`, `wallet`), ensuring zero broken storefront links (`products.html?category=...`) and seamless slug matching in Product Setup Studio.

---

## 2. File Inventory Created / Updated

### PHP 8.x MVC + MySQL Backend
- **Config & Environment**: `.env.example`, `.gitignore`, `.htaccess`, `public/.htaccess`, `public/api/v1/.htaccess`, `public/uploads/products/.htaccess`, `{app,database,scripts,storage}/.htaccess`, `app/Config/app.php`, `app/Config/database.php`
- **SQL & CLI Tools**: `database/schema.sql`, `database/seed.sql`, `scripts/check_environment.php`, `scripts/import_catalog.php`, `scripts/create_admin.php`, `scripts/cleanup_staging.php`
- **PHP Core & Middleware**: `app/Core/{Database,JsonResponse,Router,Security,Validator}.php`, `app/Middleware/{AdminMiddleware,AuthMiddleware,CsrfMiddleware}.php`
- **PHP Models, Services & Controllers**: `app/Models/{CategoryModel,MasterDataModel,MediaModel,OrderModel,ProductModel,UserModel}.php`, `app/Services/{InventoryService,MediaUploadService,OrderService}.php`, `app/Controllers/{AccountController,AdminAuthController,AdminProductController,AuthController,CartController,CategoryController,CouponController,DatabaseExplorerController,HealthController,InventoryController,MediaController,OrderController,ProductController,ReportController,ReviewContactController}.php`
- **Front Controller**: `public/api/v1/index.php` (plus compatibility entry `public/php-mysql/api/index.php`)

### Frontend Integration & Node.js Preview Parity
- `public/js/admin-core.js` — Portable `APP_BASE` resolution, `resolveUrl()`, `X-CSRF-Token` capture/forwarding, `ok`/`success` parser, `BBServer.upload()` multipart helper.
- `public/js/product-studio.js` — Staging batch uploads via `POST /api/v1/media/upload`, staging PATCH/DELETE sync, warning/duplicate/dimension badges, `mediaMeta` submission, and Node 404 fallback.
- `public/js/admin.js` — Multipart photo replace/add, **Duplicate product**, **Publish to store / Unpublish / Hide**, dynamic `.sql` export link.
- `public/js/main.js`, `public/checkout.html`, `public/css/checkout.css` — Demo Mode notice, checkout sign-in banner, `?next=checkout.html` auth redirect, saved address selector chips, `clientOrderToken` idempotency, authoritative `GET /api/v1/orders/receipt` rendering.
- `server.ts`, `src/server/db.ts`, `src/server/routes.ts`, `tests/server-db.test.ts` — `/api/v1` mount, `client_order_token` SQL migration & idempotency, receipt endpoint, product publish/unpublish/duplicate endpoints, CSRF token hints.

---

## 3. Feature Status & Verification Matrix

| Feature Area | Verification Status | Environment / Evidence |
| :--- | :--- | :--- |
| Domain & Store Logic (`store-logic.js`) | **Verified & Passing** | `npx --yes tsx --test tests/*.test.ts` (Node.js unit suite) |
| Node API `/api/v1` + `/api`, Idempotency, Receipt, Studio, Publish/Duplicate, DB Explorer | **Verified & Passing** | `tests/server-db.test.ts` + TypeScript `compile_applet` + `lint_applet` |
| Storefront & Admin Rendered UI (`checkout.html`, `receipt.html`, `admin.html`) | **Verified & Passing** | Headless Chromium Playwright CLI verification on `http://localhost:3000` |
| Live PHP 8.x + MySQL 8.4 / MariaDB Execution (`scripts/check_environment.php`, Apache `.htaccess`, PDO queries) | **Unverified in Container (No `php`/`mysql`/`apache2` binaries installed)** | Complete PHP/MySQL codebase written and audited; requires manual run on Windows 11 / XAMPP following `README_BACKEND_SETUP.md`. |

---

## 4. Windows 11 / XAMPP Post-Deployment Manual Test Steps

1. Copy `.env.example` to `.env` and set `DB_HOST=127.0.0.1`, `DB_PORT=3306`, `DB_DATABASE=brutbox_db`, `DB_USERNAME`, `DB_PASSWORD`.
2. Import `database/schema.sql`, then `database/seed.sql`.
3. Run `php scripts/check_environment.php` and `php scripts/import_catalog.php --dry-run`.
4. Open `http://localhost/.../api/v1/health` and confirm HTTP 200 JSON `"ok": true`.
5. Complete storefront signup -> checkout -> receipt print and Admin Control Center bulk upload -> publish -> duplicate -> SQL export tests via `http://localhost/...`.
