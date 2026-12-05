<?php
/**
 * AgroLedger - Reports & Analytics Service (Daily, Monthly, Income vs Expense, Due, Work Type)
 * Tenant-isolated by business_id and compatible with both MySQL and SQLite.
 */

declare(strict_types=1);

require_once __DIR__ . '/payment_service.php';
require_once __DIR__ . '/expense_service.php';

/**
 * Overall Income vs Expense metrics for a given date range.
 *
 * @return array{total_work_amount:float,total_katha:float,work_count:int,total_collected:float,total_expense:float,net_profit:float,net_cash_flow:float}
 */
function report_summary_metrics(PDO $pdo, int $businessId, string $dateFrom, string $dateTo): array
{
    $wStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(expected_amount), 0) AS work_amt,
                COALESCE(SUM(total_katha), 0) AS katha_amt,
                COUNT(*) AS cnt
         FROM work_records
         WHERE business_id = ? AND work_date BETWEEN ? AND ?'
    );
    $wStmt->execute([$businessId, $dateFrom, $dateTo]);
    $w = $wStmt->fetch() ?: [];

    $pStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM payments WHERE business_id = ? AND payment_date BETWEEN ? AND ?'
    );
    $pStmt->execute([$businessId, $dateFrom, $dateTo]);
    $collected = round((float) $pStmt->fetchColumn(), 2);

    $eStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ? AND expense_date BETWEEN ? AND ?'
    );
    $eStmt->execute([$businessId, $dateFrom, $dateTo]);
    $expense = round((float) $eStmt->fetchColumn(), 2);

    $workAmt = round((float) ($w['work_amt'] ?? 0), 2);

    return [
        'total_work_amount' => $workAmt,
        'total_katha' => round((float) ($w['katha_amt'] ?? 0), 2),
        'work_count' => (int) ($w['cnt'] ?? 0),
        'total_collected' => $collected,
        'total_expense' => $expense,
        'net_profit' => round($workAmt - $expense, 2),
        'net_cash_flow' => round($collected - $expense, 2),
    ];
}

/**
 * Daily Report: date-wise work count, Katha, work income, collected cash, expense, and net profit.
 *
 * @return array<int, array<string, mixed>>
 */
function report_daily_breakdown(PDO $pdo, int $businessId, string $dateFrom, string $dateTo): array
{
    $byDate = [];

    $wStmt = $pdo->prepare(
        'SELECT work_date AS dt, COUNT(*) AS jobs, COALESCE(SUM(total_katha), 0) AS katha, COALESCE(SUM(expected_amount), 0) AS work_amt
         FROM work_records WHERE business_id = ? AND work_date BETWEEN ? AND ?
         GROUP BY work_date'
    );
    $wStmt->execute([$businessId, $dateFrom, $dateTo]);
    foreach ($wStmt->fetchAll() as $r) {
        $d = (string) $r['dt'];
        $byDate[$d] = [
            'date' => $d,
            'jobs' => (int) $r['jobs'],
            'katha' => round((float) $r['katha'], 2),
            'work_amount' => round((float) $r['work_amt'], 2),
            'collected' => 0.0,
            'expense' => 0.0,
            'net_profit' => 0.0,
        ];
    }

    $pStmt = $pdo->prepare(
        'SELECT payment_date AS dt, COALESCE(SUM(amount), 0) AS paid_amt
         FROM payments WHERE business_id = ? AND payment_date BETWEEN ? AND ?
         GROUP BY payment_date'
    );
    $pStmt->execute([$businessId, $dateFrom, $dateTo]);
    foreach ($pStmt->fetchAll() as $r) {
        $d = (string) $r['dt'];
        if (!isset($byDate[$d])) {
            $byDate[$d] = ['date' => $d, 'jobs' => 0, 'katha' => 0.0, 'work_amount' => 0.0, 'collected' => 0.0, 'expense' => 0.0, 'net_profit' => 0.0];
        }
        $byDate[$d]['collected'] = round((float) $r['paid_amt'], 2);
    }

    $eStmt = $pdo->prepare(
        'SELECT expense_date AS dt, COALESCE(SUM(amount), 0) AS exp_amt
         FROM expenses WHERE business_id = ? AND expense_date BETWEEN ? AND ?
         GROUP BY expense_date'
    );
    $eStmt->execute([$businessId, $dateFrom, $dateTo]);
    foreach ($eStmt->fetchAll() as $r) {
        $d = (string) $r['dt'];
        if (!isset($byDate[$d])) {
            $byDate[$d] = ['date' => $d, 'jobs' => 0, 'katha' => 0.0, 'work_amount' => 0.0, 'collected' => 0.0, 'expense' => 0.0, 'net_profit' => 0.0];
        }
        $byDate[$d]['expense'] = round((float) $r['exp_amt'], 2);
    }

    foreach ($byDate as &$row) {
        $row['net_profit'] = round($row['work_amount'] - $row['expense'], 2);
    }
    krsort($byDate);

    return array_values($byDate);
}

