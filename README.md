# BRUTBOX & CO. — Men's Essentials (PHP 8.1+ MVC & MySQL PDO)

A full-stack **BRUTBOX & CO.** men's essentials e-commerce platform built with a modular **PHP 8.1+ MVC + MySQL PDO** backend, shared **layouts/partials views**, **Product Setup Studio**, **Admin Control Center**, and an isolated read-only **STOREBOY QR Inventory Checker**.

> **Environment Note (XAMPP / Apache + MySQL vs. Cloud Node Preview)**
> - Canonical production/local stack: **Apache + PHP 8.1+ (`pdo_mysql`) + MySQL 8.0/8.4 or MariaDB 10.6+** serving `public/index.php` and `public/api/v1/index.php`.
> - AI Studio cloud preview compatibility runtime (`npm run dev` / `server.ts`): serves the same MVC `views/`, `public/assets/`, and `/api/v1/*` APIs via Node + SQLite on port `3000`.
> - Because `php` CLI and MySQL Server are not installed inside the cloud preview container, run `php -l` / `php scripts/check_environment.php` on your local XAMPP machine after deploying.

---

## Architecture Overview

```text
brutbox-project/
├── config/                 # Runtime & PDO MySQL database configuration
│   ├── app.php
│   └── database.php
├── core/                   # MVC Router, View, Bootstrap, Env, Validator, Database
│   ├── Bootstrap.php
│   ├── ConfigValidator.php
│   ├── Database.php
│   ├── Env.php
│   ├── JsonResponse.php
│   ├── Router.php
│   ├── Validator.php
│   └── View.php
├── controllers/            # HTTP request & API controllers
│   ├── Admin/              # AdminAuth, AdminProduct, AdminReview, AdminDatabase
│   ├── AccountController.php
│   ├── AuthController.php
│   ├── CartController.php
│   ├── CategoryController.php
│   ├── CouponController.php
│   ├── HealthController.php
│   ├── HomeController.php
│   ├── InventoryController.php
│   ├── MediaController.php
│   ├── OrderController.php
│   ├── ProductController.php
│   ├── ReviewController.php
│   └── StoreboyController.php
├── models/                 # Parameterized PDO models (no SQL in views)
├── services/               # Auth, StoreboyAuth, Order, Inventory, MediaUpload, QrCode...
├── middleware/             # AuthMiddleware, AdminMiddleware, StoreboyMiddleware, CsrfMiddleware
├── views/                  # Presentation-only HTML/PHP templates + layouts + partials
│   ├── layouts/            # storefront.php, admin.php, storeboy.php
│   ├── partials/           # storefront-header, storefront-footer, admin-sidebar, ...
│   ├── storefront/         # home, products, cart, checkout, contact, shipping, returns
│   ├── auth/               # login, signup
│   ├── account/            # customer account dashboard
│   ├── orders/             # track, receipt
│   ├── admin/              # auth/login, dashboard/index, inventory/index
│   ├── storeboy/           # login, dashboard
│   └── errors/             # 403.php, 404.php, 500.php
├── public/                 # Apache DocumentRoot
│   ├── index.php           # Browser MVC Front Controller
│   ├── api/v1/index.php    # JSON API Front Controller
│   ├── assets/             # css/, js/, images/
│   ├── uploads/products/   # Uploaded Studio images (gitignored)
│   └── .htaccess           # URL rewrite rules
├── database/               # schema.sql, seed.sql, migrations/
├── scripts/                # PHP CLI tools (check_environment, import_catalog, seed_storeboy...)
└── storage/                # logs/, staging/, backups/
```

## Key URLs (Clean Routes + Legacy Redirects)

- Storefront: `/`, `/products`, `/products/<id>`, `/cart`, `/checkout`, `/track`, `/receipt`
- Customer Auth & Policies: `/login`, `/signup`, `/account`, `/contact`, `/shipping`, `/returns`
- Admin Control Center: `/admin/login`, `/admin`, `/admin/inventory`
- Isolated Storeboy QR Portal: `/storeboy/login`, `/storeboy`
- Legacy URLs (`*.html`, `storeboy-login.php`, `storeboy.php`) issue `302` redirects to their clean MVC routes while preserving query strings.

## Documentation

- [Backend & XAMPP Setup Guide](README_BACKEND_SETUP.md)
- [Folder & File Migration Map](FOLDER_MIGRATION_MAP.md)
- [MVC Request Flow Examples](MVC_FLOW_EXAMPLES.md)
- [REST API Reference](docs/API_ENDPOINTS.md)
