<?php
/**
 * AgroLedger - Super Admin / Platform Management Service
 * Manages Master Admin Auth, SaaS Tenants, Subscription Plans, Tenant Subscriptions,
 * Encrypted Universal Payment Gateway Credentials & Platform Metrics.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/auth.php';
require_once dirname(__DIR__) . '/security.php';
require_once __DIR__ . '/feature_service.php';
require_once __DIR__ . '/app_release_service.php';

/**
 * Derive a 32-byte encryption key for platform secrets (gateway password/webhook secret).
 */
function _platform_crypto_key(): string
{
    $secret = agro_api_secret();
    $material = $secret !== '' ? $secret : (AGRO_ROOT . '|' . php_uname('n') . '|agro_platform_key_v1');
    return hash('sha256', $material, true);
}

/**
 * Encrypt sensitive credential before storing in platform_settings.
 */
function platform_encrypt_secret(string $plain): string
{
    if ($plain === '') {
        return '';
    }
    if (function_exists('openssl_encrypt')) {
        $iv = random_bytes(16);
        $cipher = openssl_encrypt($plain, 'AES-256-CBC', _platform_crypto_key(), OPENSSL_RAW_DATA, $iv);
        if ($cipher !== false) {
            $hmac = hash_hmac('sha256', $iv . $cipher, _platform_crypto_key(), true);
            return 'encv1:' . base64_encode($iv . $hmac . $cipher);
        }
    }
    return 'plain:' . base64_encode($plain);
}

/**
 * Decrypt stored sensitive credential safely.
 */
function platform_decrypt_secret(string $stored): string
{
    if ($stored === '') {
        return '';
    }
    if (str_starts_with($stored, 'encv1:')) {
        $raw = base64_decode(substr($stored, 6), true);
        if (!is_string($raw) || strlen($raw) <= 48 || !function_exists('openssl_decrypt')) {
            return '';
        }
        $iv = substr($raw, 0, 16);
        $hmac = substr($raw, 16, 32);
        $cipher = substr($raw, 48);
        $calc = hash_hmac('sha256', $iv . $cipher, _platform_crypto_key(), true);
        if (!hash_equals($hmac, $calc)) {
            return '';
        }
        $dec = openssl_decrypt($cipher, 'AES-256-CBC', _platform_crypto_key(), OPENSSL_RAW_DATA, $iv);
        return is_string($dec) ? $dec : '';
    }
    if (str_starts_with($stored, 'plain:')) {
        $dec = base64_decode(substr($stored, 6), true);
        return is_string($dec) ? $dec : '';
    }
    return $stored;
}

/**
 * Mask a secret showing only trailing 4 chars for admin confirmation without revealing full value.
 */
function _platform_mask_secret(string $plain): string
{
    $len = strlen($plain);
    if ($len === 0) {
        return '';
    }
    if ($len <= 4) {
        return str_repeat('•', $len);
    }
    return str_repeat('•', min(12, $len - 4)) . substr($plain, -4);
}

// ============================================================================
// 1. Platform Super Admin Authentication
// ============================================================================

/**
 * Count registered Super Admin accounts.
 */
function platform_admin_count(PDO $pdo): int
{
    if (!agro_table_exists($pdo, 'platform_admins')) {
        return 0;
    }
    return (int) $pdo->query('SELECT COUNT(*) FROM platform_admins WHERE is_active = 1')->fetchColumn();
}

/**
 * List platform admins (excluding password hashes).
 *
 * @return array<int, array<string, mixed>>
 */
function platform_admin_list(PDO $pdo): array
{
    if (!agro_table_exists($pdo, 'platform_admins')) {
        return [];
    }
    return $pdo->query(
        'SELECT id, name, username, email, is_active, last_login_at, created_at FROM platform_admins ORDER BY id ASC'
    )->fetchAll();
}

/**
 * Return currently logged-in platform super admin from session.
 *
 * @return array<string, mixed>|null
 */
function platform_admin_user(): ?array
{
    return isset($_SESSION['platform_admin']) && is_array($_SESSION['platform_admin'])
        ? $_SESSION['platform_admin']
        : null;
}

/**
 * Sign out only the platform super admin session.
 */
function platform_admin_logout(): void
{
    unset($_SESSION['platform_admin']);
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
}

/**
 * Create a platform super admin account (first-time setup or additional admin).
 *
 * @param array{name?:string,username?:string,email?:string,password?:string} $input
 * @return array{ok:bool,error:?string,admin?:array<string,mixed>}
 */
function platform_admin_create(PDO $pdo, array $input, bool $establishSession = false): array
{
    if (!agro_table_exists($pdo, 'platform_admins')) {
        return ['ok' => false, 'error' => 'platform_admins table not initialized.'];
    }
    $name = trim((string) ($input['name'] ?? ''));
    $username = strtolower(trim((string) ($input['username'] ?? '')));
    $username = preg_replace('/[^a-z0-9._\-]/', '', $username) ?? '';
    $email = trim((string) ($input['email'] ?? ''));
    $password = (string) ($input['password'] ?? '');

    if ($name === '' || strlen($username) < 3) {
        return ['ok' => false, 'error' => 'Admin Name और कम से कम 3 अक्षरों का Username दर्ज करें।'];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'error' => 'Password कम से कम 6 अक्षरों का होना चाहिए।'];
    }

    $chk = $pdo->prepare('SELECT 1 FROM platform_admins WHERE username = ? LIMIT 1');
    $chk->execute([$username]);
    if ($chk->fetchColumn()) {
        return ['ok' => false, 'error' => "Username '{$username}' पहले से मौजूद है।"];
    }

    $stmt = $pdo->prepare(
        'INSERT INTO platform_admins (name, username, email, password_hash, is_active) VALUES (?, ?, ?, ?, 1)'
    );
    $stmt->execute([
        substr($name, 0, 120),
        substr($username, 0, 80),
        $email !== '' ? substr($email, 0, 150) : null,
        password_hash($password, PASSWORD_BCRYPT),
    ]);
    $id = (int) $pdo->lastInsertId();

    $admin = [
        'id' => $id,
        'name' => $name,
        'username' => $username,
        'email' => $email,
    ];
    if ($establishSession) {
        if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
        $_SESSION['platform_admin'] = $admin;
    }

    record_audit_log($pdo, null, null, 'platform_admin_created', "Admin: {$username}");
    return ['ok' => true, 'error' => null, 'admin' => $admin];
}

