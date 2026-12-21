<?php
declare(strict_types=1);

/**
 * CLI Environment & MySQL Schema Verification Script
 * Run: php scripts/check_environment.php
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

echo "============================================================\n";
echo "BRUTBOX & CO. — PHP & MySQL Environment Check\n";
echo "============================================================\n\n";

$pass = true;
$check = static function (string $label, bool $ok, string $detail = '') use (&$pass): void {
    $tag = $ok ? '[PASS]' : '[FAIL]';
    if (!$ok) {
        $pass = false;
    }
    echo sprintf("%-8s %-38s %s\n", $tag, $label, $detail);
};

$check('PHP Version >= 8.1', version_compare(PHP_VERSION, '8.1.0', '>='), 'Running PHP ' . PHP_VERSION);
foreach (['pdo', 'pdo_mysql', 'fileinfo', 'mbstring', 'openssl', 'json'] as $ext) {
    $check("Extension: {$ext}", extension_loaded($ext), extension_loaded($ext) ? 'loaded' : 'MISSING in php.ini');
}
echo sprintf("%-8s %-38s %s\n", extension_loaded('gd') ? '[PASS]' : '[WARN]', 'Extension: gd (1200px image crop)', extension_loaded('gd') ? 'loaded' : 'not loaded (fallback skips resize)');

$envExists = is_file($rootDir . DIRECTORY_SEPARATOR . '.env');
$check('.env file present', $envExists, $envExists ? '.env found' : 'Copy .env.example to .env and configure DB_*');

$cfgErrors = \App\Core\ConfigValidator::collectErrors($config, $dbCfg);
$check(
    'Environment config validation',
    $cfgErrors === [],
    $cfgErrors === [] ? ('ENV=' . $config['env'] . ' DEBUG=' . ($config['debug'] ? 'true' : 'false') . ' REC=' . $config['uploads']['recommended_label']) : implode(' | ', $cfgErrors)
);

$iniCheck = \App\Core\ConfigValidator::checkPhpUploadIni($config);
$iniSummary = 'file_uploads=' . ($iniCheck['ini']['fileUploads'] ? 'On' : 'Off')
    . ', upload_max_filesize=' . $iniCheck['ini']['uploadMaxFilesize']
    . ', post_max_size=' . $iniCheck['ini']['postMaxSize']
    . ', max_file_uploads=' . $iniCheck['ini']['maxFileUploads'];
$check(
    'php.ini upload compatibility',
    $iniCheck['compatible'],
    $iniCheck['compatible'] ? $iniSummary : ($iniSummary . ' -> ' . implode(' ', $iniCheck['issues']))
);
foreach ($iniCheck['warnings'] as $warn) {
    echo sprintf("%-8s %-38s %s\n", '[WARN]', 'php.ini recommendation', $warn);
}

foreach (['logs' => $config['paths']['logs'], 'staging' => $config['paths']['staging'], 'uploads' => $config['paths']['uploads']] as $name => $dir) {
    if (!is_dir($dir)) {
        @mkdir($dir, 0755, true);
    }
    $ok = is_dir($dir) && is_writable($dir);
    $check("Writable dir: {$name}", $ok, $dir);
}

try {
    $pdo = \App\Core\Database::connect($dbCfg);
    $ver = (string) $pdo->query('SELECT VERSION()')->fetchColumn();
    $check('MySQL/MariaDB PDO connection', true, "Connected to {$dbCfg['database']} ({$ver})");

    $requiredTables = ['users', 'categories', 'colors', 'size_groups', 'sizes', 'attribute_definitions', 'products', 'product_variants', 'product_images', 'orders', 'order_items', 'coupons', 'admin_users', 'admin_sessions'];
    $existing = $pdo->query('SHOW TABLES')->fetchAll(PDO::FETCH_COLUMN);
    $missing  = array_diff($requiredTables, $existing);
    $check('Normalized schema tables', $missing === [], $missing === [] ? count($existing) . ' tables found' : 'Missing: ' . implode(', ', $missing));

    $storeboyTables = ['storeboy_users', 'product_qr_codes', 'storeboy_scan_logs'];
    $missingSb = array_diff($storeboyTables, $existing);
    echo sprintf(
        "%-8s %-38s %s\n",
        $missingSb === [] ? '[PASS]' : '[WARN]',
        'STOREBOY QR schema (002_storeboy_qr)',
        $missingSb === [] ? '3 Storeboy tables found' : ('Run database/migrations/002_storeboy_qr.sql (missing: ' . implode(', ', $missingSb) . ')')
    );
} catch (\Throwable $e) {
    $check('MySQL/MariaDB PDO connection', false, $e->getMessage());
}

echo "\n" . ($pass ? "ALL REQUIRED CHECKS PASSED.\n" : "SOME REQUIRED CHECKS FAILED — fix items marked [FAIL] above.\n");
exit($pass ? 0 : 1);
