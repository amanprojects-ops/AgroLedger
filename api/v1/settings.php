<?php
/**
 * AgroLedger REST API - Tenant Settings, Backup/Restore & Data Import Endpoint
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/settings_service.php';
require_once dirname(__DIR__, 2) . '/includes/services/customer_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$userId = (int) ($auth['user_id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    if (isset($_GET['download'])) {
        $safePath = settings_safe_backup_path($businessId, (string) $_GET['download']);
        if ($safePath === null) {
            json_response(['status' => 'error', 'message' => 'Backup file not found.'], 404);
        }
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename($safePath) . '"');
        header('Content-Length: ' . (string) filesize($safePath));
        readfile($safePath);
        exit;
    }

    if (($_GET['export'] ?? '') === 'backup') {
        $save = ($_GET['save'] ?? '1') !== '0';
        $res = settings_export_backup_json($pdo, $businessId, $save);
        if (!$res['ok'] || empty($res['encoded']) || empty($res['filename'])) {
            json_response(['status' => 'error', 'message' => (string) ($res['error'] ?? 'Export failed')], 500);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_backup_export', (string) $res['filename']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename((string) $res['filename']) . '"');
        header('Content-Length: ' . (string) strlen((string) $res['encoded']));
        echo (string) $res['encoded'];
        exit;
    }

    if (($_GET['export'] ?? '') === 'customers_csv') {
        $custRows = customer_list_with_hisab($pdo, $businessId);
        $csv = customer_build_csv($custRows);
        $csvName = 'agroledger_customers_biz' . $businessId . '_' . date('Ymd_His') . '.csv';
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . $csvName . '"');
        header('Content-Length: ' . (string) strlen($csv));
        echo $csv;
        exit;
    }

    json_response([
        'status' => 'ok',
        'business' => settings_get_business_profile($pdo, $businessId),
        'settings' => settings_get_map($pdo, $businessId),
        'backups' => settings_list_backups($businessId),
    ]);
}

$input = api_json_input();
if (empty($input) && !empty($_POST)) {
    $input = $_POST;
}

if ($method === 'POST') {
    $action = (string) ($input['action'] ?? 'update_profile');

    if ($action === 'create_backup') {
        $res = settings_create_backup($pdo, $businessId);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 500);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_backup_create', (string) $res['filename']);
        json_response(['status' => 'ok', 'filename' => $res['filename']], 201);
    }

    if ($action === 'restore_backup') {
        $filename = (string) ($input['filename'] ?? '');
        $res = settings_restore_backup($pdo, $businessId, $filename);
        if (!$res['ok']) {
            $code = str_contains(strtolower((string) $res['error']), 'cross-tenant') ? 403 : 422;
            json_response(['status' => 'error', 'message' => $res['error']], $code);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_backup_restore', $filename);
        json_response(['status' => 'ok', 'filename' => $filename]);
    }

    if ($action === 'delete_backup') {
        $filename = (string) ($input['filename'] ?? '');
        $res = settings_delete_backup($businessId, $filename);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 404);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_backup_delete', $filename);
        json_response(['status' => 'ok', 'filename' => $filename]);
    }

    if ($action === 'import_backup') {
        $rawJson = '';
        $origName = (string) ($input['original_filename'] ?? 'api_import.json');
        if (!empty($_FILES['backup_file']) && (int) ($_FILES['backup_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $origName = (string) ($_FILES['backup_file']['name'] ?? $origName);
            $rawJson = (string) file_get_contents((string) $_FILES['backup_file']['tmp_name']);
        } elseif (isset($input['json_payload']) && is_string($input['json_payload'])) {
            $rawJson = $input['json_payload'];
        } elseif (isset($input['backup']) && is_array($input['backup'])) {
            $rawJson = (string) json_encode($input['backup'], JSON_UNESCAPED_UNICODE);
        }

        $mode = ((string) ($input['mode'] ?? $input['import_mode'] ?? 'restore')) === 'save_only' ? 'save_only' : 'restore';
        $allowRemap = !empty($input['allow_remap']);
        $res = settings_import_backup_json($pdo, $businessId, $rawJson, [
            'mode' => $mode,
            'allow_remap' => $allowRemap,
            'original_filename' => $origName,
        ]);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_backup_import', $mode . ':' . (string) ($res['filename'] ?? 'restored'));
        json_response([
            'status' => 'ok',
            'mode' => $res['mode'],
            'filename' => $res['filename'],
            'remapped' => $res['remapped'],
            'summary' => $res['summary'],
        ]);
    }

    if ($action === 'import_customers_csv') {
        $rawCsv = '';
        if (!empty($_FILES['customers_csv_file']) && (int) ($_FILES['customers_csv_file']['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_OK) {
            $rawCsv = (string) file_get_contents((string) $_FILES['customers_csv_file']['tmp_name']);
        } elseif (isset($input['csv_content']) && is_string($input['csv_content'])) {
            $rawCsv = $input['csv_content'];
        }

        $res = customer_import_csv($pdo, $businessId, $rawCsv, [
            'update_existing' => !empty($input['update_existing']),
        ]);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_customer_csv_import', sprintf('imp:%d,upd:%d', $res['imported'], $res['updated']));
        json_response(['status' => 'ok'] + $res);
    }

    if ($action === 'update_profile') {
        $res = settings_update_business_profile($pdo, $businessId, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok']);
    }

    if ($action === 'update_units') {
        settings_save_map($pdo, $businessId, [
            'land_bigha_to_katha' => (string) max(1, (int) ($input['land_bigha_to_katha'] ?? 20)),
            'land_katha_to_dhur' => (string) max(1, (int) ($input['land_katha_to_dhur'] ?? 20)),
            'land_katha_to_decimal' => (string) max(1, (float) ($input['land_katha_to_decimal'] ?? 5)),
        ]);
        json_response(['status' => 'ok']);
    }

    if ($action === 'change_password') {
        $newPass = (string) ($input['new_password'] ?? '');
        $confirm = (string) ($input['confirm_password'] ?? $newPass);
        if ($newPass !== $confirm) {
            json_response(['status' => 'error', 'message' => 'New password and confirm password do not match.'], 422);
        }
        $res = settings_change_password(
            $pdo,
            $businessId,
            $userId,
            (string) ($input['current_password'] ?? ''),
            $newPass
        );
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

    if ($action === 'update_fees_referral') {
        require_once dirname(__DIR__, 2) . '/includes/services/referral_service.php';
        $res = referral_save_fee_settings($pdo, $businessId, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_fee_referral_updated', 'Fee & referral rules updated');
        json_response(['status' => 'ok', 'fee_referral' => referral_fee_settings($pdo, $businessId)]);
    }
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
