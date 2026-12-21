<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Bootstrap;
use App\Core\JsonResponse;
use App\Core\View;
use App\Middleware\CsrfMiddleware;
use App\Models\Order;
use App\Models\User;
use App\Services\AuthService;

/**
 * Customer registration, login, session status, logout, and password update controller.
 */
final class AuthController
{
    public static function loginForm(array $ctx): never
    {
        View::render('auth/login', [
            'pageTitle'       => 'Sign In | BRUTBOX & CO.',
            'pageDescription' => 'Sign in to your BRUTBOX & CO. customer account to view orders, saved addresses, and wishlist.',
            'activeNav'       => 'account',
            'extraStyles'     => ['shop.css', 'preview.css', 'auth.css'],
            'errorMessage'    => (string) ($ctx['query']['error'] ?? ''),
            'csrfToken'       => CsrfMiddleware::token($ctx['config']),
        ], 'storefront', 200, $ctx);
    }

    public static function loginPost(array $ctx): never
    {
        try {
            $res = AuthService::login($ctx['pdo'], $ctx['config'], $ctx['body']);
            if (!empty($res['user'])) {
                $next = (string) ($ctx['query']['next'] ?? ($ctx['body']['next'] ?? 'account'));
                $safeNext = in_array(ltrim($next, '/'), ['checkout', 'account'], true) ? ltrim($next, '/') : 'account';
                header('Location: ' . Bootstrap::pageUrl($safeNext, (string) ($ctx['basePath'] ?? '')));
                exit;
            }
        } catch (\Throwable $e) {
            // Fall through to PRG error redirect
        }
        $msg = 'Invalid email or password.';
        header('Location: ' . Bootstrap::pageUrl('login', (string) ($ctx['basePath'] ?? '')) . '?error=' . urlencode($msg));
        exit;
    }

    public static function signupForm(array $ctx): never
    {
        View::render('auth/signup', [
            'pageTitle'       => 'Create Account | BRUTBOX & CO.',
            'pageDescription' => 'Register a BRUTBOX & CO. customer account for fast checkout and order history.',
            'activeNav'       => 'account',
            'extraStyles'     => ['shop.css', 'preview.css', 'auth.css'],
            'errorMessage'    => (string) ($ctx['query']['error'] ?? ''),
            'csrfToken'       => CsrfMiddleware::token($ctx['config']),
        ], 'storefront', 200, $ctx);
    }

    public static function signupPost(array $ctx): never
    {
        try {
            AuthService::signup($ctx['pdo'], $ctx['config'], $ctx['body']);
            $next = (string) ($ctx['query']['next'] ?? ($ctx['body']['next'] ?? 'account'));
            $safeNext = in_array(ltrim($next, '/'), ['checkout', 'account'], true) ? ltrim($next, '/') : 'account';
            header('Location: ' . Bootstrap::pageUrl($safeNext, (string) ($ctx['basePath'] ?? '')));
            exit;
        } catch (\Throwable $e) {
            $msg = 'Unable to register with the provided details.';
            header('Location: ' . Bootstrap::pageUrl('signup', (string) ($ctx['basePath'] ?? '')) . '?error=' . urlencode($msg));
            exit;
        }
    }

    public static function signup(array $ctx): never
    {
        $res = AuthService::signup($ctx['pdo'], $ctx['config'], $ctx['body']);
        JsonResponse::success($res, 201);
    }

    public static function login(array $ctx): never
    {
        $res = AuthService::login($ctx['pdo'], $ctx['config'], $ctx['body']);
        JsonResponse::success($res);
    }

    public static function me(array $ctx): never
    {
        $userRow = AuthService::currentUser($ctx['pdo'], $ctx['config']);
        $csrf    = CsrfMiddleware::token($ctx['config']);
        if (!$userRow) {
            JsonResponse::success([
                'authenticated' => false,
                'user'          => null,
                'orders'        => [],
                'csrfToken'     => $csrf,
            ]);
        }
        $safe = User::toSafeArray($ctx['pdo'], $userRow);
        $orders = Order::listForUser($ctx['pdo'], (int) $userRow['id'], $safe['email']);
        JsonResponse::success([
            'authenticated' => true,
            'user'          => $safe,
            'orders'        => $orders,
            'csrfToken'     => $csrf,
        ]);
    }

    public static function logout(array $ctx): never
    {
        AuthService::logout($ctx['config']);
        JsonResponse::success(['csrfToken' => CsrfMiddleware::token($ctx['config'])]);
    }

    public static function changePassword(array $ctx): never
    {
        AuthService::changePassword($ctx['pdo'], $ctx['user'], $ctx['body']);
        JsonResponse::success([], 200, 'Password updated successfully.');
    }
}
