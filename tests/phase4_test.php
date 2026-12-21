<?php
/**
 * AgroLedger - Phase 4 Accounts Tests (Expenses, Payments, Separate Advance, Due List)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/services/customer_service.php';
require_once dirname(__DIR__) . '/includes/services/work_service.php';
require_once dirname(__DIR__) . '/includes/services/expense_service.php';
require_once dirname(__DIR__) . '/includes/services/payment_service.php';

function assert_p4(bool $cond, string $label): void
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
CREATE TABLE work_types (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, machine_name TEXT NOT NULL, description TEXT, is_active INTEGER DEFAULT 1);
CREATE TABLE work_rates (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, work_type_id INTEGER NOT NULL, operation_name TEXT NOT NULL, rate_per_katha REAL NOT NULL, is_active INTEGER DEFAULT 1);
CREATE TABLE land_measurements (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER, plot_label TEXT, bigha REAL, katha REAL, dhur REAL, total_katha REAL, total_decimal REAL);
CREATE TABLE work_records (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_rate_id INTEGER, land_measurement_id INTEGER, work_date TEXT NOT NULL, work_summary TEXT NOT NULL, total_katha REAL NOT NULL, rate_per_katha REAL NOT NULL, expected_amount REAL NOT NULL, paid_amount REAL NOT NULL, due_amount REAL NOT NULL, note TEXT, created_by INTEGER);
CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, expense_date TEXT NOT NULL, category TEXT, title TEXT, amount REAL, note TEXT, created_by INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_record_id INTEGER, payment_date TEXT NOT NULL, amount REAL NOT NULL, payment_mode TEXT, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE advances (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, advance_date TEXT NOT NULL, amount REAL NOT NULL, adjusted_amount REAL NOT NULL DEFAULT 0, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, setting_key TEXT NOT NULL, setting_value TEXT);
CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER, user_id INTEGER, action TEXT NOT NULL, details TEXT, ip_address TEXT);
');

$reg1 = auth_register_business($pdo, ['business_name' => 'Agro Accounts', 'owner_name' => 'Owner 1', 'phone' => '9800000011', 'password' => 'pass123']);
$reg2 = auth_register_business($pdo, ['business_name' => 'Agro Other', 'owner_name' => 'Owner 2', 'phone' => '9800000022', 'password' => 'pass123']);
$b1 = (int) $reg1['user']['business_id'];
$b2 = (int) $reg2['user']['business_id'];

// 1. Expense CRUD & category totals
$e1 = expense_create($pdo, $b1, 1, ['expense_date' => '2026-12-05', 'category' => 'tractor', 'title' => 'Diesel 10L', 'amount' => 950]);
$e2 = expense_create($pdo, $b1, 1, ['expense_date' => '2026-12-05', 'category' => 'driver', 'title' => 'Driver Bhatta', 'amount' => 300]);
assert_p4($e1['ok'] && $e2['ok'], 'Expenses created for tractor and driver');
assert_p4(expense_find($pdo, $b2, (int) $e1['id']) === null, 'Business 2 cannot access Business 1 expense');

$sum = expense_summary_by_category($pdo, $b1, '2026-12-05', '2026-12-05');
assert_p4($sum['tractor'] === 950.0 && $sum['driver'] === 300.0 && $sum['total'] === 1250.0, 'Expense category totals match ₹1250');

// 2. Customer work + due + recovery payment + separate advance
$c1 = customer_create($pdo, $b1, ['name' => 'Mahesh Yadav', 'phone' => '9988776655']);
$cid = (int) $c1['id'];
$rates = rate_list_all($pdo, $b1, true);

// Create ₹1000 work with ₹200 spot paid -> ₹800 due
$w = work_create($pdo, $b1, 1, [
    'customer_id' => $cid,
    'work_rate_id' => $rates[0]['id'],
    'work_date' => '2026-12-05',
    'katha' => 10,
    'rate_per_katha' => 100,
    'paid_amount' => 200,
]);
assert_p4($w['ok'], 'Work ₹1000 created with ₹200 spot paid');

// Record separate Advance of ₹500 (must NOT reduce due yet)
$adv = advance_record($pdo, $b1, ['customer_id' => $cid, 'advance_date' => '2026-12-05', 'amount' => 500, 'note' => 'Rabi advance']);
assert_p4($adv['ok'], 'Advance ₹500 recorded separately');

$hisab1 = customer_find($pdo, $b1, $cid);
assert_p4($hisab1['due_amount'] === 800.0 && $hisab1['advance_balance'] === 500.0, 'Advance kept separate from Due (Due=800, Adv=500)');

// Record ₹300 normal due recovery payment -> Due becomes 500
$pay = payment_record($pdo, $b1, ['customer_id' => $cid, 'payment_date' => '2026-12-05', 'amount' => 300, 'payment_mode' => 'upi']);
assert_p4($pay['ok'], 'Normal UPI recovery payment ₹300 recorded');

// Cannot delete spot payment directly, CAN delete recovery payment? Check spot protection
$spotList = payment_list($pdo, $b1, ['customer_id' => $cid]);
$spotId = 0;
foreach ($spotList as $sp) {
    if ($sp['work_record_id'] !== null) {
        $spotId = $sp['id'];
    }
}
$spotDel = payment_delete($pdo, $b1, $spotId);
assert_p4(!$spotDel['ok'], 'Spot payment cannot be deleted outside work edit');

// 3. Adjust ₹400 from Advance into Due -> Adv=100, Due=100
$adj = advance_adjust_against_due($pdo, $b1, $cid, 400.0, '2026-12-05');
assert_p4($adj['ok'] && $adj['adjusted'] === 400.0, 'Adjusted ₹400 from Advance into Due');

$hisab2 = customer_find($pdo, $b1, $cid);
assert_p4($hisab2['advance_balance'] === 100.0 && $hisab2['due_amount'] === 100.0, 'After adjustment: Advance=₹100, Due=₹100');

// 4. Due List & 7-day chart series
$dueList = due_list_customers($pdo, $b1);
assert_p4(count($dueList) === 1 && $dueList[0]['due_amount'] === 100.0, 'Due List shows ₹100 due for Mahesh Yadav');

$series = dashboard_7day_series($pdo, $b1, '2026-12-05');
assert_p4(count($series['labels']) === 7 && $series['income'][6] === 1000.0 && $series['expense'][6] === 1250.0, '7-day series reflects ₹1000 income and ₹1250 expense');

// 5. Advance delete safety guard
$advDelBlocked = advance_delete($pdo, $b1, (int) $adv['id']);
assert_p4(!$advDelBlocked['ok'], 'Adjusted advance cannot be deleted directly');
$adv2 = advance_record($pdo, $b1, ['customer_id' => $cid, 'advance_date' => '2026-12-06', 'amount' => 250, 'note' => 'Mistyped']);
assert_p4($adv2['ok'], 'Second unadjusted advance recorded');
$advDelCross = advance_delete($pdo, $b2, (int) $adv2['id']);
assert_p4(!$advDelCross['ok'], 'Cross-tenant advance deletion blocked');
$advDelOk = advance_delete($pdo, $b1, (int) $adv2['id']);
assert_p4($advDelOk['ok'] && customer_find($pdo, $b1, $cid)['advance_balance'] === 100.0, 'Unadjusted advance deletes cleanly leaving ₹100 balance');

// 6. Payment & Advance Update CRUD + spot/adjusted protection
$payUpdOk = payment_update($pdo, $b1, (int) $pay['id'], ['amount' => 350, 'payment_mode' => 'bank', 'note' => 'Updated NEFT']);
assert_p4($payUpdOk['ok'] && customer_find($pdo, $b1, $cid)['due_amount'] === 50.0, 'Recovery payment updates cleanly and recalculates Due');
$spotUpdBlocked = payment_update($pdo, $b1, $spotId, ['amount' => 999]);
assert_p4(!$spotUpdBlocked['ok'], 'Spot payment cannot be updated directly outside work edit');

$advUpdBlocked = advance_update($pdo, $b1, (int) $adv['id'], ['amount' => 600]);
assert_p4(!$advUpdBlocked['ok'], 'Adjusted advance cannot be edited directly');
$adv3 = advance_record($pdo, $b1, ['customer_id' => $cid, 'advance_date' => '2026-12-06', 'amount' => 200, 'note' => 'New adv']);
$adv3Upd = advance_update($pdo, $b1, (int) $adv3['id'], ['amount' => 250, 'note' => 'Corrected adv']);
assert_p4($adv3Upd['ok'] && customer_find($pdo, $b1, $cid)['advance_balance'] === 350.0, 'Unadjusted advance updates cleanly');
advance_delete($pdo, $b1, (int) $adv3['id']);

echo 'All AgroLedger Phase 4 accounting tests passed.' . PHP_EOL;
