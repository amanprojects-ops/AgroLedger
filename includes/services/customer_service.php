<?php
/**
 * AgroLedger - Customer & Hisab Service (Tenant-Isolated by business_id)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/security.php';

/**
 * List customers for a business with aggregated Work, Paid, Due, and Advance totals.
 *
 * @return array<int, array<string, mixed>>
 */
function customer_list_with_hisab(PDO $pdo, int $businessId, string $search = ''): array
{
    $sql = 'SELECT c.id, c.name, c.phone, c.village, c.notes, c.is_active, c.created_at,
                   COALESCE((SELECT SUM(w.expected_amount) FROM work_records w WHERE w.business_id = c.business_id AND w.customer_id = c.id), 0) AS total_work,
                   COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.business_id = c.business_id AND p.customer_id = c.id), 0) AS total_paid,
                   COALESCE((SELECT SUM(a.amount - a.adjusted_amount) FROM advances a WHERE a.business_id = c.business_id AND a.customer_id = c.id), 0) AS advance_balance,
                   (SELECT COUNT(*) FROM work_records w2 WHERE w2.business_id = c.business_id AND w2.customer_id = c.id) AS work_count
            FROM customers c
            WHERE c.business_id = ? AND c.is_active = 1';
    $params = [$businessId];

    $search = trim($search);
    if ($search !== '') {
        $sql .= ' AND (c.name LIKE ? OR c.phone LIKE ? OR c.village LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }

    $sql .= ' ORDER BY c.name ASC, c.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['work_count'] = (int) $row['work_count'];
        $row['total_work'] = round((float) $row['total_work'], 2);
        $row['total_paid'] = round((float) $row['total_paid'], 2);
        $row['due_amount'] = round(max(0.0, $row['total_work'] - $row['total_paid']), 2);
        $row['advance_balance'] = round(max(0.0, (float) $row['advance_balance']), 2);
    }

    return $rows;
}

/**
 * Fetch a single customer with hisab summary (enforcing business_id ownership).
 *
 * @return array<string, mixed>|null
 */
