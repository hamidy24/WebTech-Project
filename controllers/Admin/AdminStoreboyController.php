<?php
declare(strict_types=1);

namespace App\Controllers\Admin;

use App\Core\JsonResponse;
use App\Models\ProductQrCode;
use App\Models\StoreboyScanLog;
use App\Models\StoreboyUser;
use App\Services\QrCodeService;
use App\Services\StoreboyAuthService;

/**
 * Admin controller for Storeboy employee accounts, variant QR codes, and Storeboy scan audit logs.
 */
final class AdminStoreboyController
{
    public static function listStoreboys(array $ctx): never
    {
        $items = StoreboyUser::listAll($ctx['pdo']);
        JsonResponse::success(['storeboys' => $items]);
    }

    public static function createStoreboy(array $ctx): never
    {
        $res = StoreboyAuthService::adminCreate($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success($res, 201);
    }

    public static function updateStoreboy(array $ctx): never
    {
        $idRaw = (string) ($ctx['params']['id'] ?? '');
        if (!ctype_digit($idRaw) || (int) $idRaw <= 0) {
            JsonResponse::error('Invalid Storeboy account ID.', 400);
        }
        $res = StoreboyAuthService::adminUpdate($ctx['pdo'], (int) $idRaw, $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success($res);
    }

    public static function scanLogs(array $ctx): never
    {
        $logs = StoreboyScanLog::listFiltered($ctx['pdo'], [
            'storeboyId' => $ctx['query']['storeboyId'] ?? '',
            'outcome'    => $ctx['query']['outcome'] ?? 'all',
            'method'     => $ctx['query']['method'] ?? '',
            'dateFrom'   => $ctx['query']['dateFrom'] ?? '',
            'dateTo'     => $ctx['query']['dateTo'] ?? '',
            'q'          => $ctx['query']['q'] ?? '',
            'limit'      => $ctx['query']['limit'] ?? 150,
        ]);
        JsonResponse::success(['logs' => $logs]);
    }

    public static function listQrCodes(array $ctx): never
    {
        $items = ProductQrCode::listAdminVariantsWithQr($ctx['pdo'], [
            'productId' => $ctx['query']['productId'] ?? '',
            'category'  => $ctx['query']['category'] ?? 'all',
            'search'    => $ctx['query']['search'] ?? '',
            'qrStatus'  => $ctx['query']['qrStatus'] ?? 'all',
            'limit'     => $ctx['query']['limit'] ?? 300,
        ]);
        JsonResponse::success(['items' => $items]);
    }

    public static function generateQrCode(array $ctx): never
    {
        $variantId = (int) ($ctx['body']['variantId'] ?? 0);
        if ($variantId <= 0) {
            JsonResponse::error('A valid variantId is required to generate a QR code.', 422);
        }
        $onlyIfMissing = !empty($ctx['body']['onlyIfMissing']);
        $qr = QrCodeService::generateForVariant($ctx['pdo'], $variantId, $ctx['admin']['admin_id'], $onlyIfMissing);
        $list = ProductQrCode::listAdminVariantsWithQr($ctx['pdo'], ['limit' => 500]);
        $matched = null;
        foreach ($list as $item) {
            if ((int) $item['variantId'] === $variantId) {
                $matched = $item;
                break;
            }
        }
        JsonResponse::success(['qr' => $qr, 'variantQr' => $matched], 201);
    }

    public static function backfillQrCodes(array $ctx): never
    {
        $res = QrCodeService::backfillMissing($ctx['pdo'], $ctx['admin']['admin_id']);
        JsonResponse::success($res);
    }

    public static function revokeQrCode(array $ctx): never
    {
        $res = QrCodeService::revoke($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success($res);
    }
}
