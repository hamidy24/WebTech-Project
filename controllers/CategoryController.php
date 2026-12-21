<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Models\Category;
use App\Services\MasterDataService;

/**
 * Categories and Studio Master Data controller.
 */
final class CategoryController
{
    public static function publicIndex(array $ctx): never
    {
        $pdo = $ctx['pdo'];
        JsonResponse::success([
            'categories'  => Category::allCategories($pdo, false),
            'colors'      => Category::allColors($pdo, false),
            'sizeGroups'  => Category::allSizeGroups($pdo, false),
            'collections' => Category::allCollections($pdo, false),
            'attributes'  => Category::allAttributes($pdo),
        ]);
    }

    public static function createCategory(array $ctx): never
    {
        $cat = MasterDataService::createCategory($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success([
            'category'     => $cat,
            'studioMaster' => MasterDataService::studioMasterBundle($ctx['pdo']),
        ], 201);
    }

    public static function updateCategory(array $ctx): never
    {
        $slug = (string) ($ctx['params']['slug'] ?? '');
        $cat = MasterDataService::updateCategory($ctx['pdo'], $slug, $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success([
            'category'     => $cat,
            'studioMaster' => MasterDataService::studioMasterBundle($ctx['pdo']),
        ]);
    }

    public static function deleteCategory(array $ctx): never
    {
        $slug = (string) ($ctx['params']['slug'] ?? '');
        $msg  = MasterDataService::deleteOrDisableCategory($ctx['pdo'], $slug, $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => MasterDataService::studioMasterBundle($ctx['pdo'])], 200, $msg);
    }

    public static function upsertColor(array $ctx): never
    {
        $res = MasterDataService::upsertColor($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success([
            'name'         => $res['name'],
            'hex'          => $res['hex'],
            'color'        => $res,
            'studioMaster' => MasterDataService::studioMasterBundle($ctx['pdo']),
        ]);
    }

    public static function deleteColor(array $ctx): never
    {
        $name = (string) ($ctx['params']['name'] ?? '');
        $msg  = MasterDataService::deleteOrDisableColor($ctx['pdo'], $name, $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => MasterDataService::studioMasterBundle($ctx['pdo'])], 200, $msg);
    }

    public static function upsertSizeGroup(array $ctx): never
    {
        $master = MasterDataService::upsertSizeGroup($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => $master]);
    }

    public static function deleteSizeGroup(array $ctx): never
    {
        $slug = (string) ($ctx['params']['slug'] ?? '');
        $master = MasterDataService::deleteSizeGroup($ctx['pdo'], $slug, $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => $master]);
    }

    public static function upsertAttribute(array $ctx): never
    {
        $master = MasterDataService::upsertAttribute($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => $master]);
    }

    public static function deleteAttribute(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $master = MasterDataService::deleteAttribute($ctx['pdo'], $id, $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => $master]);
    }

    public static function upsertCollection(array $ctx): never
    {
        $master = MasterDataService::upsertCollection($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => $master]);
    }

    public static function deleteCollection(array $ctx): never
    {
        $slug = (string) ($ctx['params']['slug'] ?? '');
        $master = MasterDataService::deleteCollection($ctx['pdo'], $slug, $ctx['admin']['admin_id']);
        JsonResponse::success(['studioMaster' => $master]);
    }
}
