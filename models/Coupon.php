<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Coupon, Review, and ContactMessage persistence model.
 */
final class Coupon
{
    public static function all(PDO $pdo, bool $activeOnly = false): array
    {
        $sql = $activeOnly ? 'SELECT * FROM coupons WHERE is_active = 1 ORDER BY id ASC' : 'SELECT * FROM coupons ORDER BY id ASC';
        return array_map([self::class, 'toArray'], $pdo->query($sql)->fetchAll());
    }

    public static function findByCode(PDO $pdo, string $code): ?array
    {
        $st = $pdo->prepare('SELECT * FROM coupons WHERE UPPER(code) = ? LIMIT 1');
        $st->execute([strtoupper(trim($code))]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function toArray(array $r): array
    {
        return [
            'id'           => (int) $r['id'],
            'code'         => (string) $r['code'],
            'type'         => (string) $r['discount_type'],
            'value'        => (float) $r['discount_value'],
            'minSpend'     => (float) $r['min_order'],
            'maxDiscount'  => $r['max_discount'] !== null ? (float) $r['max_discount'] : null,
            'startsAt'     => $r['starts_at'],
            'endsAt'       => $r['ends_at'],
            'usageLimit'   => $r['usage_limit'] !== null ? (int) $r['usage_limit'] : null,
            'perUserLimit' => $r['per_user_limit'] !== null ? (int) $r['per_user_limit'] : null,
            'usedCount'    => (int) $r['used_count'],
            'enabled'      => (bool) $r['is_active'],
            'description'  => (string) $r['description'],
        ];
    }

    public static function listReviews(PDO $pdo, bool $includeHidden = false): array
    {
        $where = $includeHidden ? '' : 'WHERE r.status = "approved"';
        $sql = "SELECT r.*, p.product_code
                FROM reviews r
                JOIN products p ON p.id = r.product_id
                {$where}
                ORDER BY r.created_at DESC, r.id DESC";
        return array_map(static fn(array $r): array => [
            'id'        => (string) $r['id'],
            'productId' => (string) $r['product_code'],
            'author'    => (string) $r['author'],
            'rating'    => (int) $r['rating'],
            'title'     => (string) $r['title'],
            'body'      => (string) $r['body'],
            'status'    => (string) $r['status'],
            'source'    => (string) $r['source'],
            'createdAt' => (string) $r['created_at'],
        ], $pdo->query($sql)->fetchAll());
    }

    public static function listMessages(PDO $pdo): array
    {
        return $pdo->query('SELECT * FROM messages ORDER BY created_at DESC')->fetchAll();
    }
}
