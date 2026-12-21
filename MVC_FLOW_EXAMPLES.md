# BRUTBOX & CO. — MVC Request Flow Examples

Every browser and API request in **BRUTBOX & CO.** passes through a clean layered pipeline:

**Browser / Client** &rarr; **`public/.htaccess`** &rarr; **Front Controller (`public/index.php` or `public/api/v1/index.php`)** &rarr; **`core/Router.php`** &rarr; **`middleware/`** &rarr; **`controllers/`** &rarr; **`services/`** &rarr; **`models/` (PDO MySQL)** &rarr; **`core/View.php` + `views/`** (or `core/JsonResponse.php`).

---

## Flow 1: Storefront Product Detail Page (`/products/p-uw-03`)

1. Browser requests `GET /products/p-uw-03` (or legacy `/product-details.html?id=p-uw-03`, which returns `302 Location: /products/p-uw-03`).
2. `public/.htaccess` sees no physical file at `/products/p-uw-03` and rewrites to `public/index.php`.
3. `public/index.php` bootstraps environment & config (`core/Bootstrap.php`, `core/ConfigValidator.php`), connects PDO MySQL (`core/Database.php`), and matches `$router->get('products/{id}', [ProductController::class, 'pageDetail'])`.
4. `ProductController::pageDetail($ctx)` calls `View::render('storefront/products/detail', ['productId' => 'p-uw-03', ...], 'storefront', 200, $ctx)`.
5. `core/View.php` renders `views/storefront/products/detail.php` wrapped inside `views/layouts/storefront.php`, injecting `views/partials/storefront-header.php`, `views/partials/storefront-footer.php`, and `/assets/js/main.js`.
6. Client JS hydrates live stock, reviews, and variant pricing from `GET /api/v1/bootstrap` (`ProductController` + `Product` PDO model).

---

## Flow 2: Admin Publish in Product Setup Studio (`POST /api/v1/admin/products`)

1. Authenticated admin submits the Product Setup Studio payload (with staged media paths, category, variants, cost price, and max 8 gallery photos).
2. `public/.htaccess` routes `/api/v1/admin/products` to `public/api/v1/index.php`.
3. `CsrfMiddleware::verify()` validates origin/CSRF token, then `AdminMiddleware::guard()` verifies the active MySQL admin session (`ADMIN_MAX_SESSIONS=3`, auto-expiring idle seats after `ADMIN_SESSION_TTL`).
4. `AdminProductController::store()` delegates to `ProductService::save()`.
5. `ProductService` validates gallery count (`<= GALLERY_MAX_PHOTOS`), generates variant SKUs & QR tokens (`QrCodeService`), persists inside a PDO MySQL transaction (`Product`, `ProductQrCode`), and deletes any linked draft.
6. `core/JsonResponse::success()` returns the normalized product JSON (with `costPrice` included only for admin responses; public `GET /api/v1/bootstrap` strips `costPrice`).

---

## Flow 3: Isolated Storeboy QR Stock Check (`GET /storeboy` & `GET /api/v1/storeboy/lookup`)

1. Staff clicks **ADMIN -> STOREBOY** in `views/partials/storefront-header.php` (bypasses Admin auth and navigates directly to `/storeboy/login`).
2. `StoreboyController::loginForm()` checks `StoreboyAuthService::currentStoreboy()` and renders `views/storeboy/login.php` inside `views/layouts/storeboy.php`.
3. Staff signs in (`POST /api/v1/storeboy/login` with `storeboy1` / `brut1234` or admin-provisioned credentials). `StoreboyAuthService` verifies `password_verify()`, handles failed-attempt lockout, regenerates session ID, and issues an isolated Storeboy session.
4. `GET /storeboy` verifies the Storeboy session (`StoreboyController::dashboard`) and renders `views/storeboy/dashboard.php` (Manual ID Entry + Camera Scanner).
5. Scanning or entering a QR identifier (`BBQ-XXXXXX`) calls `GET /api/v1/storeboy/lookup?code=...`:
   - `StoreboyMiddleware::guard()` ensures **role === 'storeboy'** (Admin endpoints return `401`/`403` to Storeboy; Storeboy controllers contain zero write/delete/admin operations).
   - `QrCodeService::storeboyLookup()` queries `ProductQrCode` + `Product` read-only projection (excluding `cost_price` and customer data) and writes an audit record to `StoreboyScanLog`.
