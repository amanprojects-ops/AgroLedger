<?php
/**
 * AgroLedger REST API - Payments, Advances & Due List Endpoint
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/payment_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $customerId = (int) ($_GET['customer_id'] ?? 0);
    json_response([
        'status' => 'ok',
        'due_list' => due_list_customers($pdo, $businessId),
        'payments' => payment_list($pdo, $businessId, ['customer_id' => $customerId]),
        'advances' => advance_list($pdo, $businessId, $customerId),
    ]);
}

$input = api_json_input();

if ($method === 'POST') {
    $type = (string) ($input['type'] ?? 'payment');
    if ($type === 'advance') {
        $res = advance_record($pdo, $businessId, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok', 'id' => $res['id']], 201);
    }
    if ($type === 'adjust_advance') {
        $res = advance_adjust_against_due(
            $pdo,
            $businessId,
            (int) ($input['customer_id'] ?? 0),
            (float) ($input['amount'] ?? 0),
            (string) ($input['date'] ?? date('Y-m-d'))
        );
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok', 'adjusted' => $res['adjusted']]);
    }
    if ($type === 'settle_due') {
        $res = payment_settle_customer_due(
            $pdo,
            $businessId,
            (int) ($input['customer_id'] ?? 0),
            [
                'payment_date' => (string) ($input['payment_date'] ?? ($input['date'] ?? date('Y-m-d'))),
                'payment_mode' => (string) ($input['payment_mode'] ?? 'cash'),
                'use_advance' => !empty($input['use_advance']),
                'settle_amount' => $input['amount'] ?? ($input['settle_amount'] ?? null),
                'note' => (string) ($input['note'] ?? ''),
                'user_id' => isset($auth['user_id']) ? (int) $auth['user_id'] : null,
            ]
        );
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response([
            'status' => 'ok',
            'id' => $res['payment_id'],
            'settled_amount' => $res['settled_amount'],
            'advance_used' => $res['advance_used'],
            'cash_paid' => $res['cash_paid'],
        ], 201);
    }

    $res = payment_record($pdo, $businessId, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok', 'id' => $res['id']], 201);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $updType = (string) ($input['type'] ?? ($_GET['type'] ?? 'payment'));
    $res = $updType === 'advance'
        ? advance_update($pdo, $businessId, $id, $input)
        : payment_update($pdo, $businessId, $id, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

if ($method === 'DELETE') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $delType = (string) ($input['type'] ?? ($_GET['type'] ?? 'payment'));
    $res = $delType === 'advance'
        ? advance_delete($pdo, $businessId, $id)
        : payment_delete($pdo, $businessId, $id);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
