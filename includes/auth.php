<?php
/**
 * AgroLedger - Multi-Business SaaS Authentication & API Token Service
 */

declare(strict_types=1);

require_once __DIR__ . '/security.php';
require_once __DIR__ . '/land_measurement.php';

/**
 * Return currently authenticated user payload from session, or null.
 *
 * @return array<string, mixed>|null
 */
function auth_user(): ?array
{
    return isset($_SESSION['auth_user']) && is_array($_SESSION['auth_user'])
        ? $_SESSION['auth_user']
        : null;
}

/**
 * Determine whether a user is logged in.
 */
function auth_check(): bool
{
    return auth_user() !== null;
}

/**
 * Enforce authentication when MySQL is online; returns PDO or null in offline preview mode.
 */
function agro_page_bootstrap(): ?PDO
{
    $pdo = agro_db();
    if ($pdo !== null) {
        $u = auth_user();
        if ($u === null) {
            header('Location: login.php');
            exit;
        }
        $bizId = (int) ($u['business_id'] ?? 0);
        if ($bizId > 0) {
            try {
                $st = $pdo->prepare('SELECT status FROM businesses WHERE id = ? LIMIT 1');
                $st->execute([$bizId]);
                $bizStatus = $st->fetchColumn();
                if ($bizStatus === false || $bizStatus === 'suspended') {
                    auth_logout();
                    header('Location: login.php');
                    exit;
                }
            } catch (Throwable $e) {
                // Keep session when table lookup isn't applicable
            }
        }
    }
    return $pdo;
}

/**
 * Store authenticated user and business context in session.
 *
 * @param array<string, mixed> $userRow
 * @param array<string, mixed> $businessRow
 */
function auth_establish_session(array $userRow, array $businessRow): array
{
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_regenerate_id(true);
    }

    $sessionUser = [
        'id' => (int) $userRow['id'],
        'business_id' => (int) $businessRow['id'],
        'name' => (string) $userRow['name'],
        'phone' => (string) $userRow['phone'],
        'role' => (string) $userRow['role'],
        'business_code' => (string) $businessRow['business_code'],
        'business_name' => (string) $businessRow['name'],
        'district' => (string) ($businessRow['district'] ?? 'saharsa'),
        'plan' => ucfirst((string) ($businessRow['plan_tier'] ?? 'starter')) . ' SaaS',
        'demo_mode' => false,
    ];

    $_SESSION['auth_user'] = $sessionUser;
    $_SESSION['business_id'] = (int) $businessRow['id'];

    return $sessionUser;
}

/**
 * Authenticate a user against a specific SaaS business tenant.
 *
 * @return array{ok:bool,error:?string,user:?array<string,mixed>}
 */
function auth_login(PDO $pdo, string $businessCode, string $phone, string $password): array
{
    $code = strtoupper(trim($businessCode));
    $cleanPhone = sanitize_phone($phone);

    if ($code === '' || $cleanPhone === '' || $password === '') {
        return ['ok' => false, 'error' => 'Business Code, Mobile Number, और Password सभी जरूरी हैं।', 'user' => null];
    }

    $bizStmt = $pdo->prepare('SELECT * FROM businesses WHERE UPPER(business_code) = ? LIMIT 1');
    $bizStmt->execute([$code]);
    $business = $bizStmt->fetch();

    if (!$business) {
        record_audit_log($pdo, null, null, 'login_failed', "Unknown business_code: {$code}");
        return ['ok' => false, 'error' => 'Business Code नहीं मिला। कृपया सही code डालें।', 'user' => null];
    }

    if (($business['status'] ?? '') === 'suspended') {
        record_audit_log($pdo, (int) $business['id'], null, 'login_blocked', 'Suspended tenant login attempt');
        return ['ok' => false, 'error' => 'यह Business workspace अभी suspended है।', 'user' => null];
    }

    $userStmt = $pdo->prepare(
        'SELECT * FROM users WHERE business_id = ? AND phone = ? AND is_active = 1 LIMIT 1'
    );
    $userStmt->execute([(int) $business['id'], $cleanPhone]);
    $user = $userStmt->fetch();

    if (!$user || !password_verify($password, (string) $user['password_hash'])) {
        record_audit_log($pdo, (int) $business['id'], $user ? (int) $user['id'] : null, 'login_failed', "Invalid credentials for {$cleanPhone}");
        return ['ok' => false, 'error' => 'गलत Mobile Number या Password।', 'user' => null];
    }

    $sessionUser = auth_establish_session($user, $business);
    record_audit_log($pdo, (int) $business['id'], (int) $user['id'], 'login_success', 'Web/Session login');

    return ['ok' => true, 'error' => null, 'user' => $sessionUser];
}

