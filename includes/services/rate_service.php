<?php
/**
 * AgroLedger - Agriculture & Machinery Work Types & Rate Master Service (Tenant-Isolated)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_installer.php';
require_once dirname(__DIR__) . '/land_measurement.php';

/**
 * List all machine / service types for a business tenant.
 *
 * @return array<int, array<string, mixed>>
 */
function rate_list_work_types(PDO $pdo, int $businessId): array
{
    $hasCategory = agro_table_has_column($pdo, 'work_types', 'category');
    $catSelect = $hasCategory ? 'category' : "'land' AS category";
    $stmt = $pdo->prepare(
        "SELECT id, machine_name, {$catSelect}, description, is_active FROM work_types WHERE business_id = ? ORDER BY id ASC"
    );
    $stmt->execute([$businessId]);
    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['category'] = (string) ($row['category'] ?: 'land');
    }
    return $rows;
}

/**
 * List all work rates joined with machine name, category, and unit label for a business tenant.
 *
 * @return array<int, array<string, mixed>>
 */
function rate_list_all(PDO $pdo, int $businessId, bool $onlyActive = false): array
{
    $hasCat = agro_table_has_column($pdo, 'work_types', 'category');
    $hasUnit = agro_table_has_column($pdo, 'work_rates', 'unit_label');
    $catExpr = $hasCat ? 't.category AS category' : "'land' AS category";
    $unitExpr = $hasUnit ? 'r.unit_label AS unit_label' : "'कट्ठा' AS unit_label";

    $sql = "SELECT r.id, r.work_type_id, t.machine_name AS machine, {$catExpr},
                   r.operation_name AS work_type, {$unitExpr}, r.rate_per_katha, r.is_active
            FROM work_rates r
            INNER JOIN work_types t ON t.id = r.work_type_id AND t.business_id = r.business_id
            WHERE r.business_id = ?";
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
        $row['category'] = (string) ($row['category'] ?: 'land');
        $row['unit_label'] = (string) ($row['unit_label'] ?: 'कट्ठा');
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
    $hasCat = agro_table_has_column($pdo, 'work_types', 'category');
    $hasUnit = agro_table_has_column($pdo, 'work_rates', 'unit_label');
    $catExpr = $hasCat ? 't.category AS category' : "'land' AS category";
    $unitExpr = $hasUnit ? 'r.unit_label AS unit_label' : "'कट्ठा' AS unit_label";

    $stmt = $pdo->prepare(
        "SELECT r.id, r.work_type_id, t.machine_name AS machine, {$catExpr},
                r.operation_name AS work_type, {$unitExpr}, r.rate_per_katha, r.is_active
         FROM work_rates r
         INNER JOIN work_types t ON t.id = r.work_type_id AND t.business_id = r.business_id
         WHERE r.business_id = ? AND r.id = ?
         LIMIT 1"
    );
    $stmt->execute([$businessId, $rateId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    $row['work_type_id'] = (int) $row['work_type_id'];
    $row['category'] = (string) ($row['category'] ?: 'land');
    $row['unit_label'] = (string) ($row['unit_label'] ?: 'कट्ठा');
    $row['rate_per_katha'] = round((float) $row['rate_per_katha'], 2);
    return $row;
}

/**
 * Add a new machine / service type (e.g. Rotavator, Tractor Trolley, Products, Thresher).
 *
 * @return array{ok:bool,error:?string,id:?int}
 */
function rate_create_work_type(PDO $pdo, int $businessId, string $machineName, string $description = '', string $category = 'land'): array
{
    $name = trim($machineName);
    if ($name === '') {
        return ['ok' => false, 'error' => 'Machine / Work Category का नाम जरूरी है (जैसे Rotavator, Tractor Trolley)।', 'id' => null];
    }
    $allowedCats = array_keys(work_category_catalog());
    $cleanCat = in_array($category, $allowedCats, true) ? $category : 'land';

    if (agro_table_has_column($pdo, 'work_types', 'category')) {
        $stmt = $pdo->prepare(
            'INSERT INTO work_types (business_id, machine_name, category, description, is_active) VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->execute([$businessId, $name, $cleanCat, trim($description) ?: null]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO work_types (business_id, machine_name, description, is_active) VALUES (?, ?, ?, 1)'
        );
        $stmt->execute([$businessId, $name, trim($description) ?: null]);
    }

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Update an existing machine / service group belonging to the tenant.
 *
 * @return array{ok:bool,error:?string}
 */
function rate_update_work_type(
    PDO $pdo,
    int $businessId,
    int $typeId,
    string $machineName,
    string $description = '',
    string $category = 'land',
    int $isActive = 1
): array {
    $name = trim($machineName);
    if ($typeId <= 0 || $name === '') {
        return ['ok' => false, 'error' => 'Machine / Work Group का नाम जरूरी है।'];
    }

    $chk = $pdo->prepare('SELECT id FROM work_types WHERE business_id = ? AND id = ? LIMIT 1');
    $chk->execute([$businessId, $typeId]);
    if (!$chk->fetchColumn()) {
        return ['ok' => false, 'error' => 'Work type group not found.'];
    }

    $allowedCats = array_keys(work_category_catalog());
    $cleanCat = in_array($category, $allowedCats, true) ? $category : 'land';

    if (agro_table_has_column($pdo, 'work_types', 'category')) {
        $stmt = $pdo->prepare(
            'UPDATE work_types SET machine_name = ?, category = ?, description = ?, is_active = ? WHERE business_id = ? AND id = ?'
        );
        $stmt->execute([$name, $cleanCat, trim($description) ?: null, $isActive ? 1 : 0, $businessId, $typeId]);
    } else {
        $stmt = $pdo->prepare(
            'UPDATE work_types SET machine_name = ?, description = ?, is_active = ? WHERE business_id = ? AND id = ?'
        );
        $stmt->execute([$name, trim($description) ?: null, $isActive ? 1 : 0, $businessId, $typeId]);
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Delete or archive a machine / service group (archives if linked work records exist).
 *
 * @return array{ok:bool,error:?string,archived:bool}
 */
function rate_delete_work_type(PDO $pdo, int $businessId, int $typeId): array
{
    $chk = $pdo->prepare('SELECT id FROM work_types WHERE business_id = ? AND id = ? LIMIT 1');
    $chk->execute([$businessId, $typeId]);
    if (!$chk->fetchColumn()) {
        return ['ok' => false, 'error' => 'Work type group not found.', 'archived' => false];
    }

    $refStmt = $pdo->prepare(
        'SELECT COUNT(*) FROM work_records w
         INNER JOIN work_rates r ON r.id = w.work_rate_id AND r.business_id = w.business_id
         WHERE w.business_id = ? AND r.work_type_id = ?'
    );
    $refStmt->execute([$businessId, $typeId]);
    $hasWorkRefs = (int) $refStmt->fetchColumn() > 0;

    if ($hasWorkRefs) {
        $pdo->prepare('UPDATE work_types SET is_active = 0 WHERE business_id = ? AND id = ?')->execute([$businessId, $typeId]);
        $pdo->prepare('UPDATE work_rates SET is_active = 0 WHERE business_id = ? AND work_type_id = ?')->execute([$businessId, $typeId]);
        return ['ok' => true, 'error' => null, 'archived' => true];
    }

    $pdo->prepare('DELETE FROM work_rates WHERE business_id = ? AND work_type_id = ?')->execute([$businessId, $typeId]);
    $pdo->prepare('DELETE FROM work_types WHERE business_id = ? AND id = ?')->execute([$businessId, $typeId]);
    return ['ok' => true, 'error' => null, 'archived' => false];
}

/**
 * Create a new rate entry under an existing work_type belonging to the tenant.
 *
 * @return array{ok:bool,error:?string,id:?int}
 */
function rate_create(PDO $pdo, int $businessId, int $workTypeId, string $operationName, float $ratePerKatha, string $unitLabel = 'कट्ठा'): array
{
    $op = trim($operationName);
    $unit = trim($unitLabel) ?: 'कट्ठा';
    if ($op === '' || $ratePerKatha < 0) {
        return ['ok' => false, 'error' => 'Work / Item नाम और सही Rate दर्ज करें।', 'id' => null];
    }

    $check = $pdo->prepare('SELECT id FROM work_types WHERE business_id = ? AND id = ? LIMIT 1');
    $check->execute([$businessId, $workTypeId]);
    if (!$check->fetchColumn()) {
        return ['ok' => false, 'error' => 'Selected machine / category type not found.', 'id' => null];
    }

    if (agro_table_has_column($pdo, 'work_rates', 'unit_label')) {
        $stmt = $pdo->prepare(
            'INSERT INTO work_rates (business_id, work_type_id, operation_name, unit_label, rate_per_katha, is_active) VALUES (?, ?, ?, ?, ?, 1)'
        );
        $stmt->execute([$businessId, $workTypeId, $op, substr($unit, 0, 30), round($ratePerKatha, 2)]);
    } else {
        $stmt = $pdo->prepare(
            'INSERT INTO work_rates (business_id, work_type_id, operation_name, rate_per_katha, is_active) VALUES (?, ?, ?, ?, 1)'
        );
        $stmt->execute([$businessId, $workTypeId, $op, round($ratePerKatha, 2)]);
    }

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Update an existing rate's operation name, unit, price, or active status.
 *
 * @return array{ok:bool,error:?string}
 */
function rate_update(PDO $pdo, int $businessId, int $rateId, string $operationName, float $ratePerKatha, int $isActive = 1, ?string $unitLabel = null): array
{
    $op = trim($operationName);
    if ($op === '' || $ratePerKatha < 0) {
        return ['ok' => false, 'error' => 'Valid operation name and rate required.'];
    }

    $existing = rate_find($pdo, $businessId, $rateId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Rate entry not found.'];
    }

    if ($unitLabel !== null && trim($unitLabel) !== '' && agro_table_has_column($pdo, 'work_rates', 'unit_label')) {
        $stmt = $pdo->prepare(
            'UPDATE work_rates SET operation_name = ?, unit_label = ?, rate_per_katha = ?, is_active = ? WHERE business_id = ? AND id = ?'
        );
        $stmt->execute([$op, substr(trim($unitLabel), 0, 30), round($ratePerKatha, 2), $isActive ? 1 : 0, $businessId, $rateId]);
    } else {
        $stmt = $pdo->prepare(
            'UPDATE work_rates SET operation_name = ?, rate_per_katha = ?, is_active = ? WHERE business_id = ? AND id = ?'
        );
        $stmt->execute([$op, round($ratePerKatha, 2), $isActive ? 1 : 0, $businessId, $rateId]);
    }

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

/**
 * Idempotently seed Trolley (Saman ढुलाई), Products, and Hourly rates for a business tenant.
 *
 * @return array{ok:bool,added:int}
 */
function rate_seed_trolley_product_presets(PDO $pdo, int $businessId): array
{
    $bundles = [
        [
            'machine' => 'Tractor Trolley',
            'category' => 'trolley',
            'description' => 'Saman / Sand / Bricks / Soil / Crop transport',
            'rates' => [
                ['name' => 'बालू ढुलाई (Sand Trolley)', 'unit' => 'Trip', 'rate' => 600.0],
                ['name' => 'ईंट / मिट्टी ढुलाई (Brick/Soil)', 'unit' => 'Trip', 'rate' => 550.0],
                ['name' => 'अनाज / भूसा ढुलाई (Crop Trolley)', 'unit' => 'Trip', 'rate' => 500.0],
            ],
        ],
        [
            'machine' => 'Products & Materials',
            'category' => 'product',
            'description' => 'Sand, Soil, Bricks, Fertilizer & Seed supply',
            'rates' => [
                ['name' => 'बालू सप्लाई (Sand 1 Trolley)', 'unit' => 'Trolley', 'rate' => 3500.0],
                ['name' => 'मिट्टी सप्लाई (Soil 1 Trolley)', 'unit' => 'Trolley', 'rate' => 1200.0],
                ['name' => 'खाद / बीज सप्लाई (Bag)', 'unit' => 'Bag', 'rate' => 350.0],
            ],
        ],
        [
            'machine' => 'Thresher & Pump',
            'category' => 'hourly',
            'description' => 'Hourly equipment & machinery service',
            'rates' => [
                ['name' => 'थ्रेसर मशीन (Thresher)', 'unit' => 'Hour', 'rate' => 800.0],
                ['name' => 'सिंचाई पंप (Water Pump)', 'unit' => 'Hour', 'rate' => 250.0],
            ],
        ],
        [
            'machine' => 'Custom & Contract Work',
            'category' => 'custom',
            'description' => 'Field leveling, medbandi, and fixed contract services',
            'rates' => [
                ['name' => 'खेत समतलीकरण / मेड़बंदी', 'unit' => 'Fixed', 'rate' => 500.0],
                ['name' => 'तय ठेका काम (Fixed Contract)', 'unit' => 'Fixed', 'rate' => 0.0],
            ],
        ],
    ];

    $existingTypes = [];
    foreach (rate_list_work_types($pdo, $businessId) as $wt) {
        $existingTypes[strtolower((string) $wt['machine_name'])] = (int) $wt['id'];
    }
    $existingRates = [];
    foreach (rate_list_all($pdo, $businessId) as $er) {
        $existingRates[strtolower($er['machine'] . '|' . $er['work_type'])] = true;
    }

    $added = 0;
    foreach ($bundles as $bundle) {
        $key = strtolower($bundle['machine']);
        if (!isset($existingTypes[$key])) {
            $res = rate_create_work_type($pdo, $businessId, $bundle['machine'], $bundle['description'], $bundle['category']);
            if ($res['ok'] && $res['id']) {
                $existingTypes[$key] = (int) $res['id'];
            }
        }
        $typeId = $existingTypes[$key] ?? 0;
        if ($typeId <= 0) {
            continue;
        }
        foreach ($bundle['rates'] as $rt) {
            $rKey = strtolower($bundle['machine'] . '|' . $rt['name']);
            if (!isset($existingRates[$rKey])) {
                $rRes = rate_create($pdo, $businessId, $typeId, $rt['name'], $rt['rate'], $rt['unit']);
                if ($rRes['ok']) {
                    $added++;
                }
            }
        }
    }

    return ['ok' => true, 'added' => $added];
}
