<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Lightweight, safe .env loader without external dependencies.
 * Reads key=value pairs without overwriting already-defined server environment variables.
 */
final class Env
{
    private static bool $loaded = false;
    private static string $loadedPath = '';
    private static bool $envFilePresent = false;

    public static function load(string $envFile): void
    {
        if (self::$loaded) {
            return;
        }
        self::$loaded = true;
        self::$loadedPath = $envFile;

        if (!is_file($envFile) || !is_readable($envFile)) {
            self::$envFilePresent = false;
            return;
        }
        self::$envFilePresent = true;

        $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
        if ($lines === false) {
            return;
        }

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '' || str_starts_with($trimmed, '#')) {
                continue;
            }
            $pos = strpos($trimmed, '=');
            if ($pos === false) {
                continue;
            }
            $key = trim(substr($trimmed, 0, $pos));
            $val = trim(substr($trimmed, $pos + 1));

            if ($key === '' || !preg_match('/^[A-Z0-9_]+$/', $key)) {
                continue;
            }

            if (
                (str_starts_with($val, '"') && str_ends_with($val, '"') && strlen($val) >= 2) ||
                (str_starts_with($val, "'") && str_ends_with($val, "'") && strlen($val) >= 2)
            ) {
                $val = substr($val, 1, -1);
            }

            if (getenv($key) === false && !array_key_exists($key, $_ENV)) {
                putenv("{$key}={$val}");
                $_ENV[$key] = $val;
                $_SERVER[$key] = $val;
            }
        }
    }

    public static function isEnvFilePresent(): bool
    {
        return self::$envFilePresent;
    }

    public static function loadedPath(): string
    {
        return self::$loadedPath;
    }

    public static function has(string $key): bool
    {
        if (array_key_exists($key, $_ENV) || array_key_exists($key, $_SERVER)) {
            return true;
        }
        return getenv($key) !== false;
    }

    public static function get(string $key, ?string $default = null): ?string
    {
        if (array_key_exists($key, $_ENV)) {
            return (string) $_ENV[$key];
        }
        if (array_key_exists($key, $_SERVER)) {
            return (string) $_SERVER[$key];
        }
        $val = getenv($key);
        if ($val === false) {
            return $default;
        }
        return (string) $val;
    }

    public static function int(string $key): ?int
    {
        $raw = self::get($key);
        if ($raw === null) {
            return null;
        }
        $trimmed = trim($raw);
        if ($trimmed === '' || !preg_match('/^-?\d+$/', $trimmed)) {
            return null;
        }
        return (int) $trimmed;
    }

    public static function bool(string $key): ?bool
    {
        $raw = self::get($key);
        if ($raw === null) {
            return null;
        }
        $lower = strtolower(trim($raw));
        if (in_array($lower, ['1', 'true', 'yes', 'on'], true)) {
            return true;
        }
        if (in_array($lower, ['0', 'false', 'no', 'off'], true)) {
            return false;
        }
        return null;
    }

    /**
     * Parses WxH (e.g. "1200x1200") or single square dimension ("1200").
     *
     * @return array{width:int,height:int,label:string}|null
     */
    public static function dimensions(string $key): ?array
    {
        $raw = strtolower(trim((string) self::get($key, '')));
        if ($raw === '') {
            return null;
        }
        if (preg_match('/^(\d+)\s*[x×]\s*(\d+)$/', $raw, $m)) {
            $w = (int) $m[1];
            $h = (int) $m[2];
            if ($w > 0 && $h > 0) {
                return ['width' => $w, 'height' => $h, 'label' => "{$w}x{$h}"];
            }
            return null;
        }
        if (preg_match('/^(\d+)$/', $raw, $m)) {
            $side = (int) $m[1];
            if ($side > 0) {
                return ['width' => $side, 'height' => $side, 'label' => "{$side}x{$side}"];
            }
        }
        return null;
    }
}
