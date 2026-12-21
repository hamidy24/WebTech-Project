<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Consistent JSON response and private error logging helper.
 * Emits both `success` (per API v1 spec) and `ok` (backward-compatible with frontend helpers).
 */
final class JsonResponse
{
    private static string $logDir = '';

    public static function setLogDir(string $dir): void
    {
        self::$logDir = $dir;
    }

    public static function success(array $payload = [], int $status = 200, string $message = ''): never
    {
        $out = array_merge(
            [
                'success' => true,
                'ok'      => true,
            ],
            $payload
        );
        if ($message !== '' && !isset($out['message'])) {
            $out['message'] = $message;
        }
        if (!isset($out['data'])) {
            $out['data'] = $payload;
        }
        self::send($out, $status);
    }

    public static function error(string $message, int $status = 400, array $errors = [], array $extra = []): never
    {
        $out = array_merge([
            'success' => false,
            'ok'      => false,
            'message' => $message,
            'error'   => $message,
        ], $extra);

        if ($errors !== []) {
            $out['errors'] = $errors;
        }

        self::send($out, $status);
    }

    public static function logError(string $context, \Throwable $e): void
    {
        $dir = self::$logDir ?: dirname(__DIR__) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs';
        if (!is_dir($dir)) {
            @mkdir($dir, 0750, true);
        }
        $line = sprintf(
            "[%s] %s: %s in %s:%d\n",
            gmdate('c'),
            $context,
            $e->getMessage(),
            $e->getFile(),
            $e->getLine()
        );
        @file_put_contents($dir . DIRECTORY_SEPARATOR . 'app.log', $line, FILE_APPEND | LOCK_EX);
    }

    private static function send(array $body, int $status): never
    {
        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: application/json; charset=utf-8');
            header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        }
        echo json_encode($body, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        exit;
    }
}
