<?php
/**
 * AgroLedger REST API - Android Offline Sync Endpoint (GET Pull / POST Batch Push)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/sync_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$userId = (int) $auth['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    json_response([
        'status' => 'ok',
        'version' => 'v' . agro_version(),
        'snapshot' => sync_pull_snapshot($pdo, $businessId),
    ]);
}

if ($method === 'POST') {
    $input = api_json_input();
    $operations = isset($input['operations']) && is_array($input['operations']) ? $input['operations'] : [];
    $pushResult = sync_push_batch($pdo, $businessId, $userId, $operations);

    json_response([
        'status' => 'ok',
        'applied' => $pushResult['applied'],
        'failed' => $pushResult['failed'],
        'results' => $pushResult['results'],
        'snapshot' => sync_pull_snapshot($pdo, $businessId),
    ]);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
