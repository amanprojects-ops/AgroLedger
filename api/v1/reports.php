<?php
/**
 * AgroLedger REST API - Reports Endpoint (Daily, Monthly, Income vs Expense, Due, Work Type)
 */

declare(strict_types=1);

require_once dirname(__DIR__, 2) . '/includes/api_bootstrap.php';
require_once dirname(__DIR__, 2) . '/includes/services/report_service.php';

['pdo' => $pdo, 'auth' => $auth] = api_require_auth();
if ($_SERVER['REQUEST_METHOD'] !== 'GET') {
    json_response(['status' => 'error', 'message' => 'Method Not Allowed'], 405);
}

$businessId = (int) $auth['business_id'];
$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$year = max(2020, min(2099, (int) ($_GET['year'] ?? date('Y'))));

json_response([
    'status' => 'ok',
    'range' => ['date_from' => $dateFrom, 'date_to' => $dateTo, 'year' => $year],
    'summary' => report_summary_metrics($pdo, $businessId, $dateFrom, $dateTo),
    'expense_categories' => expense_summary_by_category($pdo, $businessId, $dateFrom, $dateTo),
    'daily' => report_daily_breakdown($pdo, $businessId, $dateFrom, $dateTo),
    'monthly' => report_monthly_breakdown($pdo, $businessId, $year),
    'work_types' => report_by_work_type($pdo, $businessId, $dateFrom, $dateTo),
    'customer_due' => due_list_customers($pdo, $businessId),
]);
