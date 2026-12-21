<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\JsonResponse;
use App\Models\AdminUser;
use PDO;

/**
 * Admin Database Explorer (allowlisted MySQL table inspection, safe manual updates, and SQL dump export).
 */
final class DatabaseExplorerController
{
    private const TABLES = [
        'products' => [
            'label' => 'Products',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'product_code', 'type' => 'text', 'editable' => false, 'required' => true],
                ['name' => 'slug', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'name', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'category_id', 'type' => 'number', 'editable' => true, 'required' => true],
                ['name' => 'status', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'badge', 'type' => 'text', 'editable' => true],
                ['name' => 'selling_price', 'type' => 'number', 'editable' => true, 'required' => true],
                ['name' => 'compare_at_price', 'type' => 'number', 'editable' => true],
                ['name' => 'cost_price', 'type' => 'number', 'editable' => true],
                ['name' => 'sku_prefix', 'type' => 'text', 'editable' => true],
                ['name' => 'description', 'type' => 'text', 'editable' => true],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'product_variants' => [
            'label' => 'Product Variants',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'product_id', 'type' => 'number', 'editable' => false, 'required' => true],
                ['name' => 'color_label', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'size_label', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'sku', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'stock_quantity', 'type' => 'number', 'editable' => true, 'required' => true],
                ['name' => 'price_override', 'type' => 'number', 'editable' => true],
                ['name' => 'is_active', 'type' => 'boolean', 'editable' => true],
            ],
        ],
        'categories' => [
            'label' => 'Categories',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'slug', 'type' => 'text', 'editable' => false, 'required' => true],
                ['name' => 'name', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'description', 'type' => 'text', 'editable' => true],
                ['name' => 'default_sizes_json', 'type' => 'json', 'editable' => true],
                ['name' => 'status', 'type' => 'text', 'editable' => true],
                ['name' => 'display_order', 'type' => 'number', 'editable' => true],
            ],
        ],
        'colors' => [
            'label' => 'Master Colours',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'name', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'slug', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'code', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'hex_code', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'status', 'type' => 'text', 'editable' => true],
            ],
        ],
        'orders' => [
            'label' => 'Orders',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'order_number', 'type' => 'text', 'editable' => false],
                ['name' => 'tracking_code', 'type' => 'text', 'editable' => false],
                ['name' => 'customer_name', 'type' => 'text', 'editable' => true],
                ['name' => 'customer_phone', 'type' => 'text', 'editable' => true],
                ['name' => 'district', 'type' => 'text', 'editable' => true],
                ['name' => 'grand_total', 'type' => 'number', 'editable' => false],
                ['name' => 'payment_method', 'type' => 'text', 'editable' => false],
                ['name' => 'payment_status', 'type' => 'text', 'editable' => true],
                ['name' => 'fulfillment_status', 'type' => 'text', 'editable' => true],
                ['name' => 'courier', 'type' => 'text', 'editable' => true],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'coupons' => [
            'label' => 'Coupons',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'code', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'discount_type', 'type' => 'text', 'editable' => true, 'required' => true],
                ['name' => 'discount_value', 'type' => 'number', 'editable' => true, 'required' => true],
                ['name' => 'min_order', 'type' => 'number', 'editable' => true],
                ['name' => 'used_count', 'type' => 'number', 'editable' => false],
                ['name' => 'is_active', 'type' => 'boolean', 'editable' => true],
                ['name' => 'description', 'type' => 'text', 'editable' => true],
            ],
        ],
        'reviews' => [
            'label' => 'Reviews',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'text', 'editable' => false],
                ['name' => 'product_id', 'type' => 'number', 'editable' => false],
                ['name' => 'author', 'type' => 'text', 'editable' => true],
                ['name' => 'rating', 'type' => 'number', 'editable' => true],
                ['name' => 'title', 'type' => 'text', 'editable' => true],
                ['name' => 'status', 'type' => 'text', 'editable' => true],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'users' => [
            'label' => 'Customers',
            'pk' => 'id',
            'readOnly' => true,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'user_code', 'type' => 'text', 'editable' => false],
                ['name' => 'name', 'type' => 'text', 'editable' => false],
                ['name' => 'email', 'type' => 'text', 'editable' => false],
                ['name' => 'phone', 'type' => 'text', 'editable' => false],
                ['name' => 'status', 'type' => 'text', 'editable' => false],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'messages' => [
            'label' => 'Contact Messages',
            'pk' => 'id',
            'readOnly' => false,
            'columns' => [
                ['name' => 'id', 'type' => 'text', 'editable' => false],
                ['name' => 'name', 'type' => 'text', 'editable' => true],
                ['name' => 'email', 'type' => 'text', 'editable' => true],
                ['name' => 'topic', 'type' => 'text', 'editable' => true],
                ['name' => 'message', 'type' => 'text', 'editable' => true],
                ['name' => 'status', 'type' => 'text', 'editable' => true],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'inventory_movements' => [
            'label' => 'Inventory Movements',
            'pk' => 'id',
            'readOnly' => true,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'variant_id', 'type' => 'number', 'editable' => false],
                ['name' => 'movement_type', 'type' => 'text', 'editable' => false],
                ['name' => 'quantity_change', 'type' => 'number', 'editable' => false],
                ['name' => 'stock_before', 'type' => 'number', 'editable' => false],
                ['name' => 'stock_after', 'type' => 'number', 'editable' => false],
                ['name' => 'reason', 'type' => 'text', 'editable' => false],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'activity_logs' => [
            'label' => 'Activity Logs',
            'pk' => 'id',
            'readOnly' => true,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'admin_id', 'type' => 'text', 'editable' => false],
                ['name' => 'action', 'type' => 'text', 'editable' => false],
                ['name' => 'entity', 'type' => 'text', 'editable' => false],
                ['name' => 'summary', 'type' => 'text', 'editable' => false],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'security_events' => [
            'label' => 'Security Events',
            'pk' => 'id',
            'readOnly' => true,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'event_type', 'type' => 'text', 'editable' => false],
                ['name' => 'severity', 'type' => 'text', 'editable' => false],
                ['name' => 'actor_id', 'type' => 'text', 'editable' => false],
                ['name' => 'ip_address', 'type' => 'text', 'editable' => false],
                ['name' => 'details', 'type' => 'text', 'editable' => false],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'storeboy_users' => [
            'label' => 'Storeboy Accounts',
            'pk' => 'id',
            'readOnly' => true,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'storeboy_code', 'type' => 'text', 'editable' => false],
                ['name' => 'full_name', 'type' => 'text', 'editable' => false],
                ['name' => 'status', 'type' => 'text', 'editable' => false],
                ['name' => 'failed_attempts', 'type' => 'number', 'editable' => false],
                ['name' => 'last_login_at', 'type' => 'text', 'editable' => false],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'product_qr_codes' => [
            'label' => 'Product QR Codes',
            'pk' => 'id',
            'readOnly' => true,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'variant_id', 'type' => 'number', 'editable' => false],
                ['name' => 'qr_identifier', 'type' => 'text', 'editable' => false],
                ['name' => 'status', 'type' => 'text', 'editable' => false],
                ['name' => 'created_by', 'type' => 'text', 'editable' => false],
                ['name' => 'created_at', 'type' => 'text', 'editable' => false],
                ['name' => 'revoked_at', 'type' => 'text', 'editable' => false],
            ],
        ],
        'storeboy_scan_logs' => [
            'label' => 'Storeboy Scan Logs',
            'pk' => 'id',
            'readOnly' => true,
            'columns' => [
                ['name' => 'id', 'type' => 'number', 'editable' => false],
                ['name' => 'storeboy_id', 'type' => 'number', 'editable' => false],
                ['name' => 'variant_id', 'type' => 'number', 'editable' => false],
                ['name' => 'lookup_code', 'type' => 'text', 'editable' => false],
                ['name' => 'lookup_method', 'type' => 'text', 'editable' => false],
                ['name' => 'outcome', 'type' => 'text', 'editable' => false],
                ['name' => 'scanned_at', 'type' => 'text', 'editable' => false],
            ],
        ],
    ];

    public static function tables(array $ctx): never
    {
        /** @var PDO $pdo */
        $pdo = $ctx['pdo'];
        $out = [];
        foreach (self::TABLES as $name => $cfg) {
            try {
                $cnt = (int) $pdo->query("SELECT COUNT(*) FROM `{$name}`")->fetchColumn();
            } catch (\Throwable $e) {
                continue;
            }
            $out[] = [
                'name'     => $name,
                'label'    => $cfg['label'],
                'pk'       => $cfg['pk'],
                'readOnly' => $cfg['readOnly'],
                'rowCount' => $cnt,
                'columns'  => $cfg['columns'],
            ];
        }
        $dbBytes = (int) $pdo->query(
            'SELECT COALESCE(SUM(data_length + index_length), 0) FROM information_schema.tables WHERE table_schema = DATABASE()'
        )->fetchColumn();

        JsonResponse::success([
            'engine'  => 'PHP ' . PHP_VERSION . ' · MySQL PDO',
            'dbBytes' => $dbBytes,
            'tables'  => $out,
        ]);
    }

    public static function tableRows(array $ctx): never
    {
        $table = (string) ($ctx['params']['table'] ?? '');
        $cfg   = self::TABLES[$table] ?? null;
        if (!$cfg) {
            JsonResponse::error('Unknown or restricted table.', 404);
        }
        $cols  = implode(', ', array_map(static fn(array $c): string => '`' . $c['name'] . '`', $cfg['columns']));
        $limit = max(1, min(250, (int) ($ctx['query']['limit'] ?? 100)));
        $offset = max(0, (int) ($ctx['query']['offset'] ?? 0));
        $q     = strtolower(trim((string) ($ctx['query']['q'] ?? '')));

        $rows = $ctx['pdo']->query("SELECT {$cols} FROM `{$table}` ORDER BY `{$cfg['pk']}` DESC LIMIT 500")->fetchAll();
        if ($q !== '') {
            $rows = array_values(array_filter($rows, static function (array $r) use ($q): bool {
                foreach ($r as $val) {
                    if (str_contains(strtolower((string) ($val ?? '')), $q)) {
                        return true;
                    }
                }
                return false;
            }));
        }
        $total = count($rows);
        $slice = array_slice($rows, $offset, $limit);

        JsonResponse::success([
            'table'    => $table,
            'label'    => $cfg['label'],
            'pk'       => $cfg['pk'],
            'readOnly' => $cfg['readOnly'],
            'columns'  => $cfg['columns'],
            'total'    => $total,
            'rows'     => $slice,
        ]);
    }

    public static function updateRow(array $ctx): never
    {
        $table = (string) ($ctx['params']['table'] ?? '');
        $pkVal = (string) ($ctx['params']['pk'] ?? '');
        $cfg   = self::TABLES[$table] ?? null;
        if (!$cfg || $cfg['readOnly']) {
            JsonResponse::error('This table is read-only.', 403);
        }
        $sets = [];
        $vals = [];
        foreach ($cfg['columns'] as $col) {
            $name = $col['name'];
            if (empty($col['editable']) || !array_key_exists($name, $ctx['body'])) {
                continue;
            }
            $val = $ctx['body'][$name];
            if ($col['type'] === 'json' && $val !== null && $val !== '') {
                $str = is_string($val) ? $val : json_encode($val);
                if (json_decode((string) $str) === null && json_last_error() !== JSON_ERROR_NONE) {
                    JsonResponse::error("Column \"{$name}\" must contain valid JSON.", 422);
                }
                $val = $str;
            } elseif ($col['type'] === 'boolean') {
                $val = (!empty($val) && $val !== '0' && $val !== 'false') ? 1 : 0;
            } elseif ($col['type'] === 'number') {
                $val = ($val === '' || $val === null) ? null : (float) $val;
            } else {
                $val = $val === null ? null : (string) $val;
            }
            $sets[] = "`{$name}` = ?";
            $vals[] = $val;
        }
        if ($sets === []) {
            JsonResponse::error('No editable fields provided.', 400);
        }
        $vals[] = $pkVal;
        $ctx['pdo']->prepare("UPDATE `{$table}` SET " . implode(', ', $sets) . " WHERE `{$cfg['pk']}` = ?")->execute($vals);
        AdminUser::logActivity($ctx['pdo'], $ctx['admin']['admin_id'], 'database', $table, $pkVal, "Updated {$table} ({$cfg['pk']}={$pkVal}) via Database Explorer.");
        JsonResponse::success([]);
    }

    public static function deleteRow(array $ctx): never
    {
        $table = (string) ($ctx['params']['table'] ?? '');
        $pkVal = (string) ($ctx['params']['pk'] ?? '');
        $cfg   = self::TABLES[$table] ?? null;
        if (!$cfg || $cfg['readOnly']) {
            JsonResponse::error('Rows in this table cannot be deleted here.', 403);
        }
        $ctx['pdo']->prepare("DELETE FROM `{$table}` WHERE `{$cfg['pk']}` = ?")->execute([$pkVal]);
        AdminUser::logActivity($ctx['pdo'], $ctx['admin']['admin_id'], 'database', $table, $pkVal, "Deleted {$table} ({$cfg['pk']}={$pkVal}) via Database Explorer.");
        JsonResponse::success([]);
    }

    public static function exportSql(array $ctx): never
    {
        /** @var PDO $pdo */
        $pdo = $ctx['pdo'];
        $schemaFile = $ctx['config']['paths']['database'] . DIRECTORY_SEPARATOR . 'schema.sql';
        $dump = "-- BRUTBOX & CO. MySQL Database Export (" . gmdate('c') . ")\n\n";
        if (is_file($schemaFile)) {
            $dump .= (string) file_get_contents($schemaFile) . "\n\n";
        }

        $exportTables = [
            'categories', 'collections', 'colors', 'size_groups', 'sizes', 'attribute_definitions',
            'category_attributes', 'products', 'product_collections', 'product_variants', 'product_images',
            'product_attribute_values', 'product_qr_codes', 'coupons', 'orders', 'order_items', 'order_status_history',
            'payment_records', 'reviews', 'messages', 'inventory_movements', 'storeboy_scan_logs',
        ];
        foreach ($exportTables as $tbl) {
            try {
                $rows = $pdo->query("SELECT * FROM `{$tbl}`")->fetchAll();
            } catch (\Throwable $e) {
                continue;
            }
            if ($rows === []) {
                continue;
            }
            $cols = array_keys($rows[0]);
            $colSql = implode('`, `', $cols);
            $dump .= "-- Data for `{$tbl}`\n";
            foreach ($rows as $r) {
                $vals = array_map(static fn(mixed $v): string => $v === null ? 'NULL' : $pdo->quote((string) $v), array_values($r));
                $dump .= "INSERT IGNORE INTO `{$tbl}` (`{$colSql}`) VALUES (" . implode(', ', $vals) . ");\n";
            }
            $dump .= "\n";
        }

        AdminUser::logActivity($pdo, $ctx['admin']['admin_id'], 'export', 'database', 'mysql-dump', 'Exported MySQL .sql backup dump.');
        header('Content-Type: application/sql; charset=utf-8');
        header('Content-Disposition: attachment; filename="brutbox-mysql-backup.sql"');
        header('X-Content-Type-Options: nosniff');
        echo $dump;
        exit;
    }
}
