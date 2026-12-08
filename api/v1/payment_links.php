<?php
/**
 * AgroLedger REST API - UPI Payment Links & QR Code Endpoint
 * Supports both Bearer token (Android) and Web Session + CSRF (Modal AJAX).
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/payment_link_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_web_or_bearer_auth();
$businessId = (int) $auth['business_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $id = (int) ($_GET['id'] ?? 0);
    if ($id > 0) {
        $link = payment_link_find($pdo, $businessId, $id);
        if ($link === null) {
            json_response(['status' => 'error', 'message' => 'Payment link not found'], 404);
        }
        json_response(['status' => 'ok', 'link' => $link]);
    }

    $customerId = (int) ($_GET['customer_id'] ?? 0);
    $settings = settings_get_map($pdo, $businessId);
    $profile = settings_get_business_profile($pdo, $businessId);

    json_response([
        'status' => 'ok',
        'upi_config' => [
            'upi_id' => (string) ($settings['upi_id'] ?? ''),
            'upi_payee_name' => (string) ($settings['upi_payee_name'] ?? ($profile['name'] ?? '')),
            'business_name' => (string) ($profile['name'] ?? ''),
        ],
        'payment_links' => payment_link_list($pdo, $businessId, $customerId, 50),
    ]);
}

$input = api_json_input();

if ($method === 'POST') {
    $action = (string) ($input['action'] ?? 'create');

    if ($action === 'mark_paid') {
        $res = payment_link_mark_paid(
            $pdo,
            $businessId,
            (int) ($input['id'] ?? 0),
            (string) ($input['payment_date'] ?? date('Y-m-d')),
            (string) ($input['note'] ?? '')
        );
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok', 'payment_id' => $res['payment_id']]);
    }

    if ($action === 'cancel') {
        $res = payment_link_cancel($pdo, $businessId, (int) ($input['id'] ?? 0));
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok']);
    }

    $res = payment_link_create($pdo, $businessId, $input);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok', 'link' => $res['link']], 201);
}

if ($method === 'DELETE') {
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    $res = payment_link_cancel($pdo, $businessId, $id);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
