<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Core\View;
use App\Models\Order;
use App\Models\User;

/**
 * Customer self-service profile, delivery addresses, wishlist, and order history controller.
 */
final class AccountController
{
    public static function pageIndex(array $ctx): never
    {
        View::render('account/index', [
            'pageTitle'       => 'My Account | BRUTBOX & CO.',
            'pageDescription' => 'Manage your BRUTBOX & CO. profile, saved delivery addresses, wishlist, and order history.',
            'activeNav'       => 'account',
            'extraStyles'     => ['shop.css', 'preview.css', 'auth.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function updateProfile(array $ctx): never
    {
        $pdo = $ctx['pdo'];
        $user = $ctx['user'];
        $uid = (int) $user['id'];
        $body = $ctx['body'];

        $name  = isset($body['name']) ? Validator::cleanString($body['name'], 120) : (string) $user['name'];
        $phone = isset($body['phone']) ? Validator::cleanString($body['phone'], 40) : (string) $user['phone'];
        if ($phone !== '' && Validator::isBdPhone($phone)) {
            $phone = Validator::normalizeBdPhone($phone);
        }
        if (mb_strlen($name, 'UTF-8') < 2) {
            JsonResponse::error('Enter your full name.', 422);
        }
        User::updateProfile($pdo, $uid, $name, $phone);

        if (isset($body['addresses']) && is_array($body['addresses'])) {
            User::replaceAddresses($pdo, $uid, $body['addresses'], $name, $phone);
        }
        if (isset($body['wishlist']) && is_array($body['wishlist'])) {
            User::syncWishlistCodes($pdo, $uid, $body['wishlist']);
        }

        $fresh = User::findById($pdo, $uid);
        JsonResponse::success(['user' => User::toSafeArray($pdo, $fresh)]);
    }

    public static function addresses(array $ctx): never
    {
        $uid = (int) $ctx['user']['id'];
        JsonResponse::success(['addresses' => User::addresses($ctx['pdo'], $uid)]);
    }

    public static function saveAddresses(array $ctx): never
    {
        $user = $ctx['user'];
        $addrs = is_array($ctx['body']['addresses'] ?? null) ? $ctx['body']['addresses'] : [];
        User::replaceAddresses($ctx['pdo'], (int) $user['id'], $addrs, (string) $user['name'], (string) $user['phone']);
        JsonResponse::success(['addresses' => User::addresses($ctx['pdo'], (int) $user['id'])]);
    }

    public static function wishlist(array $ctx): never
    {
        $uid = (int) $ctx['user']['id'];
        JsonResponse::success(['wishlist' => User::wishlistCodes($ctx['pdo'], $uid)]);
    }

    public static function syncWishlist(array $ctx): never
    {
        $uid = (int) $ctx['user']['id'];
        $codes = is_array($ctx['body']['wishlist'] ?? null) ? $ctx['body']['wishlist'] : [];
        User::syncWishlistCodes($ctx['pdo'], $uid, $codes);
        JsonResponse::success(['wishlist' => User::wishlistCodes($ctx['pdo'], $uid)]);
    }

    public static function orders(array $ctx): never
    {
        $user = $ctx['user'];
        $orders = Order::listForUser($ctx['pdo'], (int) $user['id'], (string) $user['email']);
        JsonResponse::success(['orders' => $orders]);
    }
}
