<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Variant-level QR code lookup and Admin catalog QR management model.
 * Lookup queries intentionally exclude admin cost_price, supplier details, and customer PII.
 */
final class ProductQrCode
{
    private static ?bool $hasShelfColumn = null;

    private static function supportsShelfColumn(PDO $pdo): bool
    {
        if (self::$hasShelfColumn !== null) {
            return self::$hasShelfColumn;
        }
        try {
            $st = $pdo->query("SHOW COLUMNS FROM `product_variants` LIKE 'shelf_location'");
            self::$hasShelfColumn = (bool) $st->fetch();
        } catch (\Throwable $e) {
            self::$hasShelfColumn = false;
        }
        return self::$hasShelfColumn;
    }

    public static function findByIdentifier(PDO $pdo, string $qrIdentifier): ?array
    {
        $clean = strtoupper(trim($qrIdentifier));
        if ($clean === '') {
            return null;
        }

        $shelfSelect = self::supportsShelfColumn($pdo)
            ? 'pv.shelf_location AS shelf_location,'
            : 'NULL AS shelf_location,';

        $sql = "SELECT
                    pqr.id AS qr_id,
                    pqr.qr_identifier,
                    pqr.status AS qr_status,
                    pqr.created_at AS qr_created_at,
                    pqr.revoked_at AS qr_revoked_at,
                    pv.id AS variant_id,
                    pv.sku,
                    pv.color_label,
                    pv.size_label,
                    pv.stock_quantity,
                    pv.low_stock_threshold,
                    pv.price_override,
                    pv.is_active AS variant_active,
                    {$shelfSelect}
                    p.id AS product_id,
                    p.product_code,
                    p.name AS product_name,
                    p.status AS product_status,
                    p.selling_price,
                    c.name AS category_name,
                    c.slug AS category_slug,
                    col.hex_code AS color_hex,
                    (
                        SELECT pi.stored_path
                        FROM product_images pi
                        WHERE pi.product_id = p.id
                        ORDER BY (pi.color_label = pv.color_label) DESC, pi.is_primary DESC, pi.sort_order ASC, pi.id ASC
                        LIMIT 1
                    ) AS primary_image
                FROM product_qr_codes pqr
                JOIN product_variants pv ON pv.id = pqr.variant_id
                JOIN products p ON p.id = pv.product_id
                JOIN categories c ON c.id = p.category_id
                LEFT JOIN colors col ON col.id = pv.color_id
                WHERE UPPER(pqr.qr_identifier) = ?
                LIMIT 1";

        $st = $pdo->prepare($sql);
        $st->execute([$clean]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function findActiveByVariantId(PDO $pdo, int $variantId): ?array
    {
        $st = $pdo->prepare(
            'SELECT * FROM product_qr_codes WHERE variant_id = ? AND status = "active" ORDER BY id DESC LIMIT 1'
        );
        $st->execute([$variantId]);
        $row = $st->fetch();
        return $row ?: null;
    }

    public static function listAdminVariantsWithQr(PDO $pdo, array $filters = []): array
    {
        $where = ['p.status != "archived"'];
        $params = [];

        if (!empty($filters['productId'])) {
            $pidRaw = trim((string) $filters['productId']);
            $where[] = '(p.product_code = ? OR p.id = ?)';
            $params[] = $pidRaw;
            $params[] = ctype_digit($pidRaw) ? (int) $pidRaw : 0;
        }
        if (!empty($filters['category']) && $filters['category'] !== 'all') {
            $where[] = 'c.slug = ?';
            $params[] = (string) $filters['category'];
        }
        if (!empty($filters['search'])) {
            $q = '%' . strtolower(trim((string) $filters['search'])) . '%';
            $where[] = '(LOWER(p.name) LIKE ? OR LOWER(p.product_code) LIKE ? OR LOWER(pv.sku) LIKE ? OR LOWER(pv.color_label) LIKE ? OR LOWER(COALESCE(pqr.qr_identifier, "")) LIKE ?)';
            array_push($params, $q, $q, $q, $q, $q);
        }
        $qrState = strtolower(trim((string) ($filters['qrStatus'] ?? 'all')));
        if ($qrState === 'assigned') {
            $where[] = 'pqr.id IS NOT NULL AND pqr.status = "active"';
        } elseif ($qrState === 'missing') {
            $where[] = 'pqr.id IS NULL';
        } elseif ($qrState === 'revoked') {
            $where[] = 'pqr.id IS NULL AND EXISTS (SELECT 1 FROM product_qr_codes pq2 WHERE pq2.variant_id = pv.id AND pq2.status = "revoked")';
        }

        $whereSql = 'WHERE ' . implode(' AND ', $where);
        $limit = max(1, min(500, (int) ($filters['limit'] ?? 250)));

        $sql = "SELECT
                    pv.id AS variant_id,
                    pv.sku,
                    pv.color_label,
                    pv.size_label,
                    pv.stock_quantity,
                    pv.low_stock_threshold,
                    pv.price_override,
                    pv.is_active AS variant_active,
                    p.id AS product_num_id,
                    p.product_code,
                    p.name AS product_name,
                    p.status AS product_status,
                    p.selling_price,
                    c.name AS category_name,
                    c.slug AS category_slug,
                    col.hex_code AS color_hex,
                    pqr.id AS qr_id,
                    pqr.qr_identifier,
                    pqr.status AS qr_status,
                    pqr.created_at AS qr_created_at,
                    (SELECT MAX(pq_old.revoked_at) FROM product_qr_codes pq_old WHERE pq_old.variant_id = pv.id AND pq_old.status = 'revoked') AS last_revoked_at,
                    (SELECT pi.stored_path FROM product_images pi WHERE pi.product_id = p.id ORDER BY (pi.color_label = pv.color_label) DESC, pi.is_primary DESC, pi.sort_order ASC, pi.id ASC LIMIT 1) AS primary_image
                FROM product_variants pv
                JOIN products p ON p.id = pv.product_id
                JOIN categories c ON c.id = p.category_id
                LEFT JOIN colors col ON col.id = pv.color_id
                LEFT JOIN product_qr_codes pqr ON pqr.variant_id = pv.id AND pqr.status = 'active'
                {$whereSql}
                ORDER BY p.name ASC, pv.color_label ASC, pv.id ASC
                LIMIT {$limit}";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        return array_map(static function (array $r): array {
            $hasActiveQr = !empty($r['qr_identifier']);
            return [
                'variantId'         => (int) $r['variant_id'],
                'sku'               => (string) $r['sku'],
                'color'             => (string) $r['color_label'],
                'size'              => (string) $r['size_label'],
                'stockQuantity'     => (int) $r['stock_quantity'],
                'lowStockThreshold' => (int) $r['low_stock_threshold'],
                'variantActive'     => (bool) $r['variant_active'],
                'productId'         => (string) $r['product_code'],
                'productNumericId'  => (int) $r['product_num_id'],
                'productName'       => (string) $r['product_name'],
                'productStatus'     => (string) $r['product_status'],
                'sellingPrice'      => $r['price_override'] !== null ? (float) $r['price_override'] : (float) $r['selling_price'],
                'categoryName'      => (string) $r['category_name'],
                'categorySlug'      => (string) $r['category_slug'],
                'colorHex'          => (string) ($r['color_hex'] ?: '#4a4f57'),
                'primaryImage'      => (string) ($r['primary_image'] ?: ''),
                'qrId'              => $hasActiveQr ? (int) $r['qr_id'] : null,
                'qrIdentifier'      => $hasActiveQr ? (string) $r['qr_identifier'] : null,
                'qrStatus'          => $hasActiveQr ? 'active' : (!empty($r['last_revoked_at']) ? 'revoked' : 'unassigned'),
                'qrCreatedAt'       => $hasActiveQr ? (string) $r['qr_created_at'] : null,
                'lastRevokedAt'     => $r['last_revoked_at'] ?? null,
            ];
        }, $rows);
    }
}
