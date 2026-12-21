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
    api_require_client_secret();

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
 * Authenticate via Bearer token OR active web session (+ CSRF token for state-changing calls).
 *
 * @return array{pdo:PDO,auth:array<string,mixed>}
 */
function api_require_web_or_bearer_auth(): array
{
    $pdo = agro_db();
    if ($pdo === null) {
        json_response(['status' => 'error', 'message' => 'Database unavailable'], 503);
    }

    $bearer = api_authenticate_bearer($pdo);
    if ($bearer !== null) {
        api_require_client_secret();
        return ['pdo' => $pdo, 'auth' => $bearer];
    }

    $sessionUser = auth_user();
    if ($sessionUser !== null && !empty($sessionUser['business_id'])) {
        $method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        if (!in_array($method, ['GET', 'HEAD', 'OPTIONS'], true)) {
            $csrfHeader = $_SERVER['HTTP_X_CSRF_TOKEN'] ?? ($_POST['_csrf_token'] ?? null);
            if (!verify_csrf(is_string($csrfHeader) ? $csrfHeader : null)) {
                json_response(['status' => 'error', 'message' => 'Invalid or missing CSRF token'], 403);
            }
        }
        return [
            'pdo' => $pdo,
            'auth' => [
                'business_id' => (int) $sessionUser['business_id'],
                'user_id' => (int) ($sessionUser['id'] ?? 0),
                'user_name' => (string) ($sessionUser['name'] ?? 'Owner'),
                'role' => (string) ($sessionUser['role'] ?? 'owner'),
                'business_code' => (string) ($sessionUser['business_code'] ?? ''),
                'business_name' => (string) ($sessionUser['business_name'] ?? ''),
            ],
        ];
    }

    json_response(['status' => 'error', 'message' => 'Unauthorized or expired session'], 401);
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
