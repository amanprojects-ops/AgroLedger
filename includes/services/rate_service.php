<?php
/**
 * AgroLedger - Agriculture Work Types & Rate Master Service (Tenant-Isolated)
 */

declare(strict_types=1);

/**
 * List all machine types for a business tenant.
 *
 * @return array<int, array<string, mixed>>
 */
function rate_list_work_types(PDO $pdo, int $businessId): array
{
    $stmt = $pdo->prepare(
        'SELECT id, machine_name, description, is_active FROM work_types WHERE business_id = ? ORDER BY id ASC'
    );
    $stmt->execute([$businessId]);
    return $stmt->fetchAll();
}

/**
 * List all work rates joined with machine name for a business tenant.
 *
 * @return array<int, array<string, mixed>>
 */
function rate_list_all(PDO $pdo, int $businessId, bool $onlyActive = false): array
{
    $sql = 'SELECT r.id, r.work_type_id, t.machine_name AS machine, r.operation_name AS work_type,
                   r.rate_per_katha, r.is_active
            FROM work_rates r
            INNER JOIN work_types t ON t.id = r.work_type_id AND t.business_id = r.business_id
            WHERE r.business_id = ?';
    if ($onlyActive) {
        $sql .= ' AND r.is_active = 1 AND t.is_active = 1';
    }
    $sql .= ' ORDER BY t.machine_name ASC, r.id ASC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute([$businessId]);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['work_type_id'] = (int) $row['work_type_id'];
        $row['rate_per_katha'] = round((float) $row['rate_per_katha'], 2);
        $row['is_active'] = (int) $row['is_active'];
    }

    return $rows;
}

/**
 * Find a single work rate belonging to the business tenant.
 *
 * @return array<string, mixed>|null
 */
function rate_find(PDO $pdo, int $businessId, int $rateId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT r.id, r.work_type_id, t.machine_name AS machine, r.operation_name AS work_type,
                r.rate_per_katha, r.is_active
         FROM work_rates r
         INNER JOIN work_types t ON t.id = r.work_type_id AND t.business_id = r.business_id
         WHERE r.business_id = ? AND r.id = ?
         LIMIT 1'
    );
    $stmt->execute([$businessId, $rateId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    $row['work_type_id'] = (int) $row['work_type_id'];
    $row['rate_per_katha'] = round((float) $row['rate_per_katha'], 2);
    return $row;
}

/**
 * Add a new machine type (e.g. Harrow, Thresher) for the tenant.
 *
 * @return array{ok:bool,error:?string,id:?int}
 */
function rate_create_work_type(PDO $pdo, int $businessId, string $machineName, string $description = ''): array
{
    $name = trim($machineName);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Machine का नाम जरूरी है (जैसे Rotavator, Cultivator)।', 'id' => null];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO work_types (business_id, machine_name, description, is_active) VALUES (?, ?, ?, 1)'
    );
    $stmt->execute([$businessId, $name, trim($description) ?: null]);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Create a new rate entry under an existing work_type belonging to the tenant.
 *
 * @return array{ok:bool,error:?string,id:?int}
 */
function rate_create(PDO $pdo, int $businessId, int $workTypeId, string $operationName, float $ratePerKatha): array
{
    $op = trim($operationName);
    if ($op === '' || $ratePerKatha < 0) {
        return ['ok' => false, 'error' => 'Operation नाम और सही Rate (₹/कट्ठा) दर्ज करें।', 'id' => null];
    }

    $check = $pdo->prepare('SELECT id FROM work_types WHERE business_id = ? AND id = ? LIMIT 1');
    $check->execute([$businessId, $workTypeId]);
    if (!$check->fetchColumn()) {
        return ['ok' => false, 'error' => 'Selected machine type not found.', 'id' => null];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO work_rates (business_id, work_type_id, operation_name, rate_per_katha, is_active) VALUES (?, ?, ?, ?, 1)'
    );
    $stmt->execute([$businessId, $workTypeId, $op, round($ratePerKatha, 2)]);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Update an existing rate's operation name, price, or active status.
 *
 * @return array{ok:bool,error:?string}
 */
function rate_update(PDO $pdo, int $businessId, int $rateId, string $operationName, float $ratePerKatha, int $isActive = 1): array
{
    $op = trim($operationName);
    if ($op === '' || $ratePerKatha < 0) {
        return ['ok' => false, 'error' => 'Valid operation name and rate required.'];
    }

    $existing = rate_find($pdo, $businessId, $rateId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Rate entry not found.'];
    }

    $stmt = $pdo->prepare(
        'UPDATE work_rates SET operation_name = ?, rate_per_katha = ?, is_active = ? WHERE business_id = ? AND id = ?'
    );
    $stmt->execute([$op, round($ratePerKatha, 2), $isActive ? 1 : 0, $businessId, $rateId]);

    return ['ok' => true, 'error' => null];
}

/**
 * Delete a rate entry (work_records keeps NULL reference via ON DELETE SET NULL).
 *
 * @return array{ok:bool,error:?string}
 */
function rate_delete(PDO $pdo, int $businessId, int $rateId): array
{
    $stmt = $pdo->prepare('DELETE FROM work_rates WHERE business_id = ? AND id = ?');
    $stmt->execute([$businessId, $rateId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Rate entry not found.'];
    }
    return ['ok' => true, 'error' => null];
}
