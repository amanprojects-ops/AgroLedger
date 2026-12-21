<?php
/**
 * AgroLedger - Phase 9 Tests: Minimum Service Fee, Referral Commission CRUD & APK Release Service
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';
require_once dirname(__DIR__) . '/includes/services/customer_service.php';
require_once dirname(__DIR__) . '/includes/services/work_service.php';
require_once dirname(__DIR__) . '/includes/services/referral_service.php';
require_once dirname(__DIR__) . '/includes/services/app_release_service.php';
require_once dirname(__DIR__) . '/includes/services/sync_service.php';

function assert_p9(bool $cond, string $label): void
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
CREATE TABLE referral_partners (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, name TEXT NOT NULL, phone TEXT, referral_code TEXT NOT NULL, commission_type TEXT NOT NULL DEFAULT "percent", commission_rate REAL NOT NULL DEFAULT 5.0, notes TEXT, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP, UNIQUE (business_id, referral_code));
CREATE TABLE referral_commissions (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, partner_id INTEGER NOT NULL, customer_id INTEGER, work_record_id INTEGER, commission_date TEXT NOT NULL, base_amount REAL NOT NULL DEFAULT 0, min_fee_applied REAL NOT NULL DEFAULT 0, commission_rate REAL NOT NULL DEFAULT 0, commission_amount REAL NOT NULL, status TEXT NOT NULL DEFAULT "pending", paid_date TEXT, payment_mode TEXT, note TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
');

$reg1 = auth_register_business($pdo, ['business_name' => 'Agro One', 'owner_name' => 'Aman', 'phone' => '9800001001', 'password' => 'pass123']);
$reg2 = auth_register_business($pdo, ['business_name' => 'Agro Two', 'owner_name' => 'Raju', 'phone' => '9800001002', 'password' => 'pass123']);
$b1 = (int) $reg1['user']['business_id'];
$u1 = (int) $reg1['user']['id'];
$b2 = (int) $reg2['user']['business_id'];

// 1. Minimum fee & referral settings validation
$badFee = referral_save_fee_settings($pdo, $b1, ['default_referral_commission_type' => 'percent', 'default_referral_commission_value' => 150]);
assert_p9(!$badFee['ok'], 'Percent commission > 100% is rejected');

$okFee = referral_save_fee_settings($pdo, $b1, [
    'min_service_fee' => 300,
    'min_referral_payout' => 100,
    'default_referral_commission_type' => 'percent',
    'default_referral_commission_value' => 10,
]);
assert_p9($okFee['ok'], 'Minimum fee (₹300) and min payout (₹100) settings saved');

$feeCfg = referral_fee_settings($pdo, $b1);
assert_p9($feeCfg['min_service_fee'] === 300.0 && $feeCfg['min_referral_payout'] === 100.0, 'Fee settings round-trip cleanly');

// 2. Referral partner CRUD + tenant isolation
$p1 = referral_partner_create($pdo, $b1, ['name' => 'Santosh Agent', 'phone' => '9911223344', 'commission_type' => 'percent', 'commission_rate' => 10]);
assert_p9($p1['ok'] && (int) $p1['id'] > 0, 'Referral partner created with auto-generated code');
$pid1 = (int) $p1['id'];

$pUnused = referral_partner_create($pdo, $b1, ['name' => 'Temp Partner', 'referral_code' => 'TEMP99', 'commission_type' => 'fixed', 'commission_rate' => 50]);
assert_p9($pUnused['ok'] && (int) $pUnused['id'] > 0, 'Second referral partner created');

$isoFail = referral_partner_find($pdo, $b2, $pid1);
assert_p9($isoFail === null, 'Cross-tenant partner lookup blocked cleanly');

$updP1 = referral_partner_update($pdo, $b1, $pid1, ['commission_rate' => 12.5, 'notes' => 'Kahra area']);
assert_p9($updP1['ok'], 'Referral partner updated');

$delUnused = referral_partner_delete($pdo, $b1, (int) $pUnused['id']);
assert_p9($delUnused['ok'] && !$delUnused['archived'], 'Partner without commission history deleted permanently');

// 3. Work creation enforces min_service_fee AND auto-generates referral commission
$cRes = customer_create($pdo, $b1, ['name' => 'Mohan Singh', 'phone' => '9811002200', 'village' => 'Banganga']);
$cid = (int) $cRes['id'];

$wRes = work_create($pdo, $b1, $u1, [
    'customer_id' => $cid,
    'work_category' => 'land',
    'bigha' => 0,
    'katha' => 1,
    'dhur' => 0,
    'rate_per_katha' => 120,
    'paid_amount' => 100,
    'work_date' => '2026-12-20',
    'referral_partner_id' => $pid1,
]);
assert_p9(
    $wRes['ok'] && (float) ($wRes['expected_amount'] ?? 0) === 300.0 && (float) ($wRes['min_fee_applied'] ?? 0) === 300.0,
    'Work calculated ₹120 automatically clamped up to Minimum Service Fee ₹300'
);

$commList = referral_commission_list($pdo, $b1, ['partner_id' => $pid1]);
assert_p9(
    count($commList) === 1 && $commList[0]['commission_amount'] === 37.5 && $commList[0]['status'] === 'pending',
    'Work creation auto-recorded 12.5% of ₹300 = ₹37.50 pending referral commission'
);

// 4. Min referral payout enforcement (< ₹100 blocked, cumulative >= ₹100 settles)
$blockedPay = referral_commission_mark_paid($pdo, $b1, (int) $commList[0]['id']);
assert_p9(!$blockedPay['ok'], 'Single commission ₹37.50 blocked below ₹100 minimum payout threshold');

$c2 = referral_commission_create($pdo, $b1, [
    'partner_id' => $pid1,
    'customer_id' => $cid,
    'base_amount' => 600,
    'commission_date' => '2026-12-20',
    'note' => 'Bonus referral work',
]);
assert_p9($c2['ok'] && $c2['commission_amount'] === 75.0, 'Second commission ₹75 recorded (cumulative ₹112.50)');

$settleOk = referral_commission_settle_partner($pdo, $b1, $pid1, '2026-12-20', 'upi');
assert_p9($settleOk['ok'] && $settleOk['settled_amount'] === 112.5 && $settleOk['settled_count'] === 2, 'Cumulative payout ₹112.50 >= ₹100 settled cleanly');

$archUsed = referral_partner_delete($pdo, $b1, $pid1);
assert_p9($archUsed['ok'] && $archUsed['archived'], 'Partner with commission history archived instead of hard-deleted');

// 5. Sync snapshot exposes fee_referral, referral_partners, referral_commissions, app_release
$snap = sync_pull_snapshot($pdo, $b1);
assert_p9(
    isset($snap['fee_referral'], $snap['referral_partners'], $snap['referral_commissions'], $snap['app_release'])
    && !array_key_exists('file_path', $snap['app_release']),
    'Sync snapshot includes fee/referral/release metadata without leaking file paths'
);

// 6. APK release storage & public URL tests in isolated temp directory
$tmpDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agro_apk_test_' . bin2hex(random_bytes(4));
$fakeApk = $tmpDir . DIRECTORY_SEPARATOR . 'fake.apk';
mkdir($tmpDir, 0775, true);
file_put_contents($fakeApk, str_repeat('NOTAPK', 300));
$badApkRes = _app_release_store_file($fakeApk, '1.0.1', 11, 'Bad', 'test', false, $tmpDir);
assert_p9(!$badApkRes['ok'], 'Non-ZIP file rejected as invalid APK');

$validApk = $tmpDir . DIRECTORY_SEPARATOR . 'valid.apk';
file_put_contents($validApk, "PK\x03\x04" . str_repeat('A', 2048));
$okApkRes = _app_release_store_file($validApk, '1.2.0', 12, 'Crash fix & referral build', 'uploaded', false, $tmpDir);
assert_p9($okApkRes['ok'] && ($okApkRes['release']['version_name'] ?? '') === '1.2.0', 'Valid APK stored & release metadata read');

app_release_increment_downloads($tmpDir);
$afterDl = app_release_get_current($tmpDir);
assert_p9($afterDl !== null && (int) $afterDl['download_count'] === 1, 'APK download counter increments cleanly');

$pubUrl = app_release_public_url('SHS-AGRO-01', 'REF-TEST-1', 'https://agro.example.com');
assert_p9(
    str_contains($pubUrl, 'app.php?code=SHS-AGRO-01&ref=REF-TEST-1') && !str_contains($pubUrl, 'access_token'),
    'Public APK link contains business code + ref without secrets'
);

// Chunked upload tests
assert_p9(
    app_release_parse_ini_bytes('8M') === 8388608 && app_release_effective_chunk_bytes() >= 65536,
    'INI parser and safe chunk size calculator work accurately'
);
$badChunk = app_release_store_chunk('../bad', 0, 2, $validApk, false, $tmpDir);
assert_p9(!$badChunk['ok'], 'Path traversal chunk upload ID rejected');

$chunkDirTest = $tmpDir . DIRECTORY_SEPARATOR . 'chunks';
$p1File = $tmpDir . DIRECTORY_SEPARATOR . 'p1.bin';
$p2File = $tmpDir . DIRECTORY_SEPARATOR . 'p2.bin';
file_put_contents($p1File, "PK\x03\x04" . str_repeat('X', 1500));
file_put_contents($p2File, str_repeat('Y', 1500));
$cRes1 = app_release_store_chunk('apk_test_upload_01', 0, 2, $p1File, false, $tmpDir);
$cRes2 = app_release_store_chunk('apk_test_upload_01', 1, 2, $p2File, false, $tmpDir);
assert_p9($cRes1['ok'] && $cRes2['ok'], 'APK chunks stored safely in private temp chunk directory');

$finRes = app_release_finalize_chunks('apk_test_upload_01', 2, 'AgroLedger.apk', '1.2.1', 13, 'Chunk upload build', $tmpDir);
assert_p9(
    $finRes['ok'] && ($finRes['release']['version_name'] ?? '') === '1.2.1' && (int) ($finRes['release']['file_size'] ?? 0) === 3004,
    'Multi-chunk APK assembled, validated, and published with exact merged byte length'
);

app_release_delete($tmpDir);
assert_p9(app_release_get_current($tmpDir) === null, 'APK release delete cleans up file & metadata');
@unlink($fakeApk);
@unlink($validApk);
@unlink($p1File);
@unlink($p2File);
@unlink($chunkDirTest . DIRECTORY_SEPARATOR . '.htaccess');
@rmdir($chunkDirTest);
@unlink($tmpDir . DIRECTORY_SEPARATOR . '.htaccess');
@rmdir($tmpDir);

echo "All Phase 9 tests passed!" . PHP_EOL;
