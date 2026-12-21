<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\JsonResponse;
use App\Services\StoreboyAuthService;

/**
 * Enforces strictly isolated `storeboy` role session authentication.
 * Admin and Customer sessions NEVER grant access to Storeboy routes, and
 * Storeboy sessions NEVER grant access to Admin or Customer routes.
 */
final class StoreboyMiddleware
{
    public static function guard(): callable
    {
        return static function (array $context): array {
            return self::requireStoreboy($context);
        };
    }

    public static function requireStoreboy(array $context): array
    {
        $storeboy = StoreboyAuthService::requireValidSession($context['pdo'], $context['config']);
        if (($storeboy['role'] ?? '') !== 'storeboy') {
            JsonResponse::error('Access denied: storeboy authorization required.', 403);
        }
        $context['storeboy'] = $storeboy;
        return $context;
    }
}
