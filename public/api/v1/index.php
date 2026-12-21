<?php
declare(strict_types=1);

/**
 * BRUTBOX & CO. — Single PHP MVC API v1 Front Controller
 * Routes all /api/v1/* and /api/* requests safely through Middleware -> Controller -> Service/Model -> MySQL PDO.
 */

use App\Controllers\AccountController;
use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminProductController;
use App\Controllers\Admin\AdminStoreboyController;
use App\Controllers\Admin\DatabaseExplorerController;
use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\CategoryController;
use App\Controllers\CouponController;
use App\Controllers\HealthController;
use App\Controllers\InventoryController;
use App\Controllers\MediaController;
use App\Controllers\OrderController;
use App\Controllers\ProductController;
use App\Controllers\ReportController;
use App\Controllers\ReviewContactController;
use App\Controllers\StoreboyController;
use App\Core\Bootstrap;
use App\Core\ConfigValidator;
use App\Core\Database;
use App\Core\JsonResponse;
use App\Core\Router;
use App\Middleware\AdminMiddleware;
use App\Middleware\AuthMiddleware;
use App\Middleware\CsrfMiddleware;
use App\Middleware\StoreboyMiddleware;

$rootDir = dirname(__DIR__, 3);
require_once $rootDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

$boot   = Bootstrap::init($rootDir);
$config = $boot['config'];
$dbCfg  = $boot['dbConfig'];

