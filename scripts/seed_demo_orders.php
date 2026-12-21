<?php
declare(strict_types=1);

/**
 * Optional Demo Order Generator
 *
 * Fills the orders tables with a fortnight of believable trading history so
 * the dashboard charts, the 14-day revenue trend, the category pie, and the
 * best-seller tables have something to show during a demo or presentation.
 *
 * Every row it writes is tagged `source = 'demo'`, so real storefront orders
 * (source = 'storefront') are never touched, and the whole demo set can be
 * removed again in one statement:
 *
 *   DELETE FROM orders WHERE source = 'demo';
 *
 * Usage:
 *   php scripts/seed_demo_orders.php            # ~45 orders over 14 days
 *   php scripts/seed_demo_orders.php --count=80
 *   php scripts/seed_demo_orders.php --clear    # remove demo orders only
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI only.');
}

$rootDir = dirname(__DIR__);
require_once $rootDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

$boot   = \App\Core\Bootstrap::init($rootDir);
$config = $boot['config'];
$dbCfg  = $boot['dbConfig'];
$pdo    = \App\Core\Database::connect($dbCfg);

$args  = $argv ?? [];
$clear = in_array('--clear', $args, true);
$count = 45;
foreach ($args as $a) {
    if (preg_match('/^--count=(\d+)$/', $a, $m)) {
        $count = max(1, min(400, (int) $m[1]));
    }
}

if ($clear) {
    $ids = $pdo->query("SELECT id FROM orders WHERE source = 'demo'")->fetchAll(PDO::FETCH_COLUMN);
    foreach ($ids as $id) {
        $pdo->prepare('DELETE FROM order_items WHERE order_id = ?')->execute([$id]);
        $pdo->prepare('DELETE FROM order_status_history WHERE order_id = ?')->execute([$id]);
    }
    $n = $pdo->exec("DELETE FROM orders WHERE source = 'demo'");
    echo "Removed {$n} demo order(s).\n";
    exit(0);
}

$variants = $pdo->query(
    'SELECT v.id AS variant_id, v.product_id, v.sku, v.color_label, v.size_label,
            p.product_code, p.name, p.selling_price
       FROM product_variants v
       JOIN products p ON p.id = v.product_id
      WHERE p.status = "active"'
)->fetchAll();

if ($variants === []) {
    fwrite(STDERR, "No products found. Run scripts/import_catalog.php first.\n");
    exit(1);
}

$names = [
    'Tanvir Rahman', 'Nabil Chowdhury', 'Farhan Ahmed', 'Rafiul Karim', 'Shadman Sakib',
    'Imran Hossain', 'Zayed Kabir', 'Arifur Islam', 'Rezaul Karim', 'Saadman Chowdhury',
    'Kazi Tariq', 'Mahmudul Hasan', 'Sabbir Ahmed', 'Nafis Iqbal', 'Tahmid Anwar',
];
$districts = ['Dhaka', 'Chattogram', 'Sylhet', 'Rajshahi', 'Khulna', 'Gazipur', 'Narayanganj', 'Cumilla'];
$couriers  = ['Pathao Courier', 'RedX', 'Paperfly', 'Sundarban Courier'];
$payments  = ['COD', 'COD', 'COD', 'bKash', 'bKash', 'Nagad', 'CARD'];
$areas     = ['Banani', 'Dhanmondi', 'Uttara', 'Mirpur', 'Gulshan', 'Bashundhara', 'Mohakhali'];

$VAT_RATE      = 0.05;
$DELIVERY_FEE  = 120.0;
$FREE_OVER     = 3000.0;

$insOrder = $pdo->prepare(
    'INSERT INTO orders
       (order_number, tracking_code, client_order_token, user_id, customer_name, customer_email,
        customer_phone, district, delivery_address, address_snapshot_json, subtotal, discount,
        delivery_charge, vat_amount, grand_total, coupon_code, payment_method, payment_status,
        fulfillment_status, courier, source, created_at, updated_at)
     VALUES (?,?,?,NULL,?,?,?,?,?,?,?,?,?,?,?,NULL,?,?,?,?,"demo",?,?)'
);
$insItem = $pdo->prepare(
    'INSERT INTO order_items
       (order_id, product_id, variant_id, product_code_snapshot, product_name_snapshot,
        sku_snapshot, color_snapshot, size_snapshot, quantity, unit_price, line_total)
     VALUES (?,?,?,?,?,?,?,?,?,?,?)'
);
$insHist = $pdo->prepare(
    'INSERT INTO order_status_history (order_id, old_status, new_status, note, actor, created_at)
     VALUES (?,?,?,?,"demo-seed",?)'
);

$flow = ['placed', 'confirmed', 'packed', 'shipped', 'out', 'delivered'];
$made = 0;

for ($i = 0; $i < $count; $i++) {
    // Spread orders across the last 14 days, with more weight on recent days
    // and a busier weekend, the way a small shop actually trades.
    $daysAgo = (int) floor(sqrt(mt_rand(0, 195)));
    $ts = strtotime(sprintf('-%d days %d hours %d minutes', $daysAgo, mt_rand(9, 21), mt_rand(0, 59)));
    $createdAt = date('Y-m-d H:i:s', $ts);

    $lineCount = mt_rand(1, 3);
    $picked = [];
    for ($l = 0; $l < $lineCount; $l++) {
        $picked[] = $variants[array_rand($variants)];
    }

    $subtotal = 0.0;
    $lines = [];
    foreach ($picked as $v) {
        $qty = mt_rand(1, 2);
        $unit = (float) $v['selling_price'];
        $lineTotal = $unit * $qty;
        $subtotal += $lineTotal;
        $lines[] = [$v, $qty, $unit, $lineTotal];
    }

    $delivery = $subtotal >= $FREE_OVER ? 0.0 : $DELIVERY_FEE;
    $vat = round($subtotal * $VAT_RATE, 2);
    $grand = round($subtotal + $delivery + $vat, 2);

    // Older orders have travelled further along the delivery flow.
    $maxStep = $daysAgo >= 6 ? 5 : ($daysAgo >= 3 ? 4 : ($daysAgo >= 1 ? 3 : 1));
    $step = mt_rand(0, $maxStep);
    $status = $flow[$step];
    if ($daysAgo >= 2 && mt_rand(1, 22) === 1) {
        $status = 'cancelled';
    }

    $name = $names[array_rand($names)];
    $district = $districts[array_rand($districts)];
    $payment = $payments[array_rand($payments)];
    $phone = '+8801' . mt_rand(3, 9) . str_pad((string) mt_rand(0, 99999999), 8, '0', STR_PAD_LEFT);
    $address = 'House ' . mt_rand(1, 90) . ', Road ' . mt_rand(1, 28) . ', ' . $areas[array_rand($areas)] . ', ' . $district;
    $orderNo = 'BB-' . strtoupper(substr(md5($i . $createdAt . mt_rand()), 0, 8));
    $tracking = 'BDX-' . strtoupper(substr(md5($orderNo), 0, 6));

    $pdo->beginTransaction();
    try {
        $insOrder->execute([
            $orderNo,
            $tracking,
            'bb-demo-' . bin2hex(random_bytes(5)),
            $name,
            strtolower(str_replace(' ', '.', $name)) . '@example.com',
            $phone,
            $district,
            $address,
            json_encode(['customer' => $name, 'phone' => $phone, 'district' => $district, 'street' => $address], JSON_UNESCAPED_UNICODE),
            $subtotal,
            0,
            $delivery,
            $vat,
            $grand,
            $payment,
            $payment === 'COD' ? 'COD · PAY ON DELIVERY' : 'DEMO · PAID',
            $status,
            in_array($status, ['shipped', 'out', 'delivered'], true) ? $couriers[array_rand($couriers)] : null,
            $createdAt,
            $createdAt,
        ]);
        $orderId = (int) $pdo->lastInsertId();

        foreach ($lines as [$v, $qty, $unit, $lineTotal]) {
            $insItem->execute([
                $orderId, (int) $v['product_id'], (int) $v['variant_id'],
                $v['product_code'], $v['name'], $v['sku'],
                $v['color_label'], $v['size_label'], $qty, $unit, $lineTotal,
            ]);
        }

        $prev = '';
        $stepTs = $ts;
        $upto = $status === 'cancelled' ? 1 : $step + 1;
        for ($s = 0; $s < $upto; $s++) {
            $insHist->execute([$orderId, $prev, $flow[$s], 'Demo history', date('Y-m-d H:i:s', $stepTs)]);
            $prev = $flow[$s];
            $stepTs += mt_rand(4, 20) * 3600;
        }
        if ($status === 'cancelled') {
            $insHist->execute([$orderId, $prev, 'cancelled', 'Cancelled by customer', date('Y-m-d H:i:s', $stepTs)]);
        }

        $pdo->commit();
        $made++;
    } catch (\Throwable $e) {
        $pdo->rollBack();
        fwrite(STDERR, "  [FAIL] {$orderNo}: " . $e->getMessage() . "\n");
    }
}

echo "Demo orders created: {$made}\n";
echo "Remove them later with: php scripts/seed_demo_orders.php --clear\n";
