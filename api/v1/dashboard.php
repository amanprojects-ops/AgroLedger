<?php
/**
 * AgroLedger REST API - Mobile Dashboard Bundle
 * Method: GET | Header: Authorization: Bearer <token>
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/work_service.php';
require_once dirname(__DIR__, 2) . '/includes/services/expense_service.php';
require_once dirname(__DIR__, 2) . '/includes/services/rate_service.php';
require_once dirname(__DIR__, 2) . '/includes/services/payment_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
}

$businessId = (int) $auth['business_id'];

json_response([
    'status' => 'ok',
    'version' => 'v' . agro_version(),
    'business' => [
        'id' => $businessId,
        'code' => $auth['business_code'],
        'name' => $auth['business_name'],
        'district' => $auth['district'],
        'plan_tier' => $auth['plan_tier'],
    ],
    'kpis' => work_dashboard_kpis($pdo, $businessId),
    'chart_7d' => dashboard_7day_series($pdo, $businessId),
    'rates' => rate_list_all($pdo, $businessId, true),
    'recent_works' => work_list($pdo, $businessId, ['limit' => 10]),
    'due_customers' => array_slice(due_list_customers($pdo, $businessId), 0, 10),
]);
