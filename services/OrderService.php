<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Models\AdminUser;
use App\Models\InventoryMovement;
use App\Models\Order;
use App\Models\User;
use PDO;

/**
 * Checkout, order creation (with InnoDB FOR UPDATE locking, server price/coupon recalculation,
 * idempotency token, and immutable snapshots), tracking lookup, and fulfillment lifecycle.
 */
final class OrderService
{
    public const ORDER_STEPS = [
        ['key' => 'placed',    'label' => 'Order placed',      'desc' => 'Order received and queued for review.'],
        ['key' => 'confirmed', 'label' => 'Confirmed',         'desc' => 'Payment details and stock verified at our Banani atelier.'],
        ['key' => 'packed',    'label' => 'Packed',            'desc' => 'Folded in signature box with inspection seal.'],
        ['key' => 'shipped',   'label' => 'Shipped',           'desc' => 'Handed over to courier partner for dispatch.'],
        ['key' => 'out',       'label' => 'Out for delivery',  'desc' => 'Courier is en route to the recipient address.'],
        ['key' => 'delivered', 'label' => 'Delivered',         'desc' => 'Signed and handed over to the recipient.'],
    ];

    public const COURIERS = ['Pathao Courier', 'Steadfast Courier', 'RedX Express', 'Sundarban Courier'];

