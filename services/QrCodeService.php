<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\ProductQrCode;
use App\Models\StoreboyScanLog;
use PDO;

/**
 * QR code generation, revocation, batch backfill, and strictly read-only Storeboy lookup service.
 */
final class QrCodeService
{
    private const ALPHABET = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

    /**
     * Generates a unique uppercase QR identifier formatted as BBQ-XXXXXX using CSPRNG.
     */
    public static function generateUniqueIdentifier(PDO $pdo, string $prefix = 'BBQ'): string
    {
        $chars = self::ALPHABET;
        $maxIdx = strlen($chars) - 1;
        $check = $pdo->prepare('SELECT id FROM product_qr_codes WHERE qr_identifier = ? LIMIT 1');

        for ($attempt = 0; $attempt < 24; $attempt++) {
            $token = '';
            for ($i = 0; $i < 6; $i++) {
                $token .= $chars[random_int(0, $maxIdx)];
            }
            $candidate = $prefix . '-' . $token;
            $check->execute([$candidate]);
            if (!$check->fetchColumn()) {
                return $candidate;
            }
        }

        // Extended 8-char fallback in the extremely rare case of collisions
        $token = '';
        for ($i = 0; $i < 8; $i++) {
            $token .= $chars[random_int(0, $maxIdx)];
        }
        return $prefix . '-' . $token;
    }

    /**
     * Generates or regenerates the single active QR code for a product variant inside an InnoDB transaction.
     */
    public static function generateForVariant(
        PDO $pdo,
        int $variantId,
        string $adminId,
        bool $onlyIfMissing = false
    ): array {
        $pdo->beginTransaction();
        try {
            $st = $pdo->prepare(
                'SELECT pv.id, pv.sku, pv.color_label, pv.size_label, pv.is_active,
                        p.product_code, p.name AS product_name, p.status AS product_status
                 FROM product_variants pv
                 JOIN products p ON p.id = pv.product_id
                 WHERE pv.id = ?
                 LIMIT 1 FOR UPDATE'
            );
            $st->execute([$variantId]);
            $variant = $st->fetch();
            if (!$variant) {
                $pdo->rollBack();
                JsonResponse::error('Product variant not found.', 404);
            }
            if ((string) $variant['product_status'] === 'archived') {
                $pdo->rollBack();
                JsonResponse::error('Cannot assign QR code to an archived product.', 422);
            }

            if ($onlyIfMissing) {
                $existing = ProductQrCode::findActiveByVariantId($pdo, $variantId);
                if ($existing) {
                    $pdo->commit();
                    return $existing;
                }
            }

            $now = gmdate('Y-m-d H:i:s');
            $pdo->prepare(
                'UPDATE product_qr_codes SET status = "revoked", revoked_at = ? WHERE variant_id = ? AND status = "active"'
            )->execute([$now, $variantId]);

            $qrIdentifier = self::generateUniqueIdentifier($pdo);
            $pdo->prepare(
                'INSERT INTO product_qr_codes (variant_id, qr_identifier, status, created_by)
                 VALUES (?, ?, "active", ?)'
            )->execute([$variantId, $qrIdentifier, $adminId]);

            $qrId = (int) $pdo->lastInsertId();
            $pdo->commit();

            $actionSummary = $onlyIfMissing ? 'Assigned QR code' : 'Generated active QR code';
            AdminUser::logActivity(
                $pdo,
                $adminId,
                'qr_code',
                'product_qr_codes',
                $qrIdentifier,
                "{$actionSummary} {$qrIdentifier} for {$variant['product_name']} ({$variant['color_label']} / {$variant['size_label']}, SKU {$variant['sku']})."
            );

            $rowSt = $pdo->prepare('SELECT * FROM product_qr_codes WHERE id = ? LIMIT 1');
            $rowSt->execute([$qrId]);
            return $rowSt->fetch() ?: ['id' => $qrId, 'variant_id' => $variantId, 'qr_identifier' => $qrIdentifier, 'status' => 'active'];
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            throw $e;
        }
    }

