<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\JsonResponse;
use App\Services\AuthService;

/**
 * Ensures customer authentication via PHP session / session token cookie.
 */
final class AuthMiddleware
{
    public static function requireCustomer(array $context): array
    {
        $user = AuthService::currentUser($context['pdo'], $context['config']);
        if (!$user) {
            JsonResponse::error('Please sign in to continue.', 401);
        }
        // Controllers read the signed-in shopper from $ctx['user'];
        // 'customer' is kept as an alias so either key works.
        $context['user']     = $user;
        $context['customer'] = $user;
        return $context;
    }
}