/**
 * Authenticate Super Admin login cleanly.
 *
 * @return array{ok:bool,error:?string,admin?:array<string,mixed>}
 */
function platform_admin_login(PDO $pdo, string $username, string $password): array
{
    $uname = strtolower(trim($username));
    if ($uname === '' || $password === '') {
        return ['ok' => false, 'error' => 'Username और Password दोनों जरूरी हैं।'];
    }
    if (!agro_table_exists($pdo, 'platform_admins')) {
        return ['ok' => false, 'error' => 'Super Admin schema अभी तैयार नहीं है।'];
    }

    $stmt = $pdo->prepare('SELECT * FROM platform_admins WHERE username = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$uname]);
    $row = $stmt->fetch();

    if (!$row || !password_verify($password, (string) $row['password_hash'])) {
        record_audit_log($pdo, null, null, 'platform_admin_login_failed', "User: {$uname}");
        return ['ok' => false, 'error' => 'गलत Admin Username या Password।'];
    }

    $pdo->prepare('UPDATE platform_admins SET last_login_at = ? WHERE id = ?')->execute([
        date('Y-m-d H:i:s'),
        (int) $row['id'],
    ]);

    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }
    $admin = [
        'id' => (int) $row['id'],
        'name' => (string) $row['name'],
        'username' => (string) $row['username'],
        'email' => (string) ($row['email'] ?? ''),
    ];
    $_SESSION['platform_admin'] = $admin;
    record_audit_log($pdo, null, null, 'platform_admin_login', "Admin: {$uname}");
    return ['ok' => true, 'error' => null, 'admin' => $admin];
}

/**
 * Update Super Admin password after verifying current password.
 *
 * @return array{ok:bool,error:?string}
 */
function platform_admin_change_password(PDO $pdo, int $adminId, string $currentPassword, string $newPassword): array
{
    if (strlen($newPassword) < 6) {
        return ['ok' => false, 'error' => 'नया Password कम से कम 6 अक्षरों का होना चाहिए।'];
    }
    $stmt = $pdo->prepare('SELECT id, password_hash FROM platform_admins WHERE id = ? LIMIT 1');
    $stmt->execute([$adminId]);
    $row = $stmt->fetch();
    if (!$row || !password_verify($currentPassword, (string) $row['password_hash'])) {
        return ['ok' => false, 'error' => 'वर्तमान Password गलत है।'];
    }
    $pdo->prepare('UPDATE platform_admins SET password_hash = ? WHERE id = ?')->execute([
        password_hash($newPassword, PASSWORD_BCRYPT),
        $adminId,
    ]);
    return ['ok' => true, 'error' => null];
}

// ============================================================================
// 2. Universal Payment Gateway Configuration (Encrypted at Rest)
// ============================================================================

/**
 * Supported universal payment gateway presets.
 *
 * @return array<string, string>
 */
function platform_gateway_providers(): array
{
    return [
        'razorpay' => 'Razorpay Universal',
        'cashfree' => 'Cashfree Payment Gateway',
        'phonepe' => 'PhonePe Business PG',
        'paytm' => 'Paytm Business PG',
        'stripe' => 'Stripe Payments',
        'custom' => 'Custom / Universal PG API',
    ];
}

/**
 * Read configured Universal Payment Gateway settings.
 * Plain password/secret is NEVER returned unless $includePlainSecret = true.
 *
 * @return array<string, mixed>
 */
function platform_gateway_get(PDO $pdo, bool $includePlainSecret = false): array
{
    $raw = platform_setting_get($pdo, 'universal_gateway_json');
    $cfg = is_string($raw) && $raw !== '' ? json_decode($raw, true) : [];
    if (!is_array($cfg)) {
        $cfg = [];
    }

    $encPass = (string) platform_setting_get($pdo, 'universal_gateway_password', '');
    $encWebhook = (string) platform_setting_get($pdo, 'universal_gateway_webhook_secret', '');
    $plainPass = platform_decrypt_secret($encPass);
    $plainWebhook = platform_decrypt_secret($encWebhook);

    $out = [
        'provider' => (string) ($cfg['provider'] ?? 'razorpay'),
        'display_name' => (string) ($cfg['display_name'] ?? 'AgroLedger Online Checkout'),
        'mode' => (($cfg['mode'] ?? 'test') === 'live') ? 'live' : 'test',
        'merchant_id' => (string) ($cfg['merchant_id'] ?? ''),
        'has_password' => $plainPass !== '',
        'masked_password' => _platform_mask_secret($plainPass),
        'has_webhook_secret' => $plainWebhook !== '',
        'masked_webhook_secret' => _platform_mask_secret($plainWebhook),
        'checkout_url' => (string) ($cfg['checkout_url'] ?? ''),
        'callback_url' => (string) ($cfg['callback_url'] ?? ''),
        'currency' => (string) ($cfg['currency'] ?? 'INR'),
        'is_enabled' => !empty($cfg['is_enabled']),
    ];

    if ($includePlainSecret) {
        $out['password_secret'] = $plainPass;
        $out['webhook_secret'] = $plainWebhook;
    }
    return $out;
}

