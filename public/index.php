<?php
declare(strict_types=1);

/**
 * BRUTBOX & CO. — Primary PHP MVC Browser Front Controller
 * Routes all public storefront, customer auth/account, order tracking/receipt,
 * Admin Control Center, and Storeboy QR inventory pages through Views.
 */

use App\Controllers\AccountController;
use App\Controllers\Admin\AdminAuthController;
use App\Controllers\Admin\AdminProductController;
use App\Controllers\AuthController;
use App\Controllers\CartController;
use App\Controllers\HomeController;
use App\Controllers\InventoryController;
use App\Controllers\OrderController;
use App\Controllers\ProductController;
use App\Controllers\StoreboyController;
use App\Core\Bootstrap;
use App\Core\ConfigValidator;
use App\Core\Database;
use App\Core\JsonResponse;
use App\Core\Router;
use App\Core\View;
use App\Middleware\CsrfMiddleware;

$rootDir = dirname(__DIR__);
require_once $rootDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

$boot      = Bootstrap::init($rootDir);
$config    = $boot['config'];
$dbCfg     = $boot['dbConfig'];
$basePath  = $boot['basePath'];
$assetBase = $boot['assetBase'];

set_exception_handler(static function (\Throwable $e) use ($config, $basePath, $assetBase): void {
    JsonResponse::logError('UncaughtPageException', $e);
    $ctx = [
        'config'    => $config,
        'basePath'  => $basePath,
        'assetBase' => $assetBase,
    ];
    View::render('errors/500', [
        'pageTitle' => 'Server Error | BRUTBOX & CO.',
        'message'   => !empty($config['debug'])
            ? $e->getMessage()
            : 'An unexpected server error occurred. Please try again in a moment.',
    ], null, 500, $ctx);
});

set_error_handler(static function (int $severity, string $message, string $file, int $line): bool {
    if (!(error_reporting() & $severity)) {
        return false;
    }
    throw new \ErrorException($message, 0, $severity, $file, $line);
});

ConfigValidator::normalizeDebug($config);
$cfgErrors = ConfigValidator::collectErrors($config, $dbCfg);
if ($cfgErrors !== []) {
    View::render('errors/500', [
        'pageTitle' => 'Configuration Error | BRUTBOX & CO.',
        'message'   => 'Server configuration error: ' . implode(' ', array_slice($cfgErrors, 0, 5)),
    ], null, 500, [
        'config'    => $config,
        'basePath'  => $basePath,
        'assetBase' => $assetBase,
    ]);
}
ConfigValidator::applyPhpRuntimeSettings($config);
CsrfMiddleware::initSession($config);

$pdo = null;
$dbError = null;
try {
    $pdo = Database::connect($dbCfg);
} catch (\Throwable $e) {
    JsonResponse::logError('MySQLPageConnect', $e);
    $dbError = !empty($config['debug'])
        ? 'Database connection error: ' . $e->getMessage()
        : 'Database service is temporarily unavailable.';
}

$rawPath = (string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? '/'), PHP_URL_PATH);
if ($basePath !== '' && str_starts_with($rawPath, $basePath)) {
    $rawPath = substr($rawPath, strlen($basePath));
}
$cleanPath = trim($rawPath, '/');
if ($cleanPath === 'index.php') {
    $cleanPath = '';
}

$method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
$body = $_POST;

// Legacy .html / .php redirect map preserving bookmarks and query strings
$legacyRedirects = [
    'index.html'           => '',
    'products.html'        => 'products',
    'product-details.html' => 'products/detail',
    'cart.html'            => 'cart',
    'checkout.html'        => 'checkout',
    'login.html'           => 'login',
    'signup.html'          => 'signup',
    'account.html'         => 'account',
    'track.html'           => 'track',
    'receipt.html'         => 'receipt',
    'contact.html'         => 'contact',
    'shipping.html'        => 'shipping',
    'returns.html'         => 'returns',
    'admin-login.html'     => 'admin/login',
    'admin.html'           => 'admin',
    'inventory.html'       => 'admin/inventory',
    'storeboy-login.php'   => 'storeboy/login',
    'storeboy.php'         => 'storeboy',
];

if ($method === 'GET' && isset($legacyRedirects[$cleanPath])) {
    $targetSlug = $legacyRedirects[$cleanPath];
    $qs = (string) ($_SERVER['QUERY_STRING'] ?? '');
    if ($cleanPath === 'product-details.html' && isset($_GET['id']) && is_string($_GET['id']) && $_GET['id'] !== '') {
        $targetSlug = 'products/' . rawurlencode(trim($_GET['id']));
        $rest = $_GET;
        unset($rest['id']);
        $qs = http_build_query($rest);
    }
    $dest = Bootstrap::pageUrl($targetSlug, $basePath) . ($qs !== '' ? '?' . $qs : '');
    header('Location: ' . $dest, true, 302);
    exit;
}

if ($method === 'POST') {
    CsrfMiddleware::verify([
        'config' => $config,
        'pdo'    => $pdo,
        'body'   => $body,
        'query'  => $_GET,
    ]);
}

$context = [
    'config'    => $config,
    'dbConfig'  => $dbCfg,
    'pdo'       => $pdo,
    'dbError'   => $dbError,
    'body'      => $body,
    'query'     => $_GET,
    'basePath'  => $basePath,
    'assetBase' => $assetBase,
];

$router = new Router();

// ---------- Storefront Pages ----------
$router->get('', [HomeController::class, 'index']);
$router->get('products', [ProductController::class, 'pageIndex']);
$router->get('products/detail', [ProductController::class, 'pageDetail']);
$router->get('products/{id}', [ProductController::class, 'pageDetail']);
$router->get('cart', [CartController::class, 'pageIndex']);
$router->get('checkout', [CartController::class, 'pageCheckout']);
$router->get('contact', [HomeController::class, 'contact']);
$router->get('shipping', [HomeController::class, 'shipping']);
$router->get('returns', [HomeController::class, 'returns']);

// ---------- Customer Auth & Account ----------
$router->get('login', [AuthController::class, 'loginForm']);
$router->post('login', [AuthController::class, 'loginPost']);
$router->get('signup', [AuthController::class, 'signupForm']);
$router->post('signup', [AuthController::class, 'signupPost']);
$router->get('account', [AccountController::class, 'pageIndex']);

// ---------- Orders & Receipts ----------
$router->get('track', [OrderController::class, 'pageTrack']);
$router->get('receipt', [OrderController::class, 'pageReceipt']);

// ---------- Admin Control Center ----------
$router->get('admin/login', [AdminAuthController::class, 'loginForm']);
$router->get('admin', [AdminProductController::class, 'dashboard']);
$router->get('admin/inventory', [InventoryController::class, 'pageIndex']);

// ---------- Storeboy Portal (Isolated Role) ----------
$router->get('storeboy/login', [StoreboyController::class, 'loginForm']);
$router->get('storeboy', [StoreboyController::class, 'dashboard']);

$router->dispatchPage($method, $cleanPath, $context);
