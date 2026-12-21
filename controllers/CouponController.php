<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Services\AuthService;
use App\Services\CouponService;

/**
 * Coupon validation and admin coupon CRUD controller.
 */
final class CouponController
{
    public static function validate(array $ctx): never
    {
        $code     = (string) ($ctx['body']['code'] ?? ($ctx['query']['code'] ?? ''));
        $subtotal = (float) ($ctx['body']['subtotal'] ?? ($ctx['query']['subtotal'] ?? 0));
        $user     = AuthService::currentUser($ctx['pdo'], $ctx['config']);
        $res      = CouponService::evaluate($ctx['pdo'], $code, $subtotal, $user ? (int) $user['id'] : null);
        if (!$res['ok']) {
            JsonResponse::error((string) $res['error'], 422);
        }
        JsonResponse::success([
            'coupon'   => $res['coupon'],
            'discount' => $res['discount'],
        ]);
    }

    public static function create(array $ctx): never
    {
        $coupon = CouponService::create($ctx['pdo'], $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success(['coupon' => $coupon], 201);
    }

    public static function update(array $ctx): never
    {
        $code = (string) ($ctx['params']['code'] ?? '');
        $coupon = CouponService::update($ctx['pdo'], $code, $ctx['body'], $ctx['admin']['admin_id']);
        JsonResponse::success(['coupon' => $coupon]);
    }

    public static function delete(array $ctx): never
    {
        $code = (string) ($ctx['params']['code'] ?? '');
        CouponService::delete($ctx['pdo'], $code, $ctx['admin']['admin_id']);
        JsonResponse::success([]);
    }
}