/**
 * Generate a unique readable business workspace code (e.g. SAH-A4K9).
 */
function generate_business_code(PDO $pdo, string $businessName): string
{
    $letters = strtoupper((string) preg_replace('/[^A-Za-z]/', '', $businessName));
    $prefix = substr($letters !== '' ? $letters : 'AGRO', 0, 3);
    $prefix = str_pad($prefix, 3, 'X');

    for ($i = 0; $i < 8; $i++) {
        $suffix = strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
        $candidate = "{$prefix}-{$suffix}";
        $check = $pdo->prepare('SELECT 1 FROM businesses WHERE business_code = ? LIMIT 1');
        $check->execute([$candidate]);
        if (!$check->fetchColumn()) {
            return $candidate;
        }
    }

    return 'AGRO-' . random_int(10000, 99999);
}

/**
 * Register a new Multi-Business SaaS tenant, owner account, and Saharsa Rate Master.
 *
 * @param array{business_name?:string,owner_name?:string,phone?:string,district?:string,password?:string,business_code?:string,plan_tier?:string,status?:string} $input
 * @return array{ok:bool,error:?string,user:?array<string,mixed>}
 */
function auth_register_business(PDO $pdo, array $input, bool $establishSession = true): array
{
    $businessName = trim((string) ($input['business_name'] ?? ''));
    $ownerName = trim((string) ($input['owner_name'] ?? ''));
    $phone = sanitize_phone((string) ($input['phone'] ?? ''));
    $district = trim((string) ($input['district'] ?? 'Saharsa, Bihar'));
    $password = (string) ($input['password'] ?? '');
    $requestedCode = strtoupper(trim((string) ($input['business_code'] ?? '')));

    if ($businessName === '' || $ownerName === '' || strlen($phone) < 10) {
        return ['ok' => false, 'error' => 'Business Name, Owner Name, और 10-digit Mobile Number भरें।', 'user' => null];
    }
    if (strlen($password) < 6) {
        return ['ok' => false, 'error' => 'Password कम से कम 6 अक्षरों का होना चाहिए।', 'user' => null];
    }

    $businessCode = $requestedCode !== '' ? preg_replace('/[^A-Z0-9\-]/', '', $requestedCode) : generate_business_code($pdo, $businessName);
    if (!is_string($businessCode) || $businessCode === '') {
        $businessCode = generate_business_code($pdo, $businessName);
    }

    $exists = $pdo->prepare('SELECT 1 FROM businesses WHERE UPPER(business_code) = ? LIMIT 1');
    $exists->execute([$businessCode]);
    if ($exists->fetchColumn()) {
        return ['ok' => false, 'error' => "Business Code '{$businessCode}' पहले से मौजूद है।", 'user' => null];
    }

    try {
        $pdo->beginTransaction();

        $planTier = strtolower(trim((string) ($input['plan_tier'] ?? 'trial')));
        if (!in_array($planTier, ['starter', 'pro', 'enterprise'], true)) {
            $planTier = 'starter';
        }
        $bizStatus = strtolower(trim((string) ($input['status'] ?? 'active')));
        if (!in_array($bizStatus, ['active', 'suspended', 'trial'], true)) {
            $bizStatus = 'active';
        }

        $bizInsert = $pdo->prepare(
            'INSERT INTO businesses (business_code, name, owner_name, phone, district, plan_tier, status) VALUES (?, ?, ?, ?, ?, ?, ?)'
        );
        $bizInsert->execute([$businessCode, $businessName, $ownerName, $phone, $district ?: 'Saharsa, Bihar', $planTier, $bizStatus]);
        $businessId = (int) $pdo->lastInsertId();

        $userInsert = $pdo->prepare(
            'INSERT INTO users (business_id, name, phone, password_hash, role, is_active) VALUES (?, ?, ?, ?, ?, 1)'
        );
        $userInsert->execute([$businessId, $ownerName, $phone, password_hash($password, PASSWORD_BCRYPT), 'owner']);
        $userId = (int) $pdo->lastInsertId();

        // Seed Saharsa default machines & rates for the new SaaS tenant
        $typeInsert = $pdo->prepare('INSERT INTO work_types (business_id, machine_name, description) VALUES (?, ?, ?)');
        $rateInsert = $pdo->prepare('INSERT INTO work_rates (business_id, work_type_id, operation_name, rate_per_katha) VALUES (?, ?, ?, ?)');

        $machineIds = [];
        foreach (default_rate_master() as $rate) {
            $machine = $rate['machine'];
            if (!isset($machineIds[$machine])) {
                $typeInsert->execute([$businessId, $machine, $machine . ' agriculture work']);
                $machineIds[$machine] = (int) $pdo->lastInsertId();
            }
            $rateInsert->execute([$businessId, $machineIds[$machine], $rate['work_type'], $rate['rate_per_katha']]);
        }

        // Seed Saharsa measurement defaults
        $settingInsert = $pdo->prepare('INSERT INTO settings (business_id, setting_key, setting_value) VALUES (?, ?, ?)');
        foreach ([
            'land_bigha_to_katha' => '20',
            'land_katha_to_dhur' => '20',
            'land_katha_to_decimal' => '5',
            'currency_symbol' => 'INR',
        ] as $key => $val) {
            $settingInsert->execute([$businessId, $key, $val]);
        }

        $pdo->commit();

        $businessRow = [
            'id' => $businessId,
            'business_code' => $businessCode,
            'name' => $businessName,
            'district' => $district ?: 'Saharsa, Bihar',
            'plan_tier' => $planTier,
        ];
        $userRow = [
            'id' => $userId,
            'name' => $ownerName,
            'phone' => $phone,
            'role' => 'owner',
        ];

        record_audit_log($pdo, $businessId, $userId, 'business_registered', "New SaaS tenant: {$businessCode}");
        if ($establishSession) {
            $sessionUser = auth_establish_session($userRow, $businessRow);
        } else {
            $sessionUser = [
                'id' => $userId,
                'business_id' => $businessId,
                'name' => $ownerName,
                'phone' => $phone,
                'role' => 'owner',
                'business_code' => $businessCode,
                'business_name' => $businessName,
                'district' => $district ?: 'Saharsa, Bihar',
                'plan' => ucfirst((string) ($businessRow['plan_tier'] ?? 'starter')) . ' SaaS',
                'demo_mode' => false,
            ];
        }

        return ['ok' => true, 'error' => null, 'user' => $sessionUser];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Registration failed: ' . $e->getMessage(), 'user' => null];
    }
}

