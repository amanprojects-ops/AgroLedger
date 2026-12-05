<?php
/**
 * AgroLedger - Phase 2 Multi-Business SaaS Auth & Security Tests
 * Uses SQLite in-memory PDO to verify SQL queries, tenant isolation, CSRF, and Bearer tokens.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/auth.php';

function assert_true(bool $cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$label}" . PHP_EOL);
        exit(1);
    }
    echo "[PASS] {$label}" . PHP_EOL;
}

// 1. CSRF token generation & verification
$_SESSION = [];
$token = csrf_token();
assert_true(strlen($token) === 64, 'CSRF token is 64 hex chars');
assert_true(verify_csrf($token), 'CSRF valid token passes');
assert_true(!verify_csrf('invalid-token'), 'CSRF invalid token rejected');

// 2. Phone sanitization
assert_true(sanitize_phone('+91 98000-00001') === '9800000001', 'Phone sanitizer strips +91 and dashes');
assert_true(sanitize_phone('09800000001') === '9800000001', 'Phone sanitizer strips leading 0');

// 3. Create in-memory SQLite schema matching MySQL auth/tenant tables
$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$pdo->exec('
CREATE TABLE businesses (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  business_code TEXT NOT NULL UNIQUE,
  name TEXT NOT NULL,
  owner_name TEXT NOT NULL,
  phone TEXT NOT NULL,
  district TEXT,
  plan_tier TEXT NOT NULL DEFAULT "starter",
  status TEXT NOT NULL DEFAULT "active"
);
CREATE TABLE users (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  business_id INTEGER NOT NULL,
  name TEXT NOT NULL,
  phone TEXT NOT NULL,
  email TEXT,
  password_hash TEXT NOT NULL,
  role TEXT NOT NULL DEFAULT "owner",
  is_active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE work_types (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  business_id INTEGER NOT NULL,
  machine_name TEXT NOT NULL,
  description TEXT
);
CREATE TABLE work_rates (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  business_id INTEGER NOT NULL,
  work_type_id INTEGER NOT NULL,
  operation_name TEXT NOT NULL,
  rate_per_katha REAL NOT NULL,
  is_active INTEGER NOT NULL DEFAULT 1
);
CREATE TABLE settings (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  business_id INTEGER NOT NULL,
  setting_key TEXT NOT NULL,
  setting_value TEXT
);
CREATE TABLE api_tokens (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  business_id INTEGER NOT NULL,
  user_id INTEGER NOT NULL,
  token_hash TEXT NOT NULL UNIQUE,
  device_name TEXT NOT NULL,
  last_used_at TEXT,
  expires_at TEXT
);
CREATE TABLE audit_logs (
  id INTEGER PRIMARY KEY AUTOINCREMENT,
  business_id INTEGER,
  user_id INTEGER,
  action TEXT NOT NULL,
  details TEXT,
  ip_address TEXT
);
');

// 4. Register Tenant A and verify auto-seeded Saharsa rates & settings
$regA = auth_register_business($pdo, [
    'business_name' => 'Maa Kali Tractor Agency',
    'owner_name' => 'Raju Singh',
    'phone' => '9876543210',
    'district' => 'Saharsa, Bihar',
    'business_code' => 'MK-01',
    'password' => 'secret123',
]);
assert_true($regA['ok'] === true, 'Tenant A registration succeeds');
assert_true(($regA['user']['business_code'] ?? '') === 'MK-01', 'Tenant A workspace code matches');

$rateCountA = (int) $pdo->query("SELECT COUNT(*) FROM work_rates WHERE business_id = 1")->fetchColumn();
assert_true($rateCountA === 4, 'Tenant A receives 4 default Saharsa work rates');

// 5. Register Tenant B and verify tenant isolation
$regB = auth_register_business($pdo, [
    'business_name' => 'Kosi Agro Hub',
    'owner_name' => 'Sohan Yadav',
    'phone' => '9123456789',
    'district' => 'Madhepura, Bihar',
    'business_code' => 'KH-02',
    'password' => 'pass999',
]);
assert_true($regB['ok'] === true, 'Tenant B registration succeeds');

// Cross-tenant login must fail
$crossLogin = auth_login($pdo, 'KH-02', '9876543210', 'secret123');
assert_true($crossLogin['ok'] === false, 'Tenant A user cannot login under Tenant B code');

// Valid Tenant A login succeeds
$validLogin = auth_login($pdo, 'mk-01', '+91 9876543210', 'secret123');
assert_true($validLogin['ok'] === true, 'Valid case-insensitive code & normalized phone login succeeds');

// 6. Bearer API token issuance & authentication
$bearer = api_issue_token($pdo, 1, 1, 'android-pixel');
assert_true(strlen($bearer) === 64, 'Bearer API token is 64 hex chars');
$authApi = api_authenticate_bearer($pdo, 'Bearer ' . $bearer);
assert_true($authApi !== null && $authApi['business_code'] === 'MK-01', 'Bearer token authenticates Tenant A');
assert_true(api_authenticate_bearer($pdo, 'Bearer wrongtoken') === null, 'Invalid Bearer token rejected');

// 7. Logout clears session
auth_logout();
assert_true(!auth_check(), 'Logout clears authenticated session');

echo 'All AgroLedger Phase 2 auth tests passed.' . PHP_EOL;
