<?php
/**
 * AgroLedger - REST API Health Endpoint (Foundation for Phase 7 Android App)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/config/database.php';
require_once dirname(__DIR__, 2) . '/includes/helpers.php';

$dbStatus = agro_db_status();

json_response([
    'status' => 'ok',
    'app' => AGRO_APP_NAME,
    'version' => 'v' . agro_version(),
    'architecture' => AGRO_MODE,
    'theme' => AGRO_THEME,
    'php_version' => PHP_VERSION,
    'database' => $dbStatus,
    'timestamp' => date(DATE_ATOM),
]);
