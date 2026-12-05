<?php
/**
 * AgroLedger - Daily Work, Land Measurement & Payment Sync Service (Tenant-Isolated)
 * Ensures edit/delete operations keep work_records, land_measurements, and payments consistent.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/land_measurement.php';
require_once __DIR__ . '/customer_service.php';
require_once __DIR__ . '/rate_service.php';

/**
 * List work records for a business tenant with optional filters.
 *
 * @param array{customer_id?:int,date_from?:string,date_to?:string,status?:string,limit?:int} $filters
 * @return array<int, array<string, mixed>>
 */
function work_list(PDO $pdo, int $businessId, array $filters = []): array
{
    $sql = 'SELECT w.id, w.customer_id, c.name AS customer_name, c.phone AS customer_phone,
                   w.work_rate_id, w.land_measurement_id, w.work_date, w.work_summary,
                   w.total_katha, w.rate_per_katha, w.expected_amount, w.paid_amount, w.due_amount, w.note,
                   lm.bigha, lm.katha, lm.dhur, lm.total_decimal, lm.plot_label
            FROM work_records w
            INNER JOIN customers c ON c.id = w.customer_id AND c.business_id = w.business_id
            LEFT JOIN land_measurements lm ON lm.id = w.land_measurement_id AND lm.business_id = w.business_id
            WHERE w.business_id = ?';
    $params = [$businessId];

    if (!empty($filters['customer_id'])) {
        $sql .= ' AND w.customer_id = ?';
        $params[] = (int) $filters['customer_id'];
    }
    if (!empty($filters['date_from'])) {
        $sql .= ' AND w.work_date >= ?';
        $params[] = (string) $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $sql .= ' AND w.work_date <= ?';
        $params[] = (string) $filters['date_to'];
    }
    if (($filters['status'] ?? '') === 'due') {
        $sql .= ' AND w.due_amount > 0';
    } elseif (($filters['status'] ?? '') === 'settled') {
        $sql .= ' AND w.due_amount <= 0';
    }

    $sql .= ' ORDER BY w.work_date DESC, w.id DESC';

    if (!empty($filters['limit'])) {
        $sql .= ' LIMIT ' . max(1, (int) $filters['limit']);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['customer_id'] = (int) $row['customer_id'];
        $row['total_katha'] = (float) $row['total_katha'];
        $row['rate_per_katha'] = (float) $row['rate_per_katha'];
        $row['expected_amount'] = (float) $row['expected_amount'];
        $row['paid_amount'] = (float) $row['paid_amount'];
        $row['due_amount'] = (float) $row['due_amount'];
        $row['bigha'] = (float) ($row['bigha'] ?? 0);
        $row['katha'] = (float) ($row['katha'] ?? 0);
        $row['dhur'] = (float) ($row['dhur'] ?? 0);
        $row['total_decimal'] = (float) ($row['total_decimal'] ?? 0);
    }

    return $rows;
}

/**
 * Find a single work record belonging to the business tenant.
 *
 * @return array<string, mixed>|null
 */
