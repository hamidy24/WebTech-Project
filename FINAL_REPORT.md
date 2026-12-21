# BRUTBOX & CO. — Final Report

**Project:** Men's essentials e-commerce storefront with admin control centre
**Course:** Web Technologies
**Stack:** PHP 8.1+ (MVC, no framework) · MySQL / MariaDB via PDO · HTML5 · CSS3 · vanilla JavaScript
**Status:** Runs offline on Windows 11 + XAMPP. No Node.js, npm or Composer required.

---

## 1. What the project is

A working online shop for men's wardrobe essentials — underwear, bow ties,
pocket squares, socks, wallets and eyeglass cases — with three separate sides:

| Side | Who uses it | What it does |
|---|---|---|
| **Storefront** | Customers | Browse 60 products, filter and search, pick colour and size, add to bag, apply coupons, check out, print an 80 mm receipt, track the parcel through six delivery stages |
| **Control centre** | Shop admins | Dashboard with live figures, product studio with photo upload, stock management, order and delivery handling, review moderation, coupons, sales reports with CSV export, activity log, database explorer, QR labels |
| **Storeboy portal** | Warehouse staff | Read-only QR scanner to check stock of a specific variant; cannot edit products, stock, customers or prices |

Figures in the shipped database: **60 products**, **330 colour/size variants**,
**120 product photos**, **150 reviews**, **14 categories**, **45 demo orders**.

---

## 2. How the code is organised

```
public/              the only folder the web server exposes
  index.php          front controller for every browser page
  api/v1/index.php   front controller for the JSON API (97 routes)
  assets/            css (14 files), js (17 files), images, self-hosted fonts
core/                Router, Database, View, Bootstrap, Validator, Env, JsonResponse
controllers/         18 controllers — one per area, Admin/ for the control centre
models/              11 models — the only place SQL touches the tables
services/            11 services — business rules (orders, stock, coupons, sessions, reports)
middleware/          Auth, Admin, Storeboy, CSRF guards
views/               30 templates: layouts, partials, storefront, admin, storeboy, errors
database/            schema.sql, seed.sql, catalog.sql, demo_orders.sql, migrations/
scripts/             CLI helpers (environment check, catalogue import, admin creation, QR, demo data)
storage/             logs and temporary upload staging
```

A request travels: **browser → `public/index.php` → Router → Middleware →
Controller → Service → Model → MySQL → View → HTML**. The JSON API follows the
same path but ends at `JsonResponse` instead of a view. This is the MVC
separation the project is built around, and nothing bypasses it.

---

## 3. What was broken, and what was changed

Each item below was reproduced by running the project against a real MySQL
server, fixed, and then re-tested.

### 3.1 The entire API returned HTTP 500 — *fixed*

`public/api/v1/index.php` registered middleware by **calling** it instead of
**passing** it:

```php
// before — runs requireCustomer() immediately, with no arguments
$router->get('orders', [OrderController::class, 'myOrders'], [AuthMiddleware::requireCustomer()]);

// after — hands the router something it can call later, with the context
$router->get('orders', [OrderController::class, 'myOrders'], [[AuthMiddleware::class, 'requireCustomer']]);
```

Because this happened while the file was being read, PHP raised a fatal error
before any route could run. **Every** endpoint — including `/api/v1/health` —
answered 500. Nine registrations were corrected.

`StoreboyMiddleware::guard()` was left exactly as it was: unlike the others it
is a factory that *returns* a guard, so calling it there is correct.

### 3.2 Customer authentication never worked — *fixed*

`middleware/AuthMiddleware.php` called `AuthService::currentCustomer()`, which
does not exist (the real method is `currentUser()`), and then stored the signed-in
shopper under `$context['customer']`, while every controller reads
`$ctx['user']`. Placing an order, viewing past orders, saving an address and
changing a password all failed. The middleware now calls the real method and
sets both keys.

### 3.3 The database contained no products — *fixed*

`seed.sql` seeds categories, colours, sizes and coupons but no products; those
were supposed to come from `scripts/import_catalog.php`. That script looked for
an array of objects:

```php
preg_match('/var\s+RAW_PRODUCTS\s*=\s*(\[\s*\{.*?\n\s*\]);/s', $src, $m)
```

but `catalog-data.js` stores each product as a compact **row array**
(`["p-uw-01", "Briefs", "underwear", 1250, ...]`), so the pattern never matched
and the import aborted. The parser was rewritten to read the row format, pull
sizes from the `CATEGORIES` block, and rebuild the review records. All
60 products, 330 variants, 120 images and 150 reviews now import cleanly.

Two products also shared a SKU, because `Champagne Silk` and `Charcoal Slate`
both shorten to `CHA`. Colour tokens are now made unique within each product.

### 3.4 Placing an order crashed — *fixed*

`models/User.php` line 86 read `$a['addressType']` inside a ternary without a
default, so saving an address from checkout (which does not send that field)
threw *Undefined array key "addressType"*. The value is now read once with a
default.

### 3.5 Empty category filters — *fixed*

`seed.sql` creates 14 categories: eight from the specification plus six legacy
catalogue groups the products actually use. The shop listed all fourteen, so
eight filter chips returned nothing. The storefront now lists only categories
that hold products; the admin studio still sees all of them.

### 3.6 Copy that read like a developer's notes — *rewritten*

Customer-facing text described the implementation rather than the shop. Twenty-one
strings were rewritten, among them:

| Before | After |
|---|---|
| `Delivery ৳120 · 5% VAT · SQL PDO Persistence` | `Delivery ৳120 · Free over ৳3,000 · VAT included` |
| `SQL Member Session` | `Member sign in` |
| `Size-Level Live Inventory` | `In stock by size` |
| `Variant-level accuracy` | `Accurate stock` |
| `SQL Database Administration` | `Control centre` |
| `Authenticated via HTTP-only signed cookies backed by SQL sessions.` | `Sessions expire automatically after 30 minutes of inactivity.` |
| `Publish to SQL store` / `Save to SQL Database` | `Publish product` / `Save changes` |

