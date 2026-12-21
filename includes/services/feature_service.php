<?php
/**
 * AgroLedger - SaaS Platform Settings & Feature Flags Service
 * Works across both MySQL and SQLite test harnesses.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_installer.php';

/**
 * Return master catalog of configurable AgroLedger SaaS features.
 *
 * @return array<string, array{label:string,description:string,default:bool}>
 */
function platform_feature_catalog(): array
{
    return [
        'work_khata' => [
            'label' => 'Daily Work & Land Khata',
            'description' => 'Field Bigha/Katha/Dhur measurement and work entries',
            'default' => true,
        ],
        'trolley_products' => [
            'label' => 'Trolley, Saman & Products',
            'description' => 'Non-land work, sand/bricks trolley, hourly & fixed items',
            'default' => true,
        ],
        'upi_qr_links' => [
            'label' => 'UPI Payment Links & QR',
            'description' => 'Generate NPCI UPI links, QR codes & WhatsApp reminders',
            'default' => true,
        ],
        'referrals_fees' => [
            'label' => 'Referrals & Minimum Service Fee',
            'description' => 'Partner codes, commission ledger, min fee & min payout',
            'default' => true,
        ],
        'reports_export' => [
            'label' => 'Reports & CSV Export',
            'description' => 'Daily/Monthly profit, work-type & customer due reports',
            'default' => true,
        ],
        'backup_restore' => [
            'label' => 'Backup, JSON Import & CSV',
            'description' => 'Tenant backup snapshots, JSON restore & customer CSV import',
            'default' => true,
        ],
        'offline_android_sync' => [
            'label' => 'Android App & Offline Sync',
            'description' => 'REST API mobile app & offline queue synchronization',
            'default' => true,
        ],
        'apk_distribution' => [
            'label' => 'Public APK Download Portal',
            'description' => 'Admin APK upload/publish & public business install link',
            'default' => true,
        ],
        'payment_gateway' => [
            'label' => 'Universal Payment Gateway',
            'description' => 'Online gateway checkout & subscription billing integration',
            'default' => false,
        ],
    ];
}

/**
 * Read a platform setting value safely.
 */
function platform_setting_get(PDO $pdo, string $key, ?string $default = null): ?string
{
    if (!agro_table_exists($pdo, 'platform_settings')) {
        return $default;
    }
    $stmt = $pdo->prepare('SELECT setting_value FROM platform_settings WHERE setting_key = ? LIMIT 1');
    $stmt->execute([$key]);
    $val = $stmt->fetchColumn();
    return $val !== false && $val !== null ? (string) $val : $default;
}

/**
 * Upsert a platform setting value safely (MySQL + SQLite portable).
 */
function platform_setting_set(PDO $pdo, string $key, string $value, bool $isSecret = false): void
{
    if (!agro_table_exists($pdo, 'platform_settings')) {
        return;
    }
    $chk = $pdo->prepare('SELECT id FROM platform_settings WHERE setting_key = ? LIMIT 1');
    $chk->execute([$key]);
    $id = $chk->fetchColumn();

    if ($id) {
        $upd = $pdo->prepare('UPDATE platform_settings SET setting_value = ?, is_secret = ? WHERE id = ?');
        $upd->execute([$value, $isSecret ? 1 : 0, (int) $id]);
    } else {
        $ins = $pdo->prepare('INSERT INTO platform_settings (setting_key, setting_value, is_secret) VALUES (?, ?, ?)');
        $ins->execute([$key, $value, $isSecret ? 1 : 0]);
    }
}

/**
 * Read all global feature flags from platform_settings with catalog defaults.
 *
 * @return array<string, bool>
 */
function platform_global_features(PDO $pdo): array
{
    $catalog = platform_feature_catalog();
    $defaults = [];
    foreach ($catalog as $k => $meta) {
        $defaults[$k] = (bool) $meta['default'];
    }

    $raw = platform_setting_get($pdo, 'global_features_json');
    if ($raw === null || $raw === '') {
        return $defaults;
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return $defaults;
    }

    foreach ($catalog as $k => $meta) {
        if (array_key_exists($k, $decoded)) {
            $defaults[$k] = (bool) $decoded[$k];
        }
    }
    return $defaults;
}

/**
 * Save global platform feature flags.
 *
 * @param array<string, mixed> $flags
 * @return array<string, bool>
 */
function platform_save_global_features(PDO $pdo, array $flags): array
{
    $catalog = platform_feature_catalog();
    $normalized = [];
    foreach ($catalog as $k => $meta) {
        $normalized[$k] = !empty($flags[$k]);
    }
    platform_setting_set($pdo, 'global_features_json', json_encode($normalized, JSON_UNESCAPED_UNICODE) ?: '{}', false);
    return $normalized;
}

