<?php
/**
 * AgroLedger - Expense Management Service (Tractor, Driver, Other)
 * Tenant-isolated by business_id.
 */

declare(strict_types=1);

/**
 * Valid expense categories aligned with researchs.md Section 2.4.
 *
 * @return array<string, string>
 */
function expense_categories(): array
{
    return [
        'tractor' => 'Tractor Expenses (Diesel / Maintenance)',
        'driver' => 'Driver Expenses (Bhatta / Salary)',
        'other' => 'Other Expenses',
    ];
}

/**
 * List expenses for a business tenant with optional category and date filters.
 *
 * @param array{category?:string,date_from?:string,date_to?:string,limit?:int} $filters
 * @return array<int, array<string, mixed>>
 */
function expense_list(PDO $pdo, int $businessId, array $filters = []): array
{
    $sql = 'SELECT id, expense_date, category, title, amount, note, created_at
            FROM expenses
            WHERE business_id = ?';
    $params = [$businessId];

    if (!empty($filters['category']) && array_key_exists((string) $filters['category'], expense_categories())) {
        $sql .= ' AND category = ?';
        $params[] = (string) $filters['category'];
    }
    if (!empty($filters['date_from'])) {
        $sql .= ' AND expense_date >= ?';
        $params[] = (string) $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $sql .= ' AND expense_date <= ?';
        $params[] = (string) $filters['date_to'];
    }

    $sql .= ' ORDER BY expense_date DESC, id DESC';
    if (!empty($filters['limit'])) {
        $sql .= ' LIMIT ' . max(1, (int) $filters['limit']);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['amount'] = round((float) $row['amount'], 2);
    }

    return $rows;
}

/**
 * Find a single expense belonging to the business tenant.
 *
 * @return array<string, mixed>|null
 */
function expense_find(PDO $pdo, int $businessId, int $expenseId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM expenses WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $expenseId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    $row['amount'] = round((float) $row['amount'], 2);
    return $row;
}

/**
 * Create a new expense entry for the business tenant.
 *
 * @param array{expense_date?:string,category?:string,title?:string,amount?:mixed,note?:string} $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function expense_create(PDO $pdo, int $businessId, ?int $userId, array $input): array
{
    $date = trim((string) ($input['expense_date'] ?? date('Y-m-d')));
    $category = (string) ($input['category'] ?? 'tractor');
    $title = trim((string) ($input['title'] ?? ''));
    $amount = round((float) ($input['amount'] ?? 0), 2);
    $note = trim((string) ($input['note'] ?? ''));

    if (!array_key_exists($category, expense_categories())) {
        $category = 'other';
    }
    if ($title === '' || $amount <= 0) {
        return ['ok' => false, 'error' => 'खर्च का विवरण (Title) और सही राशि (> 0) दर्ज करें।', 'id' => null];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO expenses (business_id, expense_date, category, title, amount, note, created_by)
         VALUES (?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([$businessId, $date, $category, $title, $amount, $note !== '' ? $note : null, $userId]);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Update an existing expense belonging to the business tenant.
 *
 * @param array{expense_date?:string,category?:string,title?:string,amount?:mixed,note?:string} $input
 * @return array{ok:bool,error:?string}
 */
function expense_update(PDO $pdo, int $businessId, int $expenseId, array $input): array
{
    $existing = expense_find($pdo, $businessId, $expenseId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Expense record not found.'];
    }

    $date = trim((string) ($input['expense_date'] ?? $existing['expense_date']));
    $category = (string) ($input['category'] ?? $existing['category']);
    $title = trim((string) ($input['title'] ?? $existing['title']));
    $amount = round((float) ($input['amount'] ?? $existing['amount']), 2);
    $note = trim((string) ($input['note'] ?? ($existing['note'] ?? '')));

    if (!array_key_exists($category, expense_categories())) {
        $category = 'other';
    }
    if ($title === '' || $amount <= 0) {
        return ['ok' => false, 'error' => 'Valid expense title and amount (> 0) required.'];
    }

    $stmt = $pdo->prepare(
        'UPDATE expenses SET expense_date = ?, category = ?, title = ?, amount = ?, note = ?
         WHERE business_id = ? AND id = ?'
    );
    $stmt->execute([$date, $category, $title, $amount, $note !== '' ? $note : null, $businessId, $expenseId]);

    return ['ok' => true, 'error' => null];
}

