<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\JsonResponse;
use App\Core\View;
use App\Models\Coupon;
use App\Models\Product;

/**
 * Public catalogue products controller with pagination, filters, and detail view.
 */
final class ProductController
{
    public static function pageIndex(array $ctx): never
    {
        View::render('storefront/products/index', [
            'pageTitle'       => 'Shop All 60 Styles | BRUTBOX & CO.',
            'pageDescription' => 'Browse all 60 BRUTBOX & CO. essentials across underwear, bow ties, pocket squares, socks, wallets, and eyeglass cases.',
            'activeNav'       => 'products',
            'extraStyles'     => ['shop.css', 'preview.css'],
            'extraScripts'    => ['catalog-shop.js'],
        ], 'storefront', 200, $ctx);
    }

    public static function pageDetail(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? ($ctx['query']['id'] ?? ''));
        View::render('storefront/products/detail', [
            'pageTitle'       => 'Product Details | BRUTBOX & CO.',
            'pageDescription' => 'Inspect BRUTBOX & CO. colour and size variants, live SKU stock counts, fabric specifications, and customer reviews.',
            'activeNav'       => 'products',
            'productId'       => $id,
            'extraStyles'     => ['shop.css', 'preview.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function index(array $ctx): never
    {
        $q = $ctx['query'];
        $filters = [
            'category' => $q['category'] ?? ($q['cat'] ?? null),
            'search'   => $q['search'] ?? ($q['q'] ?? null),
            'minPrice' => $q['minPrice'] ?? null,
            'maxPrice' => $q['maxPrice'] ?? null,
            'color'    => $q['color'] ?? null,
            'size'     => $q['size'] ?? null,
            'inStock'  => !empty($q['inStock']) && $q['inStock'] !== '0',
            'sort'     => $q['sort'] ?? 'featured',
            'page'     => isset($q['page']) ? (int) $q['page'] : 1,
            'limit'    => isset($q['limit']) ? (int) $q['limit'] : null,
        ];
        $res = Product::listFiltered($ctx['pdo'], $filters, false);
        JsonResponse::success([
            'products' => $res['items'],
            'total'    => $res['total'],
            'page'     => $filters['page'],
        ]);
    }

    public static function show(array $ctx): never
    {
        $id = (string) ($ctx['params']['id'] ?? '');
        $product = Product::findByIdentifier($ctx['pdo'], $id, false);
        if (!$product) {
            JsonResponse::error('Product not found.', 404);
        }
        $allReviews = array_values(array_filter(
            Coupon::listReviews($ctx['pdo'], false),
            static fn(array $r): bool => $r['productId'] === $product['id']
        ));
        JsonResponse::success([
            'product' => $product,
            'reviews' => $allReviews,
        ]);
    }
}