/**
 * Destroy user session cleanly.
 */
function auth_logout(): void
{
    $_SESSION = [];
    if (PHP_SAPI !== 'cli' && ini_get('session.use_cookies')) {
        $params = session_get_cookie_params();
        setcookie(
            session_name(),
            '',
            time() - 42000,
            $params['path'],
            $params['domain'],
            $params['secure'],
            $params['httponly']
        );
    }
    if (PHP_SAPI !== 'cli' && session_status() === PHP_SESSION_ACTIVE) {
        session_destroy();
    }
}

/**
 * Issue a Bearer API token for mobile/Android or API clients (expires in 30 days).
 */
function api_issue_token(PDO $pdo, int $businessId, int $userId, string $deviceName = 'android'): string
{
    $plainToken = bin2hex(random_bytes(32));
    $tokenHash = hash('sha256', $plainToken);
    $expiresAt = date('Y-m-d H:i:s', strtotime('+30 days'));

    $stmt = $pdo->prepare(
        'INSERT INTO api_tokens (business_id, user_id, token_hash, device_name, expires_at) VALUES (?, ?, ?, ?, ?)'
    );
    $stmt->execute([$businessId, $userId, $tokenHash, substr($deviceName, 0, 100), $expiresAt]);

    return $plainToken;
}