function customer_find(PDO $pdo, int $businessId, int $customerId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT c.*,
                COALESCE((SELECT SUM(w.expected_amount) FROM work_records w WHERE w.business_id = c.business_id AND w.customer_id = c.id), 0) AS total_work,
                COALESCE((SELECT SUM(p.amount) FROM payments p WHERE p.business_id = c.business_id AND p.customer_id = c.id), 0) AS total_paid,
                COALESCE((SELECT SUM(a.amount - a.adjusted_amount) FROM advances a WHERE a.business_id = c.business_id AND a.customer_id = c.id), 0) AS advance_balance
         FROM customers c
         WHERE c.business_id = ? AND c.id = ?
         LIMIT 1'
    );
    $stmt->execute([$businessId, $customerId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $row['id'] = (int) $row['id'];
    $row['total_work'] = round((float) $row['total_work'], 2);
    $row['total_paid'] = round((float) $row['total_paid'], 2);
    $row['due_amount'] = round(max(0.0, $row['total_work'] - $row['total_paid']), 2);
    $row['advance_balance'] = round(max(0.0, (float) $row['advance_balance']), 2);

    return $row;
}

/**
 * Create a new customer for the given business tenant.
 *
 * @param array{name?:string,phone?:string,village?:string,notes?:string} $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function customer_create(PDO $pdo, int $businessId, array $input): array
{
    $name = trim((string) ($input['name'] ?? ''));
    $phone = sanitize_phone((string) ($input['phone'] ?? ''));
    $village = trim((string) ($input['village'] ?? ''));
    $notes = trim((string) ($input['notes'] ?? ''));

    if ($name === '') {
        return ['ok' => false, 'error' => 'ग्राहक का नाम (Customer Name) जरूरी है।', 'id' => null];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO customers (business_id, name, phone, village, notes, is_active) VALUES (?, ?, ?, ?, ?, 1)'
    );
    $stmt->execute([
        $businessId,
        $name,
        $phone !== '' ? $phone : null,
        $village !== '' ? $village : null,
        $notes !== '' ? $notes : null,
    ]);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Update an existing customer belonging to the business tenant.
 *
 * @param array{name?:string,phone?:string,village?:string,notes?:string} $input
 * @return array{ok:bool,error:?string}
 */
function customer_update(PDO $pdo, int $businessId, int $customerId, array $input): array
{
    $name = trim((string) ($input['name'] ?? ''));
    $phone = sanitize_phone((string) ($input['phone'] ?? ''));
    $village = trim((string) ($input['village'] ?? ''));
    $notes = trim((string) ($input['notes'] ?? ''));

    if ($name === '') {
        return ['ok' => false, 'error' => 'ग्राहक का नाम खाली नहीं हो सकता।'];
    }

    $stmt = $pdo->prepare(
        'UPDATE customers SET name = ?, phone = ?, village = ?, notes = ? WHERE business_id = ? AND id = ?'
    );
    $stmt->execute([
        $name,
        $phone !== '' ? $phone : null,
        $village !== '' ? $village : null,
        $notes !== '' ? $notes : null,
        $businessId,
        $customerId,
    ]);

    if ($stmt->rowCount() === 0 && customer_find($pdo, $businessId, $customerId) === null) {
        return ['ok' => false, 'error' => 'Customer not found in your business workspace.'];
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Soft-archive or delete a customer (blocks deletion if work records exist, archives instead).
 *
 * @return array{ok:bool,error:?string,archived:bool}
 */
function customer_delete(PDO $pdo, int $businessId, int $customerId): array
{
    $existing = customer_find($pdo, $businessId, $customerId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Customer not found.', 'archived' => false];
    }

    $countStmt = $pdo->prepare('SELECT COUNT(*) FROM work_records WHERE business_id = ? AND customer_id = ?');
    $countStmt->execute([$businessId, $customerId]);
    $hasWork = (int) $countStmt->fetchColumn() > 0;

    if ($hasWork) {
        $upd = $pdo->prepare('UPDATE customers SET is_active = 0 WHERE business_id = ? AND id = ?');
        $upd->execute([$businessId, $customerId]);
        return ['ok' => true, 'error' => null, 'archived' => true];
    }

    $del = $pdo->prepare('DELETE FROM customers WHERE business_id = ? AND id = ?');
    $del->execute([$businessId, $customerId]);
    return ['ok' => true, 'error' => null, 'archived' => false];
}

/**
 * Generate a UTF-8 BOM sample CSV template or export existing active customers as CSV.
 *
 * @param array<int, array<string, mixed>> $customers
 */
function customer_build_csv(array $customers = []): string
{
    $out = fopen('php://temp', 'r+');
    fwrite($out, "\xEF\xBB\xBF");
    fputcsv($out, ['Name', 'Phone', 'Village', 'Notes']);

    if (empty($customers)) {
        fputcsv($out, ['Ramesh Yadav', '9800001122', 'Saharsa', 'Regular tractor work']);
        fputcsv($out, ['Suresh Mandal', '9800003344', 'Kahra', 'Trolley & rotavator']);
    } else {
        foreach ($customers as $c) {
            fputcsv($out, [
                (string) ($c['name'] ?? ''),
                (string) ($c['phone'] ?? ''),
                (string) ($c['village'] ?? ''),
                (string) ($c['notes'] ?? ''),
            ]);
        }
    }

    rewind($out);
    $csv = (string) stream_get_contents($out);
    fclose($out);
    return $csv;
}

/**
 * Map a CSV header row to column indices for name, phone, village, notes.
 *
 * @param array<int, string> $row
 * @return array{has_header:bool,name:int,phone:int,village:int,notes:int}
 */
function _customer_detect_csv_columns(array $row): array
{
    $normalized = array_map(
        static fn(string $cell): string => strtolower(trim((string) preg_replace('/[^a-zA-Z0-9_\p{Devanagari}]+/u', '', $cell))),
        $row
    );

    $aliases = [
        'name' => ['name', 'customername', 'customer', 'fullname', 'नाम', 'ग्राहक'],
        'phone' => ['phone', 'mobile', 'mobileno', 'phonenumber', 'contact', 'मोबाइल', 'फोन'],
        'village' => ['village', 'address', 'city', 'gaav', 'गाँव', 'पता'],
        'notes' => ['notes', 'note', 'remark', 'remarks', 'विवरण'],
    ];

    $found = ['name' => -1, 'phone' => -1, 'village' => -1, 'notes' => -1];
    foreach ($normalized as $idx => $col) {
        foreach ($aliases as $field => $keys) {
            if ($found[$field] === -1 && in_array($col, $keys, true)) {
                $found[$field] = $idx;
            }
        }
    }

    $hasHeader = ($found['name'] !== -1 || $found['phone'] !== -1);
    if (!$hasHeader) {
        return ['has_header' => false, 'name' => 0, 'phone' => 1, 'village' => 2, 'notes' => 3];
    }

    return [
        'has_header' => true,
        'name' => $found['name'] !== -1 ? $found['name'] : 0,
        'phone' => $found['phone'] !== -1 ? $found['phone'] : 1,
        'village' => $found['village'] !== -1 ? $found['village'] : 2,
        'notes' => $found['notes'] !== -1 ? $found['notes'] : 3,
    ];
}

/**
 * Import customers in bulk from CSV text with deduplication and optional update of matched customers.
 *
 * @param array{update_existing?:bool} $options
 * @return array{ok:bool,error:?string,imported:int,updated:int,skipped:int,invalid:int,total_rows:int}
 */
function customer_import_csv(PDO $pdo, int $businessId, string $csvContent, array $options = []): array
{
    $updateExisting = !empty($options['update_existing']);
    if (str_starts_with($csvContent, "\xEF\xBB\xBF")) {
        $csvContent = substr($csvContent, 3);
    }

    if (trim($csvContent) === '') {
        return ['ok' => false, 'error' => 'CSV फ़ाइल खाली है।', 'imported' => 0, 'updated' => 0, 'skipped' => 0, 'invalid' => 0, 'total_rows' => 0];
    }
    if (strlen($csvContent) > 5242880) {
        return ['ok' => false, 'error' => 'CSV फ़ाइल 5 MB से बड़ी नहीं हो सकती।', 'imported' => 0, 'updated' => 0, 'skipped' => 0, 'invalid' => 0, 'total_rows' => 0];
    }

    $stream = fopen('php://temp', 'r+');
    fwrite($stream, $csvContent);
    rewind($stream);

    $rows = [];
    while (($row = fgetcsv($stream)) !== false) {
        $allEmpty = true;
        foreach ($row as $cell) {
            if (trim((string) $cell) !== '') {
                $allEmpty = false;
                break;
            }
        }
        if (!$allEmpty) {
            $rows[] = array_map(static fn(mixed $v): string => trim((string) $v), $row);
        }
    }
    fclose($stream);

    if (empty($rows)) {
        return ['ok' => false, 'error' => 'CSV फ़ाइल में कोई डेटा पंक्ति नहीं मिली।', 'imported' => 0, 'updated' => 0, 'skipped' => 0, 'invalid' => 0, 'total_rows' => 0];
    }

    $colMap = _customer_detect_csv_columns($rows[0]);
    if ($colMap['has_header']) {
        array_shift($rows);
    }

    if (empty($rows)) {
        return ['ok' => false, 'error' => 'CSV header के नीचे कोई ग्राहक डेटा नहीं मिला।', 'imported' => 0, 'updated' => 0, 'skipped' => 0, 'invalid' => 0, 'total_rows' => 0];
    }

    $existingStmt = $pdo->prepare('SELECT id, name, phone, village, notes FROM customers WHERE business_id = ? AND is_active = 1');
    $existingStmt->execute([$businessId]);
    $byPhone = [];
    $byNameVillage = [];
    foreach ($existingStmt->fetchAll() as $existing) {
        $ePhone = sanitize_phone((string) ($existing['phone'] ?? ''));
        $eId = (int) $existing['id'];
        if ($ePhone !== '') {
            $byPhone[$ePhone] = $eId;
        }
        $nvKey = mb_strtolower(trim((string) $existing['name'])) . '|' . mb_strtolower(trim((string) ($existing['village'] ?? '')));
        $byNameVillage[$nvKey] = $eId;
    }

    $imported = 0;
    $updated = 0;
    $skipped = 0;
    $invalid = 0;

    try {
        $pdo->beginTransaction();

        foreach ($rows as $r) {
            $name = trim((string) ($r[$colMap['name']] ?? ''));
            $phone = sanitize_phone((string) ($r[$colMap['phone']] ?? ''));
            $village = trim((string) ($r[$colMap['village']] ?? ''));
            $notes = trim((string) ($r[$colMap['notes']] ?? ''));

            if ($name === '') {
                $invalid++;
                continue;
            }

            $nvKey = mb_strtolower($name) . '|' . mb_strtolower($village);
            $matchedId = null;
            if ($phone !== '' && isset($byPhone[$phone])) {
                $matchedId = $byPhone[$phone];
            } elseif ($phone === '' && isset($byNameVillage[$nvKey])) {
                $matchedId = $byNameVillage[$nvKey];
            }

            if ($matchedId !== null) {
                if ($updateExisting) {
                    customer_update($pdo, $businessId, $matchedId, [
                        'name' => $name,
                        'phone' => $phone,
                        'village' => $village,
                        'notes' => $notes,
                    ]);
                    $updated++;
                } else {
                    $skipped++;
                }
                continue;
            }

            $created = customer_create($pdo, $businessId, [
                'name' => $name,
                'phone' => $phone,
                'village' => $village,
                'notes' => $notes,
            ]);
            if ($created['ok'] && !empty($created['id'])) {
                $newId = (int) $created['id'];
                if ($phone !== '') {
                    $byPhone[$phone] = $newId;
                }
                $byNameVillage[$nvKey] = $newId;
                $imported++;
            } else {
                $invalid++;
            }
        }

        $pdo->commit();
        return [
            'ok' => true,
            'error' => null,
            'imported' => $imported,
            'updated' => $updated,
            'skipped' => $skipped,
            'invalid' => $invalid,
            'total_rows' => count($rows),
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [
            'ok' => false,
            'error' => 'CSV import failed: ' . $e->getMessage(),
            'imported' => 0,
            'updated' => 0,
            'skipped' => 0,
            'invalid' => 0,
            'total_rows' => count($rows),
        ];
    }
}
