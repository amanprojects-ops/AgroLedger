<?php
/**
 * AgroLedger - Shared REST API Bootstrap (Database + Bearer Auth + JSON Body)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once __DIR__ . '/helpers.php';
require_once __DIR__ . '/auth.php';

/**
 * Authenticate incoming API request via Bearer token and return [pdo, authRow].
 *
 * @return array{pdo:PDO,auth:array<string,mixed>}
 */
function api_require_auth(): array
{
    $pdo = agro_db();
    if ($pdo === null) {
        json_response(['status' => 'error', 'message' => 'Database unavailable'], 503);
    }

    $auth = api_authenticate_bearer($pdo);
    if ($auth === null) {
        json_response(['status' => 'error', 'message' => 'Unauthorized or expired token'], 401);
    }

    return ['pdo' => $pdo, 'auth' => $auth];
}

/**
 * Read JSON request body (falling back to $_POST).
 *
 * @return array<string, mixed>
 */
function api_json_input(): array
{
    $raw = (string) file_get_contents('php://input');
    $decoded = json_decode($raw, true);
    return is_array($decoded) ? $decoded : $_POST;
}
