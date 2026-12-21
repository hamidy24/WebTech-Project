<?php
declare(strict_types=1);

/**
 * CLI Idempotent Variant QR Code Backfill Script
 * Assigns a unique BBQ-XXXXXX QR identifier to every existing active product variant
 * that does not currently have an active QR code. Existing active QR codes are untouched.
 *
 * Usage:
 *   php scripts/backfill_qr_codes.php
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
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

$pdo = \App\Core\Database::connect($dbCfg);
$res = \App\Services\QrCodeService::backfillMissing($pdo, 'cli-backfill');
echo "QR Backfill complete: assigned {$res['created']} new variant QR code(s).\n";
