<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Staged and committed MediaUpload model.
 */
final class MediaUpload
{
    public static function listByAdmin(PDO $pdo, string $adminId, ?string $status = null): array
    {
        $sql = 'SELECT * FROM media_uploads WHERE admin_id = ?';
        $params = [$adminId];
        if ($status !== null) {
            $sql .= ' AND status = ?';
            $params[] = $status;
        } else {
            $sql .= ' AND status IN ("staged","assigned")';
        }
        $sql .= ' ORDER BY sort_order ASC, id DESC';
        $st = $pdo->prepare($sql);
        $st->execute($params);
        return array_map([self::class, 'toArray'], $st->fetchAll());
    }

    public static function findById(PDO $pdo, int $id): ?array
    {
        $st = $pdo->prepare('SELECT * FROM media_uploads WHERE id = ? LIMIT 1');
        $st->execute([$id]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function countActiveInBatch(PDO $pdo, string $adminId, string $batchToken): int
    {
        if ($batchToken === '') {
            return 0;
        }
        $st = $pdo->prepare('SELECT COUNT(*) FROM media_uploads WHERE admin_id = ? AND batch_token = ? AND status IN ("staged","assigned")');
        $st->execute([$adminId, $batchToken]);
        return (int) $st->fetchColumn();
    }

    public static function findDuplicateByHash(PDO $pdo, string $sha256): ?array
    {
        $st = $pdo->prepare('SELECT id, public_path, staging_filename, status FROM media_uploads WHERE sha256_hash = ? AND status IN ("staged","assigned","committed") LIMIT 1');
        $st->execute([$sha256]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function create(PDO $pdo, array $data): int
    {
        $st = $pdo->prepare(
            'INSERT INTO media_uploads
              (batch_token, admin_id, staging_filename, public_path, original_filename, mime_type, file_size, width, height, sha256_hash, status, assigned_color_label, image_type, sort_order, warning_message)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $data['batch_token'],
            $data['admin_id'],
            $data['staging_filename'],
            $data['public_path'] ?? null,
            $data['original_filename'],
            $data['mime_type'],
            (int) $data['file_size'],
            (int) $data['width'],
            (int) $data['height'],
            $data['sha256_hash'],
            $data['status'] ?? 'staged',
            $data['assigned_color_label'] ?? '',
            $data['image_type'] ?? 'Gallery',
            (int) ($data['sort_order'] ?? 0),
            $data['warning_message'] ?? '',
        ]);
        return (int) $pdo->lastInsertId();
    }

    public static function toArray(array $r): array
    {
        $id = (int) $r['id'];
        return [
            'id'           => $id,
            'batchToken'   => (string) $r['batch_token'],
            'adminId'      => (string) $r['admin_id'],
            'name'         => (string) $r['original_filename'],
            'mimeType'     => (string) $r['mime_type'],
            'fileSize'     => (int) $r['file_size'],
            'kb'           => (int) max(1, round(((int) $r['file_size']) / 1024)),
            'width'        => (int) $r['width'],
            'height'       => (int) $r['height'],
            'status'       => (string) $r['status'],
            'color'        => (string) $r['assigned_color_label'],
            'role'         => (string) $r['image_type'],
            'sortOrder'    => (int) $r['sort_order'],
            'warning'      => (string) $r['warning_message'],
            'url'          => $r['public_path'] ? (string) $r['public_path'] : ('api/v1/media/staged/' . $id),
            'createdAt'    => (string) $r['created_at'],
        ];
    }
}
