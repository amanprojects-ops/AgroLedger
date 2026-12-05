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
