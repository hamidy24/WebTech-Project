<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Core\Validator;
use App\Core\View;
use App\Services\CouponService;
use PDO;

/**
 * Server-side cart validation and persistent customer cart controller.
 */
final class CartController
{
    public static function pageIndex(array $ctx): never
    {
        View::render('storefront/cart/index', [
            'pageTitle'       => 'Shopping Bag | BRUTBOX & CO.',
            'pageDescription' => 'Review items in your BRUTBOX & CO. shopping bag, apply promo codes, and proceed to checkout.',
            'activeNav'       => 'cart',
            'extraStyles'     => ['shop.css', 'preview.css', 'checkout.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function pageCheckout(array $ctx): never
    {
        View::render('storefront/checkout/index', [
            'pageTitle'       => 'Checkout | BRUTBOX & CO.',
            'pageDescription' => 'Complete your BRUTBOX & CO. order with verified Bangladesh delivery details and instant tracking.',
            'activeNav'       => 'cart',
            'extraStyles'     => ['shop.css', 'preview.css', 'checkout.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function validate(array $ctx): never
    {
        /** @var PDO $pdo */
        $pdo    = $ctx['pdo'];
        $config = $ctx['config'];
        $body   = $ctx['body'];
        $items  = is_array($body['items'] ?? null) ? $body['items'] : [];
        $couponCode = strtoupper(Validator::cleanString($body['couponCode'] ?? '', 40));

        $validated = [];
        $warnings  = [];
        $subtotal  = 0.0;

        $st = $pdo->prepare(
            'SELECT pv.*, p.product_code, p.name AS product_name, p.selling_price, p.status AS product_status
             FROM product_variants pv
             JOIN products p ON p.id = pv.product_id
             WHERE p.product_code = ? AND pv.color_label = ? AND pv.size_label = ?
             LIMIT 1'
        );

        foreach ($items as $line) {
            if (!is_array($line)) {
                continue;
            }
            $pidCode = Validator::cleanString($line['productId'] ?? ($line['id'] ?? ''), 80);
            $color   = Validator::cleanString($line['color'] ?? '', 80);
            $size    = Validator::cleanString($line['size'] ?? 'One Size', 48);
            $wantQty = max(1, min(20, (int) ($line['qty'] ?? 1)));

            $st->execute([$pidCode, $color, $size]);
            $v = $st->fetch();
            if (!$v || $v['product_status'] !== 'active' || !(bool) $v['is_active']) {
                $warnings[] = ($line['name'] ?? $pidCode) . " ({$color}, {$size}) is no longer available.";
                continue;
            }
            $avail = (int) $v['stock_quantity'];
            if ($avail <= 0) {
                $warnings[] = "{$v['product_name']} ({$color}, {$size}) is out of stock.";
                continue;
            }
            $qty = min($wantQty, $avail);
            if ($qty < $wantQty) {
                $warnings[] = "Adjusted {$v['product_name']} ({$color}, {$size}) quantity to available stock ({$avail}).";
            }
            $price = $v['price_override'] !== null ? (float) $v['price_override'] : (float) $v['selling_price'];
            $subtotal += $price * $qty;
            $validated[] = [
                'productId' => (string) $v['product_code'],
                'variantId' => (int) $v['id'],
                'sku'       => (string) $v['sku'],
                'name'      => (string) $v['product_name'],
                'color'     => $color,
                'size'      => $size,
                'qty'       => $qty,
                'available' => $avail,
                'price'     => $price,
            ];
        }

        $discount = 0.0;
        $coupon   = null;
        if ($couponCode !== '' && $subtotal > 0) {
            $uid = isset($ctx['user']['id']) ? (int) $ctx['user']['id'] : null;
            $eval = CouponService::evaluate($pdo, $couponCode, $subtotal, $uid);
            if ($eval['ok']) {
                $coupon = $eval['coupon'];
                $discount = (float) $eval['discount'];
            } else {
                $warnings[] = (string) $eval['error'];
            }
        }

        $freeOver  = (float) ($config['commerce']['free_delivery_over'] ?? 3000.00);
        $flatDeliv = (float) ($config['commerce']['delivery_fee'] ?? 120.00);
        $vatRate   = (float) ($config['commerce']['vat_rate'] ?? 0.05);
        $delivery  = ($subtotal == 0 || $subtotal >= $freeOver || ($coupon && $coupon['type'] === 'delivery')) ? 0.0 : $flatDeliv;
        $tax       = round(max(0.0, $subtotal - $discount) * $vatRate, 0);
        $total     = round(max(0.0, $subtotal - $discount) + $delivery + $tax, 2);

        JsonResponse::success([
            'items'    => $validated,
            'warnings' => $warnings,
            'coupon'   => $coupon,
            'totals'   => [
                'subtotal' => $subtotal,
                'discount' => $discount,
                'delivery' => $delivery,
                'tax'      => $tax,
                'total'    => $total,
            ],
        ]);
    }
}