/**
 * Extract Authorization header portably across Apache, CGI/FastCGI, Nginx, and CLI tests.
 */
function _api_get_authorization_header(?string $authHeader = null): string
{
    if ($authHeader !== null && trim($authHeader) !== '') {
        return $authHeader;
    }

    foreach (['HTTP_AUTHORIZATION', 'REDIRECT_HTTP_AUTHORIZATION'] as $serverKey) {
        if (!empty($_SERVER[$serverKey]) && is_string($_SERVER[$serverKey])) {
            return $_SERVER[$serverKey];
        }
    }

    if (function_exists('apache_request_headers')) {
        $reqHeaders = apache_request_headers();
        if (is_array($reqHeaders)) {
            foreach ($reqHeaders as $k => $v) {
                if (strtolower((string) $k) === 'authorization' && is_string($v) && trim($v) !== '') {
                    return $v;
                }
            }
        }
    }

    return '';
}

/**
 * Authenticate an incoming Bearer token and return user + business details.
 *
 * @return array<string, mixed>|null
 */
function api_authenticate_bearer(PDO $pdo, ?string $authHeader = null): ?array
{
    $header = _api_get_authorization_header($authHeader);
    if (!preg_match('/^\s*Bearer\s+([A-Za-z0-9]+)\s*$/i', $header, $matches)) {
        return null;
    }

    $tokenHash = hash('sha256', $matches[1]);
    $stmt = $pdo->prepare(
        'SELECT t.id AS token_id, t.expires_at, u.id AS user_id, u.name AS user_name, u.phone, u.role,
                b.id AS business_id, b.business_code, b.name AS business_name, b.district, b.plan_tier, b.status
         FROM api_tokens t
         INNER JOIN users u ON u.id = t.user_id AND u.is_active = 1
         INNER JOIN businesses b ON b.id = t.business_id AND b.status != ?
         WHERE t.token_hash = ?
         LIMIT 1'
    );
    $stmt->execute(['suspended', $tokenHash]);
    $row = $stmt->fetch();

    if (!$row) {
        return null;
    }

    if (!empty($row['expires_at']) && strtotime((string) $row['expires_at']) < time()) {
        return null;
    }

    $upd = $pdo->prepare('UPDATE api_tokens SET last_used_at = ? WHERE id = ?');
    $upd->execute([date('Y-m-d H:i:s'), (int) $row['token_id']]);

    return $row;
}

/**
 * Revoke a Bearer API token on logout.
 */
function api_revoke_token(PDO $pdo, ?string $authHeader = null): bool
{
    $header = _api_get_authorization_header($authHeader);
    if (!preg_match('/^\s*Bearer\s+([A-Za-z0-9]+)\s*$/i', $header, $matches)) {
        return false;
    }

    $tokenHash = hash('sha256', $matches[1]);
    $del = $pdo->prepare('DELETE FROM api_tokens WHERE token_hash = ?');
    $del->execute([$tokenHash]);
    return $del->rowCount() > 0;
}
