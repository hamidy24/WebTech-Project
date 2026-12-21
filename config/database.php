<?php
declare(strict_types=1);

use App\Core\Env;

$rootDir = dirname(__DIR__);
Env::load($rootDir . DIRECTORY_SEPARATOR . '.env');

$portInt = Env::int('DB_PORT');

return [
    'driver'    => 'mysql',
    'host'      => trim((string) Env::get('DB_HOST', '')),
    'port'      => $portInt !== null ? (string) $portInt : trim((string) Env::get('DB_PORT', '')),
    'port_int'  => $portInt,
    'database'  => trim((string) Env::get('DB_NAME', '')),
    'username'  => trim((string) Env::get('DB_USER', '')),
    'password'  => (string) Env::get('DB_PASS', ''),
    'charset'   => 'utf8mb4',
    'collation' => 'utf8mb4_unicode_ci',
    'options'   => [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ],
];