function work_find(PDO $pdo, int $businessId, int $workId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT w.*, c.name AS customer_name,
                lm.bigha, lm.katha, lm.dhur, lm.total_decimal, lm.plot_label
         FROM work_records w
         INNER JOIN customers c ON c.id = w.customer_id AND c.business_id = w.business_id
         LEFT JOIN land_measurements lm ON lm.id = w.land_measurement_id AND lm.business_id = w.business_id
         WHERE w.business_id = ? AND w.id = ?
         LIMIT 1'
    );
    $stmt->execute([$businessId, $workId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Synchronize spot payment in `payments` table for a work record so total paid never double-counts.
 */
function work_sync_spot_payment(PDO $pdo, int $businessId, int $customerId, int $workId, string $workDate, float $paidAmount, string $workSummary): void
{
    $del = $pdo->prepare('DELETE FROM payments WHERE business_id = ? AND work_record_id = ?');
    $del->execute([$businessId, $workId]);

    if ($paidAmount > 0) {
        $ins = $pdo->prepare(
            'INSERT INTO payments (business_id, customer_id, work_record_id, payment_date, amount, payment_mode, note)
             VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $ins->execute([
            $businessId,
            $customerId,
            $workId,
            $workDate,
            round($paidAmount, 2),
            'cash',
            'Spot payment: ' . substr($workSummary, 0, 120),
        ]);
    }
}

/**
 * Create a daily work record with Saharsa land measurement and spot payment sync.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function work_create(PDO $pdo, int $businessId, ?int $userId, array $input): array
{
    $customerId = (int) ($input['customer_id'] ?? 0);
    $workRateId = !empty($input['work_rate_id']) ? (int) $input['work_rate_id'] : null;
    $workDate = trim((string) ($input['work_date'] ?? date('Y-m-d')));
    $bigha = max(0.0, (float) ($input['bigha'] ?? 0));
    $katha = max(0.0, (float) ($input['katha'] ?? 0));
    $dhur = max(0.0, (float) ($input['dhur'] ?? 0));
    $plotLabel = trim((string) ($input['plot_label'] ?? ''));
    $note = trim((string) ($input['note'] ?? ''));

    $customer = customer_find($pdo, $businessId, $customerId);
    if ($customer === null) {
        return ['ok' => false, 'error' => 'कृपया सही ग्राहक (Customer) चुनें।', 'id' => null];
    }

    $workSummary = trim((string) ($input['work_summary'] ?? ''));
    $ratePerKatha = max(0.0, (float) ($input['rate_per_katha'] ?? 0));
    if ($workRateId !== null) {
        $rateRow = rate_find($pdo, $businessId, $workRateId);
        if ($rateRow === null) {
            return ['ok' => false, 'error' => 'Selected Work Rate not found.', 'id' => null];
        }
        if ($workSummary === '') {
            $workSummary = $rateRow['machine'] . ' · ' . $rateRow['work_type'];
        }
        if (!isset($input['rate_per_katha']) || $input['rate_per_katha'] === '') {
            $ratePerKatha = (float) $rateRow['rate_per_katha'];
        }
    }
    if ($workSummary === '') {
        $workSummary = 'Agriculture Field Work';
    }

    $totalKatha = land_to_katha($bigha, $katha, $dhur);
    if ($totalKatha <= 0 && !empty($input['total_katha'])) {
        $totalKatha = max(0.0, (float) $input['total_katha']);
        $katha = $totalKatha;
    }
    $totalDecimal = round($totalKatha * DECIMAL_PER_KATHA, 4);

    $expectedAmount = isset($input['expected_amount']) && $input['expected_amount'] !== ''
        ? max(0.0, round((float) $input['expected_amount'], 2))
        : calculate_work_amount($totalKatha, $ratePerKatha);

    $paidAmount = max(0.0, round((float) ($input['paid_amount'] ?? 0), 2));
    $dueAmount = max(0.0, round($expectedAmount - $paidAmount, 2));

    if ($totalKatha <= 0 && $expectedAmount <= 0) {
        return ['ok' => false, 'error' => 'खेत का क्षेत्रफल (कट्ठा/बीघा/धुर) या Expected Amount दर्ज करें।', 'id' => null];
    }

    try {
        $pdo->beginTransaction();

        $landStmt = $pdo->prepare(
            'INSERT INTO land_measurements (business_id, customer_id, plot_label, bigha, katha, dhur, total_katha, total_decimal)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $landStmt->execute([
            $businessId,
            $customerId,
            $plotLabel !== '' ? $plotLabel : null,
            $bigha,
            $katha,
            $dhur,
            $totalKatha,
            $totalDecimal,
        ]);
        $landId = (int) $pdo->lastInsertId();

        $workStmt = $pdo->prepare(
            'INSERT INTO work_records
             (business_id, customer_id, work_rate_id, land_measurement_id, work_date, work_summary,
              total_katha, rate_per_katha, expected_amount, paid_amount, due_amount, note, created_by)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
        );
        $workStmt->execute([
            $businessId,
            $customerId,
            $workRateId,
            $landId,
            $workDate,
            $workSummary,
            $totalKatha,
            $ratePerKatha,
            $expectedAmount,
            $paidAmount,
            $dueAmount,
            $note !== '' ? $note : null,
            $userId,
        ]);
        $workId = (int) $pdo->lastInsertId();

        work_sync_spot_payment($pdo, $businessId, $customerId, $workId, $workDate, $paidAmount, $workSummary);

        $pdo->commit();
        return ['ok' => true, 'error' => null, 'id' => $workId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Could not save work record: ' . $e->getMessage(), 'id' => null];
    }
}

/**
 * Edit an existing work record and keep land measurement + spot payment in sync.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string}
 */
function work_update(PDO $pdo, int $businessId, int $workId, array $input): array
{
    $existing = work_find($pdo, $businessId, $workId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Work record not found.'];
    }

    $customerId = (int) ($input['customer_id'] ?? $existing['customer_id']);
    if (customer_find($pdo, $businessId, $customerId) === null) {
        return ['ok' => false, 'error' => 'Selected customer not found.'];
    }

    $workRateId = array_key_exists('work_rate_id', $input)
        ? (!empty($input['work_rate_id']) ? (int) $input['work_rate_id'] : null)
        : ($existing['work_rate_id'] ? (int) $existing['work_rate_id'] : null);

    $workDate = trim((string) ($input['work_date'] ?? $existing['work_date']));
    $workSummary = trim((string) ($input['work_summary'] ?? $existing['work_summary']));
    $bigha = max(0.0, (float) ($input['bigha'] ?? $existing['bigha'] ?? 0));
    $katha = max(0.0, (float) ($input['katha'] ?? $existing['katha'] ?? 0));
    $dhur = max(0.0, (float) ($input['dhur'] ?? $existing['dhur'] ?? 0));
    $plotLabel = trim((string) ($input['plot_label'] ?? ($existing['plot_label'] ?? '')));
    $ratePerKatha = max(0.0, (float) ($input['rate_per_katha'] ?? $existing['rate_per_katha']));
    $note = trim((string) ($input['note'] ?? ($existing['note'] ?? '')));

    if ($workRateId !== null) {
        $rateRow = rate_find($pdo, $businessId, $workRateId);
        if ($rateRow !== null && $workSummary === '') {
            $workSummary = $rateRow['machine'] . ' · ' . $rateRow['work_type'];
        }
    }

    $totalKatha = land_to_katha($bigha, $katha, $dhur);
    $totalDecimal = round($totalKatha * DECIMAL_PER_KATHA, 4);
    $expectedAmount = isset($input['expected_amount']) && $input['expected_amount'] !== ''
        ? max(0.0, round((float) $input['expected_amount'], 2))
        : calculate_work_amount($totalKatha, $ratePerKatha);

    $paidAmount = max(0.0, round((float) ($input['paid_amount'] ?? $existing['paid_amount']), 2));
    $dueAmount = max(0.0, round($expectedAmount - $paidAmount, 2));

    try {
        $pdo->beginTransaction();

        if (!empty($existing['land_measurement_id'])) {
            $landUpd = $pdo->prepare(
                'UPDATE land_measurements
                 SET customer_id = ?, plot_label = ?, bigha = ?, katha = ?, dhur = ?, total_katha = ?, total_decimal = ?
                 WHERE business_id = ? AND id = ?'
            );
            $landUpd->execute([
                $customerId,
                $plotLabel !== '' ? $plotLabel : null,
                $bigha,
                $katha,
                $dhur,
                $totalKatha,
                $totalDecimal,
                $businessId,
                (int) $existing['land_measurement_id'],
            ]);
        }

        $workUpd = $pdo->prepare(
            'UPDATE work_records
             SET customer_id = ?, work_rate_id = ?, work_date = ?, work_summary = ?,
                 total_katha = ?, rate_per_katha = ?, expected_amount = ?, paid_amount = ?, due_amount = ?, note = ?
             WHERE business_id = ? AND id = ?'
        );
        $workUpd->execute([
            $customerId,
            $workRateId,
            $workDate,
            $workSummary,
            $totalKatha,
            $ratePerKatha,
            $expectedAmount,
            $paidAmount,
            $dueAmount,
            $note !== '' ? $note : null,
            $businessId,
            $workId,
        ]);

        work_sync_spot_payment($pdo, $businessId, $customerId, $workId, $workDate, $paidAmount, $workSummary);

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Update failed: ' . $e->getMessage()];
    }
}

/**
 * Delete a work record and its linked land measurement + spot payment cleanly.
 *
 * @return array{ok:bool,error:?string}
 */
function work_delete(PDO $pdo, int $businessId, int $workId): array
{
    $existing = work_find($pdo, $businessId, $workId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Work record not found.'];
    }

    try {
        $pdo->beginTransaction();

        $delPay = $pdo->prepare('DELETE FROM payments WHERE business_id = ? AND work_record_id = ?');
        $delPay->execute([$businessId, $workId]);

        $delWork = $pdo->prepare('DELETE FROM work_records WHERE business_id = ? AND id = ?');
        $delWork->execute([$businessId, $workId]);

        if (!empty($existing['land_measurement_id'])) {
            $delLand = $pdo->prepare('DELETE FROM land_measurements WHERE business_id = ? AND id = ?');
            $delLand->execute([$businessId, (int) $existing['land_measurement_id']]);
        }

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Delete failed: ' . $e->getMessage()];
    }
}

/**
 * Dashboard KPI summary for a business tenant.
 *
 * @return array{today_work:float,today_katha:float,today_count:int,today_expense:float,total_due:float,due_customers:int,advance_balance:float}
 */
function work_dashboard_kpis(PDO $pdo, int $businessId, string $today = ''): array
{
    if ($today === '') {
        $today = date('Y-m-d');
    }

    $todayStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(expected_amount), 0) AS today_work,
                COALESCE(SUM(total_katha), 0) AS today_katha,
                COUNT(*) AS today_count
         FROM work_records WHERE business_id = ? AND work_date = ?'
    );
    $todayStmt->execute([$businessId, $today]);
    $t = $todayStmt->fetch() ?: [];

    $expStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount), 0) FROM expenses WHERE business_id = ? AND expense_date = ?'
    );
    $expStmt->execute([$businessId, $today]);
    $todayExpense = (float) $expStmt->fetchColumn();

    $advStmt = $pdo->prepare(
        'SELECT COALESCE(SUM(amount - adjusted_amount), 0) FROM advances WHERE business_id = ?'
    );
    $advStmt->execute([$businessId]);
    $advanceBalance = max(0.0, (float) $advStmt->fetchColumn());

    $customers = customer_list_with_hisab($pdo, $businessId);
    $totalDue = 0.0;
    $dueCustomers = 0;
    foreach ($customers as $c) {
        if ($c['due_amount'] > 0) {
            $totalDue += $c['due_amount'];
            $dueCustomers++;
        }
    }

    return [
        'today_work' => round((float) ($t['today_work'] ?? 0), 2),
        'today_katha' => round((float) ($t['today_katha'] ?? 0), 2),
        'today_count' => (int) ($t['today_count'] ?? 0),
        'today_expense' => round($todayExpense, 2),
        'total_due' => round($totalDue, 2),
        'due_customers' => $dueCustomers,
        'advance_balance' => round($advanceBalance, 2),
    ];
}
