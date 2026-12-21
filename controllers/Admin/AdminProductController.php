<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Controllers\HealthController;
use App\Core\JsonResponse;
use App\Core\View;
use App\Models\AdminUser;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Order;
use App\Models\Product;
use App\Services\AdminSessionService;
use App\Services\MasterDataService;
use App\Services\ProductService;
use PDO;

/**
 * Admin Store state hydration, Product Studio CRUD, publish/unpublish/duplicate, and Drafts controller.
 */
final class AdminProductController
{
    public static function dashboard(array $ctx): never
    {
        header('Cache-Control: no-store, no-cache, must-revalidate, max-age=0');
        View::render('admin/dashboard/index', [
            'pageTitle'       => 'Admin Control Center | BRUTBOX & CO.',
            'pageDescription' => 'Live SQL control center, product setup studio, media manager, inventory ledger, Storeboy governance, and database explorer.',
            'bodyClass'       => 'admin-body',
            'isControlCenter' => true,
        ], 'admin', 200, $ctx);
    }

    public static function adminState(array $ctx): never
    {
        /** @var PDO $pdo */
        $pdo = $ctx['pdo'];
        $config = $ctx['config'];
        $prodRes = Product::listFiltered($pdo, [], true);

        $dbBytes = (int) $pdo->query(
            'SELECT COALESCE(SUM(data_length + index_length), 0)
             FROM information_schema.tables
             WHERE table_schema = DATABASE()'
        )->fetchColumn();

        JsonResponse::success([
            'categories'     => Category::allCategories($pdo, true),
            'colorHex'       => Category::colorHexMap($pdo),
            'products'       => $prodRes['items'],
            'reviews'        => Coupon::listReviews($pdo, true),
            'coupons'        => Coupon::all($pdo, false),
            'orders'         => Order::listAll($pdo),
            'activity'       => AdminUser::recentActivity($pdo, 200),
            'securityEvents' => AdminUser::recentSecurityEvents($pdo, 40),
            'messages'       => Coupon::listMessages($pdo),
            'studioMaster'   => MasterDataService::studioMasterBundle($pdo),
            'limits'         => HealthController::publicLimits($config),
            'dbStats'        => [
                'engine'       => 'PHP ' . PHP_VERSION . ' · MySQL PDO',
                'dbBytes'      => $dbBytes,
                'activeAdmins' => AdminSessionService::pruneExpired($pdo, $config),
                'maxAdmins'    => (int) $config['session']['max_admins'],
            ],
        ]);
    }

    public static function create(array $ctx): never
    {
        $prod = ProductService::create($ctx['pdo'], $ctx['config'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success(['product' => $prod], 201);
    }

    public static function update(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $prod = ProductService::update($ctx['pdo'], $ctx['config'], $id, $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success(['product' => $prod]);
    }

    public static function publish(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $prod = ProductService::setPublishStatus($ctx['pdo'], $id, true, $ctx['admin']['admin_id']);
        JsonResponse::success(['product' => $prod]);
    }

    public static function unpublish(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $prod = ProductService::setPublishStatus($ctx['pdo'], $id, false, $ctx['admin']['admin_id']);
        JsonResponse::success(['product' => $prod]);
    }

    public static function duplicate(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $prod = ProductService::duplicate($ctx['pdo'], $ctx['config'], $id, $ctx['admin']['admin_id']);
        JsonResponse::success(['product' => $prod], 201);
    }

    public static function delete(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $msg = ProductService::deleteOrArchive($ctx['pdo'], $id, $ctx['admin']['admin_id']);
        JsonResponse::success([], 200, $msg);
    }

    public static function bulkPrice(array $ctx): never
    {
        $cat = (string) ($ctx['body']['category'] ?? 'all');
        $dir = ($ctx['body']['direction'] ?? 'up') === 'down' ? 'down' : 'up';
        $pct = (float) ($ctx['body']['percent'] ?? 0);
        $cnt = ProductService::bulkPriceUpdate($ctx['pdo'], $cat, $dir, $pct, $ctx['admin']['admin_id']);
        JsonResponse::success(['count' => $cnt]);
    }

    public static function saveDraft(array $ctx): never
    {
        $res = ProductService::saveDraft($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success($res);
    }

    public static function deleteDraft(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $res = ProductService::deleteDraft($ctx['pdo'], $id, $ctx['admin']['admin_id']);
        JsonResponse::success($res);
    }
}
