<?php
declare(strict_types=1);

namespace App\Core;

/**
 * Validates required server-side environment variables at application startup,
 * enforces APP_DEBUG safety in production, and verifies php.ini upload limits.
 * Never outputs or logs database passwords or sensitive host credentials.
 */
final class ConfigValidator
{
    private const REQUIRED_KEYS = [
        'APP_ENV',
        'APP_DEBUG',
        'DB_HOST',
        'DB_PORT',
        'DB_NAME',
        'DB_USER',
        'DB_PASS',
        'SESSION_NAME',
        'SESSION_LIFETIME',
        'ADMIN_SESSION_TTL',
        'ADMIN_MAX_SESSIONS',
        'UPLOAD_MAX_BYTES',
        'STAGING_MAX_BATCH',
        'GALLERY_MAX_PHOTOS',
        'RECOMMENDED_IMAGE_SIZE',
    ];

    /**
     * Validates all required configuration keys and returns any errors found.
     *
     * @return string[] List of human-readable validation errors (safe for startup/health messages; zero secrets).
     */
    public static function collectErrors(array $appConfig, array $dbConfig): array
    {
        $errors = [];

        foreach (self::REQUIRED_KEYS as $key) {
            if (!Env::has($key)) {
                $errors[] = "Missing required environment variable: {$key}.";
            }
        }

        $env = strtolower(trim((string) ($appConfig['env'] ?? '')));
        if ($env !== '' && !in_array($env, ['development', 'local', 'staging', 'production'], true)) {
            $errors[] = 'APP_ENV must be one of: development, local, staging, production.';
        }

        if (Env::has('APP_DEBUG') && Env::bool('APP_DEBUG') === null) {
            $errors[] = 'APP_DEBUG must be a valid boolean (true or false).';
        }

        if (trim((string) ($dbConfig['host'] ?? '')) === '') {
            $errors[] = 'DB_HOST must be a non-empty hostname or IP address.';
        }

        $port = $dbConfig['port_int'] ?? null;
        if (!is_int($port) || $port < 1 || $port > 65535) {
            $errors[] = 'DB_PORT must be a valid TCP port between 1 and 65535.';
        }

        if (trim((string) ($dbConfig['database'] ?? '')) === '') {
            $errors[] = 'DB_NAME must be a non-empty database name.';
        }

        if (trim((string) ($dbConfig['username'] ?? '')) === '') {
            $errors[] = 'DB_USER must be a non-empty database username.';
        }

        $sessName = (string) ($appConfig['session']['name'] ?? '');
        if ($sessName === '' || !preg_match('/^[A-Za-z0-9_-]{3,64}$/', $sessName)) {
            $errors[] = 'SESSION_NAME must be 3–64 characters using letters, numbers, underscores, or hyphens.';
        }

        $sessLife = $appConfig['session']['lifetime'] ?? null;
        if (!is_int($sessLife) || $sessLife < 60) {
            $errors[] = 'SESSION_LIFETIME must be an integer >= 60 seconds.';
        }

        $adminTtl = $appConfig['session']['admin_ttl'] ?? null;
        if (!is_int($adminTtl) || $adminTtl < 30) {
            $errors[] = 'ADMIN_SESSION_TTL must be an integer >= 30 seconds.';
        }

        $maxAdmins = $appConfig['session']['max_admins'] ?? null;
        if (!is_int($maxAdmins) || $maxAdmins < 1 || $maxAdmins > 20) {
            $errors[] = 'ADMIN_MAX_SESSIONS must be an integer between 1 and 20.';
        }

        $maxBytes = $appConfig['uploads']['max_bytes'] ?? null;
        if (!is_int($maxBytes) || $maxBytes < 102400) {
            $errors[] = 'UPLOAD_MAX_BYTES must be an integer >= 102400 bytes.';
        }

        $stagingMax = $appConfig['uploads']['staging_batch'] ?? null;
        if (!is_int($stagingMax) || $stagingMax < 1 || $stagingMax > 100) {
            $errors[] = 'STAGING_MAX_BATCH must be an integer between 1 and 100.';
        }

        $galleryMax = $appConfig['uploads']['gallery_max'] ?? null;
        if (!is_int($galleryMax) || $galleryMax < 1 || $galleryMax > 24) {
            $errors[] = 'GALLERY_MAX_PHOTOS must be an integer between 1 and 24.';
        }

        $recW = $appConfig['uploads']['recommended_width'] ?? null;
        $recH = $appConfig['uploads']['recommended_height'] ?? null;
        if (!is_int($recW) || !is_int($recH) || $recW < 200 || $recH < 200 || $recW > 8000 || $recH > 8000) {
            $errors[] = 'RECOMMENDED_IMAGE_SIZE must be formatted as WIDTHxHEIGHT (e.g. 1200x1200) between 200 and 8000 px.';
        }

        return array_values(array_unique($errors));
    }

