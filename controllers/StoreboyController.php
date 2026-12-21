<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Bootstrap;
use App\Core\JsonResponse;
use App\Core\Validator;
use App\Core\View;
use App\Middleware\CsrfMiddleware;
use App\Models\StoreboyScanLog;
use App\Models\StoreboyUser;
use App\Services\AuthService;
use App\Services\QrCodeService;
use App\Services\StoreboyAuthService;

/**
 * Strictly read-only Storeboy authentication and QR inventory lookup controller.
 * No product, price, order, customer, coupon, or inventory mutation routes exist here.
 */
final class StoreboyController
{
    public static function loginForm(array $ctx): never
    {
        $config = $ctx['config'];
        $pdo    = $ctx['pdo'] ?? null;
        $base   = (string) ($ctx['basePath'] ?? '');

        CsrfMiddleware::initSession($config);
        $csrfToken  = CsrfMiddleware::token($config);
        $dbError    = $ctx['dbError'] ?? null;
        $needsSetup = false;

        if ($pdo !== null) {
            try {
                $active = StoreboyAuthService::currentStoreboy($pdo, $config);
                if ($active !== null) {
                    header('Location: ' . Bootstrap::pageUrl('storeboy', $base));
                    exit;
                }
                $needsSetup = StoreboyAuthService::needsSetup($pdo, $config);
            } catch (\Throwable $e) {
                $dbError = !empty($config['debug'])
                    ? 'Database check: ' . $e->getMessage()
                    : 'Warehouse database service is unavailable. Verify MySQL and migration 002.';
            }
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        $bootstrapJson = json_encode([
            'csrfToken'      => $csrfToken,
            'dbError'        => $dbError,
            'needsSetup'     => $needsSetup,
            'storeboyIdHint' => (string) ($config['storeboy']['env_id'] ?? 'storeboy1'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        View::render('storeboy/login', [
            'pageTitle'       => 'Storeboy Login | BRUTBOX & CO.',
            'pageDescription' => 'BRUTBOX & CO. Storeboy warehouse & store read-only inventory lookup sign-in.',
            'bodyClass'       => 'sb-body sb-login-body',
            'bootstrapVar'    => 'BB_STOREBOY_LOGIN',
            'bootstrapJson'   => $bootstrapJson ?: '{}',
            'extraScripts'    => ['storeboy-login.js'],
        ], 'storeboy', 200, $ctx);
    }

    public static function dashboard(array $ctx): never
    {
        $config = $ctx['config'];
        $pdo    = $ctx['pdo'] ?? null;
        $base   = (string) ($ctx['basePath'] ?? '');

        CsrfMiddleware::initSession($config);
        $storeboy = null;
        if ($pdo !== null) {
            try {
                $storeboy = StoreboyAuthService::currentStoreboy($pdo, $config);
            } catch (\Throwable $e) {
                $storeboy = null;
            }
        }

        if ($storeboy === null) {
            header('Location: ' . Bootstrap::pageUrl('storeboy/login', $base) . '?reason=auth');
            exit;
        }

        $safeStoreboy = StoreboyUser::toSafeArray($storeboy);
        $csrfToken    = CsrfMiddleware::token($config);
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');

        $bootstrapJson = json_encode([
            'storeboy'       => $safeStoreboy,
            'csrfToken'      => $csrfToken,
            'currencySymbol' => (string) ($config['commerce']['currency_symbol'] ?? '৳'),
        ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

        View::render('storeboy/dashboard', [
            'pageTitle'       => 'Storeboy Inventory Check | BRUTBOX & CO.',
            'pageDescription' => 'BRUTBOX & CO. Storeboy read-only QR warehouse and physical store stock checker.',
            'bodyClass'       => 'sb-body',
            'safeStoreboy'    => $safeStoreboy,
            'bootstrapVar'    => 'BB_STOREBOY',
            'bootstrapJson'   => $bootstrapJson ?: '{}',
            'extraScripts'    => ['vendor/jsQR.js', 'storeboy.js'],
        ], 'storeboy', 200, $ctx);
    }

    public static function status(array $ctx): never
    {
        $res = StoreboyAuthService::status($ctx['pdo'], $ctx['config']);
        JsonResponse::success($res);
    }

    public static function setup(array $ctx): never
    {
        $res = StoreboyAuthService::setupFirstStoreboy($ctx['pdo'], $ctx['config'], $ctx['body']);
        JsonResponse::success($res, 201);
    }

    public static function login(array $ctx): never
    {
        $res = StoreboyAuthService::login($ctx['pdo'], $ctx['config'], $ctx['body']);
        JsonResponse::success($res);
    }

    public static function logout(array $ctx): never
    {
        StoreboyAuthService::logout($ctx['pdo'], $ctx['config']);
        JsonResponse::success([
            'authenticated' => false,
            'csrfToken'     => CsrfMiddleware::token($ctx['config']),
        ]);
    }

    public static function me(array $ctx): never
    {
        $row = StoreboyAuthService::currentStoreboy($ctx['pdo'], $ctx['config']);
        JsonResponse::success([
            'authenticated' => $row !== null,
            'storeboy'      => $row ? StoreboyUser::toSafeArray($row) : null,
            'csrfToken'     => CsrfMiddleware::token($ctx['config']),
        ]);
    }

    public static function lookup(array $ctx): never
    {
        $storeboy = $ctx['storeboy'];
        $code     = (string) ($ctx['query']['code'] ?? ($ctx['body']['code'] ?? ''));
        $method   = strtolower(trim((string) ($ctx['query']['method'] ?? ($ctx['body']['method'] ?? 'manual'))));
        $ip       = AuthService::clientIp();

        $res = QrCodeService::storeboyLookup($ctx['pdo'], $ctx['config'], $storeboy, $code, $method, $ip);
        JsonResponse::success($res);
    }

    public static function scanLog(array $ctx): never
    {
        $storeboy   = $ctx['storeboy'];
        $sbId       = (int) $storeboy['id'];
        $code       = Validator::cleanString($ctx['body']['code'] ?? '', 64);
        $method     = strtolower(trim((string) ($ctx['body']['method'] ?? 'camera')));
        $outcome    = strtolower(trim((string) ($ctx['body']['outcome'] ?? 'found')));
        $variantId  = isset($ctx['body']['variantId']) && ctype_digit((string) $ctx['body']['variantId']) ? (int) $ctx['body']['variantId'] : null;
        $qrCodeId   = isset($ctx['body']['qrCodeId']) && ctype_digit((string) $ctx['body']['qrCodeId']) ? (int) $ctx['body']['qrCodeId'] : null;

        if ($code === '') {
            JsonResponse::error('Lookup code is required for scan logging.', 422);
        }

        $maxPerMin = (int) ($ctx['config']['storeboy']['lookup_rate_per_min'] ?? 60);
        if (StoreboyScanLog::countRecentByStoreboy($ctx['pdo'], $sbId, 60) >= $maxPerMin) {
            JsonResponse::error('Scan log rate limit exceeded.', 429);
        }

        StoreboyScanLog::record($ctx['pdo'], $sbId, $qrCodeId, $variantId, $code, $method, $outcome, AuthService::clientIp());
        JsonResponse::success(['logged' => true], 201);
    }
}