/**
 * Read per-tenant explicit feature overrides stored in tenant settings.
 * Values per key: '1' (force enable), '0' (force disable), or omitted/'inherit'.
 *
 * @return array<string, string>
 */
function tenant_feature_overrides(PDO $pdo, int $businessId): array
{
    if ($businessId <= 0 || !agro_table_exists($pdo, 'settings')) {
        return [];
    }
    $stmt = $pdo->prepare('SELECT setting_value FROM settings WHERE business_id = ? AND setting_key = ? LIMIT 1');
    $stmt->execute([$businessId, 'tenant_features_json']);
    $raw = $stmt->fetchColumn();
    if (!is_string($raw) || $raw === '') {
        return [];
    }
    $decoded = json_decode($raw, true);
    if (!is_array($decoded)) {
        return [];
    }
    $out = [];
    foreach (platform_feature_catalog() as $k => $_) {
        if (isset($decoded[$k]) && in_array((string) $decoded[$k], ['1', '0'], true)) {
            $out[$k] = (string) $decoded[$k];
        }
    }
    return $out;
}

/**
 * Save per-tenant feature overrides cleanly ('inherit', '1', or '0').
 *
 * @param array<string, mixed> $overrides
 */
function tenant_save_features(PDO $pdo, int $businessId, array $overrides): void
{
    if ($businessId <= 0 || !agro_table_exists($pdo, 'settings')) {
        return;
    }
    $clean = [];
    foreach (platform_feature_catalog() as $k => $_) {
        if (!isset($overrides[$k])) {
            continue;
        }
        $v = (string) $overrides[$k];
        if ($v === '1' || $v === '0') {
            $clean[$k] = $v;
        }
    }
    $json = json_encode($clean, JSON_UNESCAPED_UNICODE) ?: '{}';

    $chk = $pdo->prepare('SELECT id FROM settings WHERE business_id = ? AND setting_key = ? LIMIT 1');
    $chk->execute([$businessId, 'tenant_features_json']);
    $id = $chk->fetchColumn();
    if ($id) {
        $pdo->prepare('UPDATE settings SET setting_value = ? WHERE id = ?')->execute([$json, (int) $id]);
    } else {
        $pdo->prepare('INSERT INTO settings (business_id, setting_key, setting_value) VALUES (?, ?, ?)')->execute([
            $businessId,
            'tenant_features_json',
            $json,
        ]);
    }
}

/**
 * Resolve effective feature availability for a specific business tenant.
 * Resolution order: Global defaults -> Active Subscription Plan -> Per-tenant overrides.
 *
 * @return array<string, bool>
 */
function tenant_effective_features(PDO $pdo, int $businessId): array
{
    $effective = platform_global_features($pdo);

    if ($businessId > 0 && agro_table_exists($pdo, 'subscription_plans')) {
        $planFeaturesRaw = null;
        if (agro_table_exists($pdo, 'tenant_subscriptions')) {
            $st = $pdo->prepare(
                "SELECT sp.features_json
                 FROM tenant_subscriptions ts
                 INNER JOIN subscription_plans sp ON sp.id = ts.plan_id
                 WHERE ts.business_id = ? AND ts.status IN ('active', 'trial')
                 ORDER BY ts.ends_at DESC, ts.id DESC
                 LIMIT 1"
            );
            $st->execute([$businessId]);
            $planFeaturesRaw = $st->fetchColumn();
        }
        if (($planFeaturesRaw === false || $planFeaturesRaw === null) && agro_table_exists($pdo, 'businesses')) {
            $st = $pdo->prepare(
                'SELECT sp.features_json
                 FROM businesses b
                 INNER JOIN subscription_plans sp ON sp.plan_code = b.plan_tier
                 WHERE b.id = ?
                 LIMIT 1'
            );
            $st->execute([$businessId]);
            $planFeaturesRaw = $st->fetchColumn();
        }
        if (is_string($planFeaturesRaw) && $planFeaturesRaw !== '') {
            $planDecoded = json_decode($planFeaturesRaw, true);
            if (is_array($planDecoded)) {
                foreach (platform_feature_catalog() as $k => $_) {
                    if (array_key_exists($k, $planDecoded)) {
                        $effective[$k] = $effective[$k] && (bool) $planDecoded[$k];
                    }
                }
            }
        }
    }

    foreach (tenant_feature_overrides($pdo, $businessId) as $k => $val) {
        $effective[$k] = ($val === '1');
    }

    return $effective;
}

/**
 * Convenience guard checking whether a feature is active for a business tenant.
 */
function tenant_has_feature(PDO $pdo, int $businessId, string $featureKey): bool
{
    $features = tenant_effective_features($pdo, $businessId);
    return (bool) ($features[$featureKey] ?? true);
}