/**
 * Save Universal Payment Gateway settings securely (encrypting password & webhook secret).
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string}
 */
function platform_gateway_save(PDO $pdo, array $input): array
{
    $provider = strtolower(trim((string) ($input['provider'] ?? 'razorpay')));
    $providers = platform_gateway_providers();
    if (!array_key_exists($provider, $providers)) {
        $provider = 'custom';
    }
    $mode = (($input['mode'] ?? 'test') === 'live') ? 'live' : 'test';
    $displayName = trim((string) ($input['display_name'] ?? 'AgroLedger Online Checkout'));
    $merchantId = trim((string) ($input['merchant_id'] ?? ''));
    $checkoutUrl = trim((string) ($input['checkout_url'] ?? ''));
    $callbackUrl = trim((string) ($input['callback_url'] ?? ''));
    $currency = strtoupper(trim((string) ($input['currency'] ?? 'INR')));
    $isEnabled = !empty($input['is_enabled']);

    if ($checkoutUrl !== '' && !filter_var($checkoutUrl, FILTER_VALIDATE_URL)) {
        return ['ok' => false, 'error' => 'कृपया सही Checkout URL दर्ज करें (या खाली छोड़ दें)।'];
    }
    if ($callbackUrl !== '' && !filter_var($callbackUrl, FILTER_VALIDATE_URL)) {
        return ['ok' => false, 'error' => 'कृपया सही Callback URL दर्ज करें (या खाली छोड़ दें)।'];
    }

    if ($isEnabled && $merchantId === '') {
        return ['ok' => false, 'error' => 'Gateway चालू करने के लिए Merchant / Gateway ID जरूरी है।'];
    }

    $cfg = [
        'provider' => $provider,
        'display_name' => $displayName !== '' ? substr($displayName, 0, 120) : $providers[$provider],
        'mode' => $mode,
        'merchant_id' => substr($merchantId, 0, 180),
        'checkout_url' => substr($checkoutUrl, 0, 255),
        'callback_url' => substr($callbackUrl, 0, 255),
        'currency' => substr($currency !== '' ? $currency : 'INR', 0, 8),
        'is_enabled' => $isEnabled,
    ];
    platform_setting_set($pdo, 'universal_gateway_json', json_encode($cfg, JSON_UNESCAPED_UNICODE) ?: '{}', false);

    if (!empty($input['clear_password'])) {
        platform_setting_set($pdo, 'universal_gateway_password', '', true);
    } elseif (isset($input['password_secret']) && trim((string) $input['password_secret']) !== '') {
        platform_setting_set(
            $pdo,
            'universal_gateway_password',
            platform_encrypt_secret(trim((string) $input['password_secret'])),
            true
        );
    }

    if (!empty($input['clear_webhook_secret'])) {
        platform_setting_set($pdo, 'universal_gateway_webhook_secret', '', true);
    } elseif (isset($input['webhook_secret']) && trim((string) $input['webhook_secret']) !== '') {
        platform_setting_set(
            $pdo,
            'universal_gateway_webhook_secret',
            platform_encrypt_secret(trim((string) $input['webhook_secret'])),
            true
        );
    }

    // Keep global payment_gateway toggle aligned when gateway enabled state explicitly saved
    $globalFlags = platform_global_features($pdo);
    $globalFlags['payment_gateway'] = $isEnabled;
    platform_save_global_features($pdo, $globalFlags);

    record_audit_log($pdo, null, null, 'platform_gateway_saved', "Provider: {$provider}, Mode: {$mode}");
    return ['ok' => true, 'error' => null];
}

// ============================================================================
// 3. Subscription Plans CRUD
// ============================================================================

/**
 * Idempotently seed default Starter, Pro, and Enterprise subscription plans when empty.
 */
function platform_seed_default_plans(PDO $pdo): void
{
    if (!agro_table_exists($pdo, 'subscription_plans')) {
        return;
    }
    $count = (int) $pdo->query('SELECT COUNT(*) FROM subscription_plans')->fetchColumn();
    if ($count > 0) {
        return;
    }

    $allEnabled = [];
    foreach (platform_feature_catalog() as $k => $meta) {
        $allEnabled[$k] = true;
    }
    $starterFeatures = $allEnabled;
    $starterFeatures['payment_gateway'] = false;

    $defaults = [
        [
            'plan_code' => 'starter',
            'name' => 'Starter Trial Plan',
            'price_monthly' => 0.00,
            'price_yearly' => 0.00,
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
            'max_customers' => 100,
            'max_users' => 2,
            'features_json' => json_encode($starterFeatures, JSON_UNESCAPED_UNICODE),
            'description' => '30-day starter access with Land Khata & Customers',
        ],
        [
            'plan_code' => 'pro',
            'name' => 'Pro Tractor Business',
            'price_monthly' => 499.00,
            'price_yearly' => 4999.00,
            'billing_cycle' => 'monthly',
            'duration_days' => 30,
            'max_customers' => 0,
            'max_users' => 10,
            'features_json' => json_encode($allEnabled, JSON_UNESCAPED_UNICODE),
            'description' => 'Unlimited customers, UPI QR, Referrals & Android Offline Sync',
        ],
        [
            'plan_code' => 'enterprise',
            'name' => 'Enterprise Agency Hub',
            'price_monthly' => 999.00,
            'price_yearly' => 9999.00,
            'billing_cycle' => 'yearly',
            'duration_days' => 365,
            'max_customers' => 0,
            'max_users' => 50,
            'features_json' => json_encode($allEnabled, JSON_UNESCAPED_UNICODE),
            'description' => 'Annual fleet plan with full referrals, gateway & APK portal',
        ],
    ];

    $ins = $pdo->prepare(
        'INSERT INTO subscription_plans
         (plan_code, name, price_monthly, price_yearly, billing_cycle, duration_days, max_customers, max_users, features_json, description, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, 1)'
    );
    foreach ($defaults as $d) {
        $ins->execute([
            $d['plan_code'],
            $d['name'],
            $d['price_monthly'],
            $d['price_yearly'],
            $d['billing_cycle'],
            $d['duration_days'],
            $d['max_customers'],
            $d['max_users'],
            $d['features_json'],
            $d['description'],
        ]);
    }
}