    public static function createOrder(PDO $pdo, array $config, array $userRow, array $input): array
    {
        $customer = Validator::cleanString($input['customer'] ?? '', 120);
        $email    = strtolower(Validator::cleanString($input['email'] ?? '', 180));
        $rawPhone = Validator::cleanString($input['phone'] ?? '', 40);
        $district = Validator::cleanString($input['district'] ?? '', 80);
        $address  = Validator::cleanString($input['address'] ?? '', 500);
        $method   = in_array($input['method'] ?? 'COD', ['COD', 'bKash', 'Nagad', 'CARD'], true) ? (string) $input['method'] : 'COD';
        $couponCode = strtoupper(Validator::cleanString($input['couponCode'] ?? '', 40));
        $rawItems = is_array($input['items'] ?? null) ? $input['items'] : [];
        $clientToken = Validator::cleanString($input['clientOrderToken'] ?? '', 80);

        if (mb_strlen($customer, 'UTF-8') < 2) {
            JsonResponse::error('Enter your full name.', 422);
        }
        if (!Validator::isEmail($email)) {
            JsonResponse::error('Enter a valid email address.', 422);
        }
        if (!Validator::isBdPhone($rawPhone)) {
            JsonResponse::error('Use a valid Bangladeshi mobile number (+8801XXXXXXXXX or 01XXXXXXXXX).', 422);
        }
        if ($district === '' || mb_strlen($address, 'UTF-8') < 5) {
            JsonResponse::error('Enter your delivery district and full street address.', 422);
        }
        if ($rawItems === []) {
            JsonResponse::error('Your shopping bag is empty.', 422);
        }

        // Idempotency token check prevents double orders from repeated button clicks
        if ($clientToken !== '') {
            $dup = Order::findByClientToken($pdo, $clientToken);
            if ($dup !== null) {
                return $dup;
            }
        }

        $cleanPhone  = Validator::normalizeBdPhone($rawPhone);
        $fullAddress = stripos($address, $district) !== false ? $address : "{$address}, {$district}";
        $userId      = (int) $userRow['id'];

        $pdo->beginTransaction();
        try {
            $verifiedLines = [];
            $subtotal = 0.0;

            foreach ($rawItems as $line) {
                if (!is_array($line)) {
                    continue;
                }
                $pidCode = Validator::cleanString($line['productId'] ?? ($line['id'] ?? ''), 80);
                $color   = Validator::cleanString($line['color'] ?? '', 80);
                $size    = Validator::cleanString($line['size'] ?? 'One Size', 48);
                $qty     = max(1, min(20, (int) ($line['qty'] ?? 0)));

                // Lock variant row with FOR UPDATE so concurrent orders cannot oversell
                $vSt = $pdo->prepare(
                    'SELECT pv.*, p.id AS p_num_id, p.product_code, p.name AS product_name, p.selling_price, p.status AS product_status
                     FROM product_variants pv
                     JOIN products p ON p.id = pv.product_id
                     WHERE p.product_code = ? AND pv.color_label = ? AND pv.size_label = ?
                     LIMIT 1 FOR UPDATE'
                );
                $vSt->execute([$pidCode, $color, $size]);
                $v = $vSt->fetch();

                if (!$v || $v['product_status'] !== 'active' || !(bool) $v['is_active']) {
                    throw new \RuntimeException(($line['name'] ?? $pidCode) . " ({$color}, {$size}) is currently unavailable.");
                }
                $available = (int) $v['stock_quantity'];
                if ($available < $qty) {
                    throw new \RuntimeException("Only {$available} unit(s) left for {$v['product_name']} ({$color}, {$size}).");
                }

                $unitPrice = $v['price_override'] !== null ? (float) $v['price_override'] : (float) $v['selling_price'];
                $lineTotal = round($unitPrice * $qty, 2);
                $subtotal += $lineTotal;

                $verifiedLines[] = [
                    'product_id'   => (int) $v['p_num_id'],
                    'variant_id'   => (int) $v['id'],
                    'product_code' => (string) $v['product_code'],
                    'product_name' => (string) $v['product_name'],
                    'sku'          => (string) $v['sku'],
                    'color'        => $color,
                    'size'         => $size,
                    'qty'          => $qty,
                    'unit_price'   => $unitPrice,
                    'line_total'   => $lineTotal,
                    'stock_before' => $available,
                    'stock_after'  => $available - $qty,
                ];
            }

            $discount = 0.0;
            $appliedCoupon = null;
            if ($couponCode !== '') {
                $eval = CouponService::evaluate($pdo, $couponCode, $subtotal, $userId);
                if ($eval['ok'] && $eval['coupon']) {
                    $appliedCoupon = $eval['coupon'];
                    $discount = (float) $eval['discount'];
                }
            }

            $freeOver   = (float) ($config['commerce']['free_delivery_over'] ?? 3000.00);
            $flatDeliv  = (float) ($config['commerce']['delivery_fee'] ?? 120.00);
            $vatRate    = (float) ($config['commerce']['vat_rate'] ?? 0.05);

            $freeShipCoupon = $appliedCoupon && ($appliedCoupon['type'] === 'delivery');
            $deliveryCharge = ($subtotal >= $freeOver || $freeShipCoupon) ? 0.00 : $flatDeliv;
            $taxable = max(0.0, $subtotal - $discount);
            $vatAmount = round($taxable * $vatRate, 0);
            $grandTotal = round($taxable + $deliveryCharge + $vatAmount, 2);

            $orderNumber  = 'BB-' . strtoupper(substr(base_convert((string) time(), 10, 36), -4) . bin2hex(random_bytes(2)));
            $trackingCode = 'BDX-' . strtoupper(bin2hex(random_bytes(3)));
            $paymentStatusLabel = $method === 'COD' ? 'COD · PAY ON DELIVERY' : 'DEMO · PENDING VERIFICATION';
            $payRecordStatus    = $method === 'COD' ? 'cod_pending' : 'demo_pending';

            $addrSnapshot = json_encode([
                'customer' => $customer,
                'email'    => $email,
                'phone'    => $cleanPhone,
                'district' => $district,
                'street'   => $address,
                'full'     => $fullAddress,
            ], JSON_UNESCAPED_UNICODE);

            $pdo->prepare(
                'INSERT INTO orders
                  (order_number, tracking_code, client_order_token, user_id, customer_name, customer_email, customer_phone,
                   district, delivery_address, address_snapshot_json, subtotal, discount, delivery_charge, vat_amount,
                   grand_total, coupon_code, payment_method, payment_status, fulfillment_status, source)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, "placed", "storefront")'
            )->execute([
                $orderNumber, $trackingCode, $clientToken !== '' ? $clientToken : null,
                $userId, $customer, $email, $cleanPhone, $district, $fullAddress, $addrSnapshot,
                $subtotal, $discount, $deliveryCharge, $vatAmount, $grandTotal,
                $appliedCoupon ? $appliedCoupon['code'] : null, $method, $paymentStatusLabel,
            ]);
            $orderId = (int) $pdo->lastInsertId();

            $insItem = $pdo->prepare(
                'INSERT INTO order_items
                  (order_id, product_id, variant_id, product_code_snapshot, product_name_snapshot, sku_snapshot,
                   color_snapshot, size_snapshot, quantity, unit_price, line_total)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $updStock = $pdo->prepare('UPDATE product_variants SET stock_quantity = ? WHERE id = ?');

            foreach ($verifiedLines as $vl) {
                $updStock->execute([$vl['stock_after'], $vl['variant_id']]);
                $insItem->execute([
                    $orderId, $vl['product_id'], $vl['variant_id'], $vl['product_code'], $vl['product_name'],
                    $vl['sku'], $vl['color'], $vl['size'], $vl['qty'], $vl['unit_price'], $vl['line_total'],
                ]);
                InventoryMovement::record($pdo, $vl['variant_id'], 'sale', -$vl['qty'], $vl['stock_before'], $vl['stock_after'], "Order {$orderNumber}", 'order', $orderNumber);
            }

            $pdo->prepare('INSERT INTO order_status_history (order_id, old_status, new_status, note, actor) VALUES (?, "", "placed", ?, ?)')
                ->execute([$orderId, self::ORDER_STEPS[0]['desc'], $userRow['email']]);

            $pdo->prepare('INSERT INTO payment_records (order_id, method, reference, amount, status, is_demo) VALUES (?, ?, ?, ?, ?, 1)')
                ->execute([$orderId, $method, 'DEMO-' . $orderNumber, $grandTotal, $payRecordStatus]);

            if ($appliedCoupon) {
                CouponService::recordRedemption($pdo, (int) $appliedCoupon['id'], $userId, $orderId, $discount);
            }

            // Save delivery address on customer profile if new
            $addrs = User::addresses($pdo, $userId);
            $existsAddr = false;
            foreach ($addrs as $a) {
                if (strcasecmp((string) $a['street'], $address) === 0 && strcasecmp((string) $a['district'], $district) === 0) {
                    $existsAddr = true;
                    break;
                }
            }
            if (!$existsAddr) {
                array_unshift($addrs, [
                    'label'         => $district,
                    'recipientName' => $customer,
                    'district'      => $district,
                    'street'        => $address,
                    'phone'         => $cleanPhone,
                    'isDefault'     => $addrs === [],
                ]);
                User::replaceAddresses($pdo, $userId, $addrs, $customer, $cleanPhone);
            }
            if ($userRow['phone'] === '') {
                User::updateProfile($pdo, $userId, $userRow['name'], $cleanPhone);
            }

            AdminUser::logActivity($pdo, null, 'order', 'orders', $orderNumber, "Storefront order {$orderNumber} placed (৳" . number_format($grandTotal, 0) . ").");
            $pdo->commit();

            return Order::findByNumberOrTracking($pdo, $orderNumber);
        } catch (\Throwable $e) {
            if ($pdo->inTransaction()) {
                $pdo->rollBack();
            }
            if ($e instanceof \RuntimeException) {
                JsonResponse::error($e->getMessage(), 409);
            }
            throw $e;
        }
    }

