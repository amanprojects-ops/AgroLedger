<?php
/**
 * AgroLedger - Backup, Restore, JSON Import (Schema-Safe & Cross-Tenant Remap) and CSV Customer Import Tests
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/services/customer_service.php';
require_once dirname(__DIR__) . '/includes/services/work_service.php';
require_once dirname(__DIR__) . '/includes/services/expense_service.php';
require_once dirname(__DIR__) . '/includes/services/payment_service.php';
require_once dirname(__DIR__) . '/includes/services/payment_link_service.php';
require_once dirname(__DIR__) . '/includes/services/settings_service.php';

function assert_bk(bool $cond, string $label): void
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
CREATE TABLE work_records (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_rate_id INTEGER, land_measurement_id INTEGER, work_date TEXT NOT NULL, work_category TEXT NOT NULL DEFAULT "land", work_summary TEXT NOT NULL, total_katha REAL NOT NULL, rate_per_katha REAL NOT NULL, quantity REAL NOT NULL DEFAULT 0, unit_label TEXT NOT NULL DEFAULT "कट्ठा", unit_rate REAL NOT NULL DEFAULT 0, expected_amount REAL NOT NULL, paid_amount REAL NOT NULL, due_amount REAL NOT NULL, note TEXT, created_by INTEGER);
CREATE TABLE expenses (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, expense_date TEXT NOT NULL, category TEXT, title TEXT, amount REAL, note TEXT, created_by INTEGER, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE payments (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_record_id INTEGER, payment_date TEXT NOT NULL, amount REAL NOT NULL, payment_mode TEXT, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE advances (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, advance_date TEXT NOT NULL, amount REAL NOT NULL, adjusted_amount REAL NOT NULL DEFAULT 0, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE settings (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, setting_key TEXT NOT NULL, setting_value TEXT);
CREATE TABLE audit_logs (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER, user_id INTEGER, action TEXT NOT NULL, details TEXT, ip_address TEXT);
CREATE TABLE payment_links (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, customer_id INTEGER NOT NULL, work_record_id INTEGER, token TEXT NOT NULL UNIQUE, amount REAL NOT NULL, upi_id TEXT NOT NULL, payee_name TEXT NOT NULL, note TEXT, upi_uri TEXT NOT NULL, status TEXT NOT NULL DEFAULT "active", paid_payment_id INTEGER, paid_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
');

// Seed two businesses
$pdo->exec("INSERT INTO businesses (business_code, name, owner_name, phone, district) VALUES ('BIZ-ONE', 'Kisan One', 'Owner One', '9800000011', 'Saharsa'), ('BIZ-TWO', 'Kisan Two', 'Owner Two', '9800000022', 'Supaul')");
$b1 = 1;
$b2 = 2;
$u1 = 1;

$c1 = customer_create($pdo, $b1, ['name' => 'Rajesh Kumar', 'phone' => '9111111111', 'village' => 'Saharsa']);
$cid1 = (int) $c1['id'];
$pdo->exec("INSERT INTO work_types (business_id, machine_name, category) VALUES (1, 'Rotavator', 'land')");
$wt1 = (int) $pdo->lastInsertId();
$pdo->exec("INSERT INTO work_rates (business_id, work_type_id, operation_name, unit_label, rate_per_katha) VALUES (1, {$wt1}, 'Chas', 'कट्ठा', 850)");
$wr1 = (int) $pdo->lastInsertId();

$w1 = work_create($pdo, $b1, $u1, [
    'customer_id' => $cid1,
    'work_rate_id' => $wr1,
    'work_date' => '2026-12-10',
    'work_category' => 'land',
    'work_summary' => 'Rotavator · Chas',
    'plot_label' => 'North Plot',
    'bigha' => 0,
    'katha' => 2,
    'dhur' => 0,
    'rate_per_katha' => 850,
    'paid_amount' => 500,
    'payment_mode' => 'cash',
]);
$wid1 = (int) ($w1['id'] ?? 0);
assert_bk($w1['ok'] && $wid1 > 0, 'Seed work record with land_measurement and work_rate for backup/import test');

$expRes = expense_create($pdo, $b1, $u1, [
    'expense_date' => '2026-12-10',
    'category' => 'tractor',
    'title' => 'Diesel',
    'amount' => 300,
]);
assert_bk($expRes['ok'], 'Seed expense for backup/import test');

$advRes = advance_record($pdo, $b1, [
    'customer_id' => $cid1,
    'advance_date' => '2026-12-11',
    'amount' => 200,
    'note' => 'Seed advance',
]);
assert_bk($advRes['ok'], 'Seed advance for backup/import test');

settings_save_map($pdo, $b1, ['upi_id' => '9800000011@ybl', 'upi_payee_name' => 'Kisan One']);
$linkRes = payment_link_create($pdo, $b1, [
    'customer_id' => $cid1,
    'work_record_id' => $wid1,
    'amount' => 1200,
    'upi_id' => '9800000011@ybl',
    'payee_name' => 'Kisan One',
    'note' => 'Land due',
]);
assert_bk($linkRes['ok'], 'Seed payment link for backup/import test');

$tmpDir = sys_get_temp_dir() . '/agroledger_bk_import_test_' . uniqid();
mkdir($tmpDir, 0775, true);

// 1. Export JSON without creating snapshot file + with snapshot file
$memExport = settings_export_backup_json($pdo, $b1, false, $tmpDir);
assert_bk($memExport['ok'] && !empty($memExport['encoded']), 'Export in-memory backup JSON');
assert_bk(count(settings_list_backups($b1, $tmpDir)) === 0, 'In-memory export does not write snapshot inventory file');

$diskExport = settings_export_backup_json($pdo, $b1, true, $tmpDir);
assert_bk($diskExport['ok'] && !empty($diskExport['filename']), 'Export & persist backup snapshot');
$listed = settings_list_backups($b1, $tmpDir);
assert_bk(count($listed) === 1 && $listed[0]['checksum_ok'] === true && $listed[0]['counts']['customers'] === 1 && $listed[0]['counts']['payment_links'] === 1, 'Backup inventory exposes checksum status & table record counts');

// 2. Tamper checksum rejection
$tampered = str_replace('Rajesh Kumar', 'Tampered Name', (string) $memExport['encoded']);
$tamperImport = settings_import_backup_json($pdo, $b1, $tampered, ['mode' => 'restore'], $tmpDir);
assert_bk(!$tamperImport['ok'] && str_contains((string) $tamperImport['error'], 'checksum'), 'Tampered uploaded JSON rejected by SHA-256 verification');

// 3. Unknown future columns inside rows safely ignored during restore (cross-version schema compatibility)
$decodedLegacy = json_decode((string) $memExport['encoded'], true);
$decodedLegacy['data']['customers'][0]['future_nonexistent_col'] = 'ignored_val';
$decodedLegacy['checksum'] = hash('sha256', (string) json_encode($decodedLegacy['data'], JSON_UNESCAPED_UNICODE));
$schemaCompatImport = settings_import_backup_json($pdo, $b1, (string) json_encode($decodedLegacy, JSON_UNESCAPED_UNICODE), ['mode' => 'restore'], $tmpDir);
assert_bk($schemaCompatImport['ok'], 'Backup with unknown extra columns restores safely against current schema');

// 4. Save-only import adds UTF-8 BOM stripped copy to snapshot inventory without touching live DB
$cExtra = customer_create($pdo, $b1, ['name' => 'Temporary Customer', 'phone' => '9333333333']);
assert_bk($cExtra['ok'], 'Created temporary extra customer before restore');
$bomJson = "\xEF\xBB\xBF" . (string) $memExport['encoded'];
$saveOnly = settings_import_backup_json($pdo, $b1, $bomJson, [
    'mode' => 'save_only',
    'original_filename' => 'my_saved_backup.json',
], $tmpDir);
assert_bk($saveOnly['ok'] && $saveOnly['mode'] === 'save_only' && !empty($saveOnly['filename']), 'Upload save_only writes snapshot to inventory');
assert_bk(count(customer_list_with_hisab($pdo, $b1)) === 2, 'save_only does not overwrite live customer data');

// 5. Same-tenant restore via import removes post-backup changes
$restoreSame = settings_import_backup_json($pdo, $b1, (string) $memExport['encoded'], ['mode' => 'restore'], $tmpDir);
assert_bk($restoreSame['ok'] && $restoreSame['remapped'] === false, 'Same-tenant upload & restore succeeds');
$custAfter = customer_list_with_hisab($pdo, $b1);
assert_bk(count($custAfter) === 1 && $custAfter[0]['name'] === 'Rajesh Kumar', 'Same-tenant upload & restore restores exact customer list');

// 6. Cross-tenant import blocked when allow_remap is false
$crossBlocked = settings_import_backup_json($pdo, $b2, (string) $memExport['encoded'], [
    'mode' => 'restore',
    'allow_remap' => false,
], $tmpDir);
assert_bk(!$crossBlocked['ok'] && str_contains(strtolower((string) $crossBlocked['error']), 'cross-tenant'), 'Cross-tenant JSON import blocked unless allow_remap is enabled');

// Cross-tenant save_only also blocked
$crossSaveBlocked = settings_import_backup_json($pdo, $b2, (string) $memExport['encoded'], [
    'mode' => 'save_only',
    'allow_remap' => true,
], $tmpDir);
assert_bk(!$crossSaveBlocked['ok'], 'Cross-tenant save_only blocked cleanly');

// 7. Cross-tenant import WITH allow_remap = true remaps IDs & foreign keys without affecting Tenant 1
$c2Pre = customer_create($pdo, $b2, ['name' => 'Old Biz2 Cust', 'phone' => '9444444444']);
assert_bk($c2Pre['ok'], 'Seed prior customer in business 2');

$crossRemap = settings_import_backup_json($pdo, $b2, (string) $memExport['encoded'], [
    'mode' => 'restore',
    'allow_remap' => true,
], $tmpDir);
assert_bk($crossRemap['ok'] && $crossRemap['remapped'] === true, 'Cross-tenant JSON import with allow_remap succeeds');

$b2Custs = customer_list_with_hisab($pdo, $b2);
assert_bk(count($b2Custs) === 1 && $b2Custs[0]['name'] === 'Rajesh Kumar', 'Target tenant has imported customer');
assert_bk((int) $b2Custs[0]['id'] !== $cid1, 'Target tenant allocated fresh remapped customer ID');
assert_bk((float) $b2Custs[0]['due_amount'] === 1200.0 && (float) $b2Custs[0]['total_paid'] === 500.0 && (float) $b2Custs[0]['advance_balance'] === 200.0, 'Remapped work, payments & advances preserve exact Hisab totals');

$b2Links = $pdo->query("SELECT customer_id, work_record_id, token FROM payment_links WHERE business_id = {$b2}")->fetchAll();
assert_bk(count($b2Links) === 1 && (int) $b2Links[0]['customer_id'] === (int) $b2Custs[0]['id'], 'Remapped payment_link references new remapped customer_id');
$b1Links = $pdo->query("SELECT token FROM payment_links WHERE business_id = {$b1}")->fetchAll();
assert_bk($b2Links[0]['token'] !== $b1Links[0]['token'], 'Remapped payment_link regenerated unique token to avoid global collision');

// Ensure Tenant 1 untouched
assert_bk(count(customer_list_with_hisab($pdo, $b1)) === 1, 'Source business 1 remains intact after cross-tenant remap import');

// 8. Customer CSV Export + Bulk CSV Import (dedup + update_existing)
$sampleCsv = customer_build_csv([]);
assert_bk(str_starts_with($sampleCsv, "\xEF\xBB\xBF") && str_contains($sampleCsv, 'Ramesh Yadav'), 'Sample customer CSV includes UTF-8 BOM & headers');

$csvPayload = "\xEF\xBB\xBFName,Phone,Village,Notes\r\n"
    . "Rajesh Updated,9111111111,New Village,VIP\r\n"
    . "Mohan Kumar,9555555555,Kahra,Diesel customer\r\n"
    . "Mohan Dup,9555555555,Kahra,Duplicate phone\r\n"
    . ",9666666666,NoName,Should skip invalid\r\n";

$csvSkip = customer_import_csv($pdo, $b2, $csvPayload, ['update_existing' => false]);
assert_bk(
    $csvSkip['ok'] && $csvSkip['imported'] === 1 && $csvSkip['skipped'] === 2 && $csvSkip['invalid'] === 1,
    'Customer CSV import skips existing & in-file duplicate phones and counts invalid blank name'
);

$csvUpdate = customer_import_csv($pdo, $b2, "नाम,मोबाइल,गाँव,विवरण\nRajesh Updated,9111111111,New Saharsa,Updated via Hindi header\n", ['update_existing' => true]);
assert_bk($csvUpdate['ok'] && $csvUpdate['updated'] === 1 && $csvUpdate['imported'] === 0, 'Customer CSV import recognizes Hindi headers and updates existing customer when requested');

$exportedCsv = customer_build_csv(customer_list_with_hisab($pdo, $b2));
assert_bk(str_contains($exportedCsv, 'Rajesh Updated') && str_contains($exportedCsv, 'Mohan Kumar'), 'Customer CSV export contains updated and newly imported customers');

// Cleanup temp directory
foreach (glob($tmpDir . '/biz_*/*') ?: [] as $f) {
    @unlink($f);
}
foreach (glob($tmpDir . '/biz_*') ?: [] as $d) {
    @rmdir($d);
}
@rmdir($tmpDir);

echo PHP_EOL . 'All Backup, JSON Import & CSV Import assertions passed!' . PHP_EOL;