/**
 * List all subscription plans.
 *
 * @return array<int, array<string, mixed>>
 */
function platform_plan_list(PDO $pdo, bool $onlyActive = false): array
{
    if (!agro_table_exists($pdo, 'subscription_plans')) {
        return [];
    }
    platform_seed_default_plans($pdo);

    $sql = 'SELECT * FROM subscription_plans';
    if ($onlyActive) {
        $sql .= ' WHERE is_active = 1';
    }
    $sql .= ' ORDER BY price_monthly ASC, id ASC';
    $rows = $pdo->query($sql)->fetchAll();

    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['price_monthly'] = round((float) $r['price_monthly'], 2);
        $r['price_yearly'] = round((float) $r['price_yearly'], 2);
        $r['duration_days'] = (int) $r['duration_days'];
        $r['max_customers'] = (int) $r['max_customers'];
        $r['max_users'] = (int) $r['max_users'];
        $r['is_active'] = (int) $r['is_active'];
        $decoded = is_string($r['features_json'] ?? null) ? json_decode((string) $r['features_json'], true) : [];
        $r['features'] = is_array($decoded) ? $decoded : [];
    }
    return $rows;
}

/**
 * Find one subscription plan by ID.
 *
 * @return array<string, mixed>|null
 */
function platform_plan_find(PDO $pdo, int $planId): ?array
{
    if (!agro_table_exists($pdo, 'subscription_plans') || $planId <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM subscription_plans WHERE id = ? LIMIT 1');
    $st->execute([$planId]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    $row['price_monthly'] = round((float) $row['price_monthly'], 2);
    $row['price_yearly'] = round((float) $row['price_yearly'], 2);
    $row['duration_days'] = (int) $row['duration_days'];
    $row['max_customers'] = (int) $row['max_customers'];
    $row['max_users'] = (int) $row['max_users'];
    $row['is_active'] = (int) $row['is_active'];
    $decoded = is_string($row['features_json'] ?? null) ? json_decode((string) $row['features_json'], true) : [];
    $row['features'] = is_array($decoded) ? $decoded : [];
    return $row;
}

/**
 * Create or update a SaaS subscription plan.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function platform_plan_save(PDO $pdo, array $input, ?int $planId = null): array
{
    if (!agro_table_exists($pdo, 'subscription_plans')) {
        return ['ok' => false, 'error' => 'subscription_plans table unavailable.', 'id' => null];
    }

    $rawCode = strtolower(trim((string) ($input['plan_code'] ?? '')));
    $planCode = preg_replace('/[^a-z0-9_\-]/', '', $rawCode) ?? '';
    $name = trim((string) ($input['name'] ?? ''));
    $priceMonthly = max(0.0, round((float) ($input['price_monthly'] ?? 0), 2));
    $priceYearly = max(0.0, round((float) ($input['price_yearly'] ?? 0), 2));
    $cycle = strtolower(trim((string) ($input['billing_cycle'] ?? 'monthly')));
    if (!in_array($cycle, ['monthly', 'yearly', 'lifetime'], true)) {
        $cycle = 'monthly';
    }
    $durationDays = max(1, (int) ($input['duration_days'] ?? ($cycle === 'yearly' ? 365 : ($cycle === 'lifetime' ? 3650 : 30))));
    $maxCustomers = max(0, (int) ($input['max_customers'] ?? 0));
    $maxUsers = max(1, (int) ($input['max_users'] ?? 5));
    $description = trim((string) ($input['description'] ?? ''));
    $isActive = array_key_exists('is_active', $input) ? (!empty($input['is_active']) ? 1 : 0) : 1;

    $featuresInput = isset($input['features']) && is_array($input['features']) ? $input['features'] : [];
    $features = [];
    foreach (platform_feature_catalog() as $k => $meta) {
        $features[$k] = isset($input['features']) ? !empty($featuresInput[$k]) : (bool) $meta['default'];
    }
    $featuresJson = json_encode($features, JSON_UNESCAPED_UNICODE) ?: '{}';

    if ($planCode === '' || $name === '') {
        return ['ok' => false, 'error' => 'Plan Code और Plan Name दोनों जरूरी हैं।', 'id' => $planId];
    }

    if ($planId !== null && $planId > 0) {
        if (platform_plan_find($pdo, $planId) === null) {
            return ['ok' => false, 'error' => 'Subscription plan not found.', 'id' => null];
        }
        $dup = $pdo->prepare('SELECT 1 FROM subscription_plans WHERE plan_code = ? AND id != ? LIMIT 1');
        $dup->execute([$planCode, $planId]);
        if ($dup->fetchColumn()) {
            return ['ok' => false, 'error' => "Plan code '{$planCode}' पहले से मौजूद है।", 'id' => $planId];
        }
        $upd = $pdo->prepare(
            'UPDATE subscription_plans
             SET plan_code = ?, name = ?, price_monthly = ?, price_yearly = ?, billing_cycle = ?,
                 duration_days = ?, max_customers = ?, max_users = ?, features_json = ?, description = ?, is_active = ?
             WHERE id = ?'
        );
        $upd->execute([
            substr($planCode, 0, 40),
            substr($name, 0, 100),
            $priceMonthly,
            $priceYearly,
            $cycle,
            $durationDays,
            $maxCustomers,
            $maxUsers,
            $featuresJson,
            substr($description, 0, 255),
            $isActive,
            $planId,
        ]);
        return ['ok' => true, 'error' => null, 'id' => $planId];
    }

    $dup = $pdo->prepare('SELECT 1 FROM subscription_plans WHERE plan_code = ? LIMIT 1');
    $dup->execute([$planCode]);
    if ($dup->fetchColumn()) {
        return ['ok' => false, 'error' => "Plan code '{$planCode}' पहले से मौजूद है।", 'id' => null];
    }

    $ins = $pdo->prepare(
        'INSERT INTO subscription_plans
         (plan_code, name, price_monthly, price_yearly, billing_cycle, duration_days, max_customers, max_users, features_json, description, is_active)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $ins->execute([
        substr($planCode, 0, 40),
        substr($name, 0, 100),
        $priceMonthly,
        $priceYearly,
        $cycle,
        $durationDays,
        $maxCustomers,
        $maxUsers,
        $featuresJson,
        substr($description, 0, 255),
        $isActive,
    ]);
    return ['ok' => true, 'error' => null, 'id' => (int) $pdo->lastInsertId()];
}

/**
 * Delete or deactivate a subscription plan.
 *
 * @return array{ok:bool,error:?string,deactivated:bool}
 */
function platform_plan_delete(PDO $pdo, int $planId): array
{
    if (platform_plan_find($pdo, $planId) === null) {
        return ['ok' => false, 'error' => 'Subscription plan not found.', 'deactivated' => false];
    }
    if (agro_table_exists($pdo, 'tenant_subscriptions')) {
        $chk = $pdo->prepare('SELECT COUNT(*) FROM tenant_subscriptions WHERE plan_id = ?');
        $chk->execute([$planId]);
        if ((int) $chk->fetchColumn() > 0) {
            $pdo->prepare('UPDATE subscription_plans SET is_active = 0 WHERE id = ?')->execute([$planId]);
            return ['ok' => true, 'error' => null, 'deactivated' => true];
        }
    }
    $pdo->prepare('DELETE FROM subscription_plans WHERE id = ?')->execute([$planId]);
    return ['ok' => true, 'error' => null, 'deactivated' => false];
}

// ============================================================================
// 4. Tenant Subscriptions CRUD
// ============================================================================

/**
 * List tenant subscription records.
 *
 * @return array<int, array<string, mixed>>
 */
function platform_subscription_list(PDO $pdo, int $businessId = 0, string $status = ''): array
{
    if (!agro_table_exists($pdo, 'tenant_subscriptions')) {
        return [];
    }
    $sql = 'SELECT ts.*, b.name AS business_name, b.business_code, b.owner_name, b.phone AS owner_phone
            FROM tenant_subscriptions ts
            INNER JOIN businesses b ON b.id = ts.business_id
            WHERE 1=1';
    $params = [];

    if ($businessId > 0) {
        $sql .= ' AND ts.business_id = ?';
        $params[] = $businessId;
    }
    if ($status !== '' && in_array($status, ['active', 'trial', 'expired', 'cancelled'], true)) {
        $sql .= ' AND ts.status = ?';
        $params[] = $status;
    }
    $sql .= ' ORDER BY ts.id DESC';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['business_id'] = (int) $r['business_id'];
        $r['plan_id'] = $r['plan_id'] !== null ? (int) $r['plan_id'] : null;
        $r['amount_paid'] = round((float) $r['amount_paid'], 2);
    }
    return $rows;
}

/**
 * Map arbitrary plan code to businesses.plan_tier ENUM('starter','pro','enterprise').
 */
function _platform_map_business_tier(string $planCode): string
{
    $c = strtolower(trim($planCode));
    if (in_array($c, ['starter', 'pro', 'enterprise'], true)) {
        return $c;
    }
    if (str_contains($c, 'ent')) {
        return 'enterprise';
    }
    if (str_contains($c, 'pro')) {
        return 'pro';
    }
    return 'starter';
}

/**
 * Assign a new subscription to a business tenant (optionally cancelling old active ones and syncing business status).
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,id:?int}
 */
function platform_subscription_assign(PDO $pdo, array $input): array
{
    if (!agro_table_exists($pdo, 'tenant_subscriptions')) {
        return ['ok' => false, 'error' => 'tenant_subscriptions table unavailable.', 'id' => null];
    }

    $businessId = (int) ($input['business_id'] ?? 0);
    $biz = platform_tenant_find($pdo, $businessId);
    if ($biz === null) {
        return ['ok' => false, 'error' => 'कृपया सही Business चुनें।', 'id' => null];
    }

    $planId = !empty($input['plan_id']) ? (int) $input['plan_id'] : null;
    $planRow = $planId !== null ? platform_plan_find($pdo, $planId) : null;

    $planCode = trim((string) ($input['plan_code'] ?? ($planRow['plan_code'] ?? 'starter')));
    $planName = trim((string) ($input['plan_name'] ?? ($planRow['name'] ?? ucfirst($planCode))));
    $cycle = strtolower(trim((string) ($input['billing_cycle'] ?? ($planRow['billing_cycle'] ?? 'monthly'))));
    if (!in_array($cycle, ['monthly', 'yearly', 'lifetime'], true)) {
        $cycle = 'monthly';
    }

    $defaultPrice = 0.0;
    if ($planRow !== null) {
        $defaultPrice = $cycle === 'yearly' ? (float) $planRow['price_yearly'] : (float) $planRow['price_monthly'];
    }
    $amountPaid = isset($input['amount_paid']) && $input['amount_paid'] !== ''
        ? max(0.0, round((float) $input['amount_paid'], 2))
        : $defaultPrice;

    $startsAt = trim((string) ($input['starts_at'] ?? date('Y-m-d')));
    if ($startsAt === '') {
        $startsAt = date('Y-m-d');
    }

    $days = $planRow !== null ? max(1, (int) $planRow['duration_days']) : ($cycle === 'yearly' ? 365 : ($cycle === 'lifetime' ? 3650 : 30));
    if (!empty($input['ends_at'])) {
        $endsAt = trim((string) $input['ends_at']);
    } else {
        $endsAt = date('Y-m-d', strtotime($startsAt . ' +' . $days . ' days'));
    }

    $subStatus = strtolower(trim((string) ($input['status'] ?? ($planCode === 'starter' && $amountPaid <= 0 ? 'trial' : 'active'))));
    if (!in_array($subStatus, ['active', 'trial', 'expired', 'cancelled'], true)) {
        $subStatus = 'active';
    }

    $gateway = trim((string) ($input['payment_gateway'] ?? 'manual'));
    $txnId = trim((string) ($input['gateway_txn_id'] ?? ''));
    $notes = trim((string) ($input['notes'] ?? ''));

    if (!empty($input['replace_existing']) && in_array($subStatus, ['active', 'trial'], true)) {
        $pdo->prepare("UPDATE tenant_subscriptions SET status = 'cancelled' WHERE business_id = ? AND status IN ('active', 'trial')")
            ->execute([$businessId]);
    }

    $stmt = $pdo->prepare(
        'INSERT INTO tenant_subscriptions
         (business_id, plan_id, plan_code, plan_name, amount_paid, billing_cycle, starts_at, ends_at, status, payment_gateway, gateway_txn_id, notes)
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)'
    );
    $stmt->execute([
        $businessId,
        $planId,
        substr($planCode, 0, 40),
        substr($planName, 0, 100),
        $amountPaid,
        $cycle,
        $startsAt,
        $endsAt,
        $subStatus,
        $gateway !== '' ? substr($gateway, 0, 60) : null,
        $txnId !== '' ? substr($txnId, 0, 120) : null,
        $notes !== '' ? substr($notes, 0, 255) : null,
    ]);
    $subId = (int) $pdo->lastInsertId();

    $newBizStatus = $subStatus === 'trial' ? 'trial' : ($subStatus === 'active' ? 'active' : $biz['status']);
    $pdo->prepare('UPDATE businesses SET plan_tier = ?, status = ? WHERE id = ?')->execute([
        _platform_map_business_tier($planCode),
        $newBizStatus,
        $businessId,
    ]);

    record_audit_log($pdo, $businessId, null, 'tenant_subscription_assigned', "Plan {$planCode} until {$endsAt}");
    return ['ok' => true, 'error' => null, 'id' => $subId];
}