    public static function lookupTracking(PDO $pdo, string $query, string $phoneLast4): array
    {
        $cleanQ = strtoupper(trim($query));
        $last4  = substr(preg_replace('/\D+/', '', $phoneLast4) ?? '', -4);
        if ($cleanQ === '') {
            JsonResponse::error('Enter your order number or tracking code.', 400, [], ['code' => 'empty']);
        }
        $order = Order::findByNumberOrTracking($pdo, $cleanQ);
        if (!$order) {
            JsonResponse::error('No order matched that reference number.', 404, [], ['code' => 'notfound']);
        }
        $digits = preg_replace('/\D+/', '', (string) $order['phone']) ?? '';
        if (strlen($last4) !== 4 || substr($digits, -4) !== $last4) {
            JsonResponse::error('The last 4 digits of the recipient phone number did not match this order.', 403, [], ['code' => 'phone']);
        }
        return $order;
    }

    public static function updateFulfillment(PDO $pdo, string $orderNumber, string $action, ?string $courierInput, string $adminId): array
    {
        $order = Order::findByNumberOrTracking($pdo, $orderNumber);
        if (!$order) {
            JsonResponse::error('Order not found.', 404);
        }
        $oid = (int) $order['numericId'];
        $curStatus = (string) $order['status'];

        if ($action === 'advance') {
            if ($curStatus === 'cancelled') {
                JsonResponse::error('Cannot advance a cancelled order.', 400);
            }
            $keys = array_column(self::ORDER_STEPS, 'key');
            $idx  = array_search($curStatus, $keys, true);
            if ($idx === false || $idx >= count(self::ORDER_STEPS) - 1) {
                JsonResponse::error('Order is already delivered.', 400);
            }
            $next = self::ORDER_STEPS[$idx + 1];
            $nextCourier = $next['key'] === 'shipped'
                ? (Validator::cleanString($courierInput ?? '', 80) ?: ($order['courier'] ?: self::COURIERS[0]))
                : $order['courier'];

            $pdo->prepare('UPDATE orders SET fulfillment_status = ?, courier = ? WHERE id = ?')
                ->execute([$next['key'], $nextCourier, $oid]);
            $pdo->prepare('INSERT INTO order_status_history (order_id, old_status, new_status, note, actor) VALUES (?, ?, ?, ?, ?)')
                ->execute([$oid, $curStatus, $next['key'], $next['desc'], $adminId]);

            AdminUser::logActivity($pdo, $adminId, 'order', 'orders', $order['id'], "{$order['id']} moved to {$next['label']}.");
            return Order::findByNumberOrTracking($pdo, $order['id']);
        }

        if ($action === 'cancel') {
            if ($curStatus === 'cancelled' || in_array($curStatus, ['shipped', 'out', 'delivered'], true)) {
                JsonResponse::error('Shipped, delivered, or already cancelled orders cannot be cancelled.', 400);
            }
            $pdo->beginTransaction();
            try {
                $itemsSt = $pdo->prepare('SELECT variant_id, quantity FROM order_items WHERE order_id = ?');
                $itemsSt->execute([$oid]);
                foreach ($itemsSt->fetchAll() as $it) {
                    if ($it['variant_id'] !== null) {
                        $vid = (int) $it['variant_id'];
                        $vSt = $pdo->prepare('SELECT stock_quantity FROM product_variants WHERE id = ? FOR UPDATE');
                        $vSt->execute([$vid]);
                        $before = (int) $vSt->fetchColumn();
                        $after  = $before + (int) $it['quantity'];
                        $pdo->prepare('UPDATE product_variants SET stock_quantity = ? WHERE id = ?')->execute([$after, $vid]);
                        InventoryMovement::record($pdo, $vid, 'cancel_restore', (int) $it['quantity'], $before, $after, "Cancelled order {$order['id']}", 'order', $order['id'], $adminId);
                    }
                }
                $pdo->prepare('UPDATE orders SET fulfillment_status = "cancelled" WHERE id = ?')->execute([$oid]);
                $pdo->prepare('INSERT INTO order_status_history (order_id, old_status, new_status, note, actor) VALUES (?, ?, "cancelled", ?, ?)')
                    ->execute([$oid, $curStatus, 'Order cancelled. Items returned to stock.', $adminId]);
                AdminUser::logActivity($pdo, $adminId, 'order', 'orders', $order['id'], "Cancelled order {$order['id']} and restored item stock.");
                $pdo->commit();
            } catch (\Throwable $e) {
                if ($pdo->inTransaction()) {
                    $pdo->rollBack();
                }
                throw $e;
            }
            return Order::findByNumberOrTracking($pdo, $order['id']);
        }

        JsonResponse::error('Unsupported order action.', 400);
    }
}
