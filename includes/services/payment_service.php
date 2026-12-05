<?php
/**
 * AgroLedger - Payments, Due Recovery & Separate Advance Management Service
 * Tenant-isolated by business_id.
 */

declare(strict_types=1);

require_once __DIR__ . '/customer_service.php';

/**
 * List payment records for a business tenant.
 *
 * @param array{customer_id?:int,date_from?:string,date_to?:string,limit?:int} $filters
 * @return array<int, array<string, mixed>>
 */
function payment_list(PDO $pdo, int $businessId, array $filters = []): array
{
    $sql = 'SELECT p.id, p.customer_id, c.name AS customer_name, p.work_record_id,
                   p.payment_date, p.amount, p.payment_mode, p.note, p.created_at
            FROM payments p
            INNER JOIN customers c ON c.id = p.customer_id AND c.business_id = p.business_id
            WHERE p.business_id = ?';
    $params = [$businessId];

    if (!empty($filters['customer_id'])) {
        $sql .= ' AND p.customer_id = ?';
        $params[] = (int) $filters['customer_id'];
    }
    if (!empty($filters['date_from'])) {
        $sql .= ' AND p.payment_date >= ?';
        $params[] = (string) $filters['date_from'];
    }
    if (!empty($filters['date_to'])) {
        $sql .= ' AND p.payment_date <= ?';
        $params[] = (string) $filters['date_to'];
    }

    $sql .= ' ORDER BY p.payment_date DESC, p.id DESC';
    if (!empty($filters['limit'])) {
        $sql .= ' LIMIT ' . max(1, (int) $filters['limit']);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['customer_id'] = (int) $row['customer_id'];
        $row['work_record_id'] = $row['work_record_id'] !== null ? (int) $row['work_record_id'] : null;
        $row['amount'] = round((float) $row['amount'], 2);
    }

    return $rows;
}

/**
 * Record a normal payment / due recovery for a customer (separate from Advance).
 *
 * @param array{customer_id?:int,payment_date?:string,amount?:mixed,payment_mode?:string,note?:string} $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function payment_record(PDO $pdo, int $businessId, array $input): array
{
    $customerId = (int) ($input['customer_id'] ?? 0);
    $paymentDate = trim((string) ($input['payment_date'] ?? date('Y-m-d')));
    $amount = round((float) ($input['amount'] ?? 0), 2);
    $mode = (string) ($input['payment_mode'] ?? 'cash');
    $note = trim((string) ($input['note'] ?? ''));

    if (!in_array($mode, ['cash', 'upi', 'bank', 'other'], true)) {
        $mode = 'cash';
    }
    if (customer_find($pdo, $businessId, $customerId) === null) {
        return ['ok' => false, 'error' => 'कृपया सही ग्राहक चुनें।', 'id' => null];
    }
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'भुगतान राशि (Amount > 0) दर्ज करें।', 'id' => null];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO payments (business_id, customer_id, work_record_id, payment_date, amount, payment_mode, note)
         VALUES (?, ?, NULL, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $businessId,
        $customerId,
        $paymentDate,
        $amount,
        $mode,
        $note !== '' ? $note : 'Due recovery payment',
    ]);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Delete an unlinked recovery payment (spot payments linked to work_records are managed via work edit/delete).
 *
 * @return array{ok:bool,error:?string}
 */
function payment_delete(PDO $pdo, int $businessId, int $paymentId): array
{
    $stmt = $pdo->prepare('SELECT id, work_record_id FROM payments WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $paymentId]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['ok' => false, 'error' => 'Payment record not found.'];
    }
    if ($row['work_record_id'] !== null) {
        return ['ok' => false, 'error' => 'यह spot payment है—इसे Work History में उस काम को Edit करके बदलें।'];
    }

    $del = $pdo->prepare('DELETE FROM payments WHERE business_id = ? AND id = ?');
    $del->execute([$businessId, $paymentId]);
    return ['ok' => true, 'error' => null];
}

/**
 * List Advance entries for a business tenant.
 *
 * @return array<int, array<string, mixed>>
 */
function advance_list(PDO $pdo, int $businessId, int $customerId = 0): array
{
    $sql = 'SELECT a.id, a.customer_id, c.name AS customer_name, a.advance_date,
                   a.amount, a.adjusted_amount, a.note, a.created_at
            FROM advances a
            INNER JOIN customers c ON c.id = a.customer_id AND c.business_id = a.business_id
            WHERE a.business_id = ?';
    $params = [$businessId];

    if ($customerId > 0) {
        $sql .= ' AND a.customer_id = ?';
        $params[] = $customerId;
    }
    $sql .= ' ORDER BY a.advance_date DESC, a.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$row) {
        $row['id'] = (int) $row['id'];
        $row['customer_id'] = (int) $row['customer_id'];
        $row['amount'] = round((float) $row['amount'], 2);
        $row['adjusted_amount'] = round((float) $row['adjusted_amount'], 2);
        $row['remaining'] = round(max(0.0, $row['amount'] - $row['adjusted_amount']), 2);
    }

    return $rows;
}

