<?php
/**
 * AgroLedger REST API - Daily Work Records Endpoint (GET / POST / PUT / DELETE)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/work_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$userId = (int) $auth['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        $row = work_find($pdo, $businessId, $id);
        if ($row === null) {
            json_response(['status' => 'error', 'message' => 'Work record not found'], 404);
        }
        json_response(['status' => 'ok', 'work' => $row]);
    }

    $filters = [
        'customer_id' => (int) ($_GET['customer_id'] ?? 0),
        'date_from' => trim((string) ($_GET['date_from'] ?? '')),
        'date_to' => trim((string) ($_GET['date_to'] ?? '')),
        'status' => trim((string) ($_GET['status'] ?? '')),
        'category' => trim((string) ($_GET['category'] ?? '')),
    ];
    json_response(['status' => 'ok', 'works' => work_list($pdo, $businessId, $filters)]);
}

$input = api_json_input();

if ($method === 'POST') {
    $res = work_create($pdo, $businessId, $userId, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok', 'id' => $res['id']], 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = work_update($pdo, $businessId, $id, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

if ($method === 'DELETE') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = work_delete($pdo, $businessId, $id);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 404);
    }
    json_response(['status' => 'ok']);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
