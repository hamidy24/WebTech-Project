<?php
declare(strict_types=1);

/**
 * CLI Admin Account Provisioning Script (never stores or ships a hardcoded password).
 * Usage: php scripts/create_admin.php <admin_id> <role: owner|main_admin|inventory|sales|report_viewer>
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
$pdo    = \App\Core\Database::connect($dbCfg);

$adminId = trim((string) ($argv[1] ?? ''));
$role    = trim((string) ($argv[2] ?? 'owner'));
$allowedRoles = ['owner', 'main_admin', 'inventory', 'sales', 'report_viewer'];

if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $adminId)) {
    fwrite(STDERR, "Usage: php scripts/create_admin.php <admin_id (3-40 chars)> [role]\n");
    exit(1);
}
if (!in_array($role, $allowedRoles, true)) {
    fwrite(STDERR, "Invalid role. Allowed: " . implode(', ', $allowedRoles) . "\n");
    exit(1);
}

echo "Enter strong password (min 8 chars, upper+lower+number/symbol): ";
$password = trim((string) fgets(STDIN));
if (!\App\Core\Validator::isStrongPassword($password)) {
    fwrite(STDERR, "Password does not meet complexity requirements.\n");
    exit(1);
}

\App\Models\AdminUser::upsert($pdo, $adminId, ucfirst($role), password_hash($password, PASSWORD_DEFAULT), $role);
echo "Admin account \"{$adminId}\" ({$role}) saved with bcrypt/Argon2 password_hash.\n";
