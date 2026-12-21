<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Middleware\CsrfMiddleware;
use App\Models\AdminUser;
use App\Models\User;
use PDO;

/**
 * Globally enforces the 3-active-admin concurrent session cap inside InnoDB transactions
 * using dedicated slot numbers (1..maxAdmins), inactivity timeouts, and RBAC permission checks.
 */
final class AdminSessionService
{
    public static function pruneExpired(PDO $pdo, array $config): int
    {
        $ttl = (int) $config['session']['admin_ttl'];
        $now = time();
        $idleCutoff = $now - $ttl;
        $pdo->prepare('DELETE FROM admin_sessions WHERE last_seen_at < ? OR expires_at < ?')->execute([$idleCutoff, $now]);
        return (int) $pdo->query('SELECT COUNT(*) FROM admin_sessions')->fetchColumn();
    }

    public static function needsSetup(PDO $pdo, array $config): bool
    {
        $envPass = (string) ($config['admin_env']['passcode'] ?? '');
        if ($envPass !== '') {
            return false;
        }
        return AdminUser::countAll($pdo) === 0;
    }

    public static function status(PDO $pdo, array $config): array
    {
        CsrfMiddleware::initSession($config);
        $activeCount = self::pruneExpired($pdo, $config);
        $current = self::currentSession($pdo, $config);

        return [
            'authenticated'    => $current !== null,
            'adminId'          => $current['admin_id'] ?? null,
            'role'             => $current['role'] ?? null,
            'slotNumber'       => $current !== null ? (int) $current['slot_number'] : null,
            'activeCount'      => $activeCount,
            'maxAdmins'        => (int) $config['session']['max_admins'],
            'idleTtlSeconds'   => (int) $config['session']['admin_ttl'],
            'needsSetup'       => self::needsSetup($pdo, $config),
            'configuredViaEnv' => (string) ($config['admin_env']['passcode'] ?? '') !== '',
            'adminIdHint'      => (string) ($config['admin_env']['id'] ?? 'admin1'),
            'csrfToken'        => CsrfMiddleware::token($config),
        ];
    }

    public static function currentSession(PDO $pdo, array $config): ?array
    {
        CsrfMiddleware::initSession($config);
        $rawToken = (string) ($_SESSION['admin_session_token'] ?? '');
        if ($rawToken === '') {
            return null;
        }
        $tokenHash = hash('sha256', $rawToken);
        $st = $pdo->prepare(
            'SELECT s.*, a.role, a.name AS admin_name, a.is_active
             FROM admin_sessions s
             JOIN admin_users a ON a.id = s.admin_id
             WHERE s.token_hash = ?
             LIMIT 1'
        );
        $st->execute([$tokenHash]);
        $row = $st->fetch();
        if (!$row || !(bool) $row['is_active']) {
            unset($_SESSION['admin_session_token'], $_SESSION['admin_id']);
            return null;
        }
        return $row;
    }

    public static function requireValidSession(PDO $pdo, array $config): array
    {
        self::pruneExpired($pdo, $config);
        $sess = self::currentSession($pdo, $config);
        if (!$sess) {
            JsonResponse::error('Admin authentication required.', 401);
        }
        $ttl = (int) $config['session']['admin_ttl'];
        $now = time();
        $pdo->prepare('UPDATE admin_sessions SET last_seen_at = ?, expires_at = ? WHERE token_hash = ?')
            ->execute([$now, $now + $ttl, $sess['token_hash']]);
        return $sess;
    }

    public static function hasPermission(string $role, string $permission, array $config): bool
    {
        $perms = $config['roles'][$role] ?? [];
        return in_array('*', $perms, true) || in_array($permission, $perms, true);
    }

