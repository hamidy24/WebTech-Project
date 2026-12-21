# BRUTBOX & CO. — REST API Reference (`/api/v1/` & `/api/`)

Both PHP (`public/api/v1/index.php`) and the Node preview server (`server.ts`) expose the same versioned API under **`/api/v1/*`** (with `/api/*` mounted identically for backward compatibility).

## Conventions

- **Response Envelope**:
  - PHP returns both `"ok": true` and `"success": true` (and `"ok": false, "success": false, "error": "..."` on error). `public/js/admin-core.js` (`parseApiResponse`) accepts both seamlessly.
- **CSRF & Same-Origin Protection**:
  - Mutating requests (`POST`, `PUT`, `PATCH`, `DELETE`) verify same-origin headers and validate `X-CSRF-Token` against the session token returned by `/auth/*` and `/admin/auth/*` endpoints (`BBServer` attaches `X-CSRF-Token` and `X-Requested-With: XMLHttpRequest` automatically).
- **Status Codes**:
  - `200 OK` — Standard read/update success
  - `201 Created` — Resource created (`duplicate`, created items)
  - `400 Bad Request` — Validation or stock constraint failure
  - `401 Unauthorized` — Missing or expired customer/admin session
  - `403 Forbidden` — Role permission denied, CSRF failure, or receipt/phone mismatch
  - `404 Not Found` — Missing resource or unknown table
  - `409 Conflict` — Duplicate email/coupon/category in use/setup already claimed
  - `422 Unprocessable Entity` — Rejected file upload MIME, extension, or byte limit
  - `429 Too Many Requests` — 3-admin concurrent session limit reached
  - `500` / `503` — Internal or database connection unavailability

---

## 1. Health & Public Catalog

### `GET /api/v1/health`
Returns server engine, active database name, and health status.
- **200**: `{ "ok": true, "engine": "PHP 8 + PDO MySQL", "database": "brutbox_db" }`

### `GET /api/v1/bootstrap`
Returns categories, active colour hex map, published (`hidden = 0`) products (with `cost_price` redacted), approved reviews, enabled coupons, and collections.

### `GET /api/v1/products` & `GET /api/v1/products/{id}`
Public catalog listing and single product lookup (supports `?category=`, `?search=`, `?collection=`).

### `GET /api/v1/products/{id}/media`
Returns ordered gallery + colour-mapped images for product `{id}`.

### `GET /api/v1/categories` / `GET /api/v1/master-data`
Returns active categories, size groups, specification templates, collections, and colour swatches.

### `POST /api/v1/coupons/validate`
- **Body**: `{ "code": "WELCOME10", "subtotal": 2500 }`
- **200**: `{ "ok": true, "coupon": { "code": "WELCOME10", "type": "percent", "value": 10, "minSpend": 1500 } }`

### `POST /api/v1/cart/validate`
Validates cart line items against live database stock and variant availability before checkout.

### `POST /api/v1/reviews`
Submits a customer product review and recalculates average rating & `review_count`.

### `POST /api/v1/contact`
Saves a storefront contact inquiry into `messages`.

---

## 2. Customer Auth, Profile, Orders & Receipts

### `POST /api/v1/auth/signup` (alias: `POST /api/v1/auth/register`)
- **Body**: `{ "name": "Tariq Hasan", "email": "tariq@example.com", "password": "Strong#Password1" }`
- **200**: Sets HttpOnly customer cookie; returns `{ "ok": true, "csrfToken": "...", "user": { ... }, "orders": [] }`.

### `POST /api/v1/auth/login`
- **Body**: `{ "email": "tariq@example.com", "password": "Strong#Password1" }`
- **200**: Sets HttpOnly customer cookie; returns `user`, `orders`, and `csrfToken`.

### `GET /api/v1/auth/me`
Returns `{ "ok": true, "authenticated": true|false, "user": { ... }|null, "orders": [...], "csrfToken": "..." }`.

### `POST /api/v1/auth/logout`
Destroys active customer session and clears cookie.

### `PUT /api/v1/auth/profile` *(Customer Auth Required)*
Updates customer `phone`, `addresses`, and `wishlist`.

### `GET|PUT /api/v1/account/addresses`, `GET|PUT /api/v1/account/wishlist`, `GET /api/v1/account/orders` *(Customer Auth Required)*
Dedicated self-service endpoints for saved delivery addresses, wishlist product IDs, and order history.

### `POST /api/v1/auth/password` *(Customer Auth Required)*
Updates account password after verifying current password.

### `POST /api/v1/orders` *(Customer Auth Required in PHP Production)*
Creates an order atomically inside a DB transaction (`SELECT ... FOR UPDATE` in MySQL, `BEGIN IMMEDIATE` in SQLite), validates pricing/coupons/variants server-side, deducts variant stock, writes `inventory_movements`, and respects `clientOrderToken` idempotency.
- **Body**:
```json
{
  "customer": "Tariq Hasan",
  "email": "tariq@example.com",
  "phone": "+8801711223344",
  "district": "Dhaka",
  "address": "House 12, Road 4, Banani",
  "method": "bKash",
  "couponCode": "WELCOME10",
  "clientOrderToken": "ord-tok-8f2a9c",
  "items": [
    { "productId": "u1", "color": "Obsidian Black", "size": "M", "qty": 2 }
  ]
}
```
- **200**: `{ "ok": true, "order": { "id": "BB-...", "tracking": "BBX...", "totals": { ... }, "items": [ ... ], "paymentStatus": "DEMO · NOT CHARGED" } }`

