<?php
declare(strict_types=1);

use App\Core\Bootstrap;
use App\Core\ConfigValidator;
use App\Core\Database;

/**
 * BRUTBOX & CO. — Legacy Shim PDO Loader
 * Delegates directly to core/Bootstrap.php + config/database.php + ConfigValidator (zero hardcoded credentials).
 */
function bb_pdo(): PDO {
    static $pdo = null;
    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $rootDir = dirname(__DIR__, 3);
    require_once $rootDir . DIRECTORY_SEPARATOR . 'core' . DIRECTORY_SEPARATOR . 'Bootstrap.php';

    $boot = Bootstrap::init($rootDir);
    ConfigValidator::assertValidForHttp($boot['config'], $boot['dbConfig']);
    $pdo = Database::connect($boot['dbConfig']);
    return $pdo;
}
