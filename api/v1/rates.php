<?php
/**
 * AgroLedger REST API - Agriculture Work Rates Endpoint (GET / POST / PUT)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/rate_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    json_response([
        'status' => 'ok',
        'work_types' => rate_list_work_types($pdo, $businessId),
        'rates' => rate_list_all($pdo, $businessId),
    ]);
}

$input = api_json_input();

if ($method === 'POST') {
    if (($input['type'] ?? '') === 'work_type') {
        $res = rate_create_work_type(
            $pdo,
            $businessId,
            (string) ($input['machine_name'] ?? ''),
            (string) ($input['description'] ?? ''),
            (string) ($input['category'] ?? 'land')
        );
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok', 'id' => $res['id']], 201);
    }

    $res = rate_create(
        $pdo,
        $businessId,
        (int) ($input['work_type_id'] ?? 0),
        (string) ($input['operation_name'] ?? ''),
        (float) ($input['rate_per_katha'] ?? 0),
        (string) ($input['unit_label'] ?? 'कट्ठा')
    );
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok', 'id' => $res['id']], 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = rate_update(
        $pdo,
        $businessId,
        $id,
        (string) ($input['operation_name'] ?? ''),
        (float) ($input['rate_per_katha'] ?? 0),
        isset($input['is_active']) ? (int) $input['is_active'] : 1,
        isset($input['unit_label']) ? (string) $input['unit_label'] : null
    );
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
