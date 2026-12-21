<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\JsonResponse;
use App\Services\AdminSessionService;

/**
 * Verifies database-backed admin session (max 3 concurrent seats) and role permissions.
 */
final class AdminMiddleware
{
    public static function guard(?string $permission = null): callable
    {
        return static function (array $context) use ($permission): array {
            $admin = AdminSessionService::requireValidSession($context['pdo'], $context['config']);
            if ($permission !== null && !AdminSessionService::hasPermission($admin['role'], $permission, $context['config'])) {
                JsonResponse::error('Your admin role does not have permission for this action.', 403);
            }
            $context['admin'] = $admin;
            return $context;
        };
    }
}
