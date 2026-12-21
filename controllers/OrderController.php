<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Core\View;
use App\Models\Order;
use App\Services\AdminSessionService;
use App\Services\AuthService;
use App\Services\OrderService;

/**
 * Checkout, order tracking, receipt lookup, and admin order fulfillment controller.
 */
final class OrderController
{
    public static function pageTrack(array $ctx): never
    {
        View::render('orders/track', [
            'pageTitle'       => 'Track Order | BRUTBOX & CO.',
            'pageDescription' => 'Track your BRUTBOX & CO. parcel across all 6 dispatch stages using your order number or tracking ID.',
            'activeNav'       => 'track',
            'extraStyles'     => ['shop.css', 'preview.css', 'track.css'],
            'extraScripts'    => ['track.js'],
        ], 'storefront', 200, $ctx);
    }

    public static function pageReceipt(array $ctx): never
    {
        View::render('orders/receipt', [
            'pageTitle'       => 'Order Receipt | BRUTBOX & CO.',
            'pageDescription' => 'Printable 80mm thermal and A4 tax invoice receipt for BRUTBOX & CO. orders.',
            'activeNav'       => 'track',
            'extraStyles'     => ['shop.css', 'preview.css', 'receipt.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function create(array $ctx): never
    {
        $order = OrderService::createOrder($ctx['pdo'], $ctx['config'], $ctx['user'], $ctx['body']);
        JsonResponse::success(['order' => $order], 201);
    }

    public static function myOrders(array $ctx): never
    {
        $u = $ctx['user'];
        $orders = Order::listForUser($ctx['pdo'], (int) $u['id'], (string) $u['email']);
        JsonResponse::success(['orders' => $orders]);
    }

    public static function receipt(array $ctx): never
    {
        $ref = (string) ($ctx['params']['order'] ?? ($ctx['query']['order'] ?? ''));
        if ($ref === '') {
            JsonResponse::error('Order number is required.', 400);
        }
        $order = Order::findByNumberOrTracking($ctx['pdo'], $ref);
        if (!$order) {
            JsonResponse::error('Receipt not found.', 404);
        }

        // Only the owning customer or an active admin may read the receipt
        $user  = AuthService::currentUser($ctx['pdo'], $ctx['config']);
        $admin = AdminSessionService::currentSession($ctx['pdo'], $ctx['config']);
        $ownsOrder = $user && (
            ((int) ($order['userId'] ?? 0) === (int) $user['id'])
            || strcasecmp((string) $order['email'], (string) $user['email']) === 0
        );
        if (!$admin && !$ownsOrder) {
            JsonResponse::error('Sign in with the account that placed this order to view its receipt.', 403);
        }

        JsonResponse::success(['order' => $order]);
    }

    public static function lookup(array $ctx): never
    {
        $q  = (string) ($ctx['body']['query'] ?? '');
        $p4 = (string) ($ctx['body']['phoneLast4'] ?? '');
        $order = OrderService::lookupTracking($ctx['pdo'], $q, $p4);
        JsonResponse::success(['order' => $order]);
    }

    public static function adminList(array $ctx): never
    {
        $orders = Order::listAll($ctx['pdo'], $ctx['query']);
        JsonResponse::success(['orders' => $orders]);
    }

    public static function adminUpdate(array $ctx): never
    {
        $id      = (string) ($ctx['params']['id'] ?? '');
        $action  = (string) ($ctx['body']['action'] ?? '');
        $courier = isset($ctx['body']['courier']) ? (string) $ctx['body']['courier'] : null;
        $order   = OrderService::updateFulfillment($ctx['pdo'], $id, $action, $courier, $ctx['admin']['admin_id']);
        JsonResponse::success(['order' => $order]);
    }
}
