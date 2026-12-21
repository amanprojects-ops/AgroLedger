<?php
/**
 * AgroLedger - Phase 7 Android Integration & Offline Sync Tests
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/services/sync_service.php';

function assert_p7(bool $cond, string $label): void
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
CREATE TABLE api_tokens (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, user_id INTEGER NOT NULL, token_hash TEXT NOT NULL UNIQUE, device_name TEXT NOT NULL, last_used_at TEXT, expires_at TEXT);
CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER, user_id INTEGER, action TEXT NOT NULL, details TEXT, ip_address TEXT);
');

$reg = auth_register_business($pdo, ['business_name' => 'Android Sync Agro', 'owner_name' => 'Aman', 'phone' => '9800000011', 'password' => 'pass123']);
$b1 = (int) $reg['user']['business_id'];
$u1 = (int) $reg['user']['id'];

// 1. Issue and revoke Bearer token
$token = api_issue_token($pdo, $b1, $u1, 'pixel-8');
assert_p7(api_authenticate_bearer($pdo, 'Bearer ' . $token) !== null, 'Android Bearer token authenticates');
assert_p7(api_revoke_token($pdo, 'Bearer ' . $token) === true, 'Logout revokes Bearer token');
assert_p7(api_authenticate_bearer($pdo, 'Bearer ' . $token) === null, 'Revoked Bearer token is rejected');

// 2. Offline batch push sync (customer -> work -> expense -> advance)
$cRes = customer_create($pdo, $b1, ['name' => 'Offline Farmer', 'phone' => '9911002233']);
$cid = (int) $cRes['id'];
$rates = rate_list_all($pdo, $b1, true);

$batch = sync_push_batch($pdo, $b1, $u1, [
    [
        'client_ref' => 'op-work-1',
        'action' => 'work_create',
        'payload' => [
            'customer_id' => $cid,
            'work_rate_id' => $rates[0]['id'],
            'work_date' => '2026-12-05',
            'katha' => 5,
            'rate_per_katha' => 100,
            'paid_amount' => 200,
        ],
    ],
    [
        'client_ref' => 'op-exp-1',
        'action' => 'expense_create',
        'payload' => [
            'expense_date' => '2026-12-05',
            'category' => 'tractor',
            'title' => 'Diesel Offline',
            'amount' => 300,
        ],
    ],
    [
        'client_ref' => 'op-bad-1',
        'action' => 'unknown_op',
        'payload' => [],
    ],
]);

assert_p7($batch['applied'] === 2 && $batch['failed'] === 1, 'Sync push applies 2 valid offline ops and flags 1 invalid');

// 3. Pull snapshot reflects all synced data
$snap = sync_pull_snapshot($pdo, $b1);
assert_p7(count($snap['works']) === 1 && count($snap['expenses']) === 1 && count($snap['due_list']) === 1, 'Sync pull snapshot contains synced work, expense, and due list');
assert_p7($snap['due_list'][0]['due_amount'] === 300.0, 'Due amount ₹300 synced accurately');

// 4. Hidden API client secret verification
$configuredSecret = agro_api_secret();
if ($configuredSecret !== '') {
    assert_p7(api_verify_client_secret($configuredSecret) === true, 'Configured API client secret validates cleanly');
    assert_p7(api_verify_client_secret('wrong-secret') === false, 'Wrong API client secret is rejected');
    assert_p7(api_verify_client_secret('') === false, 'Missing API client secret is rejected');
}

echo 'All AgroLedger Phase 7 Android integration & sync tests passed.' . PHP_EOL;
