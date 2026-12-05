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
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
