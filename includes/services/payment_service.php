<?php
/**
 * AgroLedger - Payments, Due Recovery & Separate Advance Management Service
 * Tenant-isolated by business_id.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_installer.php';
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
 * Update an unlinked normal recovery payment belonging to the business tenant.
 *
 * @param array{customer_id?:int,payment_date?:string,amount?:mixed,payment_mode?:string,note?:string} $input
 * @return array{ok:bool,error:?string}
 */
function payment_update(PDO $pdo, int $businessId, int $paymentId, array $input): array
{
    $stmt = $pdo->prepare('SELECT * FROM payments WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $paymentId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        return ['ok' => false, 'error' => 'Payment record not found.'];
    }
    if ($existing['work_record_id'] !== null) {
        return ['ok' => false, 'error' => 'यह spot payment है—इसे Work History में उस काम को Edit करके बदलें।'];
    }

    $customerId = isset($input['customer_id']) ? (int) $input['customer_id'] : (int) $existing['customer_id'];
    if (customer_find($pdo, $businessId, $customerId) === null) {
        return ['ok' => false, 'error' => 'कृपया सही ग्राहक चुनें।'];
    }

    $paymentDate = trim((string) ($input['payment_date'] ?? $existing['payment_date']));
    $amount = round((float) ($input['amount'] ?? $existing['amount']), 2);
    $mode = (string) ($input['payment_mode'] ?? $existing['payment_mode']);
    $note = trim((string) ($input['note'] ?? ($existing['note'] ?? '')));

    if (!in_array($mode, ['cash', 'upi', 'bank', 'other'], true)) {
        $mode = 'cash';
    }
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'भुगतान राशि (Amount > 0) दर्ज करें।'];
    }

    $upd = $pdo->prepare(
        'UPDATE payments SET customer_id = ?, payment_date = ?, amount = ?, payment_mode = ?, note = ?
         WHERE business_id = ? AND id = ?'
    );
    $upd->execute([
        $customerId,
        $paymentDate !== '' ? $paymentDate : (string) $existing['payment_date'],
        $amount,
        $mode,
        substr($note !== '' ? $note : 'Due recovery payment', 0, 255),
        $businessId,
        $paymentId,
    ]);

    return ['ok' => true, 'error' => null];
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
 * Update an unadjusted Advance entry belonging to the business tenant.
 *
 * @param array{customer_id?:int,advance_date?:string,amount?:mixed,note?:string} $input
 * @return array{ok:bool,error:?string}
 */
function advance_update(PDO $pdo, int $businessId, int $advanceId, array $input): array
{
    $stmt = $pdo->prepare('SELECT * FROM advances WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $advanceId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        return ['ok' => false, 'error' => 'Advance record not found.'];
    }
    if ((float) $existing['adjusted_amount'] > 0) {
        return ['ok' => false, 'error' => 'यह Advance आंशिक या पूर्ण रूप से adjust हो चुका है—इसे बदला नहीं जा सकता।'];
    }

    $customerId = isset($input['customer_id']) ? (int) $input['customer_id'] : (int) $existing['customer_id'];
    if (customer_find($pdo, $businessId, $customerId) === null) {
        return ['ok' => false, 'error' => 'कृपया सही ग्राहक चुनें।'];
    }

    $date = trim((string) ($input['advance_date'] ?? $existing['advance_date']));
    $amount = round((float) ($input['amount'] ?? $existing['amount']), 2);
    $note = trim((string) ($input['note'] ?? ($existing['note'] ?? '')));

    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'Advance राशि (> 0) दर्ज करें।'];
    }

    $upd = $pdo->prepare(
        'UPDATE advances SET customer_id = ?, advance_date = ?, amount = ?, note = ? WHERE business_id = ? AND id = ?'
    );
    $upd->execute([
        $customerId,
        $date !== '' ? $date : (string) $existing['advance_date'],
        $amount,
        substr($note !== '' ? $note : 'Advance received', 0, 255),
        $businessId,
        $advanceId,
    ]);

    return ['ok' => true, 'error' => null];
}

/**
 * Delete an unadjusted Advance entry belonging to the business tenant.
 *
 * @return array{ok:bool,error:?string}
 */
