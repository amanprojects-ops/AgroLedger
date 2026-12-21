<?php
/**
 * AgroLedger - Minimum Service Fee & Referral Commission Service (Tenant-Isolated)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_installer.php';
require_once dirname(__DIR__) . '/security.php';
require_once __DIR__ . '/settings_service.php';
require_once __DIR__ . '/customer_service.php';

/**
 * Return normalized Minimum Fee & Referral Commission settings for a business tenant.
 *
 * @return array{min_service_fee:float,min_referral_payout:float,default_commission_type:string,default_commission_value:float,referred_by_code:string}
 */
function referral_fee_settings(PDO $pdo, int $businessId): array
{
    $map = settings_get_map($pdo, $businessId);
    $commType = strtolower(trim((string) ($map['default_referral_commission_type'] ?? 'percent')));
    if (!in_array($commType, ['percent', 'fixed'], true)) {
        $commType = 'percent';
    }

    return [
        'min_service_fee' => max(0.0, round((float) ($map['min_service_fee'] ?? 0), 2)),
        'min_referral_payout' => max(0.0, round((float) ($map['min_referral_payout'] ?? 0), 2)),
        'default_commission_type' => $commType,
        'default_commission_value' => max(0.0, round((float) ($map['default_referral_commission_value'] ?? 5), 2)),
        'referred_by_code' => strtoupper(trim((string) ($map['referred_by_code'] ?? ''))),
    ];
}

/**
 * Save Minimum Fee & Referral Commission preferences for a business tenant.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string}
 */
function referral_save_fee_settings(PDO $pdo, int $businessId, array $input): array
{
    $minServiceFee = max(0.0, round((float) ($input['min_service_fee'] ?? 0), 2));
    $minPayout = max(0.0, round((float) ($input['min_referral_payout'] ?? 0), 2));
    $commType = strtolower(trim((string) ($input['default_referral_commission_type'] ?? ($input['default_commission_type'] ?? 'percent'))));
    if (!in_array($commType, ['percent', 'fixed'], true)) {
        $commType = 'percent';
    }
    $commVal = max(0.0, round((float) ($input['default_referral_commission_value'] ?? ($input['default_commission_value'] ?? 5)), 2));
    if ($commType === 'percent' && $commVal > 100.0) {
        return ['ok' => false, 'error' => 'Percent referral commission 100% से अधिक नहीं हो सकता।'];
    }

    settings_save_map($pdo, $businessId, [
        'min_service_fee' => (string) $minServiceFee,
        'min_referral_payout' => (string) $minPayout,
        'default_referral_commission_type' => $commType,
        'default_referral_commission_value' => (string) $commVal,
    ]);

    return ['ok' => true, 'error' => null];
}

/**
 * Generate a unique referral code for a partner inside the business tenant.
 */
function _referral_generate_code(PDO $pdo, int $businessId, string $name): string
{
    $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $name));
    $prefix = str_pad(substr($letters !== '' ? $letters : 'REF', 0, 4), 3, 'R');
    for ($i = 0; $i < 8; $i++) {
        $candidate = 'REF-' . $prefix . '-' . random_int(100, 999);
        $chk = $pdo->prepare('SELECT 1 FROM referral_partners WHERE business_id = ? AND referral_code = ? LIMIT 1');
        $chk->execute([$businessId, $candidate]);
        if (!$chk->fetchColumn()) {
            return $candidate;
        }
    }
    return 'REF-' . strtoupper(bin2hex(random_bytes(3)));
}

/**
 * List referral partners with aggregated commission totals.
 *
 * @return array<int, array<string, mixed>>
 */
