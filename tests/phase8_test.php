<?php
/**
 * AgroLedger - Phase 8 Tests: Work Types (Trolley/Product/Hourly), Direct Settle, UPI Payment Links & QR
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/services/customer_service.php';
require_once dirname(__DIR__) . '/includes/services/rate_service.php';
require_once dirname(__DIR__) . '/includes/services/work_service.php';
require_once dirname(__DIR__) . '/includes/services/payment_service.php';
require_once dirname(__DIR__) . '/includes/services/payment_link_service.php';
require_once dirname(__DIR__) . '/includes/services/settings_service.php';
require_once dirname(__DIR__) . '/includes/services/sync_service.php';

function assert_p8(bool $cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$label}" . PHP_EOL);
        exit(1);
    }
    echo "[PASS] {$label}" . PHP_EOL;
}

$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec('
CREATE TABLE businesses (id INTEGER PRIMARY KEY AUTOINCREMENT, business_code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, owner_name TEXT NOT NULL, phone TEXT NOT NULL, district TEXT, plan_tier TEXT DEFAULT "starter", status TEXT DEFAULT "active");
CREATE TABLE users (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, name TEXT NOT NULL, phone TEXT NOT NULL, email TEXT, password_hash TEXT NOT NULL, role TEXT DEFAULT "owner", is_active INTEGER DEFAULT 1);
CREATE TABLE customers (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, name TEXT NOT NULL, phone TEXT, village TEXT, notes TEXT, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE work_types (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, machine_name TEXT NOT NULL, category TEXT NOT NULL DEFAULT "land", description TEXT, is_active INTEGER DEFAULT 1);
CREATE TABLE work_rates (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, work_type_id INTEGER NOT NULL, operation_name TEXT NOT NULL, unit_label TEXT NOT NULL DEFAULT "कट्ठा", rate_per_katha REAL NOT NULL, is_active INTEGER DEFAULT 1);
CREATE TABLE land_measurements (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER, plot_label TEXT, bigha REAL, katha REAL, dhur REAL, total_katha REAL, total_decimal REAL);
CREATE TABLE work_records (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_rate_id INTEGER, land_measurement_id INTEGER, work_date TEXT NOT NULL, work_category TEXT NOT NULL DEFAULT "land", work_summary TEXT NOT NULL, total_katha REAL NOT NULL DEFAULT 0, rate_per_katha REAL NOT NULL DEFAULT 0, quantity REAL NOT NULL DEFAULT 0, unit_label TEXT NOT NULL DEFAULT "कट्ठा", unit_rate REAL NOT NULL DEFAULT 0, expected_amount REAL NOT NULL, paid_amount REAL NOT NULL, due_amount REAL NOT NULL, note TEXT, created_by INTEGER);
CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, expense_date TEXT NOT NULL, category TEXT, title TEXT, amount REAL, note TEXT, created_by INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_record_id INTEGER, payment_date TEXT NOT NULL, amount REAL NOT NULL, payment_mode TEXT, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE advances (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, advance_date TEXT NOT NULL, amount REAL NOT NULL, adjusted_amount REAL NOT NULL DEFAULT 0, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, setting_key TEXT NOT NULL, setting_value TEXT);
CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER, user_id INTEGER, action TEXT NOT NULL, details TEXT, ip_address TEXT);
CREATE TABLE payment_links (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_record_id INTEGER, token TEXT NOT NULL UNIQUE, amount REAL NOT NULL, upi_id TEXT NOT NULL, payee_name TEXT NOT NULL, note TEXT, upi_uri TEXT NOT NULL, status TEXT NOT NULL DEFAULT "active", paid_payment_id INTEGER, paid_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
');

$reg1 = auth_register_business($pdo, ['business_name' => 'Saharsa Agro Plus', 'owner_name' => 'Aman Kumar', 'phone' => '9800000011', 'password' => 'pass123']);
$reg2 = auth_register_business($pdo, ['business_name' => 'Other Agro', 'owner_name' => 'Raju', 'phone' => '9800000022', 'password' => 'pass123']);
$b1 = (int) $reg1['user']['business_id'];
$u1 = (int) $reg1['user']['id'];
$b2 = (int) $reg2['user']['business_id'];

// 1. Seed Trolley/Product/Hourly presets idempotently
$seed1 = rate_seed_trolley_product_presets($pdo, $b1);
$seed2 = rate_seed_trolley_product_presets($pdo, $b1);
assert_p8($seed1['ok'] && $seed1['added'] > 0 && $seed2['added'] === 0, 'Trolley, Product & Hourly rate presets seed idempotently');

$c1 = customer_create($pdo, $b1, ['name' => 'Ramesh Mandal', 'phone' => '9811223344', 'village' => 'Kahra']);
$cid = (int) $c1['id'];

// 2. Non-land work creation: Trolley (3 Trips × ₹600 = ₹1800, Paid ₹300 -> Due ₹1500)
$trolley = work_create($pdo, $b1, $u1, [
    'customer_id' => $cid,
    'work_category' => 'trolley',
    'item_name' => 'बालू ढुलाई (Sand Trolley)',
    'quantity' => 3,
    'unit_label' => 'Trip',
    'unit_rate' => 600,
    'paid_amount' => 300,
    'work_date' => '2026-12-08',
]);
assert_p8($trolley['ok'] && $trolley['id'] > 0, 'Trolley work record created without land measurement');
$tRow = work_find($pdo, $b1, (int) $trolley['id']);
assert_p8(
    $tRow !== null && $tRow['work_category'] === 'trolley' && $tRow['land_measurement_id'] === null && (float) $tRow['expected_amount'] === 1800.0 && (float) $tRow['due_amount'] === 1500.0,
    'Trolley work stores category, unit, qty, and ₹1500 due cleanly'
);

// 3. Product work creation: Bricks 1 Trolley × ₹7500, Paid ₹2500 -> Due ₹5000
$product = work_create($pdo, $b1, $u1, [
    'customer_id' => $cid,
    'work_category' => 'product',
    'item_name' => 'ईंट सप्लाई (Bricks)',
    'quantity' => 1,
    'unit_label' => 'Trolley',
    'unit_rate' => 7500,
    'paid_amount' => 2500,
    'work_date' => '2026-12-08',
]);
assert_p8($product['ok'], 'Product work record created');

// Edit Product -> switch to Land 5 Katha @ ₹100 = ₹500, Paid ₹100 -> Due ₹400
$upd = work_update($pdo, $b1, (int) $product['id'], [
    'customer_id' => $cid,
    'work_category' => 'land',
    'bigha' => 0,
    'katha' => 5,
    'dhur' => 0,
    'rate_per_katha' => 100,
    'paid_amount' => 100,
    'work_summary' => 'Rotavator · Samar',
]);
assert_p8($upd['ok'], 'Work updated from Product to Land cleanly');
$uRow = work_find($pdo, $b1, (int) $product['id']);
assert_p8($uRow !== null && $uRow['land_measurement_id'] !== null && (float) $uRow['total_katha'] === 5.0, 'Switched record creates land_measurement');

// Customer Hisab now: Trolley ₹1800 (paid ₹300) + Land ₹500 (paid ₹100) => Total Work ₹2300, Paid ₹400, Due ₹1900
$hisab = customer_find($pdo, $b1, $cid);
assert_p8($hisab['due_amount'] === 1900.0, 'Customer due accurately sums Trolley + Land (₹1900)');

// 4. Direct Settle with Advance auto-adjustment
advance_record($pdo, $b1, ['customer_id' => $cid, 'advance_date' => '2026-12-08', 'amount' => 700, 'note' => 'Season adv']);
$crossSettle = payment_settle_customer_due($pdo, $b2, $cid, ['payment_mode' => 'cash']);
assert_p8(!$crossSettle['ok'], 'Cross-tenant Direct Settle blocked');

$settle = payment_settle_customer_due($pdo, $b1, $cid, [
    'payment_date' => '2026-12-08',
    'payment_mode' => 'upi',
    'use_advance' => true,
    'user_id' => $u1,
]);
assert_p8(
    $settle['ok'] && $settle['settled_amount'] === 1900.0 && $settle['advance_used'] === 700.0 && $settle['cash_paid'] === 1200.0,
    'Direct Settle applies ₹700 Advance + ₹1200 UPI to settle ₹1900'
);

$hisabAfterSettle = customer_find($pdo, $b1, $cid);
assert_p8(
    $hisabAfterSettle['due_amount'] === 0.0 && $hisabAfterSettle['advance_balance'] === 0.0,
    'Customer due & advance both zero after Direct Settle'
);

$zeroSettle = payment_settle_customer_due($pdo, $b1, $cid);
assert_p8(!$zeroSettle['ok'], 'Direct Settle rejects customer with zero due');

// 5. NPCI UPI URI encoding (%20, never '+') & Payment Link lifecycle
assert_p8(payment_link_is_valid_upi('9800000011@ybl') && !payment_link_is_valid_upi('invalid-upi'), 'UPI VPA validation checks @handle');
$uri = payment_link_build_upi_uri('9800000011@ybl', 'Saharsa Agro Hub', 1250.5, 'Trolley Hisab');
assert_p8(
    str_starts_with($uri, 'upi://pay?') && str_contains($uri, 'pn=Saharsa%20Agro%20Hub') && !str_contains($uri, '+') && str_contains($uri, 'am=1250.50') && str_contains($uri, 'cu=INR'),
    'NPCI UPI URI uses RFC3986 %20 encoding, decimal amount, and cu=INR'
);

// Add new Hourly work (2 Hours × ₹800 = ₹1600, unpaid) and create Payment Link
$hourly = work_create($pdo, $b1, $u1, [
    'customer_id' => $cid,
    'work_category' => 'hourly',
    'item_name' => 'थ्रेसर मशीन (Thresher)',
    'quantity' => 2,
    'unit_label' => 'Hour',
    'unit_rate' => 800,
    'paid_amount' => 0,
    'work_date' => '2026-12-08',
]);
assert_p8($hourly['ok'], 'Hourly work record created (₹1600 due)');

$linkRes = payment_link_create($pdo, $b1, [
    'customer_id' => $cid,
    'work_record_id' => $hourly['id'],
    'amount' => 1600,
    'upi_id' => 'aman@okaxis',
    'payee_name' => 'Saharsa Agro Plus',
    'note' => 'Thresher Hisab',
    'save_upi_to_settings' => true,
]);
assert_p8($linkRes['ok'] && !empty($linkRes['link']['token']), 'Payment link created and UPI saved to settings');
assert_p8((settings_get_map($pdo, $b1)['upi_id'] ?? '') === 'aman@okaxis', 'UPI ID persisted in tenant settings');

$pubLookup = payment_link_find_by_token($pdo, (string) $linkRes['link']['token']);
assert_p8($pubLookup !== null && $pubLookup['status'] === 'active' && $pubLookup['amount'] === 1600.0, 'Public token lookup returns active link');

// Mark payment link paid -> clears ₹1600 due
$paidRes = payment_link_mark_paid($pdo, $b1, (int) $linkRes['link']['id'], '2026-12-08');
assert_p8($paidRes['ok'] && $paidRes['payment_id'] > 0, 'Marking payment link paid records UPI payment');
assert_p8(customer_find($pdo, $b1, $cid)['due_amount'] === 0.0, 'Customer due clears after payment link marked paid');

// 6. Sync batch settle_due + Backup/Restore with payment_links
work_create($pdo, $b1, $u1, [
    'customer_id' => $cid,
    'work_category' => 'custom',
    'item_name' => 'खेत समतलीकरण',
    'expected_amount' => 450,
    'paid_amount' => 0,
]);
$syncBatch = sync_push_batch($pdo, $b1, $u1, [
    [
        'client_ref' => 'settle-op-1',
        'action' => 'settle_due',
        'payload' => ['customer_id' => $cid, 'payment_mode' => 'cash', 'payment_date' => '2026-12-08'],
    ],
]);
assert_p8($syncBatch['applied'] === 1 && customer_find($pdo, $b1, $cid)['due_amount'] === 0.0, 'Offline sync batch processes settle_due');

$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agroledger_p8_bk_' . bin2hex(random_bytes(4));
$bk = settings_create_backup($pdo, $b1, $tmpDir);
assert_p8($bk['ok'], 'Backup snapshot created with payment_links');
$pdo->prepare('DELETE FROM payment_links WHERE business_id = ?')->execute([$b1]);
$rest = settings_restore_backup($pdo, $b1, (string) $bk['filename'], $tmpDir);
assert_p8($rest['ok'] && count(payment_link_list($pdo, $b1)) === 1, 'Restore brings back payment_links accurately');
settings_delete_backup($b1, (string) $bk['filename'], $tmpDir);
@rmdir($tmpDir . DIRECTORY_SEPARATOR . 'biz_' . $b1);
@rmdir($tmpDir);

// 7. Reverse-proxy HTTPS detection for shareable payment_links URLs
$origServer = $_SERVER;
$_SERVER['HTTPS'] = '';
$_SERVER['SERVER_PORT'] = 80;
$_SERVER['HTTP_HOST'] = 'agroledger.amanprojects.com';
$_SERVER['SCRIPT_NAME'] = '/payments.php';
$_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https';
assert_p8(agro_is_https() === true && str_starts_with(payment_link_resolve_base_url(), 'https://agroledger.amanprojects.com'), 'Reverse proxy HTTPS detection generates https:// payment URLs');
$_SERVER = $origServer;

// 8. Work Type Group Update & Delete/Archive CRUD
$wtRes = rate_create_work_type($pdo, $b1, 'Temp Harvester', 'Seasonal', 'hourly');
assert_p8($wtRes['ok'] && $wtRes['id'] > 0, 'Temporary work type group created');
$wtUpd = rate_update_work_type($pdo, $b1, (int) $wtRes['id'], 'Mini Harvester', 'Updated desc', 'hourly', 1);
assert_p8($wtUpd['ok'], 'Work type group updated cleanly');
$wtDel = rate_delete_work_type($pdo, $b1, (int) $wtRes['id']);
assert_p8($wtDel['ok'] && $wtDel['archived'] === false, 'Unused work type group deleted cleanly');

echo 'All AgroLedger Phase 8 tests passed.' . PHP_EOL;
