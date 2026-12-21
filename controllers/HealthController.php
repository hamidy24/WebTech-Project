<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\ConfigValidator;
use App\Core\JsonResponse;
use App\Models\Category;
use App\Models\Coupon;
use App\Models\Product;
use App\Services\MasterDataService;
use PDO;

/**
 * Health check and Storefront Bootstrap controller.
 * Never exposes database credentials or server configuration secrets.
 */
final class HealthController
{
    public static function publicLimits(array $config): array
    {
        return [
            'uploadMaxBytes'       => (int) $config['uploads']['max_bytes'],
            'stagingMaxBatch'      => (int) $config['uploads']['staging_batch'],
            'galleryMaxPhotos'     => (int) $config['uploads']['gallery_max'],
            'recommendedWidth'     => (int) $config['uploads']['recommended_width'],
            'recommendedHeight'    => (int) $config['uploads']['recommended_height'],
            'recommendedImageSize' => (string) $config['uploads']['recommended_label'],
            'chunkMaxFiles'        => (int) $config['uploads']['chunk_max_files'],
            'sessionLifetime'      => (int) $config['session']['lifetime'],
            'adminSessionTtl'      => (int) $config['session']['admin_ttl'],
            'adminMaxSessions'     => (int) $config['session']['max_admins'],
        ];
    }

    public static function health(array $ctx): never
    {
        /** @var PDO $pdo */
        $pdo = $ctx['pdo'];
        $config = $ctx['config'];
        $tables = (int) $pdo->query('SELECT COUNT(*) FROM information_schema.tables WHERE table_schema = DATABASE()')->fetchColumn();
        $iniCheck = ConfigValidator::checkPhpUploadIni($config);

        JsonResponse::success([
            'engine'              => 'PHP ' . PHP_VERSION . ' · MySQL PDO',
            'env'                 => (string) $config['env'],
            'tables'              => $tables,
            'gdReady'             => extension_loaded('gd'),
            'uploadIniCompatible' => $iniCheck['compatible'],
            'limits'              => self::publicLimits($config),
        ]);
    }

    public static function bootstrap(array $ctx): never
    {
        /** @var PDO $pdo */
        $pdo = $ctx['pdo'];
        $config = $ctx['config'];
        $prodRes = Product::listFiltered($pdo, [], false);
        JsonResponse::success([
            'categories'   => Category::allCategories($pdo, false),
            'colorHex'     => Category::colorHexMap($pdo),
            'products'     => $prodRes['items'],
            'reviews'      => Coupon::listReviews($pdo, false),
            'coupons'      => Coupon::all($pdo, false),
            'studioMaster' => MasterDataService::studioMasterBundle($pdo),
            'limits'       => self::publicLimits($config),
        ]);
    }
}