    /**
     * Ensures a newly created variant gets an initial QR code without failing if migration 002 is not yet applied.
     */
    public static function ensureForVariantQuiet(PDO $pdo, int $variantId, string $adminId): void
    {
        try {
            $existing = ProductQrCode::findActiveByVariantId($pdo, $variantId);
            if ($existing) {
                return;
            }
            $qrIdentifier = self::generateUniqueIdentifier($pdo);
            $pdo->prepare(
                'INSERT INTO product_qr_codes (variant_id, qr_identifier, status, created_by)
                 VALUES (?, ?, "active", ?)'
            )->execute([$variantId, $qrIdentifier, $adminId]);
        } catch (\Throwable $e) {
            // Silently ignore if migration 002 has not been applied yet on an older DB
        }
    }

    /**
     * Revokes active QR codes on a variant (optionally by qr_id or variant_id).
     */
    public static function revoke(PDO $pdo, array $input, string $adminId): array
    {
        $variantId = isset($input['variantId']) ? (int) $input['variantId'] : 0;
        $qrId      = isset($input['qrId']) ? (int) $input['qrId'] : 0;
        $qrCode    = Validator::cleanString($input['qrIdentifier'] ?? '', 40);

        if ($variantId <= 0 && $qrId <= 0 && $qrCode === '') {
            JsonResponse::error('Specify variantId, qrId, or qrIdentifier to revoke.', 422);
        }

        $now = gmdate('Y-m-d H:i:s');
        if ($qrId > 0) {
            $st = $pdo->prepare('SELECT * FROM product_qr_codes WHERE id = ? LIMIT 1');
            $st->execute([$qrId]);
            $row = $st->fetch();
            if (!$row) {
                JsonResponse::error('QR code record not found.', 404);
            }
            $pdo->prepare('UPDATE product_qr_codes SET status = "revoked", revoked_at = ? WHERE id = ? AND status = "active"')
                ->execute([$now, $qrId]);
            $identifier = (string) $row['qr_identifier'];
        } elseif ($qrCode !== '') {
            $st = $pdo->prepare('SELECT * FROM product_qr_codes WHERE UPPER(qr_identifier) = ? LIMIT 1');
            $st->execute([strtoupper($qrCode)]);
            $row = $st->fetch();
            if (!$row) {
                JsonResponse::error('QR code record not found.', 404);
            }
            $pdo->prepare('UPDATE product_qr_codes SET status = "revoked", revoked_at = ? WHERE id = ? AND status = "active"')
                ->execute([$now, (int) $row['id']]);
            $identifier = (string) $row['qr_identifier'];
        } else {
            $active = ProductQrCode::findActiveByVariantId($pdo, $variantId);
            if (!$active) {
                JsonResponse::error('No active QR code found for this variant.', 404);
            }
            $pdo->prepare('UPDATE product_qr_codes SET status = "revoked", revoked_at = ? WHERE variant_id = ? AND status = "active"')
                ->execute([$now, $variantId]);
            $identifier = (string) $active['qr_identifier'];
        }

        AdminUser::logActivity($pdo, $adminId, 'qr_revoke', 'product_qr_codes', $identifier, "Revoked QR code {$identifier}.");
        return ['qrIdentifier' => $identifier, 'status' => 'revoked'];
    }

    /**
     * Generates QR codes for all non-archived variants that currently lack an active QR code.
     */
    public static function backfillMissing(PDO $pdo, string $adminId): array
    {
        $rows = $pdo->query(
            'SELECT pv.id
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             LEFT JOIN product_qr_codes pqr ON pqr.variant_id = pv.id AND pqr.status = "active"
             WHERE p.status != "archived" AND pqr.id IS NULL
             ORDER BY pv.id ASC'
        )->fetchAll();

        $created = 0;
        foreach ($rows as $r) {
            self::generateForVariant($pdo, (int) $r['id'], $adminId, true);
            $created++;
        }

        if ($created > 0) {
            AdminUser::logActivity($pdo, $adminId, 'qr_backfill', 'product_qr_codes', 'batch', "Generated {$created} missing variant QR code(s).");
        }
        return ['created' => $created];
    }

