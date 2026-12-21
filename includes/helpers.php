<?php
/**
 * AgroLedger - Shared Application Helpers & Multi-Business SaaS Context
 */

declare(strict_types=1);

/**
 * Escape HTML output safely.
 */
function e(string $value): string
{
    return htmlspecialchars($value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/**
 * Detect whether the current HTTP request arrived over HTTPS (including TLS reverse proxies / Cloudflare).
 */
function agro_is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }
    if ((int) ($_SERVER['SERVER_PORT'] ?? 80) === 443) {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? '')) === 'https') {
        return true;
    }
    if (strtolower((string) ($_SERVER['HTTP_X_FORWARDED_SSL'] ?? '')) === 'on') {
        return true;
    }
    if (!empty($_SERVER['HTTP_CF_VISITOR']) && str_contains((string) $_SERVER['HTTP_CF_VISITOR'], '"https"')) {
        return true;
    }
    return false;
}

/**
 * Build a cache-busted asset URL using both app version and file modification timestamp.
 */
function agro_asset_url(string $relativePath, string $prefix = ''): string
{
    $clean = ltrim(str_replace('\\', '/', $relativePath), '/');
    $full = AGRO_ROOT . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $clean);
    $mtime = is_file($full) ? (string) filemtime($full) : '0';
    return $prefix . $clean . '?v=' . rawurlencode(agro_version() . '.' . $mtime);
}

/**
 * Render HTML favicon and touch-icon link tags for all pages.
 */
function agro_favicon_tags(string $prefix = ''): string
{
    $svg = e(agro_asset_url('assets/img/favicon.svg', $prefix));
    $png = e(agro_asset_url('assets/img/favicon-32.png', $prefix));
    $ico = e(agro_asset_url('favicon.ico', $prefix));
    $apple = e(agro_asset_url('assets/img/apple-touch-icon.png', $prefix));

    return '<link rel="icon" type="image/svg+xml" href="' . $svg . '">' . "\n"
        . '    <link rel="icon" type="image/png" sizes="32x32" href="' . $png . '">' . "\n"
        . '    <link rel="shortcut icon" href="' . $ico . '">' . "\n"
        . '    <link rel="apple-touch-icon" sizes="180x180" href="' . $apple . '">';
}

/**
 * Render the custom AgroLedger SVG brand logo image element.
 */
function agro_logo_img(string $prefix = '', string $class = 'agro-brand-logo', int $size = 40): string
{
    $src = e(agro_asset_url('assets/img/logo.svg', $prefix));
    $alt = e(AGRO_APP_NAME . ' Logo');
    return '<img src="' . $src . '" alt="' . $alt . '" width="' . $size . '" height="' . $size . '" class="' . e($class) . '">';
}

/**
 * Format numeric amount in Indian Rupee notation.
 */
function format_inr(float $amount): string
{
    $formatted = number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2, '.', ',');
    return '₹' . $formatted;
}

/**
 * Return available demo/active SaaS business tenants for Phase 1 UI preview.
 *
 * @return array<int, array{id:int,code:string,name:string,owner:string,plan:string,district:string}>
 */
function demo_businesses(): array
{
    return [
        [
            'id' => 1,
            'code' => 'SHS-AGRO-01',
            'name' => 'Saharsa Agro & Tractor Services',
            'owner' => 'Aman Kumar',
            'plan' => 'Pro SaaS',
            'district' => 'Saharsa, Bihar',
        ],
        [
            'id' => 2,
            'code' => 'KOSI-FARM-02',
            'name' => 'Kosi Kisan Machinery Hub',
            'owner' => 'Ramesh Yadav',
            'plan' => 'Starter SaaS',
            'district' => 'Madhepura, Bihar',
        ],
    ];
}

/**
 * Resolve current Multi-Business SaaS tenant context.
 * Uses authenticated session tenant first; falls back to demo tenants when DB is offline.
 *
 * @return array{id:int,code:string,name:string,owner:string,plan:string,district:string}
 */
