<?php
/**
 * AgroLedger REST API - Current Authenticated User & Tenant Context
 * Method: GET | Header: Authorization: Bearer <token>
 */

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config/database.php';
require_once dirname(__DIR__, 3) . '/includes/helpers.php';
require_once dirname(__DIR__, 3) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
}

api_require_client_secret();

$pdo = agro_db();
if ($pdo === null) {
    json_response(['status' => 'error', 'message' => 'Database unavailable'], 503);
}

$auth = api_authenticate_bearer($pdo);
if ($auth === null) {
    json_response(['status' => 'error', 'message' => 'Unauthorized or expired token'], 401);
}

json_response([
    'status' => 'ok',
    'user' => [
        'id' => (int) $auth['user_id'],
        'name' => $auth['user_name'],
        'phone' => $auth['phone'],
        'role' => $auth['role'],
    ],
    'business' => [
        'id' => (int) $auth['business_id'],
        'code' => $auth['business_code'],
        'name' => $auth['business_name'],
        'district' => $auth['district'],
        'plan_tier' => $auth['plan_tier'],
    ],
]);