function referral_partner_list(PDO $pdo, int $businessId, string $search = '', bool $onlyActive = false): array
{
    if (!agro_table_exists($pdo, 'referral_partners')) {
        return [];
    }

    $sql = "SELECT p.*,
                   (SELECT COUNT(*) FROM referral_commissions rc WHERE rc.business_id = p.business_id AND rc.partner_id = p.id AND rc.status != 'cancelled') AS referral_count,
                   COALESCE((SELECT SUM(rc.commission_amount) FROM referral_commissions rc WHERE rc.business_id = p.business_id AND rc.partner_id = p.id AND rc.status != 'cancelled'), 0) AS total_earned,
                   COALESCE((SELECT SUM(rc.commission_amount) FROM referral_commissions rc WHERE rc.business_id = p.business_id AND rc.partner_id = p.id AND rc.status = 'paid'), 0) AS paid_amount,
                   COALESCE((SELECT SUM(rc.commission_amount) FROM referral_commissions rc WHERE rc.business_id = p.business_id AND rc.partner_id = p.id AND rc.status = 'pending'), 0) AS pending_amount
            FROM referral_partners p
            WHERE p.business_id = ?";
    $params = [$businessId];

    if ($onlyActive) {
        $sql .= ' AND p.is_active = 1';
    }
    $search = trim($search);
    if ($search !== '') {
        $sql .= ' AND (p.name LIKE ? OR p.phone LIKE ? OR p.referral_code LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= ' ORDER BY p.is_active DESC, p.name ASC, p.id DESC';

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['business_id'] = (int) $r['business_id'];
        $r['commission_rate'] = round((float) $r['commission_rate'], 2);
        $r['is_active'] = (int) $r['is_active'];
        $r['referral_count'] = (int) $r['referral_count'];
        $r['total_earned'] = round((float) $r['total_earned'], 2);
        $r['paid_amount'] = round((float) $r['paid_amount'], 2);
        $r['pending_amount'] = round((float) $r['pending_amount'], 2);
    }
    return $rows;
}

/**
 * Find a single referral partner belonging to the business tenant.
 *
 * @return array<string, mixed>|null
 */
function referral_partner_find(PDO $pdo, int $businessId, int $partnerId): ?array
{
    if (!agro_table_exists($pdo, 'referral_partners') || $partnerId <= 0) {
        return null;
    }
    $stmt = $pdo->prepare('SELECT * FROM referral_partners WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $partnerId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    $row['business_id'] = (int) $row['business_id'];
    $row['commission_rate'] = round((float) $row['commission_rate'], 2);
    $row['is_active'] = (int) $row['is_active'];
    return $row;
}

/**
 * Create a new referral partner.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function referral_partner_create(PDO $pdo, int $businessId, array $input): array
{
    if (!agro_table_exists($pdo, 'referral_partners')) {
        return ['ok' => false, 'error' => 'Referral tables unavailable.', 'id' => null];
    }

    $name = trim((string) ($input['name'] ?? ''));
    $phone = sanitize_phone((string) ($input['phone'] ?? ''));
    $rawCode = strtoupper(trim((string) ($input['referral_code'] ?? '')));
    $code = preg_replace('/[^A-Z0-9_\-]/', '', $rawCode);
    if (!is_string($code) || $code === '') {
        $code = _referral_generate_code($pdo, $businessId, $name);
    }

    $commType = strtolower(trim((string) ($input['commission_type'] ?? 'percent')));
    if (!in_array($commType, ['percent', 'fixed'], true)) {
        $commType = 'percent';
    }
    $rate = max(0.0, round((float) ($input['commission_rate'] ?? 5.0), 2));
    $notes = trim((string) ($input['notes'] ?? ''));

    if ($name === '') {
        return ['ok' => false, 'error' => 'Referral Partner का नाम जरूरी है।', 'id' => null];
    }
    if ($commType === 'percent' && $rate > 100.0) {
        return ['ok' => false, 'error' => 'Percent commission 100% से अधिक नहीं हो सकता।', 'id' => null];
    }

    $dup = $pdo->prepare('SELECT 1 FROM referral_partners WHERE business_id = ? AND referral_code = ? LIMIT 1');
    $dup->execute([$businessId, $code]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => "Referral Code '{$code}' पहले से मौजूद है।", 'id' => null];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO referral_partners (business_id, name, phone, referral_code, commission_type, commission_rate, notes, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, 1)'
    );
    $stmt->execute([
        $businessId,
        substr($name, 0, 120),
        $phone !== '' ? $phone : null,
        substr($code, 0, 40),
        $commType,
        $rate,
        $notes !== '' ? $notes : null,
    ]);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Update an existing referral partner belonging to the business tenant.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string}
 */
function referral_partner_update(PDO $pdo, int $businessId, int $partnerId, array $input): array
{
    $existing = referral_partner_find($pdo, $businessId, $partnerId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Referral partner not found.'];
    }

    $name = trim((string) ($input['name'] ?? $existing['name']));
    $phone = array_key_exists('phone', $input) ? sanitize_phone((string) $input['phone']) : (string) ($existing['phone'] ?? '');
    $rawCode = strtoupper(trim((string) ($input['referral_code'] ?? $existing['referral_code'])));
    $code = preg_replace('/[^A-Z0-9_\-]/', '', $rawCode);
    if (!is_string($code) || $code === '') {
        $code = (string) $existing['referral_code'];
    }
    $commType = strtolower(trim((string) ($input['commission_type'] ?? $existing['commission_type'])));
    if (!in_array($commType, ['percent', 'fixed'], true)) {
        $commType = 'percent';
    }
    $rate = isset($input['commission_rate']) ? max(0.0, round((float) $input['commission_rate'], 2)) : (float) $existing['commission_rate'];
    $notes = array_key_exists('notes', $input) ? trim((string) $input['notes']) : (string) ($existing['notes'] ?? '');
    $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : (int) $existing['is_active'];

    if ($name === '') {
        return ['ok' => false, 'error' => 'Partner का नाम खाली नहीं हो सकता।'];
    }
    if ($commType === 'percent' && $rate > 100.0) {
        return ['ok' => false, 'error' => 'Percent commission 100% से अधिक नहीं हो सकता।'];
    }

    $dup = $pdo->prepare('SELECT 1 FROM referral_partners WHERE business_id = ? AND referral_code = ? AND id != ? LIMIT 1');
    $dup->execute([$businessId, $code, $partnerId]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => "Referral Code '{$code}' पहले से उपयोग में है।"];
    }

    $stmt = $pdo->prepare(
        'UPDATE referral_partners
         SET name = ?, phone = ?, referral_code = ?, commission_type = ?, commission_rate = ?, notes = ?, is_active = ?
         WHERE business_id = ? AND id = ?'
    );
    $stmt->execute([
        substr($name, 0, 120),
        $phone !== '' ? $phone : null,
        substr($code, 0, 40),
        $commType,
        $rate,
        $notes !== '' ? $notes : null,
        $isActive,
        $businessId,
        $partnerId,
    ]);

    return ['ok' => true, 'error' => null];
}

