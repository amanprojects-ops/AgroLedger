<?php
/**
 * AgroLedger - Phase 3 Core Management Tests (Customers, Rates, Daily Work, Land & Hisab Sync)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/services/customer_service.php';
require_once dirname(__DIR__) . '/includes/services/rate_service.php';
require_once dirname(__DIR__) . '/includes/services/work_service.php';

function assert_p3(bool $cond, string $label): void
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
CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, expense_date TEXT NOT NULL, category TEXT, title TEXT, amount REAL);
CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_record_id INTEGER, payment_date TEXT NOT NULL, amount REAL NOT NULL, payment_mode TEXT, note TEXT);
CREATE TABLE advances (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, advance_date TEXT NOT NULL, amount REAL NOT NULL, adjusted_amount REAL NOT NULL DEFAULT 0, note TEXT);
CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, setting_key TEXT NOT NULL, setting_value TEXT);
CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER, user_id INTEGER, action TEXT NOT NULL, details TEXT, ip_address TEXT);
');

// Register 2 isolated SaaS businesses
$reg1 = auth_register_business($pdo, ['business_name' => 'Agro One', 'owner_name' => 'Owner 1', 'phone' => '9800000011', 'password' => 'pass123']);
$reg2 = auth_register_business($pdo, ['business_name' => 'Agro Two', 'owner_name' => 'Owner 2', 'phone' => '9800000022', 'password' => 'pass123']);
$b1 = (int) $reg1['user']['business_id'];
$b2 = (int) $reg2['user']['business_id'];

// 1. Customer CRUD & tenant isolation
$c1 = customer_create($pdo, $b1, ['name' => 'Suresh Mandal', 'phone' => '9911223344', 'village' => 'Kahra']);
assert_p3($c1['ok'] && $c1['id'] > 0, 'Customer created for Business 1');
assert_p3(customer_find($pdo, $b2, (int) $c1['id']) === null, 'Business 2 cannot read Business 1 customer');

// 2. Rate Master CRUD
$ratesB1 = rate_list_all($pdo, $b1, true);
assert_p3(count($ratesB1) === 4, 'Business 1 has 4 seeded Saharsa rates');
$samarRate = $ratesB1[3]; // Rotavator Samar (100) or similar
foreach ($ratesB1 as $r) {
    if ($r['machine'] === 'Rotavator' && $r['work_type'] === 'Samar') {
        $samarRate = $r;
    }
}

// 3. Create Daily Work: 5 Katha Rotavator Samar @ ₹100 = ₹500, Paid ₹200 -> Due ₹300
$w1 = work_create($pdo, $b1, 1, [
    'customer_id' => $c1['id'],
    'work_rate_id' => $samarRate['id'],
    'work_date' => '2026-12-05',
    'bigha' => 0,
    'katha' => 5,
    'dhur' => 0,
    'paid_amount' => 200,
]);
assert_p3($w1['ok'] && $w1['id'] > 0, 'Daily work record created');

$hisab = customer_find($pdo, $b1, (int) $c1['id']);
assert_p3((float) $hisab['total_work'] === 500.0, 'Customer total_work is ₹500');
assert_p3((float) $hisab['total_paid'] === 200.0, 'Customer total_paid is ₹200');
assert_p3((float) $hisab['due_amount'] === 300.0, 'Customer due_amount is ₹300');

// 4. Edit Daily Work: change area to 6 Katha (₹600) and Paid ₹450 -> Due ₹150 (must NOT double-count payment)
$upd = work_update($pdo, $b1, (int) $w1['id'], [
    'customer_id' => $c1['id'],
    'work_rate_id' => $samarRate['id'],
    'work_date' => '2026-12-05',
    'bigha' => 0,
    'katha' => 6,
    'dhur' => 0,
    'rate_per_katha' => 100,
    'paid_amount' => 450,
]);
assert_p3($upd['ok'], 'Daily work record updated');

$hisabAfterEdit = customer_find($pdo, $b1, (int) $c1['id']);
assert_p3((float) $hisabAfterEdit['total_work'] === 600.0, 'After edit, total_work is ₹600');
assert_p3((float) $hisabAfterEdit['total_paid'] === 450.0, 'After edit, total_paid is ₹450 (no double counting)');
assert_p3((float) $hisabAfterEdit['due_amount'] === 150.0, 'After edit, due_amount is ₹150');

// 5. Cross-tenant delete protection
$crossDel = work_delete($pdo, $b2, (int) $w1['id']);
assert_p3(!$crossDel['ok'], 'Business 2 cannot delete Business 1 work record');

// 6. Dashboard KPIs check
$kpis = work_dashboard_kpis($pdo, $b1, '2026-12-05');
assert_p3($kpis['today_work'] === 600.0 && $kpis['total_due'] === 150.0, 'Dashboard KPIs reflect live tenant work & due');

// 7. Delete work record removes linked payment & resets customer hisab to 0
$del = work_delete($pdo, $b1, (int) $w1['id']);
assert_p3($del['ok'], 'Work record deleted cleanly');
$hisabAfterDel = customer_find($pdo, $b1, (int) $c1['id']);
assert_p3((float) $hisabAfterDel['total_work'] === 0.0 && (float) $hisabAfterDel['total_paid'] === 0.0, 'Customer hisab resets to 0 after work deletion');

echo 'All AgroLedger Phase 3 tests passed.' . PHP_EOL;