    /**
     * Validates startup configuration and halts HTTP requests with a clear 500 JSON error if invalid.
     */
    public static function assertValidForHttp(array &$appConfig, array $dbConfig): void
    {
        self::normalizeDebug($appConfig);
        $errors = self::collectErrors($appConfig, $dbConfig);
        if ($errors !== []) {
            $summary = 'Server configuration error: ' . implode(' ', array_slice($errors, 0, 5));
            JsonResponse::error($summary, 500, ['config' => $errors]);
        }
        self::applyPhpRuntimeSettings($appConfig);
    }

    /**
     * Ensures APP_DEBUG is strictly disabled outside local/development environments.
     */
    public static function normalizeDebug(array &$appConfig): void
    {
        $env = strtolower(trim((string) ($appConfig['env'] ?? '')));
        $rawDebug = (bool) ($appConfig['debug'] ?? false);
        $appConfig['debug'] = in_array($env, ['development', 'local'], true) && $rawDebug;
    }

    public static function applyPhpRuntimeSettings(array $appConfig): void
    {
        $debug = !empty($appConfig['debug']);
        @ini_set('display_errors', $debug ? '1' : '0');
        @ini_set('display_startup_errors', $debug ? '1' : '0');
        error_reporting($debug ? E_ALL : (E_ALL & ~E_DEPRECATED & ~E_STRICT));
    }

    /**
     * Converts php.ini shorthand sizes (e.g. 16M, 128M, 2G, -1) into bytes.
     */
    public static function parseIniBytes(string $value): int
    {
        $trimmed = trim($value);
        if ($trimmed === '' || $trimmed === '-1') {
            return $trimmed === '-1' ? -1 : 0;
        }
        $unit = strtolower(substr($trimmed, -1));
        $num = (float) $trimmed;
        return match ($unit) {
            'g' => (int) round($num * 1024 * 1024 * 1024),
            'm' => (int) round($num * 1024 * 1024),
            'k' => (int) round($num * 1024),
            default => (int) round($num),
        };
    }

    /**
     * Verifies php.ini upload settings against UPLOAD_MAX_BYTES and chunked upload expectations.
     *
     * @return array{compatible:bool,issues:string[],warnings:string[],ini:array<string,mixed>}
     */
    public static function checkPhpUploadIni(array $appConfig): array
    {
        $maxBytes      = (int) ($appConfig['uploads']['max_bytes'] ?? 0);
        $chunkFiles    = (int) ($appConfig['uploads']['chunk_max_files'] ?? 4);
        $fileUploadsOn = filter_var((string) ini_get('file_uploads'), FILTER_VALIDATE_BOOLEAN);
        $uploadMaxRaw  = (string) ini_get('upload_max_filesize');
        $postMaxRaw    = (string) ini_get('post_max_size');
        $maxFilesRaw   = (int) ini_get('max_file_uploads');
        $memoryRaw     = (string) ini_get('memory_limit');

        $uploadMaxBytes = self::parseIniBytes($uploadMaxRaw);
        $postMaxBytes   = self::parseIniBytes($postMaxRaw);
        $memoryBytes    = self::parseIniBytes($memoryRaw);

        $issues   = [];
        $warnings = [];

        if (!$fileUploadsOn) {
            $issues[] = 'php.ini file_uploads is Off; multipart image uploads will fail.';
        }
        if ($maxBytes > 0 && $uploadMaxBytes >= 0 && $uploadMaxBytes < $maxBytes) {
            $issues[] = "php.ini upload_max_filesize ({$uploadMaxRaw}) is smaller than UPLOAD_MAX_BYTES ({$maxBytes} bytes).";
        }
        if ($maxBytes > 0 && $postMaxBytes > 0 && $postMaxBytes < $maxBytes) {
            $issues[] = "php.ini post_max_size ({$postMaxRaw}) is smaller than UPLOAD_MAX_BYTES ({$maxBytes} bytes).";
        } elseif ($maxBytes > 0 && $postMaxBytes > 0 && $postMaxBytes < ($maxBytes * 2)) {
            $warnings[] = "php.ini post_max_size ({$postMaxRaw}) only fits a single max-size file; set post_max_size >= 64M for smoother chunked batches.";
        }
        if ($maxFilesRaw > 0 && $maxFilesRaw < $chunkFiles) {
            $issues[] = "php.ini max_file_uploads ({$maxFilesRaw}) is below chunk batch size ({$chunkFiles}).";
        }
        if ($memoryBytes > 0 && $memoryBytes < (128 * 1024 * 1024)) {
            $warnings[] = "php.ini memory_limit ({$memoryRaw}) is below 128M; GD processing of large 1200x1200 photos recommends >= 128M.";
        }

        return [
            'compatible' => $issues === [],
            'issues'     => $issues,
            'warnings'   => $warnings,
            'ini'        => [
                'fileUploads'       => $fileUploadsOn,
                'uploadMaxFilesize' => $uploadMaxRaw,
                'uploadMaxBytes'    => $uploadMaxBytes,
                'postMaxSize'       => $postMaxRaw,
                'postMaxBytes'      => $postMaxBytes,
                'maxFileUploads'    => $maxFilesRaw,
                'memoryLimit'       => $memoryRaw,
            ],
        ];
    }
}