    public static function setupFirstAdmin(PDO $pdo, array $config, array $input): array
    {
        if ((string) ($config['admin_env']['passcode'] ?? '') !== '') {
            JsonResponse::error('Admin credentials are managed via server environment configuration.', 403);
        }
        if (AdminUser::countAll($pdo) > 0) {
            JsonResponse::error('An admin account already exists. Please sign in.', 409);
        }

        $id       = Validator::cleanString($input['id'] ?? '', 40);
        $password = (string) ($input['password'] ?? '');
        $name     = Validator::cleanString($input['name'] ?? 'Store Owner', 120) ?: 'Store Owner';

        if (!preg_match('/^[a-zA-Z0-9_.-]{3,40}$/', $id)) {
            JsonResponse::error('Admin ID must be 3–40 letters, numbers, or _ . -', 422);
        }
        if (!Validator::isStrongPassword($password)) {
            JsonResponse::error('Password must be at least 8 characters with uppercase, lowercase, and a number or symbol.', 422);
        }

        AdminUser::upsert($pdo, $id, $name, password_hash($password, PASSWORD_DEFAULT), 'owner');
        AdminUser::logActivity($pdo, $id, 'admin', 'admin_users', $id, "Primary owner admin \"{$id}\" initialized.");

        return self::acquireSessionSlot($pdo, $config, $id);
    }

    public static function login(PDO $pdo, array $config, array $input): array
    {
        if (self::needsSetup($pdo, $config)) {
            JsonResponse::error('Create your first admin account before signing in.', 409, [], ['needsSetup' => true]);
        }

        $id       = Validator::cleanString($input['id'] ?? '', 80);
        $password = (string) ($input['password'] ?? '');
        $ip       = AuthService::clientIp();

        if (User::recentFailedAttempts($pdo, 'admin', $id, $ip, 900) >= 8) {
            AdminUser::logSecurityEvent($pdo, 'admin_rate_limit', 'critical', $id, $ip, 'Too many failed admin login attempts.');
            JsonResponse::error('Too many failed admin sign-in attempts. Wait 15 minutes before trying again.', 429);
        }

        $envId   = (string) ($config['admin_env']['id'] ?? 'admin1');
        $envPass = (string) ($config['admin_env']['passcode'] ?? '');
        $authorized = false;

        if ($envPass !== '') {
            if (hash_equals($envId, $id) && hash_equals($envPass, $password)) {
                $authorized = true;
                if (!AdminUser::findById($pdo, $id)) {
                    AdminUser::upsert($pdo, $id, 'Environment Admin', password_hash($envPass, PASSWORD_DEFAULT), 'owner');
                }
            }
        } else {
            $adminRow = AdminUser::findById($pdo, $id);
            if ($adminRow && password_verify($password, (string) $adminRow['password_hash'])) {
                $authorized = true;
                if (password_needs_rehash((string) $adminRow['password_hash'], PASSWORD_DEFAULT)) {
                    AdminUser::upsert($pdo, $id, (string) $adminRow['name'], password_hash($password, PASSWORD_DEFAULT), (string) $adminRow['role']);
                }
            }
        }

        if (!$authorized) {
            User::recordLoginAttempt($pdo, 'admin', $id, $ip, false);
            AdminUser::logSecurityEvent($pdo, 'admin_failed_login', 'warning', $id, $ip, "Failed admin login attempt for ID \"{$id}\".");
            JsonResponse::error('Invalid admin ID or password.', 401);
        }

        User::recordLoginAttempt($pdo, 'admin', $id, $ip, true);
        return self::acquireSessionSlot($pdo, $config, $id);
    }

