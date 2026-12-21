<?php
/**
 * AgroLedger REST API - Minimum Fee Settings & Referral Commission CRUD Endpoint
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/referral_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
$businessId = (int) $auth['business_id'];
$userId = (int) ($auth['user_id'] ?? 0);
$method = $_SERVER['REQUEST_METHOD'];

if ($method === 'GET') {
    $search = trim((string) ($_GET['q'] ?? ''));
    $partnerId = (int) ($_GET['partner_id'] ?? 0);
    $status = trim((string) ($_GET['status'] ?? ''));
    $filters = ['limit' => 200];
    if ($partnerId > 0) {
        $filters['partner_id'] = $partnerId;
    }
    if ($status !== '') {
        $filters['status'] = $status;
    }

    json_response([
        'status' => 'ok',
        'summary' => referral_summary($pdo, $businessId),
        'fee_settings' => referral_fee_settings($pdo, $businessId),
        'partners' => referral_partner_list($pdo, $businessId, $search),
        'commissions' => referral_commission_list($pdo, $businessId, $filters),
    ]);
}

$input = api_json_input();

if ($method === 'POST') {
    $action = (string) ($input['action'] ?? 'create_partner');

    if ($action === 'save_fee_settings') {
        $res = referral_save_fee_settings($pdo, $businessId, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'api_fee_referral_updated', 'Fee & referral settings saved');
        json_response(['status' => 'ok', 'fee_settings' => referral_fee_settings($pdo, $businessId)]);
    }

    if ($action === 'create_partner') {
        $res = referral_partner_create($pdo, $businessId, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok', 'id' => $res['id']], 201);
    }

    if ($action === 'update_partner') {
        $id = (int) ($input['id'] ?? 0);
        $res = referral_partner_update($pdo, $businessId, $id, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok']);
    }

    if ($action === 'delete_partner') {
        $id = (int) ($input['id'] ?? 0);
        $res = referral_partner_delete($pdo, $businessId, $id);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 404);
        }
        json_response(['status' => 'ok', 'archived' => $res['archived']]);
    }

    if ($action === 'create_commission') {
        $res = referral_commission_create($pdo, $businessId, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok', 'id' => $res['id'], 'commission_amount' => $res['commission_amount']], 201);
    }

    if ($action === 'update_commission') {
        $id = (int) ($input['id'] ?? 0);
        $res = referral_commission_update($pdo, $businessId, $id, $input);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok']);
    }

    if ($action === 'mark_paid') {
        $id = (int) ($input['id'] ?? 0);
        $res = referral_commission_mark_paid(
            $pdo,
            $businessId,
            $id,
            (string) ($input['paid_date'] ?? ''),
            (string) ($input['payment_mode'] ?? 'cash'),
            (string) ($input['note'] ?? '')
        );
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response(['status' => 'ok']);
    }

    if ($action === 'settle_partner') {
        $partnerId = (int) ($input['partner_id'] ?? 0);
        $res = referral_commission_settle_partner(
            $pdo,
            $businessId,
            $partnerId,
            (string) ($input['paid_date'] ?? ''),
            (string) ($input['payment_mode'] ?? 'cash'),
            (string) ($input['note'] ?? '')
        );
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        json_response([
            'status' => 'ok',
            'settled_amount' => $res['settled_amount'],
            'settled_count' => $res['settled_count'],
        ]);
    }

    if ($action === 'delete_commission') {
        $id = (int) ($input['id'] ?? 0);
        $res = referral_commission_delete($pdo, $businessId, $id);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 404);
        }
        json_response(['status' => 'ok']);
    }

    json_response(['status' => 'error', 'message' => 'Unsupported referral action'], 422);
}

if ($method === 'PUT' || $method === 'PATCH') {
    $entity = (string) ($input['entity'] ?? ($_GET['entity'] ?? 'partner'));
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    if ($entity === 'commission') {
        $res = referral_commission_update($pdo, $businessId, $id, $input);
    } else {
        $res = referral_partner_update($pdo, $businessId, $id, $input);
    }
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 422);
    }
    json_response(['status' => 'ok']);
}

if ($method === 'DELETE') {
    $entity = (string) ($input['entity'] ?? ($_GET['entity'] ?? 'partner'));
    $id = (int) ($input['id'] ?? ($_GET['id'] ?? 0));
    if ($entity === 'commission') {
        $res = referral_commission_delete($pdo, $businessId, $id);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 404);
        }
        json_response(['status' => 'ok']);
    }

    $res = referral_partner_delete($pdo, $businessId, $id);
    if (!$res['ok']) {
        json_response(['status' => 'error', 'message' => $res['error']], 404);
    }
    json_response(['status' => 'ok', 'archived' => $res['archived']]);
}

json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