/**
 * Delete or archive a referral partner (archives if commission history exists).
 *
 * @return array{ok:bool,error:?string,archived:bool}
 */
function referral_partner_delete(PDO $pdo, int $businessId, int $partnerId): array
{
    if (referral_partner_find($pdo, $businessId, $partnerId) === null) {
        return ['ok' => false, 'error' => 'Referral partner not found.', 'archived' => false];
    }

    $cntStmt = $pdo->prepare('SELECT COUNT(*) FROM referral_commissions WHERE business_id = ? AND partner_id = ?');
    $cntStmt->execute([$businessId, $partnerId]);
    if ((int) $cntStmt->fetchColumn() > 0) {
        $pdo->prepare('UPDATE referral_partners SET is_active = 0 WHERE business_id = ? AND id = ?')->execute([$businessId, $partnerId]);
        return ['ok' => true, 'error' => null, 'archived' => true];
    }

    $pdo->prepare('DELETE FROM referral_partners WHERE business_id = ? AND id = ?')->execute([$businessId, $partnerId]);
    return ['ok' => true, 'error' => null, 'archived' => false];
}

/**
 * List referral commission entries with optional partner/status filter.
 *
 * @param array{partner_id?:int,status?:string,limit?:int} $filters
 * @return array<int, array<string, mixed>>
 */
