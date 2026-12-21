<?php
declare(strict_types=1);

namespace App\Models;

use PDO;

/**
 * Order, OrderItem, OrderStatusHistory, and PaymentRecord persistence model.
 */
final class Order
{
    public static function findByNumberOrTracking(PDO $pdo, string $ref): ?array
    {
        $clean = strtoupper(trim($ref));
        $st = $pdo->prepare('SELECT * FROM orders WHERE UPPER(order_number) = ? OR UPPER(tracking_code) = ? LIMIT 1');
        $st->execute([$clean, $clean]);
        $row = $st->fetch();
        return $row ? self::hydrateOne($pdo, $row) : null;
    }

    public static function findByClientToken(PDO $pdo, string $token): ?array
    {
        $st = $pdo->prepare('SELECT * FROM orders WHERE client_order_token = ? LIMIT 1');
        $st->execute([$token]);
        $row = $st->fetch();
        return $row ? self::hydrateOne($pdo, $row) : null;
    }

    public static function listForUser(PDO $pdo, int $userId, string $email = ''): array
    {
        $st = $pdo->prepare('SELECT * FROM orders WHERE user_id = ? OR (customer_email != "" AND LOWER(customer_email) = ?) ORDER BY created_at DESC, id DESC');
        $st->execute([$userId, strtolower(trim($email))]);
        return self::hydrateBatch($pdo, $st->fetchAll());
    }

    public static function listAll(PDO $pdo, array $filters = []): array
    {
        $where = [];
        $params = [];
        if (!empty($filters['status']) && $filters['status'] !== 'all') {
            $where[] = 'fulfillment_status = ?';
            $params[] = (string) $filters['status'];
        }
        if (!empty($filters['search'])) {
            $q = '%' . strtolower(trim((string) $filters['search'])) . '%';
            $where[] = '(LOWER(order_number) LIKE ? OR LOWER(tracking_code) LIKE ? OR LOWER(customer_name) LIKE ? OR LOWER(customer_phone) LIKE ?)';
            array_push($params, $q, $q, $q, $q);
        }
        $whereClause = $where ? ('WHERE ' . implode(' AND ', $where)) : '';
        $st = $pdo->prepare("SELECT * FROM orders {$whereClause} ORDER BY created_at DESC, id DESC LIMIT 300");
        $st->execute($params);
        return self::hydrateBatch($pdo, $st->fetchAll());
    }

    public static function hydrateOne(PDO $pdo, array $row): array
    {
        $res = self::hydrateBatch($pdo, [$row]);
        return $res[0];
    }

    public static function hydrateBatch(PDO $pdo, array $rows): array
    {
        if ($rows === []) {
            return [];
        }
        $ids = array_map(static fn(array $r): int => (int) $r['id'], $rows);
        $ph = implode(',', array_fill(0, count($ids), '?'));

        $iSt = $pdo->prepare("SELECT * FROM order_items WHERE order_id IN ({$ph}) ORDER BY id ASC");
        $iSt->execute($ids);
        $itemsByOid = [];
        foreach ($iSt->fetchAll() as $it) {
            $itemsByOid[(int) $it['order_id']][] = [
                'productId' => (string) $it['product_code_snapshot'],
                'variantId' => $it['variant_id'] !== null ? (int) $it['variant_id'] : null,
                'name'      => (string) $it['product_name_snapshot'],
                'sku'       => (string) $it['sku_snapshot'],
                'color'     => (string) $it['color_snapshot'],
                'size'      => (string) $it['size_snapshot'],
                'qty'       => (int) $it['quantity'],
                'price'     => (float) $it['unit_price'],
                'lineTotal' => (float) $it['line_total'],
            ];
        }

        $hSt = $pdo->prepare("SELECT * FROM order_status_history WHERE order_id IN ({$ph}) ORDER BY id ASC");
        $hSt->execute($ids);
        $eventsByOid = [];
        foreach ($hSt->fetchAll() as $ev) {
            $eventsByOid[(int) $ev['order_id']][] = [
                'status'    => (string) $ev['new_status'],
                'oldStatus' => (string) $ev['old_status'],
                'note'      => (string) $ev['note'],
                'actor'     => (string) $ev['actor'],
                'at'        => (string) $ev['created_at'],
            ];
        }

        $pSt = $pdo->prepare("SELECT * FROM payment_records WHERE order_id IN ({$ph}) ORDER BY id DESC");
        $pSt->execute($ids);
        $payByOid = [];
        foreach ($pSt->fetchAll() as $p) {
            if (!isset($payByOid[(int) $p['order_id']])) {
                $payByOid[(int) $p['order_id']] = $p;
            }
        }

        return array_map(static function (array $r) use ($itemsByOid, $eventsByOid, $payByOid): array {
            $oid = (int) $r['id'];
            $sub = (float) $r['subtotal'];
            $dis = (float) $r['discount'];
            $del = (float) $r['delivery_charge'];
            $vat = (float) $r['vat_amount'];
            $tot = (float) $r['grand_total'];
            $pay = $payByOid[$oid] ?? null;

            return [
                'id'            => (string) $r['order_number'],
                'numericId'     => $oid,
                'tracking'      => (string) $r['tracking_code'],
                'userId'        => $r['user_id'] !== null ? (int) $r['user_id'] : null,
                'customer'      => (string) $r['customer_name'],
                'email'         => (string) $r['customer_email'],
                'phone'         => (string) $r['customer_phone'],
                'district'      => (string) $r['district'],
                'address'       => (string) $r['delivery_address'],
                'method'        => (string) $r['payment_method'],
                'paymentStatus' => (string) $r['payment_status'],
                'paymentRecord' => $pay ? [
                    'method'    => (string) $pay['method'],
                    'reference' => (string) $pay['reference'],
                    'amount'    => (float) $pay['amount'],
                    'status'    => (string) $pay['status'],
                    'isDemo'    => (bool) $pay['is_demo'],
                ] : null,
                'couponCode'    => $r['coupon_code'] ?: null,
                'items'         => $itemsByOid[$oid] ?? [],
                'totals'        => [
                    'subtotal' => $sub,
                    'discount' => $dis,
                    'delivery' => $del,
                    'tax'      => $vat,
                    'total'    => $tot,
                ],
                'total'         => $tot,
                'status'        => (string) $r['fulfillment_status'],
                'courier'       => $r['courier'] ?: null,
                'events'        => $eventsByOid[$oid] ?? [],
                'source'        => (string) $r['source'],
                'at'            => (string) $r['created_at'],
                'createdAt'     => (string) $r['created_at'],
            ];
        }, $rows);
    }
}
