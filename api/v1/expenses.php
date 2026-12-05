<?php
/**
 * AgroLedger REST API - Expenses Endpoint (GET / POST / PUT / DELETE)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/expense_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$userId = (int) $auth['user_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $filters = [
        'category' => trim((string) ($_GET['category'] ?? '')),
        'date_from' => trim((string) ($_GET['date_from'] ?? '')),
        'date_to' => trim((string) ($_GET['date_to'] ?? '')),
    ];
    json_response([
        'status' => 'ok',
        'summary' => expense_summary_by_category($pdo, $businessId, $filters['date_from'], $filters['date_to']),
        'expenses' => expense_list($pdo, $businessId, $filters),
    ]);
}

$input = api_json_input();

if ($method === 'POST') {
    $res = expense_create($pdo, $businessId, $userId, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok', 'id' => $res['id']], 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = expense_update($pdo, $businessId, $id, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

if ($method === 'DELETE') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = expense_delete($pdo, $businessId, $id);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 404);
    }
    json_response(['status' => 'ok']);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
