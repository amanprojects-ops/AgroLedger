<?php
/**
 * AgroLedger REST API - Customers & Hisab Endpoint (GET / POST / PUT / DELETE)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/customer_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        $row = customer_find($pdo, $businessId, $id);
        if ($row === null) {
            json_response(['status' => 'error', 'message' => 'Customer not found'], 404);
        }
        $payload = ['status' => 'ok', 'customer' => $row];
        if (!empty($_GET['include_ledger'])) {
            require_once dirname(__DIR__, 2) . '/includes/services/work_service.php';
            require_once dirname(__DIR__, 2) . '/includes/services/payment_service.php';
            $payload['works'] = work_list($pdo, $businessId, ['customer_id' => $id]);
            $payload['payments'] = payment_list($pdo, $businessId, ['customer_id' => $id]);
            $payload['advances'] = advance_list($pdo, $businessId, $id);
        }
        json_response($payload);
    }
    $search = trim((string) ($_GET['q'] ?? ''));
    json_response(['status' => 'ok', 'customers' => customer_list_with_hisab($pdo, $businessId, $search)]);
}

$input = api_json_input();

if ($method === 'POST') {
    $res = customer_create($pdo, $businessId, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok', 'id' => $res['id']], 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = customer_update($pdo, $businessId, $id, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

if ($method === 'DELETE') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = customer_delete($pdo, $businessId, $id);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 404);
    }
    json_response(['status' => 'ok', 'archived' => $res['archived']]);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
