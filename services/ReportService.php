<?php
declare(strict_types=1);

namespace App\Services;

use PDO;

/**
 * Sales analytics, inventory valuation, and formula-injection-safe CSV export service.
 */
final class ReportService
{
    public static function summary(PDO $pdo): array
    {
        $sales = $pdo->query(
            'SELECT
                COUNT(*) AS orderCount,
                COALESCE(SUM(grand_total), 0) AS totalRevenue,
                COALESCE(AVG(grand_total), 0) AS avgOrderValue
             FROM orders
             WHERE fulfillment_status != "cancelled"'
        )->fetch();

        $daily = $pdo->query(
            'SELECT DATE(created_at) AS day, COUNT(*) AS orders, COALESCE(SUM(grand_total), 0) AS revenue
             FROM orders
             WHERE fulfillment_status != "cancelled" AND created_at >= DATE_SUB(CURDATE(), INTERVAL 14 DAY)
             GROUP BY DATE(created_at)
             ORDER BY day ASC'
        )->fetchAll();

        $weekly = $pdo->query(
            'SELECT YEARWEEK(created_at, 1) AS isoWeek, COUNT(*) AS orders, COALESCE(SUM(grand_total), 0) AS revenue
             FROM orders
             WHERE fulfillment_status != "cancelled" AND created_at >= DATE_SUB(CURDATE(), INTERVAL 8 WEEK)
             GROUP BY YEARWEEK(created_at, 1)
             ORDER BY isoWeek DESC'
        )->fetchAll();

        $monthly = $pdo->query(
            'SELECT DATE_FORMAT(created_at, "%Y-%m") AS month, COUNT(*) AS orders, COALESCE(SUM(grand_total), 0) AS revenue
             FROM orders
             WHERE fulfillment_status != "cancelled"
             GROUP BY DATE_FORMAT(created_at, "%Y-%m")
             ORDER BY month DESC
             LIMIT 12'
        )->fetchAll();

        $bestSellers = $pdo->query(
            'SELECT oi.product_code_snapshot AS productId, oi.product_name_snapshot AS name,
                    SUM(oi.quantity) AS unitsSold, SUM(oi.line_total) AS revenue
             FROM order_items oi
             JOIN orders o ON o.id = oi.order_id
             WHERE o.fulfillment_status != "cancelled"
             GROUP BY oi.product_code_snapshot, oi.product_name_snapshot
             ORDER BY unitsSold DESC
             LIMIT 10'
        )->fetchAll();

        $valuation = $pdo->query(
            'SELECT
                COUNT(*) AS variantCount,
                COALESCE(SUM(pv.stock_quantity), 0) AS totalUnits,
                COALESCE(SUM(pv.stock_quantity * COALESCE(pv.price_override, p.selling_price)), 0) AS retailValue,
                COALESCE(SUM(pv.stock_quantity * COALESCE(p.cost_price, 0)), 0) AS knownCostValue
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             WHERE p.status != "archived" AND pv.is_active = 1'
        )->fetch();

        return [
            'totals'             => $sales,
            'daily'              => $daily,
            'weekly'             => $weekly,
            'monthly'            => $monthly,
            'bestSellers'        => $bestSellers,
            'inventoryValuation' => $valuation,
        ];
    }

    public static function exportOrdersCsv(PDO $pdo): string
    {
        $rows = $pdo->query(
            'SELECT order_number, tracking_code, customer_name, customer_email, customer_phone,
                    district, payment_method, payment_status, fulfillment_status,
                    subtotal, discount, delivery_charge, vat_amount, grand_total, created_at
             FROM orders ORDER BY created_at DESC'
        )->fetchAll();

        $lines = [
            ['Order Number', 'Tracking', 'Customer', 'Email', 'Phone', 'District', 'Method', 'Payment Status', 'Fulfillment Status', 'Subtotal', 'Discount', 'Delivery', 'VAT', 'Grand Total', 'Created At'],
        ];
        foreach ($rows as $r) {
            $lines[] = array_values($r);
        }
        return self::encodeCsv($lines);
    }

    public static function exportInventoryCsv(PDO $pdo): string
    {
        $rows = $pdo->query(
            'SELECT p.product_code, p.name, c.name AS category_name, pv.sku, pv.color_label, pv.size_label,
                    pv.stock_quantity, COALESCE(pv.price_override, p.selling_price) AS unit_price, p.status
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             JOIN categories c ON c.id = p.category_id
             WHERE p.status != "archived"
             ORDER BY p.name ASC, pv.color_label ASC'
        )->fetchAll();

        $lines = [
            ['Product ID', 'Product Name', 'Category', 'SKU', 'Colour', 'Size', 'Stock', 'Unit Price (BDT)', 'Status'],
        ];
        foreach ($rows as $r) {
            $lines[] = array_values($r);
        }
        return self::encodeCsv($lines);
    }

    private static function encodeCsv(array $rows): string
    {
        $fh = fopen('php://temp', 'r+');
        foreach ($rows as $row) {
            $safeRow = array_map(static function (mixed $cell): string {
                $s = (string) ($cell ?? '');
                // Neutralize spreadsheet CSV formula injection
                if ($s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
                    $s = "'" . $s;
                }
                return $s;
            }, $row);
            fputcsv($fh, $safeRow);
        }
        rewind($fh);
        $csv = stream_get_contents($fh) ?: '';
        fclose($fh);
        return $csv;
    }
}
