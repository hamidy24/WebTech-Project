<?php
declare(strict_types=1);

/**
 * Cleans abandoned staged uploads older than 24 hours from storage/staging/ and MySQL media_uploads.
 * Usage: php scripts/cleanup_staging.php [--hours=24]
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$hours = 24;
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--hours=')) {
        $hours = max(1, (int) substr($arg, 8));
    }
}

$rootDir = dirname(__DIR__);
require_once $rootDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

$boot   = \App\Core\Bootstrap::init($rootDir);
$config = $boot['config'];
$dbCfg  = $boot['dbConfig'];
$cfgErr = \App\Core\ConfigValidator::collectErrors($config, $dbCfg);
if ($cfgErr !== []) {
    fwrite(STDERR, "Configuration error: " . implode(' ', $cfgErr) . "\n");
    exit(1);
}
$pdo    = \App\Core\Database::connect($dbCfg);

$removed = \App\Services\MediaUploadService::cleanupAbandonedStaging($pdo, $config, $hours * 3600);
echo "Expired and removed {$removed} abandoned staged image(s) older than {$hours}h.\n";
