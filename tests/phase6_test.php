<?php
/**
 * AgroLedger - Phase 6 Testing, Validation, Security & Backup/Restore Tests
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/services/customer_service.php';
require_once dirname(__DIR__) . '/includes/services/work_service.php';
require_once dirname(__DIR__) . '/includes/services/expense_service.php';
require_once dirname(__DIR__) . '/includes/services/settings_service.php';

function assert_p6(bool $cond, string $label): void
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

// 1. Calculation & validation edge cases
assert_p6(land_to_katha(-2, 3, -5) === 3.0, 'Negative land inputs clamp cleanly');
assert_p6(land_to_decimal(2, 5, 10) === 227.5, '2 Bigha 5 Katha 10 Dhur = 227.5 Decimal');
assert_p6(calculate_work_amount(2.5, 90.0) === 225.0, '2.5 Katha * ₹90 = ₹225');

// 2. Register 2 SaaS businesses
$reg1 = auth_register_business($pdo, ['business_name' => 'Backup Agro', 'owner_name' => 'Aman', 'phone' => '9800000011', 'password' => 'oldpass']);
$reg2 = auth_register_business($pdo, ['business_name' => 'Second Agro', 'owner_name' => 'Raj', 'phone' => '9800000022', 'password' => 'pass222']);
$b1 = (int) $reg1['user']['business_id'];
$u1 = (int) $reg1['user']['id'];
$b2 = (int) $reg2['user']['business_id'];

// 3. Profile, settings, and password change
$profRes = settings_update_business_profile($pdo, $b1, ['name' => 'Saharsa Prime Agro', 'owner_name' => 'Aman Kumar', 'phone' => '9800000011', 'district' => 'Saharsa']);
assert_p6($profRes['ok'], 'Business profile updated');

settings_save_map($pdo, $b1, ['land_bigha_to_katha' => '20', 'custom_note' => 'Updated']);
$map = settings_get_map($pdo, $b1);
assert_p6(($map['custom_note'] ?? '') === 'Updated', 'Settings map upsert works');

$badPass = settings_change_password($pdo, $b1, $u1, 'wrongpass', 'newpass123');
assert_p6(!$badPass['ok'], 'Password change rejects wrong current password');
$goodPass = settings_change_password($pdo, $b1, $u1, 'oldpass', 'newpass123');
assert_p6($goodPass['ok'], 'Password change succeeds with valid current password');
$loginNew = auth_login($pdo, (string) $reg1['user']['business_code'], '9800000011', 'newpass123');
assert_p6($loginNew['ok'], 'Login succeeds with new password');

// 4. Populate Business 1 records and create Backup Snapshot
$c1 = customer_create($pdo, $b1, ['name' => 'Kisan Ram', 'phone' => '9900112233']);
$rates1 = rate_list_all($pdo, $b1, true);
work_create($pdo, $b1, $u1, ['customer_id' => $c1['id'], 'work_rate_id' => $rates1[0]['id'], 'work_date' => '2026-12-05', 'katha' => 4, 'rate_per_katha' => 100, 'paid_amount' => 150]);
expense_create($pdo, $b1, $u1, ['expense_date' => '2026-12-05', 'category' => 'tractor', 'title' => 'Diesel', 'amount' => 250]);

$tmpBackupDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agroledger_test_bk_' . bin2hex(random_bytes(4));
$bk = settings_create_backup($pdo, $b1, $tmpBackupDir);
assert_p6($bk['ok'] && !empty($bk['filename']), 'Tenant backup snapshot created');

$list = settings_list_backups($b1, $tmpBackupDir);
assert_p6(count($list) === 1 && $list[0]['filename'] === $bk['filename'], 'Backup inventory lists snapshot');

// 5. Security: path traversal & cross-tenant restore blocked
assert_p6(settings_safe_backup_path($b1, '../evil.json', $tmpBackupDir) === null, 'Path traversal blocked');
$crossRestore = settings_restore_backup($pdo, $b2, (string) $bk['filename'], $tmpBackupDir);
assert_p6(!$crossRestore['ok'], 'Cross-tenant backup restore blocked');

// 6. Simulate accidental deletion of all Business 1 records, then restore snapshot
$pdo->prepare('DELETE FROM payments WHERE business_id = ?')->execute([$b1]);
$pdo->prepare('DELETE FROM work_records WHERE business_id = ?')->execute([$b1]);
$pdo->prepare('DELETE FROM expenses WHERE business_id = ?')->execute([$b1]);
$pdo->prepare('DELETE FROM customers WHERE business_id = ?')->execute([$b1]);
assert_p6(count(customer_list_with_hisab($pdo, $b1)) === 0, 'Data wiped before restore check');

$restore = settings_restore_backup($pdo, $b1, (string) $bk['filename'], $tmpBackupDir);
assert_p6($restore['ok'], 'Snapshot restored successfully');

$restoredCustomers = customer_list_with_hisab($pdo, $b1);
assert_p6(count($restoredCustomers) === 1 && $restoredCustomers[0]['total_work'] === 400.0 && $restoredCustomers[0]['due_amount'] === 250.0, 'Restored customer and hisab match pre-backup state');

// 7. Delete snapshot and clean up temp dir
$delBk = settings_delete_backup($b1, (string) $bk['filename'], $tmpBackupDir);
assert_p6($delBk['ok'] && count(settings_list_backups($b1, $tmpBackupDir)) === 0, 'Backup snapshot deleted cleanly');
@rmdir($tmpBackupDir . DIRECTORY_SEPARATOR . 'biz_' . $b1);
@rmdir($tmpBackupDir . DIRECTORY_SEPARATOR . 'biz_' . $b2);
@rmdir($tmpBackupDir);

echo 'All AgroLedger Phase 6 settings, security & backup tests passed.' . PHP_EOL;
