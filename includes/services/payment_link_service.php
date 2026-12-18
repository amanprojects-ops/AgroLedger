<?php
/**
 * AgroLedger - NPCI UPI Payment Link & QR Code Service (Tenant-Isolated)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_installer.php';
require_once dirname(__DIR__) . '/helpers.php';
require_once dirname(__DIR__) . '/security.php';
require_once __DIR__ . '/customer_service.php';
require_once __DIR__ . '/settings_service.php';

/**
 * Validate standard UPI VPA format (e.g. name@okaxis, 9800000001@ybl).
 */
function payment_link_is_valid_upi(string $upiId): bool
{
    $clean = trim($upiId);
    return (bool) preg_match('/^[A-Za-z0-9._\-]{2,64}@[A-Za-z0-9.\-]{2,64}$/', $clean);
}

/**
 * Build an NPCI-compliant upi://pay deep-link URI (RFC 3986 %20 encoding, never '+' signs).
 */
function payment_link_build_upi_uri(
    string $upiId,
    string $payeeName,
    float $amount,
    string $note = '',
    string $txnRef = '',
    string $merchantCode = ''
): string {
    $cleanUpi = trim($upiId);
    $cleanName = trim(preg_replace('/\s+/', ' ', $payeeName) ?? '') ?: 'AgroLedger';
    $cleanName = substr($cleanName, 0, 60);

    $params = [
        'pa' => $cleanUpi,
        'pn' => $cleanName,
    ];

    if ($amount > 0) {
        $params['am'] = number_format(round($amount, 2), 2, '.', '');
        $params['cu'] = 'INR';
    }

    $cleanNote = trim(preg_replace('/\s+/', ' ', $note) ?? '');
    if ($cleanNote !== '') {
        $params['tn'] = mb_substr($cleanNote, 0, 50, 'UTF-8');
    }

    if (trim($merchantCode) !== '') {
        $params['mc'] = preg_replace('/[^0-9]/', '', $merchantCode);
    }
    if (trim($txnRef) !== '') {
        $params['tr'] = preg_replace('/[^A-Za-z0-9\-_]/', '', $txnRef);
    }

    // PHP_QUERY_RFC3986 guarantees spaces become %20 (preventing '+' display bugs in GPay/PhonePe).
    return 'upi://pay?' . http_build_query($params, '', '&', PHP_QUERY_RFC3986);
}

/**
 * Resolve absolute base URL for shareable pay.php links.
 */
function payment_link_resolve_base_url(string $configuredBaseUrl = ''): string
{
    $custom = trim($configuredBaseUrl);
    if ($custom !== '') {
        return rtrim($custom, '/');
    }

    $rawHost = (string) (!empty($_SERVER['HTTP_HOST']) ? $_SERVER['HTTP_HOST'] : ($_SERVER['HTTP_X_FORWARDED_HOST'] ?? 'localhost'));
    $host = trim(explode(',', $rawHost)[0]) ?: 'localhost';
    $scheme = agro_is_https() ? 'https' : 'http';

    $script = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? '/AgroLedger/index.php'));
    $dir = str_replace('\\', '/', dirname($script));
    $dir = preg_replace('#/api/v1(?:/.*)?$#', '', $dir) ?? $dir;
    $dir = rtrim($dir, '/');

    return "{$scheme}://{$host}{$dir}";
}

/**
 * Build public shareable checkout URL for a payment link token.
 */
function payment_link_public_url(string $token, string $configuredBaseUrl = ''): string
{
    return payment_link_resolve_base_url($configuredBaseUrl) . '/pay.php?token=' . rawurlencode($token);
}

/**
 * Build WhatsApp share link with pre-filled payment reminder message.
 */
function payment_link_whatsapp_url(
    ?string $phone,
    string $customerName,
    string $businessName,
    float $amount,
    string $payUrl,
    string $note = ''
): string {
    $amtText = '₹' . number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2, '.', ',');
    $msg = "नमस्ते {$customerName} जी,\n"
        . "{$businessName} की तरफ से आपका बकाया/भुगतान {$amtText} है।\n";
    if (trim($note) !== '') {
        $msg .= "विवरण: " . trim($note) . "\n";
    }
    $msg .= "नीचे दिए गए लिंक पर क्लिक करके PhonePe / GPay / Paytm से आसानी से भुगतान करें:\n{$payUrl}";

    $digits = sanitize_phone((string) ($phone ?? ''));
    $waNumber = strlen($digits) === 10 ? ('91' . $digits) : $digits;
    $base = $waNumber !== '' ? "https://wa.me/{$waNumber}" : 'https://wa.me/';
    return $base . '?text=' . rawurlencode($msg);
}

/**
 * Create and persist a shareable UPI payment link & QR payload.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,link?:array<string,mixed>}
 */