/**
 * Update an existing subscription (renew/extend/change status) and keep business status synced.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string}
 */
function platform_subscription_update(PDO $pdo, int $subId, array $input): array
{
    $stmt = $pdo->prepare('SELECT * FROM tenant_subscriptions WHERE id = ? LIMIT 1');
    $stmt->execute([$subId]);
    $row = $stmt->fetch();
    if (!$row) {
        return ['ok' => false, 'error' => 'Subscription record not found.'];
    }

    $status = strtolower(trim((string) ($input['status'] ?? $row['status'])));
    if (!in_array($status, ['active', 'trial', 'expired', 'cancelled'], true)) {
        $status = (string) $row['status'];
    }
    $amountPaid = isset($input['amount_paid']) ? max(0.0, round((float) $input['amount_paid'], 2)) : (float) $row['amount_paid'];
    $endsAt = trim((string) ($input['ends_at'] ?? $row['ends_at']));
    if (!empty($input['extend_days'])) {
        $ext = max(1, (int) $input['extend_days']);
        $baseDate = max((string) $row['ends_at'], date('Y-m-d'));
        $endsAt = date('Y-m-d', strtotime($baseDate . ' +' . $ext . ' days'));
        $status = 'active';
    }
    $notes = array_key_exists('notes', $input) ? trim((string) $input['notes']) : (string) ($row['notes'] ?? '');

    $pdo->prepare('UPDATE tenant_subscriptions SET status = ?, amount_paid = ?, ends_at = ?, notes = ? WHERE id = ?')
        ->execute([$status, $amountPaid, $endsAt, substr($notes, 0, 255), $subId]);

    if ($status === 'active') {
        $pdo->prepare("UPDATE businesses SET status = 'active' WHERE id = ?")->execute([(int) $row['business_id']]);
    } elseif ($status === 'trial') {
        $pdo->prepare("UPDATE businesses SET status = 'trial' WHERE id = ?")->execute([(int) $row['business_id']]);
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Delete a tenant subscription record.
 *
 * @return array{ok:bool,error:?string}
 */
function platform_subscription_delete(PDO $pdo, int $subId): array
{
    $stmt = $pdo->prepare('DELETE FROM tenant_subscriptions WHERE id = ?');
    $stmt->execute([$subId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Subscription record not found.'];
    }
    return ['ok' => true, 'error' => null];
}

// ============================================================================
// 5. Multi-Tenant Businesses Full CRUD & KPIs
// ============================================================================

/**
 * List all tenant businesses with customer/work counts and active subscription snapshot.
 *
 * @return array<int, array<string, mixed>>
 */
function platform_tenant_list(PDO $pdo, string $search = '', string $statusFilter = ''): array
{
    $hasSubs = agro_table_exists($pdo, 'tenant_subscriptions');
    $subSelect = $hasSubs
        ? "(SELECT ts.ends_at FROM tenant_subscriptions ts WHERE ts.business_id = b.id ORDER BY ts.id DESC LIMIT 1) AS sub_ends_at,
           (SELECT ts.status FROM tenant_subscriptions ts WHERE ts.business_id = b.id ORDER BY ts.id DESC LIMIT 1) AS sub_status,
           (SELECT ts.plan_name FROM tenant_subscriptions ts WHERE ts.business_id = b.id ORDER BY ts.id DESC LIMIT 1) AS sub_plan_name,"
        : "NULL AS sub_ends_at, NULL AS sub_status, NULL AS sub_plan_name,";

    $sql = "SELECT b.*, {$subSelect}
                   (SELECT COUNT(*) FROM customers c WHERE c.business_id = b.id) AS customer_count,
                   (SELECT COUNT(*) FROM work_records w WHERE w.business_id = b.id) AS work_count,
                   COALESCE((SELECT SUM(w.expected_amount) FROM work_records w WHERE w.business_id = b.id), 0) AS total_billed
            FROM businesses b
            WHERE 1=1";
    $params = [];

    if ($statusFilter !== '' && in_array($statusFilter, ['active', 'suspended', 'trial'], true)) {
        $sql .= ' AND b.status = ?';
        $params[] = $statusFilter;
    }
    $search = trim($search);
    if ($search !== '') {
        $sql .= ' AND (b.name LIKE ? OR b.business_code LIKE ? OR b.owner_name LIKE ? OR b.phone LIKE ?)';
        $like = '%' . $search . '%';
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
        $params[] = $like;
    }
    $sql .= ' ORDER BY b.id DESC';

    $st = $pdo->prepare($sql);
    $st->execute($params);
    $rows = $st->fetchAll();

    foreach ($rows as &$r) {
        $r['id'] = (int) $r['id'];
        $r['customer_count'] = (int) $r['customer_count'];
        $r['work_count'] = (int) $r['work_count'];
        $r['total_billed'] = round((float) $r['total_billed'], 2);
    }
    return $rows;
}

/**
 * Find one business tenant by ID.
 *
 * @return array<string, mixed>|null
 */
function platform_tenant_find(PDO $pdo, int $businessId): ?array
{
    if ($businessId <= 0) {
        return null;
    }
    $st = $pdo->prepare('SELECT * FROM businesses WHERE id = ? LIMIT 1');
    $st->execute([$businessId]);
    $row = $st->fetch();
    if (!$row) {
        return null;
    }
    $row['id'] = (int) $row['id'];
    return $row;
}

/**
 * Create a new business tenant cleanly from Super Admin Panel (without logging into the tenant session).
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string,business_id:?int,business_code:?string}
 */
function platform_tenant_create(PDO $pdo, array $input): array
{
    $planId = !empty($input['plan_id']) ? (int) $input['plan_id'] : null;
    $planRow = $planId !== null ? platform_plan_find($pdo, $planId) : null;
    $planCode = $planRow ? (string) $planRow['plan_code'] : (string) ($input['plan_tier'] ?? 'starter');
    $mappedTier = _platform_map_business_tier($planCode);

    $res = auth_register_business($pdo, [
        'business_name' => (string) ($input['business_name'] ?? ($input['name'] ?? '')),
        'owner_name' => (string) ($input['owner_name'] ?? ''),
        'phone' => (string) ($input['phone'] ?? ''),
        'district' => (string) ($input['district'] ?? 'Saharsa, Bihar'),
        'password' => (string) ($input['password'] ?? ''),
        'business_code' => (string) ($input['business_code'] ?? ''),
        'plan_tier' => $mappedTier,
        'status' => (string) ($input['status'] ?? 'active'),
    ], false);

    if (!$res['ok'] || empty($res['user']['business_id'])) {
        return ['ok' => false, 'error' => $res['error'] ?? 'Could not create business.', 'business_id' => null, 'business_code' => null];
    }

    $bizId = (int) $res['user']['business_id'];
    $bizCode = (string) ($res['user']['business_code'] ?? '');

    if ($planRow !== null || !empty($input['assign_subscription'])) {
        platform_subscription_assign($pdo, [
            'business_id' => $bizId,
            'plan_id' => $planId,
            'plan_code' => $planCode,
            'plan_name' => $planRow ? $planRow['name'] : ucfirst($mappedTier),
            'amount_paid' => $input['amount_paid'] ?? '',
            'billing_cycle' => $planRow ? $planRow['billing_cycle'] : 'monthly',
            'starts_at' => (string) ($input['starts_at'] ?? date('Y-m-d')),
            'ends_at' => (string) ($input['ends_at'] ?? ''),
            'status' => ((string) ($input['status'] ?? 'active') === 'trial') ? 'trial' : 'active',
            'payment_gateway' => 'admin_created',
            'notes' => 'Assigned during tenant creation',
            'replace_existing' => true,
        ]);
    }

    if (isset($input['feature_overrides']) && is_array($input['feature_overrides'])) {
        tenant_save_features($pdo, $bizId, $input['feature_overrides']);
    }

    return ['ok' => true, 'error' => null, 'business_id' => $bizId, 'business_code' => $bizCode];
}

/**
 * Update a tenant business profile, plan tier, operational status, and optional feature overrides.
 *
 * @param array<string, mixed> $input
 * @return array{ok:bool,error:?string}
 */
function platform_tenant_update(PDO $pdo, int $businessId, array $input): array
{
    $existing = platform_tenant_find($pdo, $businessId);
    if ($existing === null) {
        return ['ok' => false, 'error' => 'Business tenant not found.'];
    }

    $name = trim((string) ($input['name'] ?? ($input['business_name'] ?? $existing['name'])));
    $owner = trim((string) ($input['owner_name'] ?? $existing['owner_name']));
    $phone = array_key_exists('phone', $input) ? sanitize_phone((string) $input['phone']) : (string) $existing['phone'];
    $district = trim((string) ($input['district'] ?? ($existing['district'] ?? 'Saharsa, Bihar')));
    $planTier = _platform_map_business_tier((string) ($input['plan_tier'] ?? $existing['plan_tier']));
    $status = strtolower(trim((string) ($input['status'] ?? $existing['status'])));
    if (!in_array($status, ['active', 'suspended', 'trial'], true)) {
        $status = (string) $existing['status'];
    }

    if ($name === '' || $owner === '' || strlen($phone) < 10) {
        return ['ok' => false, 'error' => 'Business Name, Owner Name और 10-digit Mobile जरूरी है।'];
    }

    $pdo->prepare(
        'UPDATE businesses SET name = ?, owner_name = ?, phone = ?, district = ?, plan_tier = ?, status = ? WHERE id = ?'
    )->execute([$name, $owner, $phone, $district ?: 'Saharsa, Bihar', $planTier, $status, $businessId]);

    if (isset($input['feature_overrides']) && is_array($input['feature_overrides'])) {
        tenant_save_features($pdo, $businessId, $input['feature_overrides']);
    }

    record_audit_log($pdo, $businessId, null, 'platform_tenant_updated', "Status: {$status}, Tier: {$planTier}");
    return ['ok' => true, 'error' => null];
}

/**
 * Reset the primary owner password for a business tenant.
 *
 * @return array{ok:bool,error:?string}
 */
function platform_tenant_reset_password(PDO $pdo, int $businessId, string $newPassword): array
{
    if (platform_tenant_find($pdo, $businessId) === null) {
        return ['ok' => false, 'error' => 'Business tenant not found.'];
    }
    if (strlen($newPassword) < 6) {
        return ['ok' => false, 'error' => 'Password कम से कम 6 अक्षरों का होना चाहिए।'];
    }
    $hash = password_hash($newPassword, PASSWORD_BCRYPT);
    $upd = $pdo->prepare("UPDATE users SET password_hash = ? WHERE business_id = ? AND role = 'owner'");
    $upd->execute([$hash, $businessId]);
    if ($upd->rowCount() === 0) {
        $pdo->prepare('UPDATE users SET password_hash = ? WHERE business_id = ?')->execute([$hash, $businessId]);
    }
    record_audit_log($pdo, $businessId, null, 'platform_tenant_password_reset', 'Admin reset tenant password');
    return ['ok' => true, 'error' => null];
}

/**
 * Permanently delete a business tenant and its cascaded records.
 *
 * @return array{ok:bool,error:?string}
 */
function platform_tenant_delete(PDO $pdo, int $businessId): array
{
    if (platform_tenant_find($pdo, $businessId) === null) {
        return ['ok' => false, 'error' => 'Business tenant not found.'];
    }
    $stmt = $pdo->prepare('DELETE FROM businesses WHERE id = ?');
    $stmt->execute([$businessId]);
    if ($stmt->rowCount() === 0) {
        return ['ok' => false, 'error' => 'Could not delete business tenant.'];
    }
    record_audit_log($pdo, null, null, 'platform_tenant_deleted', "Deleted business #{$businessId}");
    return ['ok' => true, 'error' => null];
}

/**
 * Aggregate platform-wide metrics for the Master Admin overview.
 *
 * @return array<string, mixed>
 */
function platform_dashboard_kpis(PDO $pdo): array
{
    $totalBiz = (int) $pdo->query('SELECT COUNT(*) FROM businesses')->fetchColumn();
    $activeBiz = (int) $pdo->query("SELECT COUNT(*) FROM businesses WHERE status = 'active'")->fetchColumn();
    $trialBiz = (int) $pdo->query("SELECT COUNT(*) FROM businesses WHERE status = 'trial'")->fetchColumn();
    $suspendedBiz = (int) $pdo->query("SELECT COUNT(*) FROM businesses WHERE status = 'suspended'")->fetchColumn();

    $activeSubs = 0;
    $subRevenue = 0.0;
    if (agro_table_exists($pdo, 'tenant_subscriptions')) {
        $activeSubs = (int) $pdo->query("SELECT COUNT(*) FROM tenant_subscriptions WHERE status IN ('active', 'trial')")->fetchColumn();
        $subRevenue = (float) $pdo->query("SELECT COALESCE(SUM(amount_paid), 0) FROM tenant_subscriptions WHERE status != 'cancelled'")->fetchColumn();
    }

    $gw = platform_gateway_get($pdo, false);
    $apk = app_release_get_current();

    return [
        'total_businesses' => $totalBiz,
        'active_businesses' => $activeBiz,
        'trial_businesses' => $trialBiz,
        'suspended_businesses' => $suspendedBiz,
        'active_subscriptions' => $activeSubs,
        'subscription_revenue' => round($subRevenue, 2),
        'gateway_enabled' => !empty($gw['is_enabled']),
        'gateway_provider' => (string) ($gw['provider'] ?? ''),
        'apk_version' => $apk ? (string) $apk['version_name'] : '',
    ];
}