function referral_commission_list(PDO $pdo, int $businessId, array $filters = []): array
{
    if (!agro_table_exists($pdo, 'referral_commissions')) {
        return [];
    }

    $sql = 'SELECT rc.*, rp.name AS partner_name, rp.referral_code, rp.commission_type,
                   c.name AS customer_name
            FROM referral_commissions rc
            INNER JOIN referral_partners rp ON rp.id = rc.partner_id AND rp.business_id = rc.business_id
            LEFT JOIN customers c ON c.id = rc.customer_id AND c.business_id = rc.business_id
            WHERE rc.business_id = ?';
    $params = [$businessId];

    if (!empty($filters['partner_id'])) {
        $sql .= ' AND rc.partner_id = ?';
        $params[] = (int) $filters['partner_id'];
    }
    if (!empty($filters['status']) && in_array((string) $filters['status'], ['pending', 'paid', 'cancelled'], true)) {
        $sql .= ' AND rc.status = ?';
        $params[] = (string) $filters['status'];
    }
    $sql .= ' ORDER BY rc.commission_date DESC, rc.id DESC';
    if (!empty($filters['limit'])) {
        $sql .= ' LIMIT ' . max(1, (int) $filters['limit']);
    }

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $rows = $stmt->fetchAll();

    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['partner_id'] = (int) $r['partner_id'];
        $r['customer_id'] = $r['customer_id'] !== null ? (int) $r['customer_id'] : null;
        $r['work_record_id'] = $r['work_record_id'] !== null ? (int) $r['work_record_id'] : null;
        $r['base_amount'] = round((float) $r['base_amount'], 2);
        $r['min_fee_applied'] = round((float) $r['min_fee_applied'], 2);
        $r['commission_rate'] = round((float) $r['commission_rate'], 2);
        $r['commission_amount'] = round((float) $r['commission_amount'], 2);
    }
    return $rows;
}

/**
 * Create a referral commission record, applying minimum service fee & partner commission rules.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,id:?int,commission_amount:float}
 */
function referral_commission_create(PDO $pdo, int $businessId, array $input): array
{
    if (!agro_table_exists($pdo, 'referral_commissions')) {
        return ['ok' => false, 'error' => 'Referral commissions table unavailable.', 'id' => null, 'commission_amount' => 0.0];
    }

    $partnerId = (int) ($input['partner_id'] ?? 0);
    $partner = referral_partner_find($pdo, $businessId, $partnerId);
    if ($partner === null) {
        return ['ok' => false, 'error' => 'कृपया सही Referral Partner चुनें।', 'id' => null, 'commission_amount' => 0.0];
    }

    $customerId = !empty($input['customer_id']) ? (int) $input['customer_id'] : null;
    if ($customerId !== null && customer_find($pdo, $businessId, $customerId) === null) {
        $customerId = null;
    }
    $workRecordId = !empty($input['work_record_id']) ? (int) $input['work_record_id'] : null;

    $feeCfg = referral_fee_settings($pdo, $businessId);
    $minServiceFee = (float) $feeCfg['min_service_fee'];
    $rawBase = max(0.0, round((float) ($input['base_amount'] ?? 0), 2));
    $effectiveBase = ($minServiceFee > 0 && $rawBase > 0 && $rawBase < $minServiceFee) ? $minServiceFee : $rawBase;
    $minApplied = ($effectiveBase > $rawBase) ? $minServiceFee : 0.0;

    $commType = (string) ($partner['commission_type'] ?? $feeCfg['default_commission_type']);
    $rate = isset($input['commission_rate']) && $input['commission_rate'] !== ''
        ? max(0.0, round((float) $input['commission_rate'], 2))
        : (float) $partner['commission_rate'];

    if (isset($input['commission_amount']) && $input['commission_amount'] !== '' && (float) $input['commission_amount'] > 0) {
        $commAmount = round((float) $input['commission_amount'], 2);
    } elseif ($commType === 'fixed') {
        $commAmount = round($rate, 2);
    } else {
        $commAmount = round(($effectiveBase * $rate) / 100.0, 2);
    }

    if ($commAmount <= 0) {
        return ['ok' => false, 'error' => 'कमीशन राशि (> 0) होनी चाहिए। Base Amount या Commission दर्ज करें।', 'id' => null, 'commission_amount' => 0.0];
    }

    $date = trim((string) ($input['commission_date'] ?? date('Y-m-d')));
    if ($date === '') {
        $date = date('Y-m-d');
    }
    $note = trim((string) ($input['note'] ?? ''));

    $stmt = $pdo->prepare(
        'INSERT INTO referral_commissions
         (business_id, partner_id, customer_id, work_record_id, commission_date, base_amount, min_fee_applied, commission_rate, commission_amount, status, note)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $businessId,
        $partnerId,
        $customerId,
        $workRecordId,
        $date,
        $effectiveBase,
        $minApplied,
        $rate,
        $commAmount,
        'pending',
        substr($note !== '' ? $note : 'Referral commission', 0, 255),
    ]);

    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId(), 'commission_amount' => $commAmount];
}

