<?php
declare(strict_types=1);

/**
 * Legacy PHP API shim: delegates all requests to the single authoritative MVC API v1 front controller.
 */
require_once dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'api' . DIRECTORY_SEPARATOR . 'v1' . DIRECTORY_SEPARATOR . 'index.php';
