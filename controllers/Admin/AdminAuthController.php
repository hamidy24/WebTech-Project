<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\Bootstrap;
use App\Core\JsonResponse;
use App\Core\View;
use App\Middleware\CsrfMiddleware;
use App\Services\AdminSessionService;

/**
 * Admin Authentication & 3-Slot Session Governance controller.
 */
final class AdminAuthController
{
    public static function loginForm(array $ctx): never
    {
        $pdo = $ctx['pdo'] ?? null;
        if ($pdo !== null) {
            try {
                $active = AdminSessionService::currentSession($pdo, $ctx['config']);
                if ($active !== null) {
                    $dest = Bootstrap::pageUrl('admin', (string) ($ctx['basePath'] ?? ''));
                    header('Location: ' . $dest);
                    exit;
                }
            } catch (\Throwable $e) {
                // Render login form safely; JS /api/admin/auth/status will surface error state
            }
        }

        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        View::render('admin/auth/login', [
            'pageTitle'       => 'Admin Sign In | BRUTBOX & CO.',
            'pageDescription' => 'Secure SQL-backed admin sign-in and first-run owner setup for BRUTBOX & CO.',
            'bodyClass'       => 'admin-login-body',
        ], 'admin', 200, $ctx);
    }

    public static function status(array $ctx): never
    {
        JsonResponse::success(AdminSessionService::status($ctx['pdo'], $ctx['config']));
    }

    public static function setup(array $ctx): never
    {
        $res = AdminSessionService::setupFirstAdmin($ctx['pdo'], $ctx['config'], $ctx['body']);
        JsonResponse::success($res, 201);
    }

    public static function login(array $ctx): never
    {
        $res = AdminSessionService::login($ctx['pdo'], $ctx['config'], $ctx['body']);
        JsonResponse::success($res);
    }

    public static function heartbeat(array $ctx): never
    {
        $pdo = $ctx['pdo'];
        $config = $ctx['config'];
        AdminSessionService::requireValidSession($pdo, $config);
        $activeCount = AdminSessionService::pruneExpired($pdo, $config);
        JsonResponse::success([
            'activeCount' => $activeCount,
            'maxAdmins'   => (int) $config['session']['max_admins'],
        ]);
    }

    public static function logout(array $ctx): never
    {
        AdminSessionService::logout($ctx['pdo'], $ctx['config']);
        JsonResponse::success(['csrfToken' => CsrfMiddleware::token($ctx['config'])]);
    }

    public static function slots(array $ctx): never
    {
        $slots = AdminSessionService::listActiveSlots($ctx['pdo'], $ctx['config']);
        JsonResponse::success(['slots' => $slots]);
    }

    public static function revokeSlot(array $ctx): never
    {
        $slot = (int) ($ctx['params']['slot'] ?? 0);
        if ($slot < 1 || $slot > 10) {
            JsonResponse::error('Invalid session slot number.', 400);
        }
        AdminSessionService::revokeSlot($ctx['pdo'], $slot, $ctx['admin']['admin_id']);
        JsonResponse::success(['slots' => AdminSessionService::listActiveSlots($ctx['pdo'], $ctx['config'])]);
    }
}