function payment_link_create(PDO $pdo, int $businessId, array $input): array
{
    if (!agro_table_exists($pdo, 'payment_links')) {
        return ['ok' => false, 'error' => 'Payment links table unavailable. Please run schema upgrade.', 'link' => null];
    }

    $customerId = (int) ($input['customer_id'] ?? 0);
    $customer = customer_find($pdo, $businessId, $customerId);
    if ($customer === null) {
        return ['ok' => false, 'error' => 'कृपया सही ग्राहक चुनें।'];
    }

    $amount = round((float) ($input['amount'] ?? 0), 2);
    if ($amount <= 0) {
        return ['ok' => false, 'error' => 'भुगतान राशि (Amount > 0) दर्ज करें।'];
    }

    $workRecordId = !empty($input['work_record_id']) ? (int) $input['work_record_id'] : null;
    if ($workRecordId !== null) {
        $wChk = $pdo->prepare('SELECT id FROM work_records WHERE business_id = ? AND id = ? LIMIT 1');
        $wChk->execute([$businessId, $workRecordId]);
        if (!$wChk->fetchColumn()) {
            $workRecordId = null;
        }
    }

    $settings = settings_get_map($pdo, $businessId);
    $profile = settings_get_business_profile($pdo, $businessId);

    $upiId = trim((string) ($input['upi_id'] ?? ($settings['upi_id'] ?? '')));
    if ($upiId === '' || !payment_link_is_valid_upi($upiId)) {
        return [
            'ok' => false,
            'error' => 'कृपया सही UPI ID दर्ज करें (जैसे: 9800000001@ybl या name@okaxis)।',
        ];
    }

    $payeeName = trim((string) ($input['payee_name'] ?? ($settings['upi_payee_name'] ?? ($profile['name'] ?? 'AgroLedger'))));
    if ($payeeName === '') {
        $payeeName = 'AgroLedger';
    }

    if (!empty($input['save_upi_to_settings'])) {
        settings_save_map($pdo, $businessId, [
            'upi_id' => $upiId,
            'upi_payee_name' => $payeeName,
        ]);
    }

    $note = trim((string) ($input['note'] ?? ''));
    if ($note === '') {
        $note = 'AgroLedger Payment - ' . (string) $customer['name'];
    }

    $token = bin2hex(random_bytes(16));
    $includeTr = ($settings['upi_include_tr'] ?? '0') === '1';
    $txnRef = $includeTr ? ('AGRO' . strtoupper(substr($token, 0, 12))) : '';
    $merchantCode = trim((string) ($settings['upi_merchant_code'] ?? ''));

    $upiUri = payment_link_build_upi_uri($upiId, $payeeName, $amount, $note, $txnRef, $merchantCode);

    $stmt = $pdo->prepare(
        'INSERT INTO payment_links (business_id, customer_id, work_record_id, token, amount, upi_id, payee_name, note, upi_uri, status)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $businessId,
        $customerId,
        $workRecordId,
        $token,
        $amount,
        $upiId,
        substr($payeeName, 0, 150),
        substr($note, 0, 255),
        $upiUri,
        'active',
    ]);

    $id = (int) $pdo->lastInsertId();
    $link = payment_link_find($pdo, $businessId, $id);
    return ['ok' => true, 'error' => null, 'link' => $link];
}

/**
 * Hydrate computed URLs onto a payment link row.
 *
 * @param array<string, mixed> $row
 * @return array<string, mixed>
 */
function _payment_link_hydrate(array $row, string $configuredBaseUrl = '', string $businessName = ''): array
{
    $row['id'] = (int) $row['id'];
    $row['business_id'] = (int) $row['business_id'];
    $row['customer_id'] = (int) $row['customer_id'];
    $row['work_record_id'] = $row['work_record_id'] !== null ? (int) $row['work_record_id'] : null;
    $row['amount'] = round((float) $row['amount'], 2);

    $payUrl = payment_link_public_url((string) $row['token'], $configuredBaseUrl);
    $row['pay_url'] = $payUrl;
    $bizLabel = $businessName !== '' ? $businessName : (string) ($row['business_name'] ?? $row['payee_name']);
    $row['whatsapp_url'] = payment_link_whatsapp_url(
        $row['customer_phone'] ?? null,
        (string) ($row['customer_name'] ?? 'Customer'),
        $bizLabel,
        $row['amount'],
        $payUrl,
        (string) ($row['note'] ?? '')
    );
    return $row;
}

/**
 * Find a payment link by ID within the tenant.
 *
 * @return array<string, mixed>|null
 */
function payment_link_find(PDO $pdo, int $businessId, int $linkId): ?array
{
    if (!agro_table_exists($pdo, 'payment_links')) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT l.*, c.name AS customer_name, c.phone AS customer_phone, b.name AS business_name
         FROM payment_links l
         INNER JOIN customers c ON c.id = l.customer_id AND c.business_id = l.business_id
         INNER JOIN businesses b ON b.id = l.business_id
         WHERE l.business_id = ? AND l.id = ?
         LIMIT 1'
    );
    $stmt->execute([$businessId, $linkId]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $settings = settings_get_map($pdo, $businessId);
    return _payment_link_hydrate($row, $settings['public_base_url'] ?? '', (string) $row['business_name']);
}

/**
 * Public lookup by cryptographic token for pay.php checkout page.
 *
 * @return array<string, mixed>|null
 */
