<?php
declare(strict_types=1);

use App\Core\Env;

$rootDir = dirname(__DIR__);
Env::load($rootDir . DIRECTORY_SEPARATOR . '.env');

$envName = strtolower(trim((string) Env::get('APP_ENV', '')));
$rawDebug = Env::bool('APP_DEBUG');
$dim = Env::dimensions('RECOMMENDED_IMAGE_SIZE');

return [
    'app_name' => 'BRUTBOX & CO.',
    'env'      => $envName,
    'debug'    => in_array($envName, ['development', 'local'], true) && ($rawDebug === true),
    'url'      => rtrim((string) Env::get('APP_URL', ''), '/'),

    'paths' => [
        'root'     => $rootDir,
        'public'   => $rootDir . DIRECTORY_SEPARATOR . 'public',
        'assets'   => $rootDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'assets',
        'views'    => $rootDir . DIRECTORY_SEPARATOR . 'views',
        'storage'  => $rootDir . DIRECTORY_SEPARATOR . 'storage',
        'logs'     => $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'logs',
        'staging'  => $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'staging',
        'backups'  => $rootDir . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups',
        'uploads'  => $rootDir . DIRECTORY_SEPARATOR . 'public' . DIRECTORY_SEPARATOR . 'uploads' . DIRECTORY_SEPARATOR . 'products',
        'database' => $rootDir . DIRECTORY_SEPARATOR . 'database',
    ],

    'session' => [
        'name'       => trim((string) Env::get('SESSION_NAME', '')),
        'lifetime'   => Env::int('SESSION_LIFETIME'),
        'admin_ttl'  => Env::int('ADMIN_SESSION_TTL'),
        'max_admins' => Env::int('ADMIN_MAX_SESSIONS'),
    ],

    'uploads' => [
        'max_bytes'          => Env::int('UPLOAD_MAX_BYTES'),
        'staging_batch'      => Env::int('STAGING_MAX_BATCH'),
        'gallery_max'        => Env::int('GALLERY_MAX_PHOTOS'),
        'recommended_width'  => $dim ? $dim['width'] : null,
        'recommended_height' => $dim ? $dim['height'] : null,
        'recommended_size'   => $dim ? $dim['width'] : null,
        'recommended_label'  => $dim ? $dim['label'] : '',
        'chunk_max_files'    => 4,
        'allowed_mimes'      => [
            'image/jpeg' => 'jpg',
            'image/png'  => 'png',
            'image/webp' => 'webp',
        ],
    ],

    'commerce' => [
        'currency'            => 'BDT',
        'currency_symbol'     => '৳',
        'delivery_fee'        => 120.00,
        'free_delivery_over'  => 3000.00,
        'vat_rate'            => 0.05,
        'low_stock_threshold' => 5,
    ],

    'admin_env' => [
        'id'       => (string) Env::get('ADMIN_ID', 'admin1'),
        'passcode' => (string) Env::get('ADMIN_PASSCODE', ''),
    ],

    'storeboy' => [
        'env_id'                => (string) Env::get('STOREBOY_ID', 'storeboy1'),
        'env_password'          => (string) Env::get('STOREBOY_PASSWORD', ''),
        'idle_ttl_seconds'      => 28800,
        'max_pin_attempts'      => 5,
        'lockout_seconds'       => 900,
        'ip_window_max_fails'   => 15,
        'lookup_rate_per_min'   => 60,
    ],

    'roles' => [
        'owner'         => ['*'],
        'main_admin'    => ['*'],
        'admin'         => ['*'],
        'inventory'     => ['dashboard', 'products', 'media', 'inventory', 'master_data'],
        'sales'         => ['dashboard', 'orders', 'coupons', 'reviews'],
        'report_viewer' => ['dashboard', 'reports'],
        'storeboy'      => ['storeboy_lookup'],
    ],
];
