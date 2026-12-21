<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\InventoryMovement;
use App\Models\Product;
use PDO;

/**
 * Atomic inventory restock, purchase recording, manual adjustment, and low-stock reporting service.
 */
final class InventoryService
{
    public static function restockOrAdjust(PDO $pdo, array $input, string $adminId, string $mode = 'restock'): array
    {
        $productCode = Validator::cleanString($input['productId'] ?? '', 80);
        $color       = Validator::cleanString($input['color'] ?? '', 80);
        $size        = Validator::cleanString($input['size'] ?? 'One Size', 48);
        $reason      = Validator::cleanString($input['reason'] ?? ($mode === 'restock' ? 'Manual restock' : 'Manual adjustment'), 255);
        $amount      = (int) ($input['amount'] ?? ($input['change'] ?? 0));

        if ($productCode === '' || $color === '' || $size === '') {
            JsonResponse::error('Select product, colour, and size.', 422);
        }
        if ($mode === 'restock' && $amount < 1) {
            JsonResponse::error('Restock quantity must be at least 1.', 422);
        }
        if ($mode === 'adjust' && $amount === 0) {
            JsonResponse::error('Adjustment quantity change cannot be zero.', 422);
        }
        if ($mode === 'adjust' && $reason === '') {
            JsonResponse::error('A reason is required for manual stock adjustments.', 422);
        }

        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'SELECT pv.*, p.id AS p_num_id, p.name AS product_name
                 FROM product_variants pv
                 JOIN products p ON p.id = pv.product_id
                 WHERE p.product_code = ? AND pv.color_label = ? AND pv.size_label = ?
                 LIMIT 1 FOR UPDATE'
            );
            $st->execute([$productCode, $color, $size]);
            $v = $st->fetch();
            if (!$v) {
                $pdo->rollBack();
                JsonResponse::error("Variant {$productCode} ({$color}, {$size}) was not found.", 404);
            }

            $before = (int) $v['stock_quantity'];
            $after  = $before + $amount;
            if ($after < 0) {
                $pdo->rollBack();
                JsonResponse::error("Stock cannot go below zero (current stock: {$before}).", 422);
            }

            $pdo->prepare('UPDATE product_variants SET stock_quantity = ?, is_active = 1 WHERE id = ?')
                ->execute([$after, (int) $v['id']]);

            $refType = $mode === 'purchase' ? 'purchase' : 'manual';
            $refId   = '';
            if ($mode === 'purchase') {
                $supplier = Validator::cleanString($input['supplierName'] ?? 'Atelier Supplier', 140) ?: 'Atelier Supplier';
                $refNo    = Validator::cleanString($input['referenceNo'] ?? '', 80);
                $cost     = Validator::nonNegativeMoney($input['totalCost'] ?? 0);
                $pdo->prepare('INSERT INTO purchase_records (supplier_name, reference_no, notes, total_cost, admin_id) VALUES (?, ?, ?, ?, ?)')
                    ->execute([$supplier, $refNo, $reason, $cost, $adminId]);
                $refId = (string) $pdo->lastInsertId();
            }

            InventoryMovement::record($pdo, (int) $v['id'], $mode === 'purchase' ? 'purchase' : ($mode === 'restock' ? 'restock' : 'adjustment'), $amount, $before, $after, $reason, $refType, $refId, $adminId);
            $pdo->commit();

            AdminUser::logActivity($pdo, $adminId, 'restock', 'product_variants', (string) $v['sku'], "{$mode} {$v['product_name']} ({$color}, {$size}): {$before} -> {$after} ({$reason}).");

            return [
                'product'  => Product::findByIdentifier($pdo, $productCode, true),
                'variant'  => [
                    'sku'   => $v['sku'],
                    'color' => $color,
                    'size'  => $size,
                    'stock' => $after,
                ],
            ];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    public static function lowAndOutOfStock(PDO $pdo, int $threshold = 5): array
    {
        $st = $pdo->prepare(
            'SELECT pv.id, pv.sku, pv.color_label AS color, pv.size_label AS size, pv.stock_quantity AS stock,
                    pv.low_stock_threshold AS threshold, p.product_code AS productId, p.name AS productName
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             WHERE p.status = "active" AND pv.is_active = 1 AND pv.stock_quantity <= ?
             ORDER BY pv.stock_quantity ASC, p.name ASC'
        );
        $st->execute([$threshold]);
        $rows = $st->fetchAll();

        return [
            'outOfStock' => array_values(array_filter($rows, static fn(array $r): bool => (int) $r['stock'] === 0)),
            'lowStock'   => array_values(array_filter($rows, static fn(array $r): bool => (int) $r['stock'] > 0)),
        ];
    }
}
