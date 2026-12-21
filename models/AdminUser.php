<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * AdminUser, AdminSession, SecurityEvent, and ActivityLog persistence model.
 */
final class AdminUser
{
    public static function countAll(PDO $pdo): int
    {
        return (int) $pdo->query('SELECT COUNT(*) FROM admin_users')->fetchColumn();
    }

    public static function findById(PDO $pdo, string $id): ?array
    {
        $st = $pdo->prepare('SELECT * FROM admin_users WHERE id = ? AND is_active = 1 LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function upsert(PDO $pdo, string $id, string $name, string $passwordHash, string $role = 'main_admin'): void
    {
        $st = $pdo->prepare(
            'INSERT INTO admin_users (id, name, password_hash, role, is_active)
             VALUES (?, ?, ?, ?, 1)
             ON DUPLICATE KEY UPDATE
               name = VALUES(name),
               password_hash = VALUES(password_hash),
               role = VALUES(role),
               is_active = 1'
        );
        $st->execute([$id, $name, $passwordHash, $role]);
    }

    public static function logActivity(
        PDO $pdo,
        ?string $adminId,
        string $action,
        string $entity,
        string $entityId,
        string $summary,
        ?array $before = null,
        ?array $after = null
    ): void {
        $st = $pdo->prepare(
            'INSERT INTO activity_logs (admin_id, action, entity, entity_id, summary, before_json, after_json)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $adminId,
            substr($action, 0, 40),
            substr($entity, 0, 60),
            substr($entityId, 0, 80),
            $summary,
            $before !== null ? json_encode($before, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
            $after !== null ? json_encode($after, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) : null,
        ]);
    }

    public static function logSecurityEvent(
        PDO $pdo,
        string $eventType,
        string $severity,
        string $actorId,
        string $ip,
        string $details
    ): void {
        $st = $pdo->prepare(
            'INSERT INTO security_events (event_type, severity, actor_id, ip_address, details)
             VALUES (?, ?, ?, ?, ?)'
        );
        $st->execute([
            substr($eventType, 0, 60),
            in_array($severity, ['info', 'warning', 'critical'], true) ? $severity : 'warning',
            substr($actorId, 0, 180),
            substr($ip, 0, 45),
            $details,
        ]);
    }

    public static function recentActivity(PDO $pdo, int $limit = 200): array
    {
        $st = $pdo->prepare(
            'SELECT id, admin_id AS adminId, action AS type, entity, entity_id AS entityId, summary AS message, created_at AS at
             FROM activity_logs ORDER BY id DESC LIMIT ?'
        );
        $st->bindValue(1, max(1, min(500, $limit)), PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }

    public static function recentSecurityEvents(PDO $pdo, int $limit = 50): array
    {
        $st = $pdo->prepare('SELECT * FROM security_events ORDER BY id DESC LIMIT ?');
        $st->bindValue(1, max(1, min(200, $limit)), PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }
}
