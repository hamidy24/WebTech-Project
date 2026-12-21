<?php
declare(strict_types=1);

/**
 * CLI Storeboy Account Creator / PIN Reset Tool
 * Creates or resets a Storeboy employee account with a 6-digit hashed PIN.
 *
 * Usage:
 *   php scripts/seed_storeboy.php SB-1001 123456 "Warehouse Checker"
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

$code     = strtoupper(trim((string) ($argv[1] ?? '')));
$pin      = trim((string) ($argv[2] ?? ''));
$fullName = trim((string) ($argv[3] ?? 'Warehouse Storeboy'));

if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
    fwrite(STDERR, "Usage: php scripts/seed_storeboy.php <STOREBOY_ID> <PASSWORD_OR_PIN> [FULL_NAME]\n");
    fwrite(STDERR, "Example: php scripts/seed_storeboy.php storeboy1 <YourPassword> \"Warehouse Staff\"\n");
    exit(1);
}
if (!preg_match('/^\S{6,64}$/', $pin)) {
    fwrite(STDERR, "Error: Storeboy password/PIN must be 6 to 64 characters without spaces.\n");
    exit(1);
}

$pdo = \App\Core\Database::connect($dbCfg);
$existing = \App\Models\StoreboyUser::findByCode($pdo, $code);
$hash = password_hash($pin, PASSWORD_DEFAULT);

if ($existing) {
    \App\Models\StoreboyUser::resetPin($pdo, (int) $existing['id'], $hash);
    \App\Models\StoreboyUser::setStatus($pdo, (int) $existing['id'], 'active');
    echo "Updated Storeboy account {$code} ({$existing['full_name']}) -> status=active, PIN reset.\n";
} else {
    $created = \App\Models\StoreboyUser::create($pdo, $code, $fullName, $hash, 'cli-seed');
    echo "Created Storeboy account {$created['storeboyCode']} ({$created['fullName']}) -> role=storeboy, status=active.\n";
}