    private static function acquireSessionSlot(PDO $pdo, array $config, string $adminId): array
    {
        CsrfMiddleware::initSession($config);
        $maxAdmins = (int) $config['session']['max_admins'];
        $ttl       = (int) $config['session']['admin_ttl'];
        $ip        = AuthService::clientIp();
        $ua        = substr((string) ($_SERVER['HTTP_USER_AGENT'] ?? ''), 0, 250);

        $existingRaw = (string) ($_SESSION['admin_session_token'] ?? '');
        $existingHash = $existingRaw !== '' ? hash('sha256', $existingRaw) : '';

        $pdo->beginTransaction();
        try {
            $now = time();
            $pdo->prepare('DELETE FROM admin_sessions WHERE last_seen_at < ? OR expires_at < ?')->execute([$now - $ttl, $now]);

            // Lock active slots inside InnoDB transaction so concurrent logins cannot exceed 3
            $rows = $pdo->query('SELECT token_hash, slot_number, admin_id FROM admin_sessions ORDER BY slot_number ASC FOR UPDATE')->fetchAll();

            foreach ($rows as $r) {
                if ($existingHash !== '' && hash_equals((string) $r['token_hash'], $existingHash)) {
                    $pdo->prepare('UPDATE admin_sessions SET admin_id = ?, last_seen_at = ?, expires_at = ? WHERE token_hash = ?')
                        ->execute([$adminId, $now, $now + $ttl, $existingHash]);
                    $pdo->commit();
                    return [
                        'adminId'     => $adminId,
                        'slotNumber'  => (int) $r['slot_number'],
                        'activeCount' => count($rows),
                        'maxAdmins'   => $maxAdmins,
                        'csrfToken'   => CsrfMiddleware::token($config),
                    ];
                }
            }

            $usedSlots = array_map(static fn(array $r): int => (int) $r['slot_number'], $rows);
            $freeSlot = null;
            for ($slot = 1; $slot <= $maxAdmins; $slot++) {
                if (!in_array($slot, $usedSlots, true)) {
                    $freeSlot = $slot;
                    break;
                }
            }

            if ($freeSlot === null) {
                $pdo->rollBack();
                AdminUser::logSecurityEvent(
                    $pdo,
                    'admin_session_limit_blocked',
                    'critical',
                    $adminId,
                    $ip,
                    "Blocked 4th concurrent admin login attempt by \"{$adminId}\" ({$maxAdmins}/{$maxAdmins} slots occupied)."
                );
                AdminUser::logActivity($pdo, $adminId, 'security', 'admin_sessions', $adminId, "Rejected 4th concurrent admin login for \"{$adminId}\".");
                JsonResponse::error(
                    "Session limit reached ({$maxAdmins} of {$maxAdmins} active admins). Close an existing session or wait {$ttl} seconds for idle expiry.",
                    429,
                    [],
                    ['blocked' => true]
                );
            }

            @session_regenerate_id(true);
            $newRawToken = bin2hex(random_bytes(32));
            $newHash     = hash('sha256', $newRawToken);

            $pdo->prepare(
                'INSERT INTO admin_sessions (token_hash, php_session_id, admin_id, slot_number, ip_address, user_agent, started_at, last_seen_at, expires_at)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
            )->execute([$newHash, session_id() ?: null, $adminId, $freeSlot, $ip, $ua, $now, $now, $now + $ttl]);

            $pdo->commit();

            $_SESSION['admin_session_token'] = $newRawToken;
            $_SESSION['admin_id']            = $adminId;

            $activeCount = count($rows) + 1;
            AdminUser::logActivity($pdo, $adminId, 'login', 'admin_sessions', (string) $freeSlot, "Admin \"{$adminId}\" signed in (slot {$freeSlot}, {$activeCount} of {$maxAdmins} active).");

            return [
                'adminId'     => $adminId,
                'slotNumber'  => $freeSlot,
                'activeCount' => $activeCount,
                'maxAdmins'   => $maxAdmins,
                'csrfToken'   => CsrfMiddleware::token($config),
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function logout(PDO $pdo, array $config): void
    {
        CsrfMiddleware::initSession($config);
        $raw = (string) ($_SESSION['admin_session_token'] ?? '');
        $adminId = (string) ($_SESSION['admin_id'] ?? '');
        if ($raw !== '') {
            $pdo->prepare('DELETE FROM admin_sessions WHERE token_hash = ?')->execute([hash('sha256', $raw)]);
        }
        unset($_SESSION['admin_session_token'], $_SESSION['admin_id']);
        @session_regenerate_id(true);
        if ($adminId !== '') {
            AdminUser::logActivity($pdo, $adminId, 'logout', 'admin_sessions', $adminId, "Admin \"{$adminId}\" signed out and released session slot.");
        }
    }

    public static function listActiveSlots(PDO $pdo, array $config): array
    {
        self::pruneExpired($pdo, $config);
        return $pdo->query(
            'SELECT slot_number AS slotNumber, admin_id AS adminId, ip_address AS ipAddress,
                    FROM_UNIXTIME(started_at) AS startedAt, FROM_UNIXTIME(last_seen_at) AS lastSeenAt,
                    FROM_UNIXTIME(expires_at) AS expiresAt
             FROM admin_sessions ORDER BY slot_number ASC'
        )->fetchAll();
    }

    public static function revokeSlot(PDO $pdo, int $slotNumber, string $actorAdminId): void
    {
        $pdo->prepare('DELETE FROM admin_sessions WHERE slot_number = ?')->execute([$slotNumber]);
        AdminUser::logActivity($pdo, $actorAdminId, 'security', 'admin_sessions', (string) $slotNumber, "Revoked admin session in slot {$slotNumber}.");
    }
}
