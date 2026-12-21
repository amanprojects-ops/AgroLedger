<?php
/**
 * AgroLedger - Phase 10 Tests: Platform Super Admin, Tenants CRUD, Subscriptions,
 * Encrypted Universal Payment Gateway & Global/Per-Tenant Feature Management
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/services/platform_admin_service.php';
require_once dirname(__DIR__) . '/includes/services/sync_service.php';

function assert_p10(bool $cond, string $label): void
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
CREATE TABLE platform_admins (id INTEGER PRIMARY KEY AUTOINCREMENT, name TEXT NOT NULL, username TEXT NOT NULL UNIQUE, email TEXT, password_hash TEXT NOT NULL, is_active INTEGER DEFAULT 1, last_login_at TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE subscription_plans (id INTEGER PRIMARY KEY AUTOINCREMENT, plan_code TEXT NOT NULL UNIQUE, name TEXT NOT NULL, price_monthly REAL DEFAULT 0, price_yearly REAL DEFAULT 0, billing_cycle TEXT DEFAULT "monthly", duration_days INTEGER DEFAULT 30, max_customers INTEGER DEFAULT 0, max_users INTEGER DEFAULT 5, features_json TEXT, description TEXT, is_active INTEGER DEFAULT 1, created_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE tenant_subscriptions (id INTEGER PRIMARY KEY AUTOINCREMENT, business_id INTEGER NOT NULL, plan_id INTEGER, plan_code TEXT NOT NULL DEFAULT "starter", plan_name TEXT NOT NULL DEFAULT "Starter", amount_paid REAL DEFAULT 0, billing_cycle TEXT DEFAULT "monthly", starts_at TEXT NOT NULL, ends_at TEXT NOT NULL, status TEXT DEFAULT "active", payment_gateway TEXT, gateway_txn_id TEXT, notes TEXT, created_at TEXT DEFAULT CURRENT_TIMESTAMP, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
CREATE TABLE platform_settings (id INTEGER PRIMARY KEY AUTOINCREMENT, setting_key TEXT NOT NULL UNIQUE, setting_value TEXT, is_secret INTEGER DEFAULT 0, updated_at TEXT DEFAULT CURRENT_TIMESTAMP);
');

// 1. Platform Super Admin creation, login & password update
assert_p10(platform_admin_count($pdo) === 0, 'Initial platform admin count is 0');
$admRes = platform_admin_create($pdo, [
    'name' => 'Master Owner',
    'username' => 'superowner',
    'email' => 'owner@agro.local',
    'password' => 'SecretMaster99',
], true);
assert_p10($admRes['ok'] && platform_admin_user() !== null, 'First Super Admin created and signed in cleanly');

$badLogin = platform_admin_login($pdo, 'superowner', 'wrongpass');
assert_p10(!$badLogin['ok'], 'Super Admin wrong password rejected');

$goodLogin = platform_admin_login($pdo, 'superowner', 'SecretMaster99');
assert_p10($goodLogin['ok'], 'Super Admin valid login succeeds');

$pwdUpd = platform_admin_change_password($pdo, (int) $admRes['admin']['id'], 'SecretMaster99', 'NewMaster77');
assert_p10($pwdUpd['ok'] && platform_admin_login($pdo, 'superowner', 'NewMaster77')['ok'], 'Super Admin password changed cleanly');

// 2. Universal Payment Gateway (ID + Encrypted Password)
$badGw = platform_gateway_save($pdo, ['provider' => 'razorpay', 'is_enabled' => true, 'merchant_id' => '']);
assert_p10(!$badGw['ok'], 'Cannot enable Universal Gateway without Merchant/Gateway ID');

$okGw = platform_gateway_save($pdo, [
    'provider' => 'razorpay',
    'display_name' => 'AgroPay Universal',
    'mode' => 'live',
    'merchant_id' => 'rzp_live_12345678',
    'password_secret' => 'SuperSecretPgPass4567',
    'webhook_secret' => 'whsec_test_9988',
    'checkout_url' => 'https://pay.example.com/checkout',
    'currency' => 'inr',
    'is_enabled' => true,
]);
assert_p10($okGw['ok'], 'Universal Payment Gateway saved with encrypted secrets');

$storedCipher = (string) platform_setting_get($pdo, 'universal_gateway_password', '');
assert_p10(
    $storedCipher !== '' && $storedCipher !== 'SuperSecretPgPass4567' && str_starts_with($storedCipher, 'encv1:'),
    'Gateway password is encrypted in platform_settings (never plaintext)'
);

$gwPublic = platform_gateway_get($pdo, false);
assert_p10(
    $gwPublic['has_password'] && str_ends_with($gwPublic['masked_password'], '4567') && !isset($gwPublic['password_secret']),
    'Gateway safe read masks password and omits plain secret'
);

// Updating without password preserves existing encrypted secret
platform_gateway_save($pdo, [
    'provider' => 'cashfree',
    'mode' => 'test',
    'merchant_id' => 'cf_id_01',
    'password_secret' => '',
    'is_enabled' => true,
]);
$gwPlain = platform_gateway_get($pdo, true);
assert_p10(
    $gwPlain['provider'] === 'cashfree' && $gwPlain['password_secret'] === 'SuperSecretPgPass4567',
    'Blank password on gateway save preserves existing encrypted secret'
);

// 3. Subscription Plans CRUD
$plans = platform_plan_list($pdo);
assert_p10(count($plans) === 3, '3 default subscription plans auto-seeded');

$goldRes = platform_plan_save($pdo, [
    'plan_code' => 'gold_custom',
    'name' => 'Gold Custom Fleet',
    'price_monthly' => 799,
    'price_yearly' => 7999,
    'billing_cycle' => 'yearly',
    'duration_days' => 365,
    'features' => [
        'work_khata' => true,
        'trolley_products' => true,
        'upi_qr_links' => true,
        'referrals_fees' => false,
        'reports_export' => true,
        'backup_restore' => true,
        'offline_android_sync' => true,
        'apk_distribution' => true,
        'payment_gateway' => true,
    ],
]);
assert_p10($goldRes['ok'] && (int) $goldRes['id'] > 0, 'Custom subscription plan created');
$goldPlanId = (int) $goldRes['id'];

// 4. Tenant Create (does not replace Super Admin session) + Subscription Assignment + Features
$tenant1Res = platform_tenant_create($pdo, [
    'business_name' => 'Kosi Fleet Hub',
    'owner_name' => 'Vikash Yadav',
    'phone' => '9876543210',
    'district' => 'Saharsa, Bihar',
    'business_code' => 'KOSI-88',
    'password' => 'bizpass123',
    'plan_id' => $goldPlanId,
    'status' => 'active',
]);
assert_p10(
    $tenant1Res['ok'] && $tenant1Res['business_code'] === 'KOSI-88' && platform_admin_user() !== null,
    'New business created from Super Admin with Gold plan while preserving admin session'
);
$bizId1 = (int) $tenant1Res['business_id'];

// Verify plan features applied (referrals_fees disabled in gold_custom)
assert_p10(!tenant_has_feature($pdo, $bizId1, 'referrals_fees'), 'Subscription plan disables referrals_fees for Gold Custom tenant');
assert_p10(tenant_has_feature($pdo, $bizId1, 'work_khata'), 'Subscription plan enables work_khata');

// Per-tenant force enable override works cleanly
platform_tenant_update($pdo, $bizId1, [
    'feature_overrides' => ['referrals_fees' => '1', 'reports_export' => '0'],
]);
assert_p10(
    tenant_has_feature($pdo, $bizId1, 'referrals_fees') && !tenant_has_feature($pdo, $bizId1, 'reports_export'),
    'Per-tenant feature overrides cleanly toggle features'
);

// Suspend & reactivate tenant enforces auth_login
platform_tenant_update($pdo, $bizId1, ['status' => 'suspended']);
$suspLogin = auth_login($pdo, 'KOSI-88', '9876543210', 'bizpass123');
assert_p10(!$suspLogin['ok'], 'Suspended business login blocked immediately');

platform_tenant_update($pdo, $bizId1, ['status' => 'active']);
platform_tenant_reset_password($pdo, $bizId1, 'resetPass88');
$actLogin = auth_login($pdo, 'KOSI-88', '9876543210', 'resetPass88');
assert_p10($actLogin['ok'], 'Reactivated tenant with admin-reset password signs in cleanly');

// Subscription renew & plan delete safety
$subs = platform_subscription_list($pdo, $bizId1);
assert_p10(count($subs) === 1, 'Initial subscription recorded for created tenant');
$origEnd = (string) $subs[0]['ends_at'];
$renewRes = platform_subscription_update($pdo, (int) $subs[0]['id'], ['extend_days' => 30]);
$subsAfter = platform_subscription_list($pdo, $bizId1);
assert_p10($renewRes['ok'] && (string) $subsAfter[0]['ends_at'] > $origEnd, 'Subscription extended by 30 days');

$delPlan = platform_plan_delete($pdo, $goldPlanId);
assert_p10($delPlan['ok'] && $delPlan['deactivated'], 'In-use plan deactivated rather than broken');

// Sync snapshot exposes features & safe gateway status without secrets
$snap = sync_pull_snapshot($pdo, $bizId1);
assert_p10(
    isset($snap['features'], $snap['payment_gateway'])
    && $snap['payment_gateway']['enabled'] === true
    && !isset($snap['payment_gateway']['password_secret'])
    && !isset($snap['payment_gateway']['merchant_id']),
    'Sync snapshot exposes safe gateway flags and feature map without leaking merchant ID or password'
);

// Delete tenant cascades cleanly
$delBiz = platform_tenant_delete($pdo, $bizId1);
assert_p10($delBiz['ok'] && platform_tenant_find($pdo, $bizId1) === null, 'Tenant deleted cleanly');

echo "All Phase 10 Super Admin & Universal Gateway tests passed!" . PHP_EOL;
