<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Presentation-only PHP View renderer with layouts, partials, XSS escaping,
 * and automatic basePath / assetBase injection.
 */
final class View
{
    public static function e(mixed $value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }

    public static function render(
        string $viewName,
        array $data = [],
        ?string $layout = 'storefront',
        int $status = 200,
        array $ctx = []
    ): never {
        $viewsDir = (string) ($ctx['config']['paths']['views'] ?? (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'views'));
        $viewFile = $viewsDir . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, ltrim($viewName, '/')) . '.php';

        if (!is_file($viewFile)) {
            if (!headers_sent()) {
                http_response_code(500);
                header('Content-Type: text/html; charset=utf-8');
            }
            echo '<!DOCTYPE html><html lang="en"><body><h1>View template missing</h1></body></html>';
            exit;
        }

        $basePath  = (string) ($ctx['basePath'] ?? Bootstrap::detectBasePath($ctx['config'] ?? []));
        $assetBase = (string) ($ctx['assetBase'] ?? (($basePath !== '' ? $basePath : '') . '/assets'));

        $vars = array_merge([
            'basePath'  => $basePath,
            'assetBase' => $assetBase,
            'viewsDir'  => $viewsDir,
            'e'         => [self::class, 'e'],
            'url'       => static fn(string $p = ''): string => Bootstrap::pageUrl($p, $basePath),
            'asset'     => static fn(string $p): string => Bootstrap::assetUrl($p, $basePath),
        ], $data);

        $content = self::capture($viewFile, $vars);

        if ($layout !== null && $layout !== '') {
            $layoutFile = $viewsDir . DIRECTORY_SEPARATOR . 'layouts' . DIRECTORY_SEPARATOR . ltrim($layout, '/') . '.php';
            if (is_file($layoutFile)) {
                $vars['content'] = $content;
                $content = self::capture($layoutFile, $vars);
            }
        }

        if (!headers_sent()) {
            http_response_code($status);
            header('Content-Type: text/html; charset=utf-8');
            header('X-Content-Type-Options: nosniff');
            header('X-Frame-Options: SAMEORIGIN');
        }
        echo $content;
        exit;
    }

    public static function partial(string $partialName, array $vars = []): string
    {
        $viewsDir = (string) ($vars['viewsDir'] ?? (dirname(__DIR__) . DIRECTORY_SEPARATOR . 'views'));
        $file = $viewsDir . DIRECTORY_SEPARATOR . 'partials' . DIRECTORY_SEPARATOR . ltrim($partialName, '/') . '.php';
        if (!is_file($file)) {
            return '';
        }
        return self::capture($file, $vars);
    }

    private static function capture(string $__file, array $__vars): string
    {
        extract($__vars, EXTR_SKIP);
        ob_start();
        require $__file;
        return (string) ob_get_clean();
    }
}