/**
 * Delete an expense belonging to the business tenant.
 *
 * @return array{ok:bool,error:?string}
 */
function expense_delete(PDO $pdo, int $businessId, int $expenseId): array
{
    $stmt = $pdo->prepare('DELETE FROM expenses WHERE business_id = ? AND id = ?');
    $stmt->execute([$businessId, $expenseId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Expense record not found.'];
    }
    return ['ok' => true, 'error' => null];
}

/**
 * Summarize expenses by category for optional date range.
 *
 * @return array{tractor:float,driver:float,other:float,total:float}
 */
function expense_summary_by_category(PDO $pdo, int $businessId, string $dateFrom = '', string $dateTo = ''): array
{
    $sql = 'SELECT category, COALESCE(SUM(amount), 0) AS total_amt
            FROM expenses WHERE business_id = ?';
    $params = [$businessId];

    if ($dateFrom !== '') {
        $sql .= ' AND expense_date >= ?';
        $params[] = $dateFrom;
    }
    if ($dateTo !== '') {
        $sql .= ' AND expense_date <= ?';
        $params[] = $dateTo;
    }
    $sql .= ' GROUP BY category';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);

    $summary = ['tractor' => 0.0, 'driver' => 0.0, 'other' => 0.0, 'total' => 0.0];
    foreach ($stmt->fetchAll() as $row) {
        $cat = (string) $row['category'];
        $val = round((float) $row['total_amt'], 2);
        if (array_key_exists($cat, $summary)) {
            $summary[$cat] = $val;
        }
        $summary['total'] += $val;
    }
    $summary['total'] = round($summary['total'], 2);
    return $summary;
}

/**
 * Return last 7 days Income (work_records) vs Expense series for Chart.js.
 *
 * @return array{labels:array<int,string>,income:array<int,float>,expense:array<int,float>}
 */
function dashboard_7day_series(PDO $pdo, int $businessId, string $endDate = ''): array
{
    if ($endDate === '') {
        $endDate = date('Y-m-d');
    }

    $dates = [];
    $labels = [];
    $baseTs = strtotime($endDate) ?: time();
    for ($i = 6; $i >= 0; $i--) {
        $ts = strtotime("-{$i} days", $baseTs);
        $d = date('Y-m-d', $ts);
        $dates[] = $d;
        $labels[] = $i === 0 ? 'Today' : date('d M', $ts);
    }

    $startDate = $dates[0];

    $incStmt = $pdo->prepare(
        'SELECT work_date, COALESCE(SUM(expected_amount), 0) AS amt
         FROM work_records WHERE business_id = ? AND work_date BETWEEN ? AND ?
         GROUP BY work_date'
    );
    $incStmt->execute([$businessId, $startDate, $endDate]);
    $incMap = [];
    foreach ($incStmt->fetchAll() as $r) {
        $incMap[(string) $r['work_date']] = round((float) $r['amt'], 2);
    }

    $expStmt = $pdo->prepare(
        'SELECT expense_date, COALESCE(SUM(amount), 0) AS amt
         FROM expenses WHERE business_id = ? AND expense_date BETWEEN ? AND ?
         GROUP BY expense_date'
    );
    $expStmt->execute([$businessId, $startDate, $endDate]);
    $expMap = [];
    foreach ($expStmt->fetchAll() as $r) {
        $expMap[(string) $r['expense_date']] = round((float) $r['amt'], 2);
    }

    $incomeSeries = [];
    $expenseSeries = [];
    foreach ($dates as $d) {
        $incomeSeries[] = $incMap[$d] ?? 0.0;
        $expenseSeries[] = $expMap[$d] ?? 0.0;
    }

    return [
        'labels' => $labels,
        'income' => $incomeSeries,
        'expense' => $expenseSeries,
    ];
}
