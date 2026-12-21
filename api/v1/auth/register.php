<?php
/**
 * AgroLedger REST API - Multi-Business SaaS Workspace Registration
 * Method: POST | Body: JSON { business_name, owner_name, phone, district?, password, business_code?, device_name? }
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

$res = auth_register_business($pdo, $input);
if (!$res['ok'] || !$res['user']) {
    json_response(['status' => 'error', 'message' => $res['error'] ?? 'Registration failed'], 422);
}

$refCode = strtoupper(trim((string) ($input['referral_code'] ?? '')));
if ($refCode !== '' && !empty($res['user']['business_id'])) {
    require_once dirname(__DIR__, 3) . '/includes/services/settings_service.php';
    settings_save_map($pdo, (int) $res['user']['business_id'], ['referred_by_code' => substr($refCode, 0, 40)]);
}

$deviceName = (string) ($input['device_name'] ?? 'android-app');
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
], 201);