/**
 * Monthly Report for a given year (YYYY): Jan..Dec summary.
 * Uses SUBSTR(..., 1, 7) for MySQL & SQLite portability.
 *
 * @return array<int, array<string, mixed>>
 */
function report_monthly_breakdown(PDO $pdo, int $businessId, int $year): array
{
    $yearPrefix = sprintf('%04d-', $year);
    $months = [];
    for ($m = 1; $m <= 12; $m++) {
        $ym = sprintf('%04d-%02d', $year, $m);
        $months[$ym] = [
            'month' => $ym,
            'label' => date('M Y', strtotime($ym . '-01') ?: time()),
            'jobs' => 0,
            'katha' => 0.0,
            'work_amount' => 0.0,
            'collected' => 0.0,
            'expense' => 0.0,
            'net_profit' => 0.0,
        ];
    }

    $wStmt = $pdo->prepare(
        'SELECT SUBSTR(work_date, 1, 7) AS ym, COUNT(*) AS jobs, COALESCE(SUM(total_katha), 0) AS katha, COALESCE(SUM(expected_amount), 0) AS amt
         FROM work_records WHERE business_id = ? AND work_date LIKE ?
         GROUP BY SUBSTR(work_date, 1, 7)'
    );
    $wStmt->execute([$businessId, $yearPrefix . '%']);
    foreach ($wStmt->fetchAll() as $r) {
        $ym = (string) $r['ym'];
        if (isset($months[$ym])) {
            $months[$ym]['jobs'] = (int) $r['jobs'];
            $months[$ym]['katha'] = round((float) $r['katha'], 2);
            $months[$ym]['work_amount'] = round((float) $r['amt'], 2);
        }
    }

    $pStmt = $pdo->prepare(
        'SELECT SUBSTR(payment_date, 1, 7) AS ym, COALESCE(SUM(amount), 0) AS amt
         FROM payments WHERE business_id = ? AND payment_date LIKE ?
         GROUP BY SUBSTR(payment_date, 1, 7)'
    );
    $pStmt->execute([$businessId, $yearPrefix . '%']);
    foreach ($pStmt->fetchAll() as $r) {
        $ym = (string) $r['ym'];
        if (isset($months[$ym])) {
            $months[$ym]['collected'] = round((float) $r['amt'], 2);
        }
    }

    $eStmt = $pdo->prepare(
        'SELECT SUBSTR(expense_date, 1, 7) AS ym, COALESCE(SUM(amount), 0) AS amt
         FROM expenses WHERE business_id = ? AND expense_date LIKE ?
         GROUP BY SUBSTR(expense_date, 1, 7)'
    );
    $eStmt->execute([$businessId, $yearPrefix . '%']);
    foreach ($eStmt->fetchAll() as $r) {
        $ym = (string) $r['ym'];
        if (isset($months[$ym])) {
            $months[$ym]['expense'] = round((float) $r['amt'], 2);
        }
    }

    foreach ($months as &$mRow) {
        $mRow['net_profit'] = round($mRow['work_amount'] - $mRow['expense'], 2);
    }

    return array_values($months);
}

/**
 * Work Type Report: grouped by work_summary (Rotavator Chas, Rotavator Samar, etc.).
 *
 * @return array<int, array<string, mixed>>
 */
function report_by_work_type(PDO $pdo, int $businessId, string $dateFrom, string $dateTo): array
{
    $stmt = $pdo->prepare(
        'SELECT work_summary, COUNT(*) AS jobs, COALESCE(SUM(total_katha), 0) AS total_katha,
                COALESCE(SUM(expected_amount), 0) AS expected_amount,
                COALESCE(SUM(paid_amount), 0) AS spot_paid,
                COALESCE(SUM(due_amount), 0) AS work_due
         FROM work_records
         WHERE business_id = ? AND work_date BETWEEN ? AND ?
         GROUP BY work_summary
         ORDER BY expected_amount DESC'
    );
    $stmt->execute([$businessId, $dateFrom, $dateTo]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['jobs'] = (int) $row['jobs'];
        $row['total_katha'] = round((float) $row['total_katha'], 2);
        $row['expected_amount'] = round((float) $row['expected_amount'], 2);
        $row['spot_paid'] = round((float) $row['spot_paid'], 2);
        $row['work_due'] = round((float) $row['work_due'], 2);
    }

    return $rows;
}

/**
 * Build CSV string with UTF-8 BOM for clean Excel opening (supports Hindi & ₹).
 *
 * @param array<int, string> $headers
 * @param array<int, array<int, string|int|float>> $rows
 */
function report_build_csv(array $headers, array $rows): string
{
    $fp = fopen('php://temp', 'r+b');
    if ($fp === false) {
        return '';
    }
    fwrite($fp, "\xEF\xBB\xBF");
    fputcsv($fp, $headers);
    foreach ($rows as $row) {
        fputcsv($fp, $row);
    }
    rewind($fp);
    $csv = (string) stream_get_contents($fp);
    fclose($fp);
    return $csv;
}