    /**
     * Performs a strictly read-only Storeboy QR lookup, checks lookup throttling,
     * logs every attempt to storeboy_scan_logs, and returns only safe stock fields.
     */
    public static function storeboyLookup(
        PDO $pdo,
        array $config,
        array $storeboy,
        string $rawCode,
        string $method,
        string $ip
    ): array {
        $sbId = (int) $storeboy['id'];
        $cleanMethod = $method === 'camera' ? 'camera' : 'manual';
        $code = strtoupper(trim($rawCode));
        $code = preg_replace('/\s+/', '', $code) ?? '';

        if ($code === '' || strlen($code) > 40 || !preg_match('/^[A-Z0-9_-]{3,40}$/', $code)) {
            StoreboyScanLog::record($pdo, $sbId, null, null, substr($rawCode, 0, 64), $cleanMethod, 'not_found', $ip);
            JsonResponse::error('Invalid QR code format. Enter a valid BRUTBOX QR identifier (for example BBQ-7H4K9M).', 422);
        }

        $maxPerMin = (int) ($config['storeboy']['lookup_rate_per_min'] ?? 60);
        if (StoreboyScanLog::countRecentByStoreboy($pdo, $sbId, 60) >= $maxPerMin) {
            StoreboyScanLog::record($pdo, $sbId, null, null, $code, $cleanMethod, 'rate_limited', $ip);
            AdminUser::logSecurityEvent($pdo, 'storeboy_lookup_rate_limit', 'warning', (string) $storeboy['storeboy_code'], $ip, "Exceeded {$maxPerMin} lookups/minute.");
            JsonResponse::error('Too many rapid lookups. Please wait a few seconds before scanning again.', 429);
        }

        $row = ProductQrCode::findByIdentifier($pdo, $code);
        if (!$row) {
            StoreboyScanLog::record($pdo, $sbId, null, null, $code, $cleanMethod, 'not_found', $ip);
            JsonResponse::error('No product found matching this QR identifier.', 404, [], ['codeStatus' => 'NOT_FOUND']);
        }

        $qrId      = (int) $row['qr_id'];
        $variantId = (int) $row['variant_id'];

        if ((string) $row['qr_status'] !== 'active') {
            StoreboyScanLog::record($pdo, $sbId, $qrId, $variantId, $code, $cleanMethod, 'revoked', $ip);
            JsonResponse::error('This QR code has been revoked or replaced. Request an updated label from an Admin.', 410, [], ['codeStatus' => 'REVOKED']);
        }

        if ((string) $row['product_status'] !== 'active' || !(bool) $row['variant_active']) {
            StoreboyScanLog::record($pdo, $sbId, $qrId, $variantId, $code, $cleanMethod, 'inactive', $ip);
            JsonResponse::error('This product or variant is currently inactive or archived.', 404, [], ['codeStatus' => 'INACTIVE']);
        }

        $qty = max(0, (int) $row['stock_quantity']);
        $variantThreshold = (int) ($row['low_stock_threshold'] ?? 0);
        $defaultThreshold = (int) ($config['commerce']['low_stock_threshold'] ?? 5);
        $threshold = $variantThreshold > 0 ? $variantThreshold : $defaultThreshold;

        if ($qty <= 0) {
            $stockStatus = 'OUT_OF_STOCK';
            $stockLabel  = 'Out of Stock';
            $logOutcome  = 'out_of_stock';
        } elseif ($qty <= $threshold) {
            $stockStatus = 'LOW_STOCK';
            $stockLabel  = 'Low Stock';
            $logOutcome  = 'found';
        } else {
            $stockStatus = 'IN_STOCK';
            $stockLabel  = 'In Stock';
            $logOutcome  = 'found';
        }

        StoreboyScanLog::record($pdo, $sbId, $qrId, $variantId, $code, $cleanMethod, $logOutcome, $ip);

        $price = $row['price_override'] !== null
            ? (float) $row['price_override']
            : (float) $row['selling_price'];

        return [
            'item' => [
                'qrIdentifier'      => (string) $row['qr_identifier'],
                'productCode'       => (string) $row['product_code'],
                'productName'       => (string) $row['product_name'],
                'categoryName'      => (string) $row['category_name'],
                'color'             => (string) $row['color_label'],
                'colorHex'          => (string) ($row['color_hex'] ?: '#4a4f57'),
                'size'              => (string) $row['size_label'],
                'sku'               => (string) $row['sku'],
                'sellingPrice'      => $price,
                'currencySymbol'    => (string) ($config['commerce']['currency_symbol'] ?? '৳'),
                'availableQuantity' => $qty,
                'lowStockThreshold' => $threshold,
                'stockStatus'       => $stockStatus,
                'stockLabel'        => $stockLabel,
                'primaryImage'      => (string) ($row['primary_image'] ?: ''),
                'shelfLocation'     => !empty($row['shelf_location']) ? (string) $row['shelf_location'] : null,
                'checkedAt'         => gmdate('c'),
                'lookupMethod'      => $cleanMethod,
            ],
        ];
    }
}