/**
 * Update a pending referral commission entry.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string}
 */
function referral_commission_update(PDO $pdo, int $businessId, int $commId, array $input): array
{
    $stmt = $pdo->prepare('SELECT * FROM referral_commissions WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $commId]);
    $existing = $stmt->fetch();
    if (!$existing) {
        return ['ok' => false, 'error' => 'Commission record not found.'];
    }
    if ((string) $existing['status'] === 'paid') {
        return ['ok' => false, 'error' => 'Paid हो चुके commission को बदला नहीं जा सकता।'];
    }

    $partnerId = isset($input['partner_id']) ? (int) $input['partner_id'] : (int) $existing['partner_id'];
    if (referral_partner_find($pdo, $businessId, $partnerId) === null) {
        return ['ok' => false, 'error' => 'Invalid referral partner.'];
    }
    $date = trim((string) ($input['commission_date'] ?? $existing['commission_date']));
    $baseAmount = isset($input['base_amount']) ? max(0.0, round((float) $input['base_amount'], 2)) : (float) $existing['base_amount'];
    $rate = isset($input['commission_rate']) ? max(0.0, round((float) $input['commission_rate'], 2)) : (float) $existing['commission_rate'];
    $commAmt = isset($input['commission_amount']) && (float) $input['commission_amount'] > 0
        ? round((float) $input['commission_amount'], 2)
        : (float) $existing['commission_amount'];
    $note = array_key_exists('note', $input) ? trim((string) $input['note']) : (string) ($existing['note'] ?? '');

    if ($commAmt <= 0) {
        return ['ok' => false, 'error' => 'कमीशन राशि (> 0) जरूरी है।'];
    }

    $upd = $pdo->prepare(
        'UPDATE referral_commissions
         SET partner_id = ?, commission_date = ?, base_amount = ?, commission_rate = ?, commission_amount = ?, note = ?
         WHERE business_id = ? AND id = ?'
    );
    $upd->execute([$partnerId, $date, $baseAmount, $rate, $commAmt, substr($note, 0, 255), $businessId, $commId]);
    return ['ok' => true, 'error' => null];
}

/**
 * Mark a single pending commission as paid (enforces min_referral_payout threshold if configured).
 *
 * @return array{ok:bool,error:?string}
 */
function referral_commission_mark_paid(
    PDO $pdo,
    int $businessId,
    int $commId,
    string $paidDate = '',
    string $paymentMode = 'cash',
    string $note = ''
): array {
    $stmt = $pdo->prepare('SELECT * FROM referral_commissions WHERE business_id = ? AND id = ? LIMIT 1');
    $stmt->execute([$businessId, $commId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'Commission record not found.'];
    }
    if ((string) $row['status'] !== 'pending') {
        return ['ok' => false, 'error' => 'केवल Pending commission ही Paid चिह्नित किया जा सकता है।'];
    }

    $feeCfg = referral_fee_settings($pdo, $businessId);
    $minPayout = (float) $feeCfg['min_referral_payout'];
    $amt = round((float) $row['commission_amount'], 2);
    if ($minPayout > 0 && $amt < $minPayout) {
        return [
            'ok' => false,
            'error' => sprintf('Minimum payout सीमा ₹%.2f है। इस entry (₹%.2f) के बजाय कुल बकाया Settle Payout से भुगतान करें।', $minPayout, $amt),
        ];
    }

    $mode = in_array($paymentMode, ['cash', 'upi', 'bank', 'other'], true) ? $paymentMode : 'cash';
    $date = trim($paidDate) !== '' ? trim($paidDate) : date('Y-m-d');
    $finalNote = trim($note) !== '' ? trim($note) : (string) ($row['note'] ?? '');

    $upd = $pdo->prepare(
        "UPDATE referral_commissions SET status = 'paid', paid_date = ?, payment_mode = ?, note = ? WHERE business_id = ? AND id = ?"
    );
    $upd->execute([$date, $mode, substr($finalNote, 0, 255), $businessId, $commId]);
    return ['ok' => true, 'error' => null];
}

/**
 * Settle all pending commissions for a referral partner (validates min_referral_payout threshold).
 *
 * @return array{ok:bool,error:?string,settled_amount:float,settled_count:int}
 */
function referral_commission_settle_partner(
    PDO $pdo,
    int $businessId,
    int $partnerId,
    string $paidDate = '',
    string $paymentMode = 'cash',
    string $note = ''
): array {
    $partner = referral_partner_find($pdo, $businessId, $partnerId);
    if ($partner === null) {
        return ['ok' => false, 'error' => 'Referral partner not found.', 'settled_amount' => 0.0, 'settled_count' => 0];
    }

    $sumStmt = $pdo->prepare(
        "SELECT COUNT(*) AS cnt, COALESCE(SUM(commission_amount), 0) AS total
         FROM referral_commissions WHERE business_id = ? AND partner_id = ? AND status = 'pending'"
    );
    $sumStmt->execute([$businessId, $partnerId]);
    $agg = $sumStmt->fetch() ?: [];
    $cnt = (int) ($agg['cnt'] ?? 0);
    $total = round((float) ($agg['total'] ?? 0), 2);

    if ($cnt <= 0 || $total <= 0) {
        return ['ok' => false, 'error' => 'इस partner का कोई Pending commission नहीं है।', 'settled_amount' => 0.0, 'settled_count' => 0];
    }

    $feeCfg = referral_fee_settings($pdo, $businessId);
    $minPayout = (float) $feeCfg['min_referral_payout'];
    if ($minPayout > 0 && $total < $minPayout) {
        return [
            'ok' => false,
            'error' => sprintf('Minimum payout सीमा ₹%.2f है, जबकि उपलब्ध pending राशि ₹%.2f है।', $minPayout, $total),
            'settled_amount' => 0.0,
            'settled_count' => 0,
        ];
    }

    $mode = in_array($paymentMode, ['cash', 'upi', 'bank', 'other'], true) ? $paymentMode : 'cash';
    $date = trim($paidDate) !== '' ? trim($paidDate) : date('Y-m-d');

    $upd = $pdo->prepare(
        "UPDATE referral_commissions
         SET status = 'paid', paid_date = ?, payment_mode = ?
         WHERE business_id = ? AND partner_id = ? AND status = 'pending'"
    );
    $upd->execute([$date, $mode, $businessId, $partnerId]);

    record_audit_log($pdo, $businessId, null, 'referral_payout_settled', "Partner #{$partnerId} settled ₹{$total}");
    return ['ok' => true, 'error' => null, 'settled_amount' => $total, 'settled_count' => $cnt];
}

/**
 * Delete a referral commission record.
 *
 * @return array{ok:bool,error:?string}
 */
function referral_commission_delete(PDO $pdo, int $businessId, int $commId): array
{
    $stmt = $pdo->prepare('DELETE FROM referral_commissions WHERE business_id = ? AND id = ?');
    $stmt->execute([$businessId, $commId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Commission record not found.'];
    }
    return ['ok' => true, 'error' => null];
}

/**
 * Summary KPIs for Minimum Fee & Referral Commission dashboard.
 *
 * @return array<string, mixed>
 */
function referral_summary(PDO $pdo, int $businessId): array
{
    $cfg = referral_fee_settings($pdo, $businessId);
    $partners = referral_partner_list($pdo, $businessId);

    $totalEarned = 0.0;
    $totalPaid = 0.0;
    $totalPending = 0.0;
    $activePartners = 0;

    foreach ($partners as $p) {
        if ($p['is_active'] === 1) {
            $activePartners++;
        }
        $totalEarned += (float) $p['total_earned'];
        $totalPaid += (float) $p['paid_amount'];
        $totalPending += (float) $p['pending_amount'];
    }

    return [
        'active_partners' => $activePartners,
        'total_partners' => count($partners),
        'total_earned' => round($totalEarned, 2),
        'total_paid' => round($totalPaid, 2),
        'total_pending' => round($totalPending, 2),
        'min_service_fee' => $cfg['min_service_fee'],
        'min_referral_payout' => $cfg['min_referral_payout'],
        'default_commission_type' => $cfg['default_commission_type'],
        'default_commission_value' => $cfg['default_commission_value'],
    ];
}
