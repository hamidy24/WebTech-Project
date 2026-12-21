<?php
declare(strict_types=1);

namespace App\Middleware;

use App\Core\JsonResponse;

/**
 * CSRF & same-origin verification for cookie-authenticated state-changing requests.
 */
final class CsrfMiddleware
{
    public static function initSession(array $config): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }

        $isHttps = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off')
            || (($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '') === 'https');

        $sessName = (string) $config['session']['name'];
        $sessLife = (int) $config['session']['lifetime'];

        session_name($sessName);
        session_set_cookie_params([
            'lifetime' => $sessLife,
            'path'     => '/',
            'secure'   => $isHttps,
            'httponly' => true,
            'samesite' => $isHttps ? 'None' : 'Lax',
        ]);
        @session_start();

        if (empty($_SESSION['csrf_token'])) {
            $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
        }
    }

    public static function token(array $config): string
    {
        self::initSession($config);
        return (string) ($_SESSION['csrf_token'] ?? '');
    }

    public static function verify(array $context): array
    {
        $config = $context['config'];
        self::initSession($config);

        $method = strtoupper((string) ($_SERVER['REQUEST_METHOD'] ?? 'GET'));
        if (in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            return $context;
        }

        $sessionToken = (string) ($_SESSION['csrf_token'] ?? '');
        $headerToken  = (string) ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? '');
        $xrw          = (string) ($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '');

        if ($sessionToken !== '' && $headerToken !== '' && hash_equals($sessionToken, $headerToken)) {
            return $context;
        }

        // Allow same-origin AJAX calls bearing X-Requested-With when Origin/Referer host matches Host
        $host = strtolower((string) ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? $_SERVER['HTTP_HOST'] ?? ''));
        $originRaw = (string) ($_SERVER['HTTP_ORIGIN'] ?? $_SERVER['HTTP_REFERER'] ?? '');
        $originHost = $originRaw !== '' ? strtolower((string) (parse_url($originRaw, PHP_URL_HOST) ?? '')) : '';
        $originPort = $originRaw !== '' ? (string) (parse_url($originRaw, PHP_URL_PORT) ?? '') : '';
        $originHostPort = $originPort !== '' ? "{$originHost}:{$originPort}" : $originHost;

        $sameHost = $host !== '' && ($originHost === $host || $originHostPort === $host || explode(':', $host)[0] === $originHost);
        if ($xrw === 'XMLHttpRequest' && ($originRaw === '' || $sameHost)) {
            return $context;
        }

        JsonResponse::error('CSRF verification failed. Refresh the page and try again.', 403);
    }
}