function advance_delete(PDO $pdo, int $businessId, int $advanceId): array
{
    $stmt = $pdo->prepare('SELECT id, adjusted_amount FROM advances WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $advanceId]);
    $row = $stmt->fetch();

    if (!$row) {
        return ['ok' => false, 'error' => 'Advance record not found.'];
    }
    if ((float) $row['adjusted_amount'] > 0) {
        return ['ok' => false, 'error' => 'यह Advance आंशिक या पूर्ण रूप से adjust हो चुका है—इसे सीधे हटाया नहीं जा सकता।'];
    }

    $del = $pdo->prepare('DELETE FROM advances WHERE business_id = ? AND id = ?');
    $del->execute([$businessId, $advanceId]);
    return ['ok' => true, 'error' => null];
}

/**
 * Allocate an advance amount FIFO inside an active DB transaction and log the adjustment payment.
 */
function _advance_allocate_fifo(PDO $pdo, int $businessId, int $customerId, float $amount, string $adjustDate, string $note): float
{
    $advStmt = $pdo->prepare(
        'SELECT id, amount, adjusted_amount FROM advances
         WHERE business_id = ? AND customer_id = ? AND amount > adjusted_amount
         ORDER BY advance_date ASC, id ASC'
    );
    $advStmt->execute([$businessId, $customerId]);
    $remainingToAllocate = round($amount, 2);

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

    $allocated = round($amount - $remainingToAllocate, 2);
    if ($allocated > 0) {
        $payStmt = $pdo->prepare(
            'INSERT INTO payments (business_id, customer_id, work_record_id, payment_date, amount, payment_mode, note)
             VALUES (?, ?, NULL, ?, ?, ?, ?)'
        );
        $payStmt->execute([$businessId, $customerId, $adjustDate, $allocated, 'other', $note]);
    }

    return $allocated;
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
        _advance_allocate_fifo($pdo, $businessId, $customerId, $amount, $adjustDate, 'Adjusted from Advance balance');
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
 * Directly settle a customer's outstanding Due balance atomically (with optional Advance auto-adjustment).
 *
 * @param array{payment_date?:string,payment_mode?:string,use_advance?:mixed,settle_amount?:mixed,note?:string,user_id?:int|null} $options
 * @return array{ok:bool,error:?string,settled_amount:float,advance_used:float,cash_paid:float,payment_id:?int}
 */
function payment_settle_customer_due(PDO $pdo, int $businessId, int $customerId, array $options = []): array
{
    $customer = customer_find($pdo, $businessId, $customerId);
    if ($customer === null) {
        return [
            'ok' => false,
            'error' => 'Customer not found.',
            'settled_amount' => 0.0,
            'advance_used' => 0.0,
            'cash_paid' => 0.0,
            'payment_id' => null,
        ];
    }

    $dueAmount = round((float) $customer['due_amount'], 2);
    if ($dueAmount <= 0) {
        return [
            'ok' => false,
            'error' => 'इस ग्राहक पर कोई बकाया (Due) शेष नहीं है।',
            'settled_amount' => 0.0,
            'advance_used' => 0.0,
            'cash_paid' => 0.0,
            'payment_id' => null,
        ];
    }

    $requestedAmount = isset($options['settle_amount']) && (float) $options['settle_amount'] > 0
        ? round((float) $options['settle_amount'], 2)
        : $dueAmount;

    if ($requestedAmount > $dueAmount) {
        return [
            'ok' => false,
            'error' => 'Settlement राशि कुल बकाया (Due) से अधिक नहीं हो सकती।',
            'settled_amount' => 0.0,
            'advance_used' => 0.0,
            'cash_paid' => 0.0,
            'payment_id' => null,
        ];
    }

    $paymentDate = trim((string) ($options['payment_date'] ?? date('Y-m-d')));
    if ($paymentDate === '') {
        $paymentDate = date('Y-m-d');
    }
    $mode = (string) ($options['payment_mode'] ?? 'cash');
    if (!in_array($mode, ['cash', 'upi', 'bank', 'other'], true)) {
        $mode = 'cash';
    }
    $useAdvance = !empty($options['use_advance']);
    $note = trim((string) ($options['note'] ?? ''));
    if ($note === '') {
        $note = 'Direct Full Settlement (Hisab Clear)';
    }

    try {
        $pdo->beginTransaction();

        $fresh = customer_find($pdo, $businessId, $customerId);
        $currentDue = $fresh ? round((float) $fresh['due_amount'], 2) : 0.0;
        $availAdvance = $fresh ? round((float) $fresh['advance_balance'], 2) : 0.0;

        if ($currentDue <= 0) {
            $pdo->rollBack();
            return [
                'ok' => false,
                'error' => 'इस ग्राहक पर कोई बकाया (Due) शेष नहीं है।',
                'settled_amount' => 0.0,
                'advance_used' => 0.0,
                'cash_paid' => 0.0,
                'payment_id' => null,
            ];
        }

        $targetAmount = min($currentDue, $requestedAmount);
        $advanceUsed = 0.0;
        if ($useAdvance && $availAdvance > 0) {
            $toAdjust = min($availAdvance, $targetAmount);
            $advanceUsed = _advance_allocate_fifo(
                $pdo,
                $businessId,
                $customerId,
                $toAdjust,
                $paymentDate,
                'Direct settle: Advance adjusted'
            );
        }

        $cashPaid = round(max(0.0, $targetAmount - $advanceUsed), 2);
        $paymentId = null;
        if ($cashPaid > 0) {
            $payStmt = $pdo->prepare(
                'INSERT INTO payments (business_id, customer_id, work_record_id, payment_date, amount, payment_mode, note)
                 VALUES (?, ?, NULL, ?, ?, ?, ?)'
            );
            $payStmt->execute([
                $businessId,
                $customerId,
                $paymentDate,
                $cashPaid,
                $mode,
                substr($note, 0, 255),
            ]);
            $paymentId = (int) $pdo->lastInsertId();
        }

        if ($targetAmount >= $currentDue && agro_table_exists($pdo, 'payment_links')) {
            $updLinks = $pdo->prepare(
                "UPDATE payment_links SET status = 'paid', paid_payment_id = ?, paid_at = ?
                 WHERE business_id = ? AND customer_id = ? AND status = 'active'"
            );
            $updLinks->execute([$paymentId, date('Y-m-d H:i:s'), $businessId, $customerId]);
        }

        $pdo->commit();
        record_audit_log(
            $pdo,
            $businessId,
            isset($options['user_id']) ? (int) $options['user_id'] : null,
            'customer_due_settled',
            "Customer #{$customerId} settled ₹{$targetAmount} (Adv: ₹{$advanceUsed}, Cash/UPI: ₹{$cashPaid})"
        );

        return [
            'ok' => true,
            'error' => null,
            'settled_amount' => $targetAmount,
            'advance_used' => $advanceUsed,
            'cash_paid' => $cashPaid,
            'payment_id' => $paymentId,
        ];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return [
            'ok' => false,
            'error' => 'Direct settlement failed: ' . $e->getMessage(),
            'settled_amount' => 0.0,
            'advance_used' => 0.0,
            'cash_paid' => 0.0,
            'payment_id' => null,
        ];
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
