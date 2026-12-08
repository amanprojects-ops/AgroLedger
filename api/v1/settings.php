<?php
/**
 * AgroLedger REST API - Tenant Settings & Backup Snapshots Endpoint
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/settings_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    json_response([
        'status' => 'ok',
        'business' => settings_get_business_profile($pdo, $businessId),
        'settings' => settings_get_map($pdo, $businessId),
        'backups' => settings_list_backups($businessId),
    ]);
}

$input = api_json_input();

if ($method === 'POST') {
    $action = (string) ($input['action'] ?? 'update_profile');
    if ($action === 'create_backup') {
        $res = settings_create_backup($pdo, $businessId);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 500);
        }
        json_response(['status' => 'ok', 'filename' => $res['filename']], 201);
    }
    if ($action === 'update_profile') {
        $res = settings_update_business_profile($pdo, $businessId, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok']);
    }
    if ($action === 'update_upi') {
        require_once dirname(__DIR__, 2) . '/includes/services/payment_link_service.php';
        $upiId = trim((string) ($input['upi_id'] ?? ''));
        if ($upiId !== '' && !payment_link_is_valid_upi($upiId)) {
            json_response(['status' => 'error', 'message' => 'Invalid UPI ID format'], 422);
        }
        settings_save_map($pdo, $businessId, [
            'upi_id' => $upiId,
            'upi_payee_name' => trim((string) ($input['upi_payee_name'] ?? '')),
            'upi_merchant_code' => trim((string) ($input['upi_merchant_code'] ?? '')),
            'upi_include_tr' => !empty($input['upi_include_tr']) ? '1' : '0',
            'public_base_url' => trim((string) ($input['public_base_url'] ?? '')),
        ]);
        json_response(['status' => 'ok']);
    }
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
