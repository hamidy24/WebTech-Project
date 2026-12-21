<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Core\View;
use App\Models\InventoryMovement;
use App\Services\InventoryService;

/**
 * Admin inventory stock queries, restocks, purchases, manual adjustments, and movement ledger controller.
 */
final class InventoryController
{
    public static function pageIndex(array $ctx): never
    {
        View::render('admin/inventory/index', [
            'pageTitle'       => 'Live Inventory & Restock Ledger | BRUTBOX & CO.',
            'pageDescription' => 'Inspect live variant-level SKU stock counts across 60 products, restock quantities, and audit the warehouse activity log.',
            'activeNav'       => 'inventory',
            'extraStyles'     => ['shop.css', 'inventory.css'],
            'extraScripts'    => ['admin-auth.js'],
        ], 'storefront', 200, $ctx);
    }

    public static function summary(array $ctx): never
    {
        $threshold = (int) ($ctx['config']['commerce']['low_stock_threshold'] ?? 5);
        $alerts = InventoryService::lowAndOutOfStock($ctx['pdo'], $threshold);
        $movements = InventoryMovement::recent($ctx['pdo'], 100);
        JsonResponse::success([
            'lowStock'   => $alerts['lowStock'],
            'outOfStock' => $alerts['outOfStock'],
            'movements'  => $movements,
        ]);
    }

    public static function restock(array $ctx): never
    {
        $mode = ($ctx['body']['mode'] ?? 'restock') === 'purchase' ? 'purchase' : 'restock';
        $res = InventoryService::restockOrAdjust($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id'], $mode);
        JsonResponse::success($res);
    }

    public static function adjust(array $ctx): never
    {
        $res = InventoryService::restockOrAdjust($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id'], 'adjust');
        JsonResponse::success($res);
    }

    public static function movements(array $ctx): never
    {
        $limit = isset($ctx['query']['limit']) ? (int) $ctx['query']['limit'] : 100;
        JsonResponse::success(['movements' => InventoryMovement::recent($ctx['pdo'], $limit)]);
    }
}
