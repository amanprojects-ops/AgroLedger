<?php
/**
 * AgroLedger REST API - Login & Bearer Token Issuance (Phase 2 / Future Android App)
 * Method: POST | Body: JSON { business_code, phone, password, device_name? }
 */

declare(strict_types=1);

require_once dirname(__DIR__, 3) . '/config/database.php';
require_once dirname(__DIR__, 3) . '/includes/helpers.php';
require_once dirname(__DIR__, 3) . '/includes/auth.php';

if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
    json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
}

api_require_client_secret();

$pdo = agro_db();
if ($pdo === null) {
    json_response(['status' => 'error', 'message' => 'Database unavailable'], 503);
}

$raw = (string) file_get_contents('php://input');
$input = json_decode($raw, true);
if (!is_array($input)) {
    $input = $_POST;
}

$businessCode = (string) ($input['business_code'] ?? '');
$phone = (string) ($input['phone'] ?? '');
$password = (string) ($input['password'] ?? '');
$deviceName = (string) ($input['device_name'] ?? 'api-client');

$res = auth_login($pdo, $businessCode, $phone, $password);
if (!$res['ok'] || !$res['user']) {
    json_response(['status' => 'error', 'message' => $res['error'] ?? 'Authentication failed'], 401);
}

$token = api_issue_token(
    $pdo,
    (int) $res['user']['business_id'],
    (int) $res['user']['id'],
    $deviceName
);

json_response([
    'status' => 'ok',
    'token_type' => 'Bearer',
    'access_token' => $token,
    'user' => $res['user'],
]);
