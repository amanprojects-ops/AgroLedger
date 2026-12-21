<?php
/**
 * AgroLedger - Daily Work, Land Measurement, Trolley/Product & Payment Sync Service (Tenant-Isolated)
 * Ensures edit/delete operations keep work_records, land_measurements, and payments consistent.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_installer.php';
require_once dirname(__DIR__) . '/land_measurement.php';
require_once __DIR__ . '/customer_service.php';
require_once __DIR__ . '/rate_service.php';
require_once __DIR__ . '/settings_service.php';
require_once __DIR__ . '/referral_service.php';

/**
 * Normalize work category into supported values.
 */
function work_normalize_category(string $category): string
{
    $allowed = ['land', 'trolley', 'product', 'hourly', 'custom'];
    $clean = strtolower(trim($category));
    return in_array($clean, $allowed, true) ? $clean : 'land';
}

/**
 * List work records for a business tenant with optional filters.
 *
 * @param array{customer_id?:int,date_from?:string,date_to?:string,status?:string,category?:string,limit?:int} $filters
 * @return array<int, array<string, mixed>>
 */
function work_list(PDO $pdo, int $businessId, array $filters = []): array
{
    $hasExt = agro_table_has_column($pdo, 'work_records', 'work_category');
    $extSelect = $hasExt
        ? "w.work_category, w.quantity, w.unit_label, w.unit_rate,"
        : "'land' AS work_category, 0 AS quantity, 'कट्ठा' AS unit_label, w.rate_per_katha AS unit_rate,";

    $sql = "SELECT w.id, w.customer_id, c.name AS customer_name, c.phone AS customer_phone,
                   w.work_rate_id, w.land_measurement_id, w.work_date, {$extSelect} w.work_summary,
                   w.total_katha, w.rate_per_katha, w.expected_amount, w.paid_amount, w.due_amount, w.note,
                   lm.bigha, lm.katha, lm.dhur, lm.total_decimal, lm.plot_label
            FROM work_records w
            INNER JOIN customers c ON c.id = w.customer_id AND c.business_id = w.business_id
            LEFT JOIN land_measurements lm ON lm.id = w.land_measurement_id AND lm.business_id = w.business_id
            WHERE w.business_id = ?";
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
    if ($hasExt && !empty($filters['category'])) {
        $sql .= ' AND w.work_category = ?';
        $params[] = work_normalize_category((string) $filters['category']);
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
        $row['work_category'] = (string) ($row['work_category'] ?: 'land');
        $row['total_katha'] = (float) $row['total_katha'];
        $row['rate_per_katha'] = (float) $row['rate_per_katha'];
        $row['quantity'] = (float) ($row['quantity'] ?? 0);
        $row['unit_label'] = (string) ($row['unit_label'] ?: 'कट्ठा');
        $row['unit_rate'] = (float) ($row['unit_rate'] ?? $row['rate_per_katha']);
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
    $hasExt = agro_table_has_column($pdo, 'work_records', 'work_category');
    $extSelect = $hasExt ? '' : "'land' AS work_category, 0 AS quantity, 'कट्ठा' AS unit_label, w.rate_per_katha AS unit_rate,";

    $stmt = $pdo->prepare(
        "SELECT w.*, {$extSelect} c.name AS customer_name, c.phone AS customer_phone,
                lm.bigha, lm.katha, lm.dhur, lm.total_decimal, lm.plot_label
         FROM work_records w
         INNER JOIN customers c ON c.id = w.customer_id AND c.business_id = w.business_id
         LEFT JOIN land_measurements lm ON lm.id = w.land_measurement_id AND lm.business_id = w.business_id
         WHERE w.business_id = ? AND w.id = ?
         LIMIT 1"
    );
    $stmt->execute([$businessId, $workId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['work_category'] = (string) ($row['work_category'] ?? 'land');
    $row['unit_label'] = (string) ($row['unit_label'] ?? 'कट्ठा');
    $row['quantity'] = (float) ($row['quantity'] ?? 0);
    $row['unit_rate'] = (float) ($row['unit_rate'] ?? $row['rate_per_katha']);
    return $row;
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
 * Validate and normalize work record fields across Land, Trolley, Product, Hourly, and Custom categories.
 *
 * @param array<string, mixed> $input
 * @param array<string, mixed>|null $existing
 * @return array{ok:bool,error:?string,data?:array<string,mixed>}
 */
function _work_prepare_fields(PDO $pdo, int $businessId, array $input, ?array $existing = null): array
{
    $customerId = (int) ($input['customer_id'] ?? ($existing['customer_id'] ?? 0));
    if (customer_find($pdo, $businessId, $customerId) === null) {
        return ['ok' => false, 'error' => 'कृपया सही ग्राहक (Customer) चुनें।'];
    }

    $rawCat = (string) ($input['work_category'] ?? ($existing['work_category'] ?? 'land'));
    $workCategory = work_normalize_category($rawCat);
    $catalog = work_category_catalog();
    $defaultUnit = $catalog[$workCategory]['default_unit'] ?? 'कट्ठा';

    $workRateId = array_key_exists('work_rate_id', $input)
        ? (!empty($input['work_rate_id']) ? (int) $input['work_rate_id'] : null)
        : ($existing !== null && !empty($existing['work_rate_id']) ? (int) $existing['work_rate_id'] : null);

    $rateRow = null;
    if ($workRateId !== null) {
        $rateRow = rate_find($pdo, $businessId, $workRateId);
        if ($rateRow === null) {
            return ['ok' => false, 'error' => 'Selected Work Rate not found.'];
        }
        // If caller did not explicitly specify a category, inherit from rate's work type
        if (!isset($input['work_category']) && !empty($rateRow['category'])) {
            $workCategory = work_normalize_category((string) $rateRow['category']);
            $defaultUnit = $catalog[$workCategory]['default_unit'] ?? $defaultUnit;
        }
    }

    $workDate = trim((string) ($input['work_date'] ?? ($existing['work_date'] ?? date('Y-m-d'))));
    $plotLabel = trim((string) ($input['plot_label'] ?? ($existing['plot_label'] ?? '')));
    $note = trim((string) ($input['note'] ?? ($existing['note'] ?? '')));

    $itemName = trim((string) ($input['item_name'] ?? ''));
    $workSummary = $itemName !== ''
        ? $itemName
        : trim((string) ($input['work_summary'] ?? ($existing['work_summary'] ?? '')));

    if ($workRateId !== null && $rateRow !== null && $workSummary === '') {
        $workSummary = $rateRow['machine'] . ' · ' . $rateRow['work_type'];
    }

    if ($workCategory === 'land') {
        if ($workSummary === '') {
            $workSummary = 'Agriculture Field Work';
        }
        $bigha = max(0.0, (float) ($input['bigha'] ?? ($existing['bigha'] ?? 0)));
        $katha = max(0.0, (float) ($input['katha'] ?? ($existing['katha'] ?? 0)));
        $dhur = max(0.0, (float) ($input['dhur'] ?? ($existing['dhur'] ?? 0)));
        $ratePerKatha = isset($input['rate_per_katha']) && $input['rate_per_katha'] !== ''
            ? max(0.0, (float) $input['rate_per_katha'])
            : ($rateRow !== null ? (float) $rateRow['rate_per_katha'] : max(0.0, (float) ($existing['rate_per_katha'] ?? 0)));

        $totalKatha = land_to_katha($bigha, $katha, $dhur);
        if ($totalKatha <= 0 && !empty($input['total_katha'])) {
            $totalKatha = max(0.0, (float) $input['total_katha']);
            $katha = $totalKatha;
        }
        $totalDecimal = round($totalKatha * DECIMAL_PER_KATHA, 4);
        $quantity = round($totalKatha, 2);
        $unitLabel = 'कट्ठा';
        $unitRate = round($ratePerKatha, 2);
        $expectedAmount = isset($input['expected_amount']) && $input['expected_amount'] !== ''
            ? max(0.0, round((float) $input['expected_amount'], 2))
            : calculate_work_amount($totalKatha, $ratePerKatha);

        if ($totalKatha <= 0 && $expectedAmount <= 0) {
            return ['ok' => false, 'error' => 'खेत का क्षेत्रफल (कट्ठा/बीघा/धुर) या Expected Amount दर्ज करें।'];
        }
        $hasExplicitExpected = isset($input['expected_amount']) && $input['expected_amount'] !== '';
    } else {
        if ($workSummary === '') {
            return ['ok' => false, 'error' => 'कृपया काम या सामान/प्रोडक्ट का नाम चुनें या लिखें।'];
        }
        $bigha = 0.0;
        $katha = 0.0;
        $dhur = 0.0;
        $totalKatha = 0.0;
        $totalDecimal = 0.0;

        $quantity = isset($input['quantity']) && $input['quantity'] !== ''
            ? max(0.0, round((float) $input['quantity'], 2))
            : max(0.0, round((float) ($existing['quantity'] ?? 1.0), 2));
        if ($workCategory === 'custom' && $quantity <= 0) {
            $quantity = 1.0;
        }

        $unitLabel = trim((string) ($input['unit_label'] ?? ''));
        if ($unitLabel === '' && $rateRow !== null && !empty($rateRow['unit_label'])) {
            $unitLabel = (string) $rateRow['unit_label'];
        }
        if ($unitLabel === '') {
            $unitLabel = (string) ($existing['unit_label'] ?? $defaultUnit);
        }
        $unitLabel = substr($unitLabel, 0, 30);

        $rawRate = $input['unit_rate'] ?? ($input['rate_per_katha'] ?? null);
        if ($rawRate !== null && $rawRate !== '') {
            $unitRate = max(0.0, round((float) $rawRate, 2));
        } elseif ($rateRow !== null) {
            $unitRate = round((float) $rateRow['rate_per_katha'], 2);
        } else {
            $unitRate = max(0.0, round((float) ($existing['unit_rate'] ?? ($existing['rate_per_katha'] ?? 0)), 2));
        }

        $ratePerKatha = $unitRate;
        $hasExplicitExpected = isset($input['expected_amount']) && $input['expected_amount'] !== '';
        $expectedAmount = $hasExplicitExpected
            ? max(0.0, round((float) $input['expected_amount'], 2))
            : round($quantity * $unitRate, 2);

        if ($expectedAmount <= 0) {
            return ['ok' => false, 'error' => 'कृपया मात्रा/रेट या Expected Amount (> 0) दर्ज करें।'];
        }
    }

    $feeCfg = referral_fee_settings($pdo, $businessId);
    $minServiceFee = (float) ($feeCfg['min_service_fee'] ?? 0.0);
    $minFeeApplied = 0.0;
    $applyMinFee = !empty($input['apply_min_fee']) || !$hasExplicitExpected;
    if ($minServiceFee > 0 && $applyMinFee && $expectedAmount > 0 && $expectedAmount < $minServiceFee) {
        $expectedAmount = $minServiceFee;
        $minFeeApplied = $minServiceFee;
    }

    $paidAmount = max(0.0, round((float) ($input['paid_amount'] ?? ($existing['paid_amount'] ?? 0)), 2));
    $dueAmount = max(0.0, round($expectedAmount - $paidAmount, 2));

    return [
        'ok' => true,
        'error' => null,
        'data' => [
            'customer_id' => $customerId,
            'work_rate_id' => $workRateId,
            'work_date' => $workDate,
            'work_category' => $workCategory,
            'work_summary' => substr($workSummary, 0, 150),
            'bigha' => $bigha,
            'katha' => $katha,
            'dhur' => $dhur,
            'plot_label' => $plotLabel,
            'total_katha' => $totalKatha,
            'total_decimal' => $totalDecimal,
            'rate_per_katha' => $ratePerKatha,
            'quantity' => $quantity,
            'unit_label' => $unitLabel,
            'unit_rate' => $unitRate,
            'expected_amount' => $expectedAmount,
            'min_fee_applied' => $minFeeApplied,
            'paid_amount' => $paidAmount,
            'due_amount' => $dueAmount,
            'note' => $note,
        ],
    ];
}

/**
 * Create a daily work record (Land, Trolley/Saman, Product, Hourly, or Custom) with spot payment sync.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function work_create(PDO $pdo, int $businessId, ?int $userId, array $input): array
{
    $prep = _work_prepare_fields($pdo, $businessId, $input);
    if (!$prep['ok']) {
        return ['ok' => false, 'error' => $prep['error'], 'id' => null];
    }
    $d = $prep['data'];
    $hasExt = agro_table_has_column($pdo, 'work_records', 'work_category');

    try {
        $pdo->beginTransaction();

        $landId = null;
        if ($d['work_category'] === 'land' || $d['total_katha'] > 0) {
            $landStmt = $pdo->prepare(
                'INSERT INTO land_measurements (business_id, customer_id, plot_label, bigha, katha, dhur, total_katha, total_decimal)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $landStmt->execute([
                $businessId,
                $d['customer_id'],
                $d['plot_label'] !== '' ? $d['plot_label'] : null,
                $d['bigha'],
                $d['katha'],
                $d['dhur'],
                $d['total_katha'],
                $d['total_decimal'],
            ]);
            $landId = (int) $pdo->lastInsertId();
        }

        if ($hasExt) {
            $workStmt = $pdo->prepare(
                'INSERT INTO work_records
                 (business_id, customer_id, work_rate_id, land_measurement_id, work_date, work_category, work_summary,
                  total_katha, rate_per_katha, quantity, unit_label, unit_rate, expected_amount, paid_amount, due_amount, note, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $workStmt->execute([
                $businessId,
                $d['customer_id'],
                $d['work_rate_id'],
                $landId,
                $d['work_date'],
                $d['work_category'],
                $d['work_summary'],
                $d['total_katha'],
                $d['rate_per_katha'],
                $d['quantity'],
                $d['unit_label'],
                $d['unit_rate'],
                $d['expected_amount'],
                $d['paid_amount'],
                $d['due_amount'],
                $d['note'] !== '' ? $d['note'] : null,
                $userId,
            ]);
        } else {
            $workStmt = $pdo->prepare(
                'INSERT INTO work_records
                 (business_id, customer_id, work_rate_id, land_measurement_id, work_date, work_summary,
                  total_katha, rate_per_katha, expected_amount, paid_amount, due_amount, note, created_by)
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
            );
            $workStmt->execute([
                $businessId,
                $d['customer_id'],
                $d['work_rate_id'],
                $landId,
                $d['work_date'],
                $d['work_summary'],
                $d['total_katha'],
                $d['rate_per_katha'],
                $d['expected_amount'],
                $d['paid_amount'],
                $d['due_amount'],
                $d['note'] !== '' ? $d['note'] : null,
                $userId,
            ]);
        }
        $workId = (int) $pdo->lastInsertId();

        work_sync_spot_payment($pdo, $businessId, $d['customer_id'], $workId, $d['work_date'], $d['paid_amount'], $d['work_summary']);

        $partnerId = (int) ($input['referral_partner_id'] ?? 0);
        if ($partnerId > 0) {
            $commRes = referral_commission_create($pdo, $businessId, [
                'partner_id' => $partnerId,
                'customer_id' => $d['customer_id'],
                'work_record_id' => $workId,
                'commission_date' => $d['work_date'],
                'base_amount' => $d['expected_amount'],
                'note' => 'Work #' . $workId . ': ' . $d['work_summary'],
            ]);
            if (!$commRes['ok']) {
                throw new RuntimeException((string) ($commRes['error'] ?? 'Could not record referral commission.'));
            }
        }

        $pdo->commit();
        return [
            'ok' => true,
            'error' => null,
            'id' => $workId,
            'expected_amount' => $d['expected_amount'],
            'min_fee_applied' => $d['min_fee_applied'],
        ];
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

    $prep = _work_prepare_fields($pdo, $businessId, $input, $existing);
    if (!$prep['ok']) {
        return ['ok' => false, 'error' => $prep['error']];
    }
    $d = $prep['data'];
    $hasExt = agro_table_has_column($pdo, 'work_records', 'work_category');

    try {
        $pdo->beginTransaction();

        $landId = !empty($existing['land_measurement_id']) ? (int) $existing['land_measurement_id'] : null;
        $needsLand = ($d['work_category'] === 'land' || $d['total_katha'] > 0);

        if ($needsLand) {
            if ($landId !== null) {
                $landUpd = $pdo->prepare(
                    'UPDATE land_measurements
                     SET customer_id = ?, plot_label = ?, bigha = ?, katha = ?, dhur = ?, total_katha = ?, total_decimal = ?
                     WHERE business_id = ? AND id = ?'
                );
                $landUpd->execute([
                    $d['customer_id'],
                    $d['plot_label'] !== '' ? $d['plot_label'] : null,
                    $d['bigha'],
                    $d['katha'],
                    $d['dhur'],
                    $d['total_katha'],
                    $d['total_decimal'],
                    $businessId,
                    $landId,
                ]);
            } else {
                $landIns = $pdo->prepare(
                    'INSERT INTO land_measurements (business_id, customer_id, plot_label, bigha, katha, dhur, total_katha, total_decimal)
                     VALUES (?, ?, ?, ?, ?, ?, ?, ?)'
                );
                $landIns->execute([
                    $businessId,
                    $d['customer_id'],
                    $d['plot_label'] !== '' ? $d['plot_label'] : null,
                    $d['bigha'],
                    $d['katha'],
                    $d['dhur'],
                    $d['total_katha'],
                    $d['total_decimal'],
                ]);
                $landId = (int) $pdo->lastInsertId();
            }
        } elseif ($landId !== null) {
            $delLand = $pdo->prepare('DELETE FROM land_measurements WHERE business_id = ? AND id = ?');
            $delLand->execute([$businessId, $landId]);
            $landId = null;
        }

        if ($hasExt) {
            $workUpd = $pdo->prepare(
                'UPDATE work_records
                 SET customer_id = ?, work_rate_id = ?, land_measurement_id = ?, work_date = ?, work_category = ?, work_summary = ?,
                     total_katha = ?, rate_per_katha = ?, quantity = ?, unit_label = ?, unit_rate = ?,
                     expected_amount = ?, paid_amount = ?, due_amount = ?, note = ?
                 WHERE business_id = ? AND id = ?'
            );
            $workUpd->execute([
                $d['customer_id'],
                $d['work_rate_id'],
                $landId,
                $d['work_date'],
                $d['work_category'],
                $d['work_summary'],
                $d['total_katha'],
                $d['rate_per_katha'],
                $d['quantity'],
                $d['unit_label'],
                $d['unit_rate'],
                $d['expected_amount'],
                $d['paid_amount'],
                $d['due_amount'],
                $d['note'] !== '' ? $d['note'] : null,
                $businessId,
                $workId,
            ]);
        } else {
            $workUpd = $pdo->prepare(
                'UPDATE work_records
                 SET customer_id = ?, work_rate_id = ?, land_measurement_id = ?, work_date = ?, work_summary = ?,
                     total_katha = ?, rate_per_katha = ?, expected_amount = ?, paid_amount = ?, due_amount = ?, note = ?
                 WHERE business_id = ? AND id = ?'
            );
            $workUpd->execute([
                $d['customer_id'],
                $d['work_rate_id'],
                $landId,
                $d['work_date'],
                $d['work_summary'],
                $d['total_katha'],
                $d['rate_per_katha'],
                $d['expected_amount'],
                $d['paid_amount'],
                $d['due_amount'],
                $d['note'] !== '' ? $d['note'] : null,
                $businessId,
                $workId,
            ]);
        }

        work_sync_spot_payment($pdo, $businessId, $d['customer_id'], $workId, $d['work_date'], $d['paid_amount'], $d['work_summary']);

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