set_exception_handler(static function (\Throwable $e) use ($config): void {
    JsonResponse::logError('UncaughtAPIException', $e);
    $msg = !empty($config['debug']) ? $e->getMessage() : 'An unexpected server error occurred. Please try again.';
    JsonResponse::error($msg, 500);
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

ConfigValidator::assertValidForHttp($config, $dbCfg);

// Determine route relative to /api/v1/ or /api/
$route = (string) ($_GET['route'] ?? '');
if ($route === '') {
    $uriPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
    if (preg_match('#/api(?:/v1)?/(.*)$#i', $uriPath, $m)) {
        $route = $m[1];
    }
}
$route = trim($route, '/');
if ($route === '') {
    $route = 'health';
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
if ($method === 'OPTIONS') {
    http_response_code(204);
    exit;
}

// Guard against silent $_POST/$_FILES truncation when request exceeds php.ini post_max_size
$contentLength = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
$postMaxBytes  = ConfigValidator::parseIniBytes((string) ini_get('post_max_size'));
if ($method === 'POST' && $contentLength > 0 && $postMaxBytes > 0 && $contentLength > $postMaxBytes && empty($_POST) && empty($_FILES)) {
    $postMaxMb = round($postMaxBytes / (1024 * 1024), 1);
    JsonResponse::error(
        "Upload chunk exceeded PHP post_max_size ({$postMaxMb} MB). Use smaller upload chunks or increase post_max_size in php.ini.",
        413
    );
}

// Parse JSON body when Content-Type is application/json
$body = [];
$contentType = strtolower((string) ($_SERVER['CONTENT_TYPE'] ?? ''));
if (str_contains($contentType, 'application/json')) {
    $raw = file_get_contents('php://input');
    if ($raw !== false && trim($raw) !== '') {
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            JsonResponse::error('Malformed JSON request body.', 400);
        }
        $body = $decoded;
    }
} elseif (!empty($_POST)) {
    $body = $_POST;
}

try {
    $pdo = Database::connect($dbCfg);
} catch (\Throwable $e) {
    JsonResponse::logError('MySQLConnection', $e);
    JsonResponse::error('Database service is temporarily unavailable. Verify .env and MySQL/MariaDB configuration.', 503);
}

$context = [
    'config' => $config,
    'pdo'    => $pdo,
    'body'   => $body,
    'query'  => $_GET,
];

// Global CSRF / same-origin guard for mutating requests
$context = CsrfMiddleware::verify($context);

$router = new Router();

// ---------- Health & Bootstrap ----------
$router->get('health', [HealthController::class, 'health']);
$router->get('bootstrap', [HealthController::class, 'bootstrap']);

// ---------- Public Catalogue & Master Data ----------
$router->get('products', [ProductController::class, 'index']);
$router->get('products/{id}', [ProductController::class, 'show']);
$router->get('products/{id}/media', [MediaController::class, 'productGallery']);
$router->get('categories', [CategoryController::class, 'publicIndex']);
$router->get('master-data', [CategoryController::class, 'publicIndex']);

// ---------- Public Reviews, Contact & Coupons ----------
$router->post('reviews', [ReviewContactController::class, 'createReview']);
$router->post('contact', [ReviewContactController::class, 'submitContact']);
$router->post('coupons/validate', [CouponController::class, 'validate']);
$router->post('cart/validate', [CartController::class, 'validate']);

// ---------- Customer Authentication & Self-Service ----------
$router->post('auth/signup', [AuthController::class, 'signup']);
$router->post('auth/register', [AuthController::class, 'signup']);
$router->post('auth/login', [AuthController::class, 'login']);
$router->get('auth/me', [AuthController::class, 'me']);
$router->post('auth/logout', [AuthController::class, 'logout']);
$router->post('auth/password', [AuthController::class, 'changePassword'], [[AuthMiddleware::class, 'requireCustomer']]);
$router->put('auth/profile', [AccountController::class, 'updateProfile'], [[AuthMiddleware::class, 'requireCustomer']]);

$router->get('account/addresses', [AccountController::class, 'addresses'], [[AuthMiddleware::class, 'requireCustomer']]);
$router->put('account/addresses', [AccountController::class, 'saveAddresses'], [[AuthMiddleware::class, 'requireCustomer']]);
$router->get('account/wishlist', [AccountController::class, 'wishlist'], [[AuthMiddleware::class, 'requireCustomer']]);
$router->put('account/wishlist', [AccountController::class, 'syncWishlist'], [[AuthMiddleware::class, 'requireCustomer']]);
$router->get('account/orders', [AccountController::class, 'orders'], [[AuthMiddleware::class, 'requireCustomer']]);

// ---------- Customer Orders, Receipts & Tracking ----------
$router->post('orders', [OrderController::class, 'create'], [[AuthMiddleware::class, 'requireCustomer']]);
$router->get('orders', [OrderController::class, 'myOrders'], [[AuthMiddleware::class, 'requireCustomer']]);
$router->get('orders/receipt', [OrderController::class, 'receipt']);
$router->get('orders/{order}/receipt', [OrderController::class, 'receipt']);
$router->post('orders/lookup', [OrderController::class, 'lookup']);

// ---------- Admin Authentication & 3-Slot Session Governance ----------
$router->get('admin/auth/status', [AdminAuthController::class, 'status']);
$router->post('admin/auth/setup', [AdminAuthController::class, 'setup']);
$router->post('admin/auth/login', [AdminAuthController::class, 'login']);
$router->post('admin/auth/heartbeat', [AdminAuthController::class, 'heartbeat']);
$router->post('admin/auth/logout', [AdminAuthController::class, 'logout']);
$router->get('admin/auth/slots', [AdminAuthController::class, 'slots'], [AdminMiddleware::guard('dashboard')]);
$router->delete('admin/auth/slots/{slot}', [AdminAuthController::class, 'revokeSlot'], [AdminMiddleware::guard('*')]);

// ---------- Admin State, Products & Studio Drafts ----------
$router->get('admin/state', [AdminProductController::class, 'adminState'], [AdminMiddleware::guard('dashboard')]);
$router->post('admin/products', [AdminProductController::class, 'create'], [AdminMiddleware::guard('products')]);
$router->put('admin/products/{id}', [AdminProductController::class, 'update'], [AdminMiddleware::guard('products')]);
$router->patch('admin/products/{id}', [AdminProductController::class, 'update'], [AdminMiddleware::guard('products')]);
$router->post('admin/products/{id}/publish', [AdminProductController::class, 'publish'], [AdminMiddleware::guard('products')]);
$router->post('admin/products/{id}/unpublish', [AdminProductController::class, 'unpublish'], [AdminMiddleware::guard('products')]);
$router->post('admin/products/{id}/duplicate', [AdminProductController::class, 'duplicate'], [AdminMiddleware::guard('products')]);
$router->delete('admin/products/{id}', [AdminProductController::class, 'delete'], [AdminMiddleware::guard('products')]);
$router->post('admin/bulk-price', [AdminProductController::class, 'bulkPrice'], [AdminMiddleware::guard('products')]);
$router->post('admin/drafts', [AdminProductController::class, 'saveDraft'], [AdminMiddleware::guard('products')]);
$router->delete('admin/drafts/{id}', [AdminProductController::class, 'deleteDraft'], [AdminMiddleware::guard('products')]);

// ---------- Admin Master Data ----------
$router->post('admin/categories', [CategoryController::class, 'createCategory'], [AdminMiddleware::guard('master_data')]);
$router->put('admin/categories/{slug}', [CategoryController::class, 'updateCategory'], [AdminMiddleware::guard('master_data')]);
$router->delete('admin/categories/{slug}', [CategoryController::class, 'deleteCategory'], [AdminMiddleware::guard('master_data')]);
$router->post('admin/colors', [CategoryController::class, 'upsertColor'], [AdminMiddleware::guard('master_data')]);
$router->delete('admin/colors/{name}', [CategoryController::class, 'deleteColor'], [AdminMiddleware::guard('master_data')]);
$router->post('admin/master/size-groups', [CategoryController::class, 'upsertSizeGroup'], [AdminMiddleware::guard('master_data')]);
$router->delete('admin/master/size-groups/{slug}', [CategoryController::class, 'deleteSizeGroup'], [AdminMiddleware::guard('master_data')]);
$router->post('admin/master/attributes', [CategoryController::class, 'upsertAttribute'], [AdminMiddleware::guard('master_data')]);
$router->delete('admin/master/attributes/{id}', [CategoryController::class, 'deleteAttribute'], [AdminMiddleware::guard('master_data')]);
$router->post('admin/master/collections', [CategoryController::class, 'upsertCollection'], [AdminMiddleware::guard('master_data')]);
$router->delete('admin/master/collections/{slug}', [CategoryController::class, 'deleteCollection'], [AdminMiddleware::guard('master_data')]);

// ---------- Media Staging & Bulk Upload ----------
$router->post('media/upload', [MediaController::class, 'upload'], [AdminMiddleware::guard('media')]);
$router->get('media/staged', [MediaController::class, 'listStaged'], [AdminMiddleware::guard('media')]);
$router->get('media/staged/{id}', [MediaController::class, 'streamStaged'], [AdminMiddleware::guard('media')]);
$router->patch('media/staged/{id}', [MediaController::class, 'assign'], [AdminMiddleware::guard('media')]);
$router->delete('media/staged/{id}', [MediaController::class, 'deleteStaged'], [AdminMiddleware::guard('media')]);
$router->post('media/commit', [MediaController::class, 'commit'], [AdminMiddleware::guard('media')]);

// ---------- Inventory, Orders, Reviews, Coupons, Reports & DB Explorer ----------
$router->get('admin/inventory', [InventoryController::class, 'summary'], [AdminMiddleware::guard('inventory')]);
$router->get('admin/inventory/movements', [InventoryController::class, 'movements'], [AdminMiddleware::guard('inventory')]);
$router->post('admin/restock', [InventoryController::class, 'restock'], [AdminMiddleware::guard('inventory')]);
$router->post('admin/inventory/adjust', [InventoryController::class, 'adjust'], [AdminMiddleware::guard('inventory')]);

$router->get('admin/orders', [OrderController::class, 'adminList'], [AdminMiddleware::guard('orders')]);
$router->put('admin/orders/{id}', [OrderController::class, 'adminUpdate'], [AdminMiddleware::guard('orders')]);

$router->put('admin/reviews/{id}', [ReviewContactController::class, 'moderateReview'], [AdminMiddleware::guard('reviews')]);
$router->delete('admin/reviews/{id}', [ReviewContactController::class, 'deleteReview'], [AdminMiddleware::guard('reviews')]);

$router->post('admin/coupons', [CouponController::class, 'create'], [AdminMiddleware::guard('coupons')]);
$router->put('admin/coupons/{code}', [CouponController::class, 'update'], [AdminMiddleware::guard('coupons')]);
$router->delete('admin/coupons/{code}', [CouponController::class, 'delete'], [AdminMiddleware::guard('coupons')]);

$router->get('admin/reports/summary', [ReportController::class, 'summary'], [AdminMiddleware::guard('reports')]);
$router->get('admin/reports/export', [ReportController::class, 'exportCsv'], [AdminMiddleware::guard('reports')]);

$router->get('admin/db/tables', [DatabaseExplorerController::class, 'tables'], [AdminMiddleware::guard('*')]);
$router->get('admin/db/table/{table}', [DatabaseExplorerController::class, 'tableRows'], [AdminMiddleware::guard('*')]);
$router->put('admin/db/table/{table}/{pk}', [DatabaseExplorerController::class, 'updateRow'], [AdminMiddleware::guard('*')]);
$router->delete('admin/db/table/{table}/{pk}', [DatabaseExplorerController::class, 'deleteRow'], [AdminMiddleware::guard('*')]);
$router->get('admin/db/export/sql', [DatabaseExplorerController::class, 'exportSql'], [AdminMiddleware::guard('*')]);

// ---------- STOREBOY (Isolated Read-Only Warehouse / Store Stock Checker) ----------
$router->get('storeboy/status', [StoreboyController::class, 'status']);
$router->post('storeboy/setup', [StoreboyController::class, 'setup']);
$router->post('storeboy/login', [StoreboyController::class, 'login']);
$router->post('storeboy/logout', [StoreboyController::class, 'logout']);
$router->get('storeboy/me', [StoreboyController::class, 'me']);
$router->get('storeboy/lookup', [StoreboyController::class, 'lookup'], [StoreboyMiddleware::guard()]);
$router->post('storeboy/scan-log', [StoreboyController::class, 'scanLog'], [StoreboyMiddleware::guard()]);

// ---------- Admin STOREBOY & Product QR Governance ----------
$router->get('admin/storeboys', [AdminStoreboyController::class, 'listStoreboys'], [AdminMiddleware::guard('inventory')]);
$router->post('admin/storeboys', [AdminStoreboyController::class, 'createStoreboy'], [AdminMiddleware::guard('inventory')]);
$router->get('admin/storeboys/logs', [AdminStoreboyController::class, 'scanLogs'], [AdminMiddleware::guard('inventory')]);
$router->patch('admin/storeboys/{id}', [AdminStoreboyController::class, 'updateStoreboy'], [AdminMiddleware::guard('inventory')]);
$router->put('admin/storeboys/{id}', [AdminStoreboyController::class, 'updateStoreboy'], [AdminMiddleware::guard('inventory')]);

$router->get('admin/qr-codes', [AdminStoreboyController::class, 'listQrCodes'], [AdminMiddleware::guard('products')]);
$router->post('admin/qr-codes/generate', [AdminStoreboyController::class, 'generateQrCode'], [AdminMiddleware::guard('products')]);
$router->post('admin/qr-codes/backfill', [AdminStoreboyController::class, 'backfillQrCodes'], [AdminMiddleware::guard('products')]);
$router->post('admin/qr-codes/revoke', [AdminStoreboyController::class, 'revokeQrCode'], [AdminMiddleware::guard('products')]);

$router->dispatch($method, $route, $context);