/**
 * Record an Advance received from a customer (tracked separately from normal payments).
 *
 * @param array{customer_id?:int,advance_date?:string,amount?:mixed,note?:string} $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function advance_record(PDO $pdo, int $businessId, array $input): array
{
    $customerId = (int) ($input['customer_id'] ?? 0);
    $date = trim((string) ($input['advance_date'] ?? date('Y-m-d')));
    $amount = round((float) ($input['amount'] ?? 0), 2);
    $note = trim((string) ($input['note'] ?? ''));

    if (customer_find($pdo, $businessId, $customerId) === null) {
        return ['ok' => false, 'error' => 'कृपया सही ग्राहक चुनें।', 'id' => null];
    }
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Advance राशि (> 0) दर्ज करें।', 'id' => null];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO advances (business_id, customer_id, advance_date, amount, adjusted_amount, note)
         VALUES (?, ?, ?, ?, 0, ?)'
    );
    $stmt->execute([$businessId, $customerId, $date, $amount, $note !== '' ? $note : 'Advance received']);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Adjust a customer's available Advance balance against their Due amount atomically.
 *
 * @return array{ok:bool,error:?string,adjusted:float}
 */
function advance_adjust_against_due(PDO $pdo, int $businessId, int $customerId, float $requestedAmount, string $date = ''): array
{
    $customer = customer_find($pdo, $businessId, $customerId);
    if ($customer === null) {
        return ['ok' => false, 'error' => 'Customer not found.', 'adjusted' => 0.0];
    }

    $availableAdvance = (float) $customer['advance_balance'];
    $dueAmount = (float) $customer['due_amount'];
    $amount = round($requestedAmount, 2);

    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Adjust करने की राशि (> 0) दर्ज करें।', 'adjusted' => 0.0];
    }
    if ($amount > $availableAdvance) {
        return ['ok' => false, 'error' => 'उपलब्ध Advance राशि से अधिक adjust नहीं किया जा सकता।', 'adjusted' => 0.0];
    }
    if ($amount > $dueAmount) {
        return ['ok' => false, 'error' => 'बकाया (Due) राशि से अधिक Advance adjust करने की जरूरत नहीं है।', 'adjusted' => 0.0];
    }

    $adjustDate = $date !== '' ? $date : date('Y-m-d');

    try {
        $pdo->beginTransaction();

        // FIFO allocation across customer's unadjusted advances
        $advStmt = $pdo->prepare(
            'SELECT id, amount, adjusted_amount FROM advances
             WHERE business_id = ? AND customer_id = ? AND amount > adjusted_amount
             ORDER BY advance_date ASC, id ASC'
        );
        $advStmt->execute([$businessId, $customerId]);
        $remainingToAllocate = $amount;

        $updAdv = $pdo->prepare('UPDATE advances SET adjusted_amount = ? WHERE business_id = ? AND id = ?');
        foreach ($advStmt->fetchAll() as $adv) {
            if ($remainingToAllocate <= 0) {
                break;
            }
            $avail = round((float) $adv['amount'] - (float) $adv['adjusted_amount'], 2);
            $take = min($avail, $remainingToAllocate);
            $newAdj = round((float) $adv['adjusted_amount'] + $take, 2);
            $updAdv->execute([$newAdj, $businessId, (int) $adv['id']]);
            $remainingToAllocate = round($remainingToAllocate - $take, 2);
        }

        // Record corresponding payment entry for due reduction
        $payStmt = $pdo->prepare(
            'INSERT INTO payments (business_id, customer_id, work_record_id, payment_date, amount, payment_mode, note)
             VALUES (?, ?, NULL, ?, ?, ?, ?)'
        );
        $payStmt->execute([$businessId, $customerId, $adjustDate, $amount, 'other', 'Adjusted from Advance balance']);

        $pdo->commit();
        return ['ok' => true, 'error' => null, 'adjusted' => $amount];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Advance adjustment failed: ' . $e->getMessage(), 'adjusted' => 0.0];
    }
}

/**
 * Return all customers with outstanding due (> 0), sorted highest due first.
 *
 * @return array<int, array<string, mixed>>
 */
function due_list_customers(PDO $pdo, int $businessId): array
{
    $customers = customer_list_with_hisab($pdo, $businessId);
    $dueOnly = array_values(array_filter(
        $customers,
        static fn(array $c): bool => $c['due_amount'] > 0
    ));

    usort($dueOnly, static fn(array $a, array $b): int => $b['due_amount'] <=> $a['due_amount']);
    return $dueOnly;
}
