<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Shared MVC bootstrap:
 * - Registers PSR-4 autoloading across core/, controllers/, models/, services/, middleware/
 * - Loads environment config & database config
 * - Configures error display and private logging
 * - Computes public basePath & assetBase URLs for root or XAMPP subfolder deployments
 */
final class Bootstrap
{
    private static bool $autoloadRegistered = false;

    public static function registerAutoloader(string $rootDir): void
    {
        if (self::$autoloadRegistered) {
            return;
        }
        self::$autoloadRegistered = true;

        $prefixMap = [
            'App\\Core\\'        => $rootDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR,
            'App\\Controllers\\' => $rootDir . DIRECTORY_SEPARATOR . 'controllers' . DIRECTORY_SEPARATOR,
            'App\\Models\\'      => $rootDir . DIRECTORY_SEPARATOR . 'models' . DIRECTORY_SEPARATOR,
            'App\\Services\\'    => $rootDir . DIRECTORY_SEPARATOR . 'services' . DIRECTORY_SEPARATOR,
            'App\\Middleware\\'  => $rootDir . DIRECTORY_SEPARATOR . 'middleware' . DIRECTORY_SEPARATOR,
        ];

        spl_autoload_register(static function (string $class) use ($prefixMap): void {
            foreach ($prefixMap as $prefix => $baseDir) {
                if (!str_starts_with($class, $prefix)) {
                    continue;
                }
                $relative = substr($class, strlen($prefix));
                $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, $relative) . '.php';
                if (is_file($file)) {
                    require_once $file;
                }
                return;
            }
        });
    }

    /**
     * Loads and initializes application configuration.
     *
     * @return array{rootDir:string,config:array<string,mixed>,dbConfig:array<string,mixed>,basePath:string,assetBase:string}
     */
    public static function init(?string $rootDir = null): array
    {
        $root = $rootDir ?: dirname(__DIR__);
        self::registerAutoloader($root);

        $config   = require $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'app.php';
        $dbConfig = require $root . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'database.php';

        ConfigValidator::normalizeDebug($config);
        ConfigValidator::applyPhpRuntimeSettings($config);
        JsonResponse::setLogDir((string) ($config['paths']['logs'] ?? ($root . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs')));

        $basePath = self::detectBasePath($config);
        $assetBase = ($basePath !== '' ? $basePath : '') . '/assets';

        return [
            'rootDir'   => $root,
            'config'    => $config,
            'dbConfig'  => $dbConfig,
            'basePath'  => $basePath,
            'assetBase' => $assetBase,
        ];
    }

    public static function detectBasePath(array $config = []): string
    {
        $configuredUrl = trim((string) ($config['url'] ?? ''));
        if ($configuredUrl !== '') {
            $parsed = (string) parse_url($configuredUrl, PHP_URL_PATH);
            $trimmed = rtrim($parsed, '/');
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
        if ($scriptName === '') {
            return '';
        }

        foreach (['/api/v1/index.php', '/api/index.php', '/index.php'] as $suffix) {
            if (str_ends_with($scriptName, $suffix)) {
                $base = substr($scriptName, 0, -strlen($suffix));
                return rtrim($base, '/');
            }
        }

        $dir = rtrim(dirname($scriptName), '/');
        return $dir === '/' ? '' : $dir;
    }

    public static function pageUrl(string $path, string $basePath = ''): string
    {
        $clean = ltrim($path, '/');
        $prefix = rtrim($basePath, '/');
        if ($clean === '') {
            return $prefix === '' ? '/' : $prefix . '/';
        }
        return $prefix . '/' . $clean;
    }

    public static function assetUrl(string $path, string $basePath = ''): string
    {
        $clean = ltrim($path, '/');
        $prefix = rtrim($basePath, '/');
        return $prefix . '/assets/' . $clean;
    }
}
