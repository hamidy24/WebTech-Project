<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * InventoryMovement and PurchaseRecord persistence model.
 */
final class InventoryMovement
{
    public static function record(
        PDO $pdo,
        int $variantId,
        string $type,
        int $change,
        int $before,
        int $after,
        string $reason,
        string $refType = '',
        string $refId = '',
        ?string $adminId = null
    ): void {
        $st = $pdo->prepare(
            'INSERT INTO inventory_movements
              (variant_id, movement_type, quantity_change, stock_before, stock_after, reason, reference_type, reference_id, actor_admin_id)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $st->execute([
            $variantId,
            $type,
            $change,
            $before,
            $after,
            substr($reason, 0, 255),
            substr($refType, 0, 40),
            substr($refId, 0, 80),
            $adminId,
        ]);
    }

    public static function recent(PDO $pdo, int $limit = 100): array
    {
        $st = $pdo->prepare(
            'SELECT im.*, pv.sku, pv.color_label, pv.size_label, p.product_code, p.name AS product_name
             FROM inventory_movements im
             JOIN product_variants pv ON pv.id = im.variant_id
             JOIN products p ON p.id = pv.product_id
             ORDER BY im.id DESC
             LIMIT ?'
        );
        $st->bindValue(1, max(1, min(300, $limit)), PDO::PARAM_INT);
        $st->execute();
        return $st->fetchAll();
    }
}