function payment_link_find_by_token(PDO $pdo, string $token): ?array
{
    if (!agro_table_exists($pdo, 'payment_links')) {
        return null;
    }
    $cleanToken = trim($token);
    if (!preg_match('/^[A-Fa-f0-9]{16,64}$/', $cleanToken)) {
        return null;
    }

    $stmt = $pdo->prepare(
        'SELECT l.*, c.name AS customer_name, c.phone AS customer_phone,
                b.name AS business_name, b.business_code, b.district, b.phone AS business_phone
         FROM payment_links l
         INNER JOIN customers c ON c.id = l.customer_id AND c.business_id = l.business_id
         INNER JOIN businesses b ON b.id = l.business_id
         WHERE l.token = ?
         LIMIT 1'
    );
    $stmt->execute([$cleanToken]);
    $row = $stmt->fetch();
    if (!$row) {
        return null;
    }

    $row['id'] = (int) $row['id'];
    $row['business_id'] = (int) $row['business_id'];
    $row['customer_id'] = (int) $row['customer_id'];
    $row['amount'] = round((float) $row['amount'], 2);
    return $row;
}

/**
 * List payment links for a business tenant.
 *
 * @return array<int, array<string, mixed>>
 */
function payment_link_list(PDO $pdo, int $businessId, int $customerId = 0, int $limit = 30): array
{
    if (!agro_table_exists($pdo, 'payment_links')) {
        return [];
    }

    $sql = 'SELECT l.*, c.name AS customer_name, c.phone AS customer_phone, b.name AS business_name
            FROM payment_links l
            INNER JOIN customers c ON c.id = l.customer_id AND c.business_id = l.business_id
            INNER JOIN businesses b ON b.id = l.business_id
            WHERE l.business_id = ?';
    $params = [$businessId];

    if ($customerId > 0) {
        $sql .= ' AND l.customer_id = ?';
        $params[] = $customerId;
    }
    $sql .= ' ORDER BY l.id DESC LIMIT ' . max(1, $limit);

    $stmt = $pdo->prepare($sql);
    $stmt->execute($params);
    $settings = settings_get_map($pdo, $businessId);
    $baseUrl = $settings['public_base_url'] ?? '';

    $rows = $stmt->fetchAll();
    foreach ($rows as &$row) {
        $row = _payment_link_hydrate($row, $baseUrl, (string) $row['business_name']);
    }
    return $rows;
}

/**
 * Mark an active payment link as paid and record a corresponding UPI payment in payments ledger.
 *
 * @return array{ok:bool,error:?string,payment_id:?int}
 */
function payment_link_mark_paid(PDO $pdo, int $businessId, int $linkId, string $paymentDate = '', string $note = ''): array
{
    $link = payment_link_find($pdo, $businessId, $linkId);
    if ($link === null) {
        return ['ok' => false, 'error' => 'Payment link not found.', 'payment_id' => null];
    }
    if ($link['status'] === 'paid') {
        return ['ok' => false, 'error' => 'यह Payment Link पहले ही Paid चिह्नित किया जा चुका है।', 'payment_id' => null];
    }
    if ($link['status'] === 'cancelled') {
        return ['ok' => false, 'error' => 'Cancelled Payment Link को Paid नहीं किया जा सकता।', 'payment_id' => null];
    }

    $date = trim($paymentDate) !== '' ? trim($paymentDate) : date('Y-m-d');
    $payNote = trim($note) !== '' ? trim($note) : ('UPI Link Paid: ' . (string) ($link['note'] ?? ''));

    try {
        $pdo->beginTransaction();

        $ins = $pdo->prepare(
            'INSERT INTO payments (business_id, customer_id, work_record_id, payment_date, amount, payment_mode, note)
             VALUES (?, ?, NULL, ?, ?, ?, ?)'
        );
        $ins->execute([
            $businessId,
            $link['customer_id'],
            $date,
            $link['amount'],
            'upi',
            substr($payNote, 0, 255),
        ]);
        $paymentId = (int) $pdo->lastInsertId();

        $upd = $pdo->prepare(
            "UPDATE payment_links SET status = 'paid', paid_payment_id = ?, paid_at = ? WHERE business_id = ? AND id = ?"
        );
        $upd->execute([$paymentId, date('Y-m-d H:i:s'), $businessId, $linkId]);

        $pdo->commit();
        return ['ok' => true, 'error' => null, 'payment_id' => $paymentId];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Could not mark paid: ' . $e->getMessage(), 'payment_id' => null];
    }
}

/**
 * Cancel an active payment link.
 *
 * @return array{ok:bool,error:?string}
 */
function payment_link_cancel(PDO $pdo, int $businessId, int $linkId): array
{
    if (!agro_table_exists($pdo, 'payment_links')) {
        return ['ok' => false, 'error' => 'Payment links table unavailable.'];
    }

    $stmt = $pdo->prepare(
        "UPDATE payment_links SET status = 'cancelled' WHERE business_id = ? AND id = ? AND status = 'active'"
    );
    $stmt->execute([$businessId, $linkId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Active payment link not found.'];
    }
    return ['ok' => true, 'error' => null];
}
