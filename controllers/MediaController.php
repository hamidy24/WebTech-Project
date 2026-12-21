<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Models\MediaUpload;
use App\Models\Product;
use App\Services\MediaUploadService;

/**
 * Multipart image upload, staging batch, assignment, streaming preview, and product media gallery controller.
 */
final class MediaController
{
    public static function upload(array $ctx): never
    {
        $batchToken = (string) ($_POST['batchToken'] ?? ($ctx['query']['batchToken'] ?? ''));
        $res = MediaUploadService::uploadBatch($ctx['pdo'], $ctx['config'], $ctx['admin']['admin_id'], $_FILES, $batchToken);
        $status = $res['uploaded'] !== [] ? 201 : 422;
        if ($res['uploaded'] === [] && $res['failed'] !== []) {
            JsonResponse::error($res['failed'][0]['error'], 422, ['files' => $res['failed']]);
        }
        JsonResponse::success($res, $status);
    }

    public static function listStaged(array $ctx): never
    {
        $items = MediaUpload::listByAdmin($ctx['pdo'], $ctx['admin']['admin_id']);
        JsonResponse::success(['items' => $items]);
    }

    public static function streamStaged(array $ctx): never
    {
        $id = (int) ($ctx['params']['id'] ?? 0);
        MediaUploadService::streamStagedImage($ctx['pdo'], $ctx['config'], $id, $ctx['admin']['admin_id']);
    }

    public static function assign(array $ctx): never
    {
        $id = (int) ($ctx['params']['id'] ?? 0);
        $item = MediaUploadService::assignStaged($ctx['pdo'], $id, $ctx['admin']['admin_id'], $ctx['body']);
        JsonResponse::success(['item' => $item]);
    }

    public static function deleteStaged(array $ctx): never
    {
        $id = (int) ($ctx['params']['id'] ?? 0);
        MediaUploadService::deleteStaged($ctx['pdo'], $ctx['config'], $id, $ctx['admin']['admin_id']);
        JsonResponse::success([]);
    }

    public static function commit(array $ctx): never
    {
        $productCode = (string) ($ctx['body']['productId'] ?? '');
        $entries     = is_array($ctx['body']['media'] ?? null) ? $ctx['body']['media'] : [];
        if ($productCode === '' || $entries === []) {
            JsonResponse::error('Product ID and staged media items are required.', 422);
        }
        $committed = MediaUploadService::resolveAndCommitImages($ctx['pdo'], $ctx['config'], $ctx['admin']['admin_id'], $productCode, $entries);
        JsonResponse::success(['images' => $committed]);
    }

    public static function productGallery(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $prod = Product::findByIdentifier($ctx['pdo'], $id, false);
        if (!$prod) {
            JsonResponse::error('Product not found.', 404);
        }
        JsonResponse::success([
            'images'      => $prod['mediaMeta'] ?? [],
            'colorImages' => $prod['colorImages'] ?? [],
        ]);
    }
}
