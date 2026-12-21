<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Storeboy employee account model (strictly read-only warehouse/store stock checker role).
 * Never returns pin_hash in public or admin response helpers.
 */
final class StoreboyUser
{
    public static function countAll(PDO $pdo): int
    {
        return (int) $pdo->query('SELECT COUNT(*) FROM storeboy_users')->fetchColumn();
    }

    public static function findById(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare('SELECT * FROM storeboy_users WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findByCode(PDO $pdo, string $code): ?array
    {
        $norm = strtoupper(trim($code));
        if ($norm === '') {
            return null;
        }
        $st = $pdo->prepare('SELECT * FROM storeboy_users WHERE UPPER(storeboy_code) = ? LIMIT 1');
        $st->execute([$norm]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function generateNextCode(PDO $pdo): string
    {
        $rows = $pdo->query("SELECT storeboy_code FROM storeboy_users WHERE storeboy_code LIKE 'SB-%'")->fetchAll();
        $maxNum = 1000;
        foreach ($rows as $r) {
            if (preg_match('/^SB-(\d+)$/i', (string) $r['storeboy_code'], $m)) {
                $num = (int) $m[1];
                if ($num > $maxNum) {
                    $maxNum = $num;
                }
            }
        }
        $candidate = 'SB-' . ($maxNum + 1);
        while (self::findByCode($pdo, $candidate) !== null) {
            $maxNum++;
            $candidate = 'SB-' . ($maxNum + 1);
        }
        return $candidate;
    }

    public static function create(
        PDO $pdo,
        string $code,
        string $fullName,
        string $pinHash,
        ?string $createdBy = null
    ): array {
        $st = $pdo->prepare(
            'INSERT INTO storeboy_users (storeboy_code, full_name, pin_hash, role, status, token_version, created_by)
             VALUES (?, ?, ?, "storeboy", "active", 1, ?)'
        );
        $st->execute([strtoupper(trim($code)), trim($fullName), $pinHash, $createdBy]);
        $id = (int) $pdo->lastInsertId();
        $row = self::findById($pdo, $id);
        return self::toSafeArray($row ?: []);
    }

    public static function listAll(PDO $pdo): array
    {
        $sql = 'SELECT u.*,
                       (SELECT COUNT(*) FROM storeboy_scan_logs l WHERE l.storeboy_id = u.id) AS total_scans
                FROM storeboy_users u
                ORDER BY u.id DESC';
        $rows = $pdo->query($sql)->fetchAll();
        return array_map([self::class, 'toSafeArray'], $rows);
    }

    public static function setStatus(PDO $pdo, int $id, string $status): ?array
    {
        $clean = $status === 'disabled' ? 'disabled' : 'active';
        $pdo->prepare(
            'UPDATE storeboy_users
             SET status = ?,
                 token_version = token_version + 1,
                 failed_attempts = CASE WHEN ? = "active" THEN 0 ELSE failed_attempts END,
                 locked_until = CASE WHEN ? = "active" THEN NULL ELSE locked_until END
             WHERE id = ?'
        )->execute([$clean, $clean, $clean, $id]);
        $row = self::findById($pdo, $id);
        return $row ? self::toSafeArray($row) : null;
    }

    public static function resetPin(PDO $pdo, int $id, string $pinHash): ?array
    {
        $pdo->prepare(
            'UPDATE storeboy_users
             SET pin_hash = ?,
                 token_version = token_version + 1,
                 failed_attempts = 0,
                 locked_until = NULL
             WHERE id = ?'
        )->execute([$pinHash, $id]);
        $row = self::findById($pdo, $id);
        return $row ? self::toSafeArray($row) : null;
    }

    /**
     * Increments failed PIN counter and applies temporary lockout once max attempts are hit.
     *
     * @return array{attempts:int,lockedUntil:?string,lockedNow:bool}
     */
    public static function recordFailedAttempt(PDO $pdo, int $id, int $maxAttempts = 5, int $lockSeconds = 900): array
    {
        $row = self::findById($pdo, $id);
        if (!$row) {
            return ['attempts' => 0, 'lockedUntil' => null, 'lockedNow' => false];
        }
        $attempts = ((int) $row['failed_attempts']) + 1;
        $lockedUntil = null;
        $lockedNow = false;
        if ($attempts >= $maxAttempts) {
            $lockedUntil = gmdate('Y-m-d H:i:s', time() + $lockSeconds);
            $lockedNow = true;
        }
        $pdo->prepare('UPDATE storeboy_users SET failed_attempts = ?, locked_until = ? WHERE id = ?')
            ->execute([$attempts, $lockedUntil, $id]);
        return ['attempts' => $attempts, 'lockedUntil' => $lockedUntil, 'lockedNow' => $lockedNow];
    }

    public static function clearFailedAndMarkLogin(PDO $pdo, int $id): void
    {
        $now = gmdate('Y-m-d H:i:s');
        $pdo->prepare(
            'UPDATE storeboy_users
             SET failed_attempts = 0, locked_until = NULL, last_login_at = ?
             WHERE id = ?'
        )->execute([$now, $id]);
    }

    public static function toSafeArray(array $row): array
    {
        if ($row === []) {
            return [];
        }
        $lockedUntil = $row['locked_until'] ?? null;
        $isLocked = false;
        if (is_string($lockedUntil) && $lockedUntil !== '') {
            $ts = strtotime($lockedUntil . ' UTC');
            if ($ts !== false && $ts > time()) {
                $isLocked = true;
            }
        }
        return [
            'id'             => (int) $row['id'],
            'storeboyCode'   => (string) $row['storeboy_code'],
            'fullName'       => (string) $row['full_name'],
            'role'           => 'storeboy',
            'status'         => (string) $row['status'],
            'failedAttempts' => (int) ($row['failed_attempts'] ?? 0),
            'lockedUntil'    => $lockedUntil,
            'isLocked'       => $isLocked,
            'lastLoginAt'    => $row['last_login_at'] ?? null,
            'createdBy'      => $row['created_by'] ?? null,
            'createdAt'      => (string) ($row['created_at'] ?? ''),
            'totalScans'     => isset($row['total_scans']) ? (int) $row['total_scans'] : null,
        ];
    }
}
