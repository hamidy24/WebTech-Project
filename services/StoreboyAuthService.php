<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Middleware\CsrfMiddleware;
use App\Models\AdminUser;
use App\Models\StoreboyUser;
use PDO;

/**
 * Isolated Storeboy authentication, PIN policy, lockout governance, and Admin account management service.
 * Strictly isolated from Admin and Customer authentication sessions.
 */
final class StoreboyAuthService
{
    private const SESSION_KEY_TOKEN = 'storeboy_session';

    public static function recentIpFailures(PDO $pdo, string $ip, int $windowSeconds = 900): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        $st = $pdo->prepare(
            'SELECT COUNT(*) FROM security_events
             WHERE event_type = "storeboy_failed_login" AND ip_address = ? AND created_at >= ?'
        );
        $st->execute([substr($ip, 0, 45), $cutoff]);
        return (int) $st->fetchColumn();
    }

    public static function currentStoreboy(PDO $pdo, array $config): ?array
    {
        CsrfMiddleware::initSession($config);
        $sess = $_SESSION[self::SESSION_KEY_TOKEN] ?? null;
        if (!is_array($sess) || ($sess['role'] ?? '') !== 'storeboy') {
            return null;
        }
        $uid = (int) ($sess['id'] ?? 0);
        $ver = (int) ($sess['token_version'] ?? 0);
        if ($uid <= 0 || $ver <= 0) {
            self::clearSessionState();
            return null;
        }

        $ttl = (int) ($config['storeboy']['idle_ttl_seconds'] ?? 28800);
        $lastSeen = (int) ($sess['last_seen'] ?? 0);
        if ($lastSeen > 0 && (time() - $lastSeen) > $ttl) {
            self::clearSessionState();
            return null;
        }

        $row = StoreboyUser::findById($pdo, $uid);
        if (!$row || (string) $row['status'] !== 'active' || (int) $row['token_version'] !== $ver) {
            self::clearSessionState();
            return null;
        }

        $_SESSION[self::SESSION_KEY_TOKEN]['last_seen'] = time();
        return $row;
    }

    public static function requireValidSession(PDO $pdo, array $config): array
    {
        $row = self::currentStoreboy($pdo, $config);
        if (!$row) {
            JsonResponse::error('Storeboy authentication required.', 401, [], ['authRequired' => true]);
        }
        return $row;
    }

    public static function needsSetup(PDO $pdo, array $config): bool
    {
        $envPass = (string) ($config['storeboy']['env_password'] ?? '');
        if ($envPass !== '') {
            return false;
        }
        return StoreboyUser::countAll($pdo) === 0;
    }

    public static function status(PDO $pdo, array $config): array
    {
        CsrfMiddleware::initSession($config);
        $row = self::currentStoreboy($pdo, $config);
        return [
            'authenticated'    => $row !== null,
            'storeboy'         => $row ? StoreboyUser::toSafeArray($row) : null,
            'needsSetup'       => self::needsSetup($pdo, $config),
            'configuredViaEnv' => (string) ($config['storeboy']['env_password'] ?? '') !== '',
            'storeboyIdHint'   => (string) ($config['storeboy']['env_id'] ?? 'storeboy1'),
            'csrfToken'        => CsrfMiddleware::token($config),
        ];
    }

    public static function setupFirstStoreboy(PDO $pdo, array $config, array $input): array
    {
        CsrfMiddleware::initSession($config);
        if ((string) ($config['storeboy']['env_password'] ?? '') !== '') {
            JsonResponse::error('Storeboy credentials are managed via server environment configuration.', 403);
        }
        if (StoreboyUser::countAll($pdo) > 0) {
            JsonResponse::error('A Storeboy account already exists. Please sign in.', 409);
        }

        $code     = strtoupper(Validator::cleanString($input['storeboyId'] ?? ($input['storeboyCode'] ?? 'storeboy1'), 32));
        $fullName = Validator::cleanString($input['fullName'] ?? ($input['name'] ?? 'Warehouse Storeboy'), 120) ?: 'Warehouse Storeboy';
        $secret   = trim((string) ($input['password'] ?? ($input['pin'] ?? '')));

        if ($code === '' || !preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
            JsonResponse::error('Storeboy ID must be 3–32 characters using letters, numbers, underscore, or hyphen.', 422);
        }
        if (!preg_match('/^\S{6,64}$/', $secret)) {
            JsonResponse::error('Password must be 6–64 characters without spaces.', 422);
        }
        if (mb_strlen($fullName, 'UTF-8') < 2) {
            $fullName = 'Warehouse Storeboy';
        }

        $created = StoreboyUser::create($pdo, $code, $fullName, password_hash($secret, PASSWORD_DEFAULT), 'self-setup');
        $fresh   = StoreboyUser::findById($pdo, (int) $created['id']);
        if ($fresh) {
            StoreboyUser::clearFailedAndMarkLogin($pdo, (int) $fresh['id']);
            $fresh = StoreboyUser::findById($pdo, (int) $fresh['id']) ?: $fresh;
        }

        @session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY_TOKEN] = [
            'id'            => (int) ($fresh['id'] ?? $created['id']),
            'storeboy_code' => (string) ($fresh['storeboy_code'] ?? $created['storeboyCode']),
            'role'          => 'storeboy',
            'token_version' => (int) ($fresh['token_version'] ?? 1),
            'login_at'      => time(),
            'last_seen'     => time(),
        ];

        AdminUser::logActivity($pdo, null, 'storeboy_setup', 'storeboy_users', $code, "Initial Storeboy account {$code} ({$fullName}) claimed.");

        return [
            'authenticated' => true,
            'storeboy'      => $fresh ? StoreboyUser::toSafeArray($fresh) : $created,
            'csrfToken'     => CsrfMiddleware::token($config),
        ];
    }

    public static function login(PDO $pdo, array $config, array $input): array
    {
        CsrfMiddleware::initSession($config);
        $code   = strtoupper(Validator::cleanString($input['storeboyId'] ?? ($input['storeboyCode'] ?? ''), 32));
        $secret = trim((string) ($input['password'] ?? ($input['pin'] ?? '')));
        $ip     = AuthService::clientIp();

        if ($code === '' || !preg_match('/^[A-Z0-9_-]{3,32}$/', $code)) {
            JsonResponse::error('Enter a valid Storeboy ID.', 422);
        }
        if (!preg_match('/^\S{6,64}$/', $secret)) {
            JsonResponse::error('Password or PIN must be 6–64 characters without spaces.', 422);
        }

        $ipMaxFails = (int) ($config['storeboy']['ip_window_max_fails'] ?? 15);
        if (self::recentIpFailures($pdo, $ip, 900) >= $ipMaxFails) {
            AdminUser::logSecurityEvent($pdo, 'storeboy_ip_rate_limit', 'critical', $code, $ip, 'Blocked repeated Storeboy login failures by IP.');
            JsonResponse::error('Too many failed sign-in attempts from this device. Try again in 15 minutes.', 429);
        }

        $envId   = strtoupper(trim((string) ($config['storeboy']['env_id'] ?? 'storeboy1')));
        $envPass = (string) ($config['storeboy']['env_password'] ?? '');

        if ($envPass !== '' && $envId !== '' && hash_equals($envId, $code)) {
            $user = StoreboyUser::findByCode($pdo, $code);
            if ($user && (string) $user['status'] !== 'active') {
                AdminUser::logSecurityEvent($pdo, 'storeboy_disabled_login', 'warning', $code, $ip, "Disabled Storeboy \"{$code}\" attempted sign in.");
                JsonResponse::error('This Storeboy account is deactivated. Contact an administrator.', 403);
            }
            if ($user && !empty($user['locked_until'])) {
                $lockTs = strtotime((string) $user['locked_until'] . ' UTC');
                if ($lockTs !== false && $lockTs > time()) {
                    $mins = max(1, (int) ceil(($lockTs - time()) / 60));
                    JsonResponse::error("Account temporarily locked due to repeated invalid passwords. Try again in {$mins} minute(s).", 429, [], ['locked' => true]);
                }
            }
            if (!hash_equals($envPass, $secret)) {
                $maxAttempts = (int) ($config['storeboy']['max_pin_attempts'] ?? 5);
                $lockSeconds = (int) ($config['storeboy']['lockout_seconds'] ?? 900);
                if ($user) {
                    $res = StoreboyUser::recordFailedAttempt($pdo, (int) $user['id'], $maxAttempts, $lockSeconds);
                    AdminUser::logSecurityEvent($pdo, 'storeboy_failed_login', 'warning', $code, $ip, "Invalid Storeboy credential attempt #{$res['attempts']} for \"{$code}\".");
                    if ($res['lockedNow']) {
                        $mins = (int) ceil($lockSeconds / 60);
                        JsonResponse::error("Too many invalid sign-in attempts. This Storeboy account is locked for {$mins} minutes.", 429, [], ['locked' => true]);
                    }
                    $remaining = max(1, $maxAttempts - $res['attempts']);
                    JsonResponse::error("Invalid Storeboy ID or password ({$remaining} attempt" . ($remaining === 1 ? '' : 's') . " remaining before temporary lockout).", 401);
                }
                AdminUser::logSecurityEvent($pdo, 'storeboy_failed_login', 'warning', $code, $ip, "Invalid env-configured credential for Storeboy \"{$code}\".");
                JsonResponse::error('Invalid Storeboy ID or password.', 401);
            }

            if (!$user) {
                $created = StoreboyUser::create($pdo, $code, 'Warehouse Storeboy', password_hash($envPass, PASSWORD_DEFAULT), 'env');
                $user = StoreboyUser::findById($pdo, (int) $created['id']);
            }
            StoreboyUser::clearFailedAndMarkLogin($pdo, (int) $user['id']);
            $fresh = StoreboyUser::findById($pdo, (int) $user['id']) ?: $user;
        } else {
            if (self::needsSetup($pdo, $config)) {
                JsonResponse::error('Claim your first Storeboy account before signing in.', 409, [], ['needsSetup' => true]);
            }

            $user = StoreboyUser::findByCode($pdo, $code);
            if (!$user) {
                AdminUser::logSecurityEvent($pdo, 'storeboy_failed_login', 'warning', $code, $ip, "Unknown Storeboy ID \"{$code}\".");
                JsonResponse::error('Invalid Storeboy ID or password.', 401);
            }

            if ((string) $user['status'] !== 'active') {
                AdminUser::logSecurityEvent($pdo, 'storeboy_disabled_login', 'warning', $code, $ip, "Disabled Storeboy \"{$code}\" attempted sign in.");
                JsonResponse::error('This Storeboy account is deactivated. Contact an administrator.', 403);
            }

            if (!empty($user['locked_until'])) {
                $lockTs = strtotime((string) $user['locked_until'] . ' UTC');
                if ($lockTs !== false && $lockTs > time()) {
                    $mins = max(1, (int) ceil(($lockTs - time()) / 60));
                    JsonResponse::error("Account temporarily locked due to repeated invalid passwords. Try again in {$mins} minute(s).", 429, [], ['locked' => true]);
                }
            }

            if (!password_verify($secret, (string) $user['pin_hash'])) {
                $maxAttempts = (int) ($config['storeboy']['max_pin_attempts'] ?? 5);
                $lockSeconds = (int) ($config['storeboy']['lockout_seconds'] ?? 900);
                $res = StoreboyUser::recordFailedAttempt($pdo, (int) $user['id'], $maxAttempts, $lockSeconds);
                AdminUser::logSecurityEvent($pdo, 'storeboy_failed_login', 'warning', $code, $ip, "Invalid Storeboy credential attempt #{$res['attempts']} for \"{$code}\".");
                if ($res['lockedNow']) {
                    $mins = (int) ceil($lockSeconds / 60);
                    JsonResponse::error("Too many invalid sign-in attempts. This Storeboy account is locked for {$mins} minutes.", 429, [], ['locked' => true]);
                }
                $remaining = max(1, $maxAttempts - $res['attempts']);
                JsonResponse::error("Invalid Storeboy ID or password ({$remaining} attempt" . ($remaining === 1 ? '' : 's') . " remaining before temporary lockout).", 401);
            }

            if (password_needs_rehash((string) $user['pin_hash'], PASSWORD_DEFAULT)) {
                $pdo->prepare('UPDATE storeboy_users SET pin_hash = ? WHERE id = ?')
                    ->execute([password_hash($secret, PASSWORD_DEFAULT), (int) $user['id']]);
            }

            StoreboyUser::clearFailedAndMarkLogin($pdo, (int) $user['id']);
            $fresh = StoreboyUser::findById($pdo, (int) $user['id']) ?: $user;
        }

        // Regenerate PHP session ID cleanly and set strictly isolated storeboy role state
        @session_regenerate_id(true);
        $_SESSION[self::SESSION_KEY_TOKEN] = [
            'id'            => (int) $fresh['id'],
            'storeboy_code' => (string) $fresh['storeboy_code'],
            'role'          => 'storeboy',
            'token_version' => (int) $fresh['token_version'],
            'login_at'      => time(),
            'last_seen'     => time(),
        ];

        AdminUser::logActivity($pdo, null, 'storeboy_login', 'storeboy_users', (string) $fresh['storeboy_code'], "Storeboy {$fresh['storeboy_code']} ({$fresh['full_name']}) signed in.");

        return [
            'authenticated' => true,
            'storeboy'      => StoreboyUser::toSafeArray($fresh),
            'csrfToken'     => CsrfMiddleware::token($config),
        ];
    }

    public static function logout(PDO $pdo, array $config): void
    {
        CsrfMiddleware::initSession($config);
        $sess = $_SESSION[self::SESSION_KEY_TOKEN] ?? null;
        self::clearSessionState();
        @session_regenerate_id(true);
        if (is_array($sess) && !empty($sess['storeboy_code'])) {
            AdminUser::logActivity($pdo, null, 'storeboy_logout', 'storeboy_users', (string) $sess['storeboy_code'], "Storeboy {$sess['storeboy_code']} signed out.");
        }
    }

    private static function clearSessionState(): void
    {
        unset($_SESSION[self::SESSION_KEY_TOKEN]);
    }

    /**
     * Admin-only: create Storeboy account with optional custom ID and password (or auto-generated 6-digit PIN).
     */
    public static function adminCreate(PDO $pdo, array $input, string $adminId): array
    {
        $fullName = Validator::cleanString($input['fullName'] ?? ($input['name'] ?? ''), 120);
        $rawCode  = strtoupper(Validator::cleanString($input['storeboyCode'] ?? ($input['storeboyId'] ?? ''), 32));
        $rawPin   = trim((string) ($input['password'] ?? ($input['pin'] ?? '')));

        if (mb_strlen($fullName, 'UTF-8') < 2) {
            JsonResponse::error('Enter employee full name (minimum 2 characters).', 422);
        }

        if ($rawCode === '') {
            $code = StoreboyUser::generateNextCode($pdo);
        } else {
            if (!preg_match('/^[A-Z0-9_-]{3,32}$/', $rawCode)) {
                JsonResponse::error('Storeboy ID must be 3–32 characters using A–Z, 0–9, underscore, or hyphen.', 422);
            }
            if (StoreboyUser::findByCode($pdo, $rawCode) !== null) {
                JsonResponse::error("Storeboy ID \"{$rawCode}\" is already in use.", 409);
            }
            $code = $rawCode;
        }

        if ($rawPin === '') {
            $pin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
        } else {
            if (!preg_match('/^\S{6,64}$/', $rawPin)) {
                JsonResponse::error('Storeboy password/PIN must be 6–64 characters without spaces.', 422);
            }
            $pin = $rawPin;
        }

        $created = StoreboyUser::create($pdo, $code, $fullName, password_hash($pin, PASSWORD_DEFAULT), $adminId);
        AdminUser::logActivity($pdo, $adminId, 'storeboy_create', 'storeboy_users', $code, "Created Storeboy account {$code} ({$fullName}).");

        return [
            'storeboy'  => $created,
            'issuedPin' => $pin, // Returned once upon creation so Admin can hand credentials to staff
        ];
    }

    /**
     * Admin-only: toggle Storeboy active/disabled status or reset password / 6-digit PIN.
     */
    public static function adminUpdate(PDO $pdo, int $id, array $input, string $adminId): array
    {
        $existing = StoreboyUser::findById($pdo, $id);
        if (!$existing) {
            JsonResponse::error('Storeboy account not found.', 404);
        }

        $outPin = null;
        $updated = null;

        if (isset($input['status']) && in_array($input['status'], ['active', 'disabled'], true)) {
            $updated = StoreboyUser::setStatus($pdo, $id, (string) $input['status']);
            $verb = $input['status'] === 'active' ? 'Activated' : 'Deactivated';
            AdminUser::logActivity($pdo, $adminId, 'storeboy_status', 'storeboy_users', (string) $existing['storeboy_code'], "{$verb} Storeboy account {$existing['storeboy_code']}.");
        }

        if (!empty($input['resetPin']) || array_key_exists('pin', $input) || array_key_exists('password', $input)) {
            $rawPin = trim((string) ($input['password'] ?? ($input['pin'] ?? '')));
            if ($rawPin === '') {
                $rawPin = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
            } elseif (!preg_match('/^\S{6,64}$/', $rawPin)) {
                JsonResponse::error('New Storeboy password/PIN must be 6–64 characters without spaces.', 422);
            }
            $updated = StoreboyUser::resetPin($pdo, $id, password_hash($rawPin, PASSWORD_DEFAULT));
            $outPin = $rawPin;
            AdminUser::logActivity($pdo, $adminId, 'storeboy_pin_reset', 'storeboy_users', (string) $existing['storeboy_code'], "Reset password/PIN and invalidated active sessions for Storeboy {$existing['storeboy_code']}.");
        }

        if ($updated === null) {
            JsonResponse::error('No valid status or password update requested.', 400);
        }

        return [
            'storeboy'  => $updated,
            'issuedPin' => $outPin,
        ];
    }
}
