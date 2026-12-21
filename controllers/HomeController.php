<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\View;

/**
 * Storefront landing homepage and static informational pages controller.
 */
final class HomeController
{
    public static function index(array $ctx): never
    {
        View::render('storefront/home/index', [
            'pageTitle'       => "BRUTBOX & CO. — Men's Essentials",
            'pageDescription' => "Complete men's essentials storefront featuring 60 tailored items across underwear, bow ties, pocket squares, socks, wallets, and eyeglass cases.",
            'activeNav'       => 'home',
            'extraStyles'     => ['home.css', 'shop.css', 'preview.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function contact(array $ctx): never
    {
        View::render('storefront/pages/contact', [
            'pageTitle'       => 'Contact & FAQ | BRUTBOX & CO.',
            'pageDescription' => 'Contact BRUTBOX & CO. in Banani, Dhaka or browse frequently asked questions about delivery, sizing, and returns.',
            'activeNav'       => 'contact',
            'extraStyles'     => ['shop.css', 'preview.css', 'auth.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function shipping(array $ctx): never
    {
        View::render('storefront/pages/shipping', [
            'pageTitle'       => 'Shipping & Delivery | BRUTBOX & CO.',
            'pageDescription' => 'BRUTBOX & CO. nationwide Bangladesh shipping rates, dispatch schedule, and free delivery threshold.',
            'activeNav'       => 'shipping',
            'extraStyles'     => ['shop.css', 'preview.css'],
        ], 'storefront', 200, $ctx);
    }

    public static function returns(array $ctx): never
    {
        View::render('storefront/pages/returns', [
            'pageTitle'       => 'Returns & Refunds | BRUTBOX & CO.',
            'pageDescription' => 'BRUTBOX & CO. 14-day unworn exchange, hygiene sealed packaging rules, and refund timeline.',
            'activeNav'       => 'returns',
            'extraStyles'     => ['shop.css', 'preview.css'],
        ], 'storefront', 200, $ctx);
    }
}