### `GET /api/v1/orders/receipt?order=BB-...` (or `GET /api/v1/orders/{order}/receipt`)
Returns the authoritative stored order snapshot for printing on `receipt.html`. Enforces ownership (`403`) if the order belongs to a different signed-in customer.

### `POST /api/v1/orders/lookup`
- **Body**: `{ "query": "BB-1042", "phoneLast4": "3344" }`
- **200** / **403** / **404**: Tracking verification using order ID or tracking number + last 4 phone digits.

---

## 3. Admin Auth & 3-Slot Session Governance

### `GET /api/v1/admin/auth/status`
Returns `{ "ok": true, "authenticated": boolean, "adminId": string|null, "activeCount": number, "maxAdmins": 3, "needsSetup": boolean, "csrfToken": "..." }`.

### `POST /api/v1/admin/auth/setup`
One-time first-admin bootstrap when no `admin_users` exist and `ADMIN_PASSCODE` env is unset. Returns `409` once claimed.

### `POST /api/v1/admin/auth/login`
Authenticates admin via `password_verify` (PHP) / `scrypt` (Node). Enforces max `3` concurrent sessions (`429` when full).

### `POST /api/v1/admin/auth/heartbeat` & `POST /api/v1/admin/auth/logout`
Refreshes `last_seen` TTL or closes the current admin session slot.

### `GET /api/v1/admin/auth/slots` & `DELETE /api/v1/admin/auth/slots/{slot}` *(Admin / Owner)*
Lists active admin seats and revokes stale/stuck seats.

---

## 4. Product Setup Studio, Media Staging & Inventory *(Admin Required)*

### `GET /api/v1/admin/state`
Returns full catalog (including hidden products and `costPrice`), orders, customer inquiries, `activity`, `studioMaster` (sizeGroups, attributes, collections, drafts), and `dbStats`.

### `POST /api/v1/media/upload` *(Multipart `multipart/form-data`)*
Accepts `batchToken`, `files[]` / `file`, validates extension + `finfo` MIME (`image/jpeg`, `image/png`, `image/webp`) + size <= `MAX_UPLOAD_BYTES` + SHA-256 duplicate hash check, and saves staged items into `storage/staging/`.
- **422**: Invalid file type, oversized file, or unreadable image.

### `GET /api/v1/media/staged`, `GET /api/v1/media/staged/{id}`, `PATCH /api/v1/media/staged/{id}`, `DELETE /api/v1/media/staged/{id}`, `POST /api/v1/media/commit`
Manages staging previews, bulk colour/slot metadata updates, removal, and moving committed files into `public/uploads/products/{slug}/`.

### `POST /api/v1/admin/products` & `PUT|PATCH /api/v1/admin/products/{id}`
Creates or updates a product, variants/SKUs, specs, collections, media URLs (or commits `mediaMeta`), and deletes referenced draft (`draftId`).

### `POST /api/v1/admin/products/{id}/publish` & `POST /api/v1/admin/products/{id}/unpublish`
Toggles storefront visibility (`hidden = 0` vs `hidden = 1`) and records audit activity.

### `POST /api/v1/admin/products/{id}/duplicate`
Clones a product as a hidden `(Copy)` with unique ID and suffixed variant SKUs (`201 Created`).

### `DELETE /api/v1/admin/products/{id}` & `POST /api/v1/admin/bulk-price`
Deletes a product or adjusts prices by 1–90% up/down across all or one category.

### `POST /api/v1/admin/drafts` & `DELETE /api/v1/admin/drafts/{id}`
Saves or deletes unfinished Product Setup Studio drafts in SQL.

### `POST|PUT|DELETE /api/v1/admin/categories*`, `/admin/colors*`, `/admin/master/size-groups*`, `/admin/master/attributes*`, `/admin/master/collections*`
Full master data CRUD endpoints.

### `GET /api/v1/admin/inventory`, `GET /api/v1/admin/inventory/movements`, `POST /api/v1/admin/restock`, `POST /api/v1/admin/inventory/adjust`
Variant stock ledger, restock additions, manual adjustments, and movement history.

---

## 5. Orders, Reviews, Coupons, Reports & Database Explorer *(Admin Required)*

### `GET /api/v1/admin/orders` & `PUT /api/v1/admin/orders/{id}`
Lists orders or runs `action: "advance"` (optionally setting `courier`) or `action: "cancel"` (transactional stock restoration).

### `PUT /api/v1/admin/reviews/{id}` & `DELETE /api/v1/admin/reviews/{id}`
Moderates (`approved`/`hidden`) or deletes reviews and recalculates product rating aggregates.

### `POST|PUT|DELETE /api/v1/admin/coupons*`
Manages promo codes.

### `GET /api/v1/admin/reports/summary` & `GET /api/v1/admin/reports/export`
Sales analytics summary and CSV report download.

### `GET /api/v1/admin/db/tables`, `GET|POST|PUT|DELETE /api/v1/admin/db/table/{table}/{pk?}`, `GET /api/v1/admin/db/export/sql`
Allowlisted SQL table inspection, password-redacted manual CRUD, and full `.sql` dump download.