Genuinely technical admin tools — the Database Explorer and the MySQL export —
kept their names, because that is what they are.

Three smaller display faults were corrected as well:

- The bag badge showed `00` instead of `0`.
- The dashboard fell back to the label *"SQLite 3 (MySQL/PDO compatible)"*, which
  is wrong on XAMPP; it now reports the real engine.
- With no sales history, the spike alert printed *"about many× the usual daily
  average of ৳0"*. It now states the figure instead of dividing by zero.

Hardcoded counts such as *"Shop all 60 styles"* were replaced with wording that
stays correct after an admin adds a product.

### 3.7 Offline and weight — *improved*

- Roboto and Roboto Mono were loaded from Google Fonts, so the site changed
  appearance without internet. Both are now served from
  `public/assets/fonts/` (172 KB, eight WOFF2 files).
- Product and banner images were up to 891 KB each. All 83 images were capped at
  1400 px and re-encoded: **16.3 MB → 6.1 MB**, with no visible quality loss.

### 3.8 Stock that looked like demo data — *replaced*

Every variant previously held exactly 10 units. Stock is now generated
deterministically per variant (0–43 units) during import, so re-importing always
produces the same catalogue while the shop reads like a real warehouse:
**6,962 units in stock, 24 variants sold out**. The three deliberate showcase
states were kept — one product sold out, one down to three units, and one with a
single size unavailable.

### 3.9 Documentation that did not match the code — *corrected*

`README_BACKEND_SETUP.md` documented `php scripts/create_admin.php --id=... --password=...`,
but the script takes positional arguments and prompts for the password so it never
lands in shell history. The guide now matches the code, drops the Node.js section
that no longer applies, and documents the four-file SQL import.

### 3.10 Dead weight removed

The archive carried a second, unused React/Vite/TypeScript application
(`src/`, `server.ts`, `vite.config.ts`, `package.json`), a duplicated set of
hashed stylesheets (`public/assets/aistudio/`), and a legacy static `index.html`
whose links pointed at files that no longer exist. Nothing in the PHP
application referenced any of it. Removing it took the project from **38 MB to
8.9 MB** and leaves one clear answer to "what is this project written in".

> Your original archive still contains those files if you ever want them back.

---

## 4. What was added

| Addition | Why |
|---|---|
| `START_HERE.md` | Six-step setup for XAMPP, with a troubleshooting table |
| `database/catalog.sql` | Imports the whole catalogue in phpMyAdmin — no command line |
| `database/demo_orders.sql` | 45 orders across 14 days so the dashboard charts have data |
| `scripts/seed_demo_orders.php` | Regenerates or clears that demo history (`--clear`) |
| `public/assets/css/fonts.css` + 8 font files | Identical appearance with no internet |

Demo orders are tagged `source = 'demo'` and can be deleted in one statement
without touching real orders.

---

## 5. How it was verified

Testing ran against PHP 8.3.6 and MariaDB 10.11 with a database built from the
four shipped SQL files.

| Check | Result |
|---|---|
| Syntax of every PHP file (`php -l`) | 95 / 95 clean |
| Environment check script | All pass except php.ini upload limits, which are a local XAMPP setting |
| Page loads: home, shop, product, cart, checkout, track, login, signup, account, contact, admin, storeboy, receipt | 13 / 13 return HTTP 200 |
| Browser console and network on home, shop and product pages | 0 JavaScript errors, 0 failed requests |
| API endpoints (`health`, `bootstrap`, `products`, `categories`, `auth/me`) | All 200, 60 products returned from MySQL |
| Customer signup → add to bag → checkout → order | Order `BB-6UUS4B49` written to `orders`, totals ৳1,550 + ৳120 delivery + ৳78 VAT = **৳1,748** |
| Stock deduction | `product_variants` 16 → 15, with a matching `inventory_movements` row |
| Order tracking | Order and tracking code `BDX-F04744` found, all six stages displayed |
| Admin sign-in | Succeeds; dashboard, products, orders and reports render live MySQL data |
| Three-admin limit | Sessions 1, 2, 3 granted slots; session 4 refused with *"Session limit reached (3 of 3 active admins)"* |
| QR backfill | 330 variant QR codes generated |
| Clean four-file import into an empty database | 60 products, 330 variants, 150 reviews, 45 orders, 14 categories |
| Mobile layout at 390 px | No horizontal scrolling |

---

## 6. Honest limitations

State these plainly if you are asked — they are design decisions, not oversights,
but they are real.

1. **Payments are simulated.** No gateway is contacted and no money moves. The
   checkout page says so on screen.
2. **Data lives on your machine.** Everything is in your local MySQL. Another
   computer running the project has its own separate data.
3. **The three-admin limit counts sessions in this database.** It is enforced
   with a MySQL transaction, so it is genuine, but it governs one installation.
4. **No HTTPS locally.** Sessions and CSRF tokens work over plain HTTP on
   localhost; a public deployment would need TLS.
5. **Email is not sent.** Order confirmations are shown and printable, not mailed.
6. **The demo orders are generated data**, clearly tagged `source = 'demo'`.
   Delete them before presenting if you would rather show an empty shop.

---

## 7. Running it

Follow **START_HERE.md** — six steps, roughly ten minutes.
Full configuration detail, including the Apache VirtualHost setup, is in
**README_BACKEND_SETUP.md**. `MVC_FLOW_EXAMPLES.md` walks through how a single
request moves across the layers, which is useful preparation for questions about
the architecture.