function current_business(): array
{
    if (!empty($_SESSION['auth_user']) && is_array($_SESSION['auth_user'])) {
        $auth = $_SESSION['auth_user'];
        return [
            'id' => (int) $auth['business_id'],
            'code' => (string) $auth['business_code'],
            'name' => (string) $auth['business_name'],
            'owner' => (string) $auth['name'],
            'plan' => (string) ($auth['plan'] ?? 'SaaS'),
            'district' => (string) ($auth['district'] ?? 'Saharsa, Bihar'),
        ];
    }

    $tenants = demo_businesses();
    $requestedId = isset($_GET['business_id']) ? (int) $_GET['business_id'] : (int) ($_SESSION['business_id'] ?? 1);

    foreach ($tenants as $tenant) {
        if ($tenant['id'] === $requestedId) {
            $_SESSION['business_id'] = $tenant['id'];
            return $tenant;
        }
    }

    $_SESSION['business_id'] = $tenants[0]['id'];
    return $tenants[0];
}

/**
 * Navigation items aligned with AgroLedger modules in researchs.md.
 *
 * @return array<int, array{key:string,label:string,sublabel:string,icon:string,href:string,phase:string}>
 */
function agro_nav_items(): array
{
    return [
        ['key' => 'dashboard', 'label' => 'Dashboard', 'sublabel' => 'Business Overview', 'icon' => 'bi-speedometer2', 'href' => 'index.php', 'phase' => 'Live'],
        ['key' => 'work', 'label' => 'Add Daily Work', 'sublabel' => 'Khata & Land Entry', 'icon' => 'bi-plus-circle', 'href' => 'work.php', 'phase' => 'Live'],
        ['key' => 'work_history', 'label' => 'Work History', 'sublabel' => 'Edit & Due Filter', 'icon' => 'bi-clock-history', 'href' => 'work_history.php', 'phase' => 'Live'],
        ['key' => 'rates', 'label' => 'Work & Rates', 'sublabel' => 'Saharsa Rate Master', 'icon' => 'bi-rulers', 'href' => 'rates.php', 'phase' => 'Live'],
        ['key' => 'customers', 'label' => 'Customers & Hisab', 'sublabel' => 'Work, Paid & Due', 'icon' => 'bi-people', 'href' => 'customers.php', 'phase' => 'Live'],
        ['key' => 'expenses', 'label' => 'Expenses', 'sublabel' => 'Tractor & Driver', 'icon' => 'bi-fuel-pump', 'href' => 'expenses.php', 'phase' => 'Live'],
        ['key' => 'payments', 'label' => 'Payments & Advance', 'sublabel' => 'Recovery & Advance', 'icon' => 'bi-cash-stack', 'href' => 'payments.php', 'phase' => 'Live'],
        ['key' => 'due_list', 'label' => 'Due List', 'sublabel' => 'बकाया सूची', 'icon' => 'bi-exclamation-circle', 'href' => 'due_list.php', 'phase' => 'Live'],
        ['key' => 'referrals', 'label' => 'Referrals & Fees', 'sublabel' => 'Commission & Min Fee', 'icon' => 'bi-gift', 'href' => 'referrals.php', 'phase' => 'Live'],
        ['key' => 'reports', 'label' => 'Reports', 'sublabel' => 'PDF & Excel', 'icon' => 'bi-file-earmark-bar-graph', 'href' => 'reports.php', 'phase' => 'Live'],
        ['key' => 'settings', 'label' => 'Settings & Backup', 'sublabel' => 'Profile & Restore', 'icon' => 'bi-gear', 'href' => 'settings.php', 'phase' => 'Live'],
    ];
}

/**
 * Emit a JSON API response and terminate execution.
 *
 * @param array<string, mixed> $payload
 */
function json_response(array $payload, int $statusCode = 200): void
{
    http_response_code($statusCode);
    header('Content-Type: application/json; charset=utf-8');
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    exit;
}
