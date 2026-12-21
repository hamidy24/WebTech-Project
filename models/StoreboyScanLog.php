<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Audit trail and lookup throttle persistence for STOREBOY QR checks.
 */
final class StoreboyScanLog
{
    public static function record(
        PDO $pdo,
        int $storeboyId,
        ?int $qrCodeId,
        ?int $variantId,
        string $lookupCode,
        string $method,
        string $outcome,
        string $ip = ''
    ): void {
        $cleanMethod = $method === 'camera' ? 'camera' : 'manual';
        $allowedOutcomes = ['found', 'out_of_stock', 'revoked', 'inactive', 'not_found', 'rate_limited'];
        $cleanOutcome = in_array($outcome, $allowedOutcomes, true) ? $outcome : 'not_found';

        $pdo->prepare(
            'INSERT INTO storeboy_scan_logs (storeboy_id, qr_code_id, variant_id, lookup_code, lookup_method, outcome, ip_address)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        )->execute([
            $storeboyId,
            $qrCodeId,
            $variantId,
            substr(trim($lookupCode), 0, 64),
            $cleanMethod,
            $cleanOutcome,
            substr(trim($ip), 0, 45),
        ]);
    }

    public static function countRecentByStoreboy(PDO $pdo, int $storeboyId, int $windowSeconds = 60): int
    {
        $cutoff = gmdate('Y-m-d H:i:s', time() - $windowSeconds);
        $st = $pdo->prepare(
            'SELECT COUNT(*) FROM storeboy_scan_logs WHERE storeboy_id = ? AND scanned_at >= ?'
        );
        $st->execute([$storeboyId, $cutoff]);
        return (int) $st->fetchColumn();
    }

    public static function listFiltered(PDO $pdo, array $filters = []): array
    {
        $where = [];
        $params = [];

        if (!empty($filters['storeboyId'])) {
            $sbRaw = trim((string) $filters['storeboyId']);
            if (ctype_digit($sbRaw)) {
                $where[] = '(l.storeboy_id = ? OR UPPER(u.storeboy_code) = ?)';
                $params[] = (int) $sbRaw;
                $params[] = strtoupper($sbRaw);
            } else {
                $where[] = 'UPPER(u.storeboy_code) = ?';
                $params[] = strtoupper($sbRaw);
            }
        }

        if (!empty($filters['outcome']) && $filters['outcome'] !== 'all') {
            $where[] = 'l.outcome = ?';
            $params[] = (string) $filters['outcome'];
        }

        if (!empty($filters['method']) && in_array($filters['method'], ['manual', 'camera'], true)) {
            $where[] = 'l.lookup_method = ?';
            $params[] = (string) $filters['method'];
        }

        if (!empty($filters['dateFrom']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['dateFrom'])) {
            $where[] = 'l.scanned_at >= ?';
            $params[] = $filters['dateFrom'] . ' 00:00:00';
        }
        if (!empty($filters['dateTo']) && preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $filters['dateTo'])) {
            $where[] = 'l.scanned_at <= ?';
            $params[] = $filters['dateTo'] . ' 23:59:59';
        }

        if (!empty($filters['q'])) {
            $q = '%' . strtolower(trim((string) $filters['q'])) . '%';
            $where[] = '(LOWER(l.lookup_code) LIKE ? OR LOWER(u.storeboy_code) LIKE ? OR LOWER(u.full_name) LIKE ? OR LOWER(COALESCE(p.name, "")) LIKE ? OR LOWER(COALESCE(pv.sku, "")) LIKE ?)';
            array_push($params, $q, $q, $q, $q, $q);
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';
        $limit = max(1, min(300, (int) ($filters['limit'] ?? 100)));

        $sql = "SELECT
                    l.id,
                    l.lookup_code,
                    l.lookup_method,
                    l.outcome,
                    l.ip_address,
                    l.scanned_at,
                    u.id AS storeboy_id,
                    u.storeboy_code,
                    u.full_name AS storeboy_name,
                    pv.id AS variant_id,
                    pv.sku,
                    pv.color_label,
                    pv.size_label,
                    p.product_code,
                    p.name AS product_name
                FROM storeboy_scan_logs l
                JOIN storeboy_users u ON u.id = l.storeboy_id
                LEFT JOIN product_variants pv ON pv.id = l.variant_id
                LEFT JOIN products p ON p.id = pv.product_id
                {$whereSql}
                ORDER BY l.id DESC
                LIMIT {$limit}";

        $st = $pdo->prepare($sql);
        $st->execute($params);
        $rows = $st->fetchAll();

        return array_map(static fn(array $r): array => [
            'id'           => (int) $r['id'],
            'lookupCode'   => (string) $r['lookup_code'],
            'lookupMethod' => (string) $r['lookup_method'],
            'outcome'      => (string) $r['outcome'],
            'ipAddress'    => (string) $r['ip_address'],
            'scannedAt'    => (string) $r['scanned_at'],
            'storeboyId'   => (int) $r['storeboy_id'],
            'storeboyCode' => (string) $r['storeboy_code'],
            'storeboyName' => (string) $r['storeboy_name'],
            'variantId'    => $r['variant_id'] !== null ? (int) $r['variant_id'] : null,
            'sku'          => $r['sku'] ?? null,
            'color'        => $r['color_label'] ?? null,
            'size'         => $r['size_label'] ?? null,
            'productId'    => $r['product_code'] ?? null,
            'productName'  => $r['product_name'] ?? null,
        ], $rows);
    }
}
