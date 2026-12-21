<?php
/**
 * AgroLedger - Platform Super Admin Console
 * Manages Multi-Tenant Businesses, SaaS Subscriptions & Plans,
 * Universal Payment Gateway (Encrypted ID & Password), Feature Flags, & APK Links.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/services/platform_admin_service.php';

$pdo = agro_db();
if ($pdo !== null) {
    agro_ensure_schema_upgrades($pdo);
}

$admin = platform_admin_user();
if ($pdo === null || $admin === null) {
    header('Location: login.php');
    exit;
}

$adminId = (int) ($admin['id'] ?? 0);
$activeTab = (string) ($_GET['tab'] ?? 'tenants');
if (!in_array($activeTab, ['tenants', 'create', 'subscriptions', 'gateway', 'features', 'security'], true)) {
    $activeTab = 'tenants';
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $submittedCsrf = $_POST['_csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!verify_csrf(is_string($submittedCsrf) ? $submittedCsrf : null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: index.php?tab=' . rawurlencode($activeTab));
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $redirectTab = (string) ($_POST['redirect_tab'] ?? $activeTab);

    if ($action === 'create_tenant') {
        $overrides = isset($_POST['features']) && is_array($_POST['features']) ? $_POST['features'] : [];
        $res = platform_tenant_create($pdo, array_merge($_POST, [
            'assign_subscription' => true,
            'feature_overrides' => $overrides,
        ]));
        if ($res['ok']) {
            flash_set('success', "नया Business बनाया गया! Workspace Code: {$res['business_code']}");
            $redirectTab = 'tenants';
        } else {
            flash_set('danger', (string) $res['error']);
            $redirectTab = 'create';
        }
    } elseif ($action === 'update_tenant') {
        $bizId = (int) ($_POST['business_id'] ?? 0);
        $overrides = isset($_POST['features']) && is_array($_POST['features']) ? $_POST['features'] : [];
        $res = platform_tenant_update($pdo, $bizId, array_merge($_POST, [
            'feature_overrides' => $overrides,
        ]));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Business tenant अपडेट किया गया।' : (string) $res['error']);
        $redirectTab = 'tenants';
    } elseif ($action === 'toggle_tenant_status') {
        $bizId = (int) ($_POST['business_id'] ?? 0);
        $targetStatus = (string) ($_POST['target_status'] ?? 'active');
        $res = platform_tenant_update($pdo, $bizId, ['status' => $targetStatus]);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? "Tenant status '{$targetStatus}' सेट किया गया।" : (string) $res['error']);
        $redirectTab = 'tenants';
    } elseif ($action === 'reset_tenant_password') {
        $bizId = (int) ($_POST['business_id'] ?? 0);
        $newPass = (string) ($_POST['new_password'] ?? '');
        $res = platform_tenant_reset_password($pdo, $bizId, $newPass);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Business Owner Password रीसेट किया गया।' : (string) $res['error']);
        $redirectTab = 'tenants';
    } elseif ($action === 'delete_tenant') {
        $bizId = (int) ($_POST['business_id'] ?? 0);
        $res = platform_tenant_delete($pdo, $bizId);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Business tenant सफलतापूर्वक हटाया गया।' : (string) $res['error']);
        $redirectTab = 'tenants';
    } elseif ($action === 'save_plan') {
        $planId = !empty($_POST['plan_id']) ? (int) $_POST['plan_id'] : null;
        $res = platform_plan_save($pdo, [
            'plan_code' => $_POST['plan_code'] ?? '',
            'name' => $_POST['name'] ?? '',
            'price_monthly' => $_POST['price_monthly'] ?? 0,
            'price_yearly' => $_POST['price_yearly'] ?? 0,
            'billing_cycle' => $_POST['billing_cycle'] ?? 'monthly',
            'duration_days' => $_POST['duration_days'] ?? 30,
            'max_customers' => $_POST['max_customers'] ?? 0,
            'max_users' => $_POST['max_users'] ?? 5,
            'description' => $_POST['description'] ?? '',
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
            'features' => isset($_POST['plan_features']) && is_array($_POST['plan_features']) ? $_POST['plan_features'] : [],
        ], $planId);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Subscription Plan सहेजा गया।' : (string) $res['error']);
        $redirectTab = 'subscriptions';
    } elseif ($action === 'delete_plan') {
        $planId = (int) ($_POST['plan_id'] ?? 0);
        $res = platform_plan_delete($pdo, $planId);
        if ($res['ok']) {
            flash_set('success', $res['deactivated'] ? 'Plan से subscriptions जुड़े थे, इसलिए इसे Inactive किया गया।' : 'Subscription Plan हटाया गया।');
        } else {
            flash_set('danger', (string) $res['error']);
        }
        $redirectTab = 'subscriptions';
    } elseif ($action === 'assign_subscription') {
        $res = platform_subscription_assign($pdo, array_merge($_POST, ['replace_existing' => true]));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Tenant Subscription सक्रिय किया गया।' : (string) $res['error']);
        $redirectTab = 'subscriptions';
    } elseif ($action === 'renew_subscription') {
        $subId = (int) ($_POST['sub_id'] ?? 0);
        $days = max(1, (int) ($_POST['extend_days'] ?? 30));
        $res = platform_subscription_update($pdo, $subId, ['extend_days' => $days]);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? "Subscription {$days} दिन बढ़ाई गई।" : (string) $res['error']);
        $redirectTab = 'subscriptions';
    } elseif ($action === 'update_subscription_status') {
        $subId = (int) ($_POST['sub_id'] ?? 0);
        $res = platform_subscription_update($pdo, $subId, ['status' => $_POST['status'] ?? 'active']);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Subscription status अपडेट किया गया।' : (string) $res['error']);
        $redirectTab = 'subscriptions';
    } elseif ($action === 'delete_subscription') {
        $subId = (int) ($_POST['sub_id'] ?? 0);
        $res = platform_subscription_delete($pdo, $subId);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Subscription प्रविष्टि हटाई गई।' : (string) $res['error']);
        $redirectTab = 'subscriptions';
    } elseif ($action === 'save_gateway') {
        $res = platform_gateway_save($pdo, [
            'provider' => $_POST['provider'] ?? 'razorpay',
            'display_name' => $_POST['display_name'] ?? '',
            'mode' => $_POST['mode'] ?? 'test',
            'merchant_id' => $_POST['merchant_id'] ?? '',
            'password_secret' => $_POST['password_secret'] ?? '',
            'clear_password' => isset($_POST['clear_password']),
            'webhook_secret' => $_POST['webhook_secret'] ?? '',
            'clear_webhook_secret' => isset($_POST['clear_webhook_secret']),
            'checkout_url' => $_POST['checkout_url'] ?? '',
            'callback_url' => $_POST['callback_url'] ?? '',
            'currency' => $_POST['currency'] ?? 'INR',
            'is_enabled' => isset($_POST['is_enabled']),
        ]);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Universal Payment Gateway सेटिंग्स सुरक्षित (Encrypted) सहेजी गईं।' : (string) $res['error']);
        $redirectTab = 'gateway';
    } elseif ($action === 'save_global_features') {
        platform_save_global_features($pdo, isset($_POST['global_features']) && is_array($_POST['global_features']) ? $_POST['global_features'] : []);
        record_audit_log($pdo, null, null, 'platform_features_updated', 'Global feature toggles updated');
        flash_set('success', 'Global Platform Features अपडेट किए गए।');
        $redirectTab = 'features';
    } elseif ($action === 'change_admin_password') {
        $newPass = (string) ($_POST['new_password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if ($newPass !== $confirm) {
            flash_set('danger', 'नया Password और Confirm Password मेल नहीं खाते।');
        } else {
            $res = platform_admin_change_password($pdo, $adminId, (string) ($_POST['current_password'] ?? ''), $newPass);
            flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Super Admin Password बदल दिया गया।' : (string) $res['error']);
        }
        $redirectTab = 'security';
    } elseif ($action === 'create_admin') {
        $res = platform_admin_create($pdo, $_POST, false);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया Platform Admin जोड़ा गया।' : (string) $res['error']);
        $redirectTab = 'security';
    }

    header('Location: index.php?tab=' . rawurlencode($redirectTab));
    exit;
}

$searchQuery = trim((string) ($_GET['q'] ?? ''));
$statusFilter = trim((string) ($_GET['status'] ?? ''));
$editTenantId = (int) ($_GET['edit_tenant'] ?? 0);
$editPlanId = (int) ($_GET['edit_plan'] ?? 0);

$kpis = platform_dashboard_kpis($pdo);
$plans = platform_plan_list($pdo, false);
$tenants = platform_tenant_list($pdo, $searchQuery, $statusFilter);
$allTenants = ($searchQuery === '' && $statusFilter === '') ? $tenants : platform_tenant_list($pdo);
$subscriptions = platform_subscription_list($pdo);
$gateway = platform_gateway_get($pdo, false);
$gatewayProviders = platform_gateway_providers();
$featureCatalog = platform_feature_catalog();
$globalFeatures = platform_global_features($pdo);
$admins = platform_admin_list($pdo);
$apkRelease = app_release_get_current();
$flash = flash_get();

$editTenant = $editTenantId > 0 ? platform_tenant_find($pdo, $editTenantId) : null;
$editTenantOverrides = $editTenant !== null ? tenant_feature_overrides($pdo, $editTenantId) : [];
$editPlan = $editPlanId > 0 ? platform_plan_find($pdo, $editPlanId) : null;

$tabs = [
    'tenants' => ['label' => 'Tenants (' . count($allTenants) . ')', 'icon' => 'bi-buildings'],
    'create' => ['label' => '+ Create Business', 'icon' => 'bi-plus-circle'],
    'subscriptions' => ['label' => 'Subscriptions & Plans', 'icon' => 'bi-credit-card'],
    'gateway' => ['label' => 'Universal Gateway', 'icon' => 'bi-shield-lock'],
    'features' => ['label' => 'Features & APK', 'icon' => 'bi-toggles'],
    'security' => ['label' => 'Admin Security', 'icon' => 'bi-person-gear'],
];
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title>Platform Admin · <?= e(AGRO_APP_NAME) ?></title>
    <?= agro_favicon_tags('../') ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(agro_asset_url('assets/css/app.css', '../')) ?>" rel="stylesheet">
</head>
<body class="bg-light">
<?php if ($flash): ?>
    <div id="agroFlashData" data-type="<?= e($flash['type']) ?>" data-message="<?= e($flash['message']) ?>" hidden></div>
<?php endif; ?>

<header class="bg-white border-bottom sticky-top">
    <div class="container-fluid px-3 px-lg-4 py-2 d-flex flex-wrap align-items-center justify-content-between gap-2">
        <div class="d-flex align-items-center gap-2">
            <?= agro_logo_img('../', 'agro-brand-logo', 36) ?>
            <div>
                <div class="fw-bold lh-sm"><?= e(AGRO_APP_NAME) ?> Super Admin</div>
                <div class="small text-muted">Signed in as <strong><?= e((string) $admin['name']) ?></strong> (@<?= e((string) $admin['username']) ?>)</div>
            </div>
        </div>
        <div class="d-flex flex-wrap align-items-center gap-2">
            <a href="../app.php" target="_blank" class="btn btn-outline-success btn-sm">
                <i class="bi bi-android2 me-1"></i>APK Portal
            </a>
            <a href="../login.php" target="_blank" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-box-arrow-up-right me-1"></i>Tenant Login
            </a>
            <form method="post" action="logout.php" class="m-0"
                  data-swal-title="Sign Out Master Admin?"
                  data-swal-confirm="Platform Super Admin सत्र से logout करें?"
                  data-swal-confirm-btn="हाँ, Logout करें"
                  data-swal-icon="question">
                <?= csrf_field() ?>
                <button type="submit" class="btn btn-outline-danger btn-sm">
                    <i class="bi bi-box-arrow-right me-1"></i>Logout
                </button>
            </form>
        </div>
    </div>
</header>

<main class="container-fluid px-3 px-lg-4 py-4">
    <!-- Platform KPIs -->
    <div class="row g-3 mb-4">
        <div class="col-6 col-md-3">
            <div class="agro-card p-3 h-100">
                <div class="small text-muted">Total Businesses (Tenants)</div>
                <div class="h4 fw-bold text-dark mb-0"><?= (int) $kpis['total_businesses'] ?></div>
                <div class="small text-muted mt-1">
                    Active: <strong class="text-success"><?= (int) $kpis['active_businesses'] ?></strong> ·
                    Trial: <strong><?= (int) $kpis['trial_businesses'] ?></strong> ·
                    Susp: <strong class="text-danger"><?= (int) $kpis['suspended_businesses'] ?></strong>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="agro-card p-3 h-100">
                <div class="small text-muted">Subscriptions &amp; Revenue</div>
                <div class="h4 fw-bold text-success agro-num mb-0"><?= e(format_inr((float) $kpis['subscription_revenue'])) ?></div>
                <div class="small text-muted mt-1">Active Plans: <strong><?= (int) $kpis['active_subscriptions'] ?></strong></div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="agro-card p-3 h-100">
                <div class="small text-muted">Universal Payment Gateway</div>
                <div class="h5 fw-bold mb-0 <?= $gateway['is_enabled'] ? 'text-primary' : 'text-secondary' ?>">
                    <?= $gateway['is_enabled'] ? e(ucfirst($gateway['provider']) . ' (' . strtoupper($gateway['mode']) . ')') : 'Not Enabled' ?>
                </div>
                <div class="small text-muted mt-1">
                    Credentials: <?= $gateway['has_password'] ? 'ID + Encrypted Secret Saved' : 'Needs Setup' ?>
                </div>
            </div>
        </div>
        <div class="col-6 col-md-3">
            <div class="agro-card p-3 h-100">
                <div class="small text-muted">Android APK Release</div>
                <div class="h5 fw-bold mb-0 <?= $apkRelease !== null ? 'text-success' : 'text-warning' ?>">
                    <?= $apkRelease !== null ? ('v' . e((string) $apkRelease['version_name'])) : 'Not Published' ?>
                </div>
                <div class="small text-muted mt-1">
                    <?= $apkRelease !== null ? ((int) $apkRelease['download_count'] . ' downloads · ' . e((string) $apkRelease['size_human'])) : 'Upload via Business Settings' ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Navigation Pills -->
    <ul class="nav nav-pills flex-nowrap overflow-auto gap-2 mb-4 pb-1">
        <?php foreach ($tabs as $key => $meta): ?>
            <li class="nav-item flex-shrink-0">
                <a class="nav-link <?= $activeTab === $key ? 'active bg-success' : 'bg-white border text-dark' ?>"
                   href="index.php?tab=<?= e($key) ?>">
                    <i class="bi <?= e($meta['icon']) ?> me-1"></i><?= e($meta['label']) ?>
                </a>
            </li>
        <?php endforeach; ?>
    </ul>

    <?php if ($activeTab === 'tenants'): ?>
        <?php if ($editTenant !== null): ?>
            <div class="agro-card p-3 p-md-4 mb-4 border-primary">
                <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                    <div>
                        <h2 class="h6 fw-bold mb-0">Edit Business: <?= e((string) $editTenant['name']) ?></h2>
                        <div class="small text-muted">Code: <strong><?= e((string) $editTenant['business_code']) ?></strong></div>
                    </div>
                    <a href="index.php?tab=tenants" class="btn btn-outline-secondary btn-sm">Close Edit</a>
                </div>
                <div class="row g-3">
                    <div class="col-12 col-xl-8">
                        <form method="post" action="index.php">
                            <?= csrf_field() ?>
                            <input type="hidden" name="action" value="update_tenant">
                            <input type="hidden" name="redirect_tab" value="tenants">
                            <input type="hidden" name="business_id" value="<?= (int) $editTenant['id'] ?>">
                            <div class="row g-2 mb-2">
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Business Name *</label>
                                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e((string) $editTenant['name']) ?>" required>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label small fw-semibold">Owner Name *</label>
                                    <input type="text" name="owner_name" class="form-control form-control-sm" value="<?= e((string) $editTenant['owner_name']) ?>" required>
                                </div>
                            </div>
                            <div class="row g-2 mb-3">
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">Mobile *</label>
                                    <input type="text" name="phone" class="form-control form-control-sm" value="<?= e((string) $editTenant['phone']) ?>" required>
                                </div>
                                <div class="col-md-4">
                                    <label class="form-label small fw-semibold">District</label>
                                    <input type="text" name="district" class="form-control form-control-sm" value="<?= e((string) ($editTenant['district'] ?? '')) ?>">
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">Plan Tier</label>
                                    <select name="plan_tier" class="form-select form-select-sm">
                                        <?php foreach (['starter', 'pro', 'enterprise'] as $tier): ?>
                                            <option value="<?= e($tier) ?>" <?= $editTenant['plan_tier'] === $tier ? 'selected' : '' ?>><?= e(ucfirst($tier)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                                <div class="col-md-2">
                                    <label class="form-label small fw-semibold">Status</label>
                                    <select name="status" class="form-select form-select-sm">
                                        <?php foreach (['active', 'trial', 'suspended'] as $stOpt): ?>
                                            <option value="<?= e($stOpt) ?>" <?= $editTenant['status'] === $stOpt ? 'selected' : '' ?>><?= e(ucfirst($stOpt)) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>
                            <div class="small fw-semibold mb-2">Per-Tenant Feature Overrides</div>
                            <div class="row g-2 mb-3">
                                <?php foreach ($featureCatalog as $fKey => $fMeta): ?>
                                    <?php $ov = $editTenantOverrides[$fKey] ?? 'inherit'; ?>
                                    <div class="col-md-4">
                                        <label class="form-label small text-muted mb-1"><?= e($fMeta['label']) ?></label>
                                        <select name="features[<?= e($fKey) ?>]" class="form-select form-select-sm">
                                            <option value="inherit" <?= $ov === 'inherit' ? 'selected' : '' ?>>Inherit Plan/Global</option>
                                            <option value="1" <?= $ov === '1' ? 'selected' : '' ?>>Force Enable</option>
                                            <option value="0" <?= $ov === '0' ? 'selected' : '' ?>>Force Disable</option>
                                        </select>
                                    </div>
                                <?php endforeach; ?>
                            </div>
                            <button type="submit" class="btn btn-primary btn-sm">Save Business &amp; Features</button>
                        </form>
                    </div>
                    <div class="col-12 col-xl-4">
                        <div class="p-3 rounded bg-light border h-100">
                            <h3 class="h6 fw-bold mb-2">Reset Owner Password</h3>
                            <form method="post" action="index.php"
                                  data-swal-title="Reset Business Password?"
                                  data-swal-confirm="<?= e($editTenant['name']) ?> के मालिक का पासवर्ड बदलें?"
                                  data-swal-confirm-btn="हाँ, Reset करें">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="reset_tenant_password">
                                <input type="hidden" name="redirect_tab" value="tenants">
                                <input type="hidden" name="business_id" value="<?= (int) $editTenant['id'] ?>">
                                <div class="mb-2">
                                    <label class="form-label small">New Password (min 6 chars)</label>
                                    <input type="password" name="new_password" class="form-control form-control-sm" minlength="6" required>
                                </div>
                                <button type="submit" class="btn btn-outline-warning btn-sm w-100 text-dark">Reset Password</button>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        <?php endif; ?>

        <div class="agro-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h6 fw-bold mb-0">Registered Businesses (Tenants)</h2>
                <form method="get" action="index.php" class="d-flex flex-wrap gap-2">
                    <input type="hidden" name="tab" value="tenants">
                    <input type="text" name="q" class="form-control form-control-sm" style="width: 220px;" value="<?= e($searchQuery) ?>" placeholder="Search code / name / phone">
                    <select name="status" class="form-select form-select-sm" style="width: 140px;">
                        <option value="">All Status</option>
                        <option value="active" <?= $statusFilter === 'active' ? 'selected' : '' ?>>Active</option>
                        <option value="trial" <?= $statusFilter === 'trial' ? 'selected' : '' ?>>Trial</option>
                        <option value="suspended" <?= $statusFilter === 'suspended' ? 'selected' : '' ?>>Suspended</option>
                    </select>
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Filter</button>
                    <a href="index.php?tab=create" class="btn btn-success btn-sm">+ Create New Business</a>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-sm align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Workspace &amp; Owner</th>
                            <th>Plan &amp; Subscription</th>
                            <th class="text-end">Usage / Billed</th>
                            <th>Status</th>
                            <th class="text-end">Actions</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($tenants as $t): ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold small"><?= e((string) $t['name']) ?></div>
                                    <div class="small text-muted">
                                        <code><?= e((string) $t['business_code']) ?></code> ·
                                        <?= e((string) $t['owner_name']) ?> (<?= e((string) $t['phone']) ?>) ·
                                        <?= e((string) ($t['district'] ?? '')) ?>
                                    </div>
                                </td>
                                <td class="small">
                                    <span class="badge bg-light text-dark border"><?= e(ucfirst((string) $t['plan_tier'])) ?></span>
                                    <?php if (!empty($t['sub_ends_at'])): ?>
                                        <div class="text-muted">Ends: <?= e((string) $t['sub_ends_at']) ?> (<?= e((string) ($t['sub_status'] ?? '')) ?>)</div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end small agro-num">
                                    <div><?= (int) $t['customer_count'] ?> Cust · <?= (int) $t['work_count'] ?> Work</div>
                                    <div class="text-success fw-semibold"><?= e(format_inr((float) $t['total_billed'])) ?></div>
                                </td>
                                <td>
                                    <?php
                                    $stBadge = match ($t['status']) {
                                        'active' => 'bg-success-subtle text-success',
                                        'trial' => 'bg-info-subtle text-primary',
                                        default => 'bg-danger-subtle text-danger',
                                    };
                                    ?>
                                    <span class="badge <?= $stBadge ?>"><?= e(ucfirst((string) $t['status'])) ?></span>
                                </td>
                                <td class="text-end">
                                    <div class="d-inline-flex flex-wrap gap-1 justify-content-end">
                                        <a href="../app.php?code=<?= rawurlencode((string) $t['business_code']) ?>" target="_blank" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Business APK Link">
                                            <i class="bi bi-android2"></i>
                                        </a>
                                        <a href="index.php?tab=tenants&edit_tenant=<?= (int) $t['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2" title="Edit / Features">
                                            <i class="bi bi-pencil"></i>
                                        </a>
                                        <a href="index.php?tab=subscriptions&assign_biz=<?= (int) $t['id'] ?>" class="btn btn-outline-success btn-sm py-0 px-2" title="Manage Subscription">
                                            <i class="bi bi-credit-card"></i>
                                        </a>
                                        <form method="post" action="index.php" class="m-0"
                                              data-swal-title="<?= $t['status'] === 'suspended' ? 'Activate Business?' : 'Suspend Business?' ?>"
                                              data-swal-confirm="<?= e($t['name']) ?> का workspace <?= $t['status'] === 'suspended' ? 'Activate' : 'Suspend' ?> करें?"
                                              data-swal-confirm-btn="हाँ, अपडेट करें"
                                              data-swal-color="<?= $t['status'] === 'suspended' ? '#198754' : '#d97706' ?>">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="toggle_tenant_status">
                                            <input type="hidden" name="redirect_tab" value="tenants">
                                            <input type="hidden" name="business_id" value="<?= (int) $t['id'] ?>">
                                            <input type="hidden" name="target_status" value="<?= $t['status'] === 'suspended' ? 'active' : 'suspended' ?>">
                                            <button type="submit" class="btn btn-sm py-0 px-2 <?= $t['status'] === 'suspended' ? 'btn-success' : 'btn-outline-warning text-dark' ?>">
                                                <?= $t['status'] === 'suspended' ? 'Activate' : 'Suspend' ?>
                                            </button>
                                        </form>
                                        <form method="post" action="index.php" class="m-0"
                                              data-swal-title="Delete Entire Business?"
                                              data-swal-confirm="<?= e($t['name']) ?> और इसके सभी ग्राहकों/काम/भुगतान रिकॉर्ड स्थायी रूप से हट जाएंगे!"
                                              data-swal-confirm-btn="हाँ, Delete करें">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_tenant">
                                            <input type="hidden" name="redirect_tab" value="tenants">
                                            <input type="hidden" name="business_id" value="<?= (int) $t['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Tenant">
                                                <i class="bi bi-trash"></i>
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

    <?php elseif ($activeTab === 'create'): ?>
        <div class="row justify-content-center">
            <div class="col-12 col-xl-8">
                <div class="agro-card p-3 p-md-4">
                    <h2 class="h6 fw-bold mb-3"><i class="bi bi-building-add me-1 text-success"></i>Create New SaaS Business Tenant</h2>
                    <form method="post" action="index.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create_tenant">
                        <input type="hidden" name="redirect_tab" value="tenants">
                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Business / Tractor Agency Name *</label>
                                <input type="text" name="business_name" class="form-control form-control-sm" placeholder="जैसे: Maa Durga Tractor Services" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Owner Name *</label>
                                <input type="text" name="owner_name" class="form-control form-control-sm" required>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Mobile Number *</label>
                                <input type="text" name="phone" class="form-control form-control-sm" placeholder="10-digit mobile" required>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Workspace Code (Optional)</label>
                                <input type="text" name="business_code" class="form-control form-control-sm text-uppercase" placeholder="Auto-generated if blank">
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">District / State</label>
                                <input type="text" name="district" class="form-control form-control-sm" value="Saharsa, Bihar">
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Subscription Plan *</label>
                                <select name="plan_id" class="form-select form-select-sm">
                                    <?php foreach ($plans as $pl): ?>
                                        <option value="<?= (int) $pl['id'] ?>">
                                            <?= e((string) $pl['name']) ?> (₹<?= e((string) $pl['price_monthly']) ?>/mo · <?= (int) $pl['duration_days'] ?>d)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Initial Status</label>
                                <select name="status" class="form-select form-select-sm">
                                    <option value="active">Active</option>
                                    <option value="trial">Trial</option>
                                </select>
                            </div>
                            <div class="col-md-2">
                                <label class="form-label small fw-semibold">Amount Paid (₹)</label>
                                <input type="number" step="1" min="0" name="amount_paid" class="form-control form-control-sm agro-num" placeholder="Auto">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Owner Password (min 6) *</label>
                                <input type="password" name="password" class="form-control form-control-sm" minlength="6" required>
                            </div>
                        </div>
                        <div class="small fw-semibold mb-2">Initial Feature Overrides (Optional)</div>
                        <div class="row g-2 mb-3">
                            <?php foreach ($featureCatalog as $fKey => $fMeta): ?>
                                <div class="col-md-4">
                                    <select name="features[<?= e($fKey) ?>]" class="form-select form-select-sm">
                                        <option value="inherit"><?= e($fMeta['label']) ?>: Inherit Plan</option>
                                        <option value="1"><?= e($fMeta['label']) ?>: Force Enable</option>
                                        <option value="0"><?= e($fMeta['label']) ?>: Force Disable</option>
                                    </select>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn btn-success btn-sm px-4">
                            <i class="bi bi-check2-circle me-1"></i>Create Business Workspace &amp; Activate Subscription
                        </button>
                    </form>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'subscriptions'): ?>
        <?php $prefillBizId = (int) ($_GET['assign_biz'] ?? 0); ?>
        <div class="row g-3 mb-4">
            <div class="col-12 col-xl-5">
                <div class="agro-card p-3 p-md-4 mb-3">
                    <h2 class="h6 fw-bold mb-3">Assign / Renew Business Subscription</h2>
                    <form method="post" action="index.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="assign_subscription">
                        <input type="hidden" name="redirect_tab" value="subscriptions">
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Select Business *</label>
                            <select name="business_id" class="form-select form-select-sm" required>
                                <option value="">-- Choose Tenant --</option>
                                <?php foreach ($allTenants as $t): ?>
                                    <option value="<?= (int) $t['id'] ?>" <?= $prefillBizId === (int) $t['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $t['name']) ?> (<?= e((string) $t['business_code']) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">Plan *</label>
                                <select name="plan_id" class="form-select form-select-sm">
                                    <?php foreach ($plans as $pl): ?>
                                        <option value="<?= (int) $pl['id'] ?>">
                                            <?= e((string) $pl['name']) ?> (₹<?= e((string) $pl['price_monthly']) ?>)
                                        </option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-sm-3">
                                <label class="form-label small fw-semibold">Cycle</label>
                                <select name="billing_cycle" class="form-select form-select-sm">
                                    <option value="monthly">Monthly</option>
                                    <option value="yearly">Yearly</option>
                                    <option value="lifetime">Lifetime</option>
                                </select>
                            </div>
                            <div class="col-sm-3">
                                <label class="form-label small fw-semibold">Amount (₹)</label>
                                <input type="number" step="1" min="0" name="amount_paid" class="form-control form-control-sm agro-num" placeholder="Auto">
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-sm-4">
                                <label class="form-label small fw-semibold">Start Date</label>
                                <input type="date" name="starts_at" class="form-control form-control-sm" value="<?= e(date('Y-m-d')) ?>">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small fw-semibold">End Date (Optional)</label>
                                <input type="date" name="ends_at" class="form-control form-control-sm">
                            </div>
                            <div class="col-sm-4">
                                <label class="form-label small fw-semibold">Status</label>
                                <select name="status" class="form-select form-select-sm">
                                    <option value="active">Active</option>
                                    <option value="trial">Trial</option>
                                </select>
                            </div>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">Gateway Ref / Mode</label>
                                <input type="text" name="payment_gateway" class="form-control form-control-sm" value="<?= e($gateway['is_enabled'] ? $gateway['provider'] : 'manual') ?>">
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">Transaction ID</label>
                                <input type="text" name="gateway_txn_id" class="form-control form-control-sm" placeholder="Optional TXN ID">
                            </div>
                        </div>
                        <button type="submit" class="btn btn-success btn-sm w-100">Assign &amp; Activate Subscription</button>
                    </form>
                </div>

                <div class="agro-card p-3 p-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-2">
                        <h2 class="h6 fw-bold mb-0"><?= $editPlan ? 'Edit Plan: ' . e((string) $editPlan['name']) : 'Create / Manage Subscription Plans' ?></h2>
                        <?php if ($editPlan): ?>
                            <a href="index.php?tab=subscriptions" class="btn btn-outline-secondary btn-sm py-0 px-2">Cancel Edit</a>
                        <?php endif; ?>
                    </div>
                    <form method="post" action="index.php" class="border-bottom pb-3 mb-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_plan">
                        <input type="hidden" name="redirect_tab" value="subscriptions">
                        <?php if ($editPlan): ?>
                            <input type="hidden" name="plan_id" value="<?= (int) $editPlan['id'] ?>">
                        <?php endif; ?>
                        <div class="row g-2 mb-2">
                            <div class="col-sm-4">
                                <label class="form-label small fw-semibold">Plan Code *</label>
                                <input type="text" name="plan_code" class="form-control form-control-sm" value="<?= e((string) ($editPlan['plan_code'] ?? '')) ?>" placeholder="e.g. gold" required>
                            </div>
                            <div class="col-sm-8">
                                <label class="form-label small fw-semibold">Plan Name *</label>
                                <input type="text" name="name" class="form-control form-control-sm" value="<?= e((string) ($editPlan['name'] ?? '')) ?>" placeholder="Gold Annual Plan" required>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-4">
                                <label class="form-label small fw-semibold">Monthly (₹)</label>
                                <input type="number" step="1" min="0" name="price_monthly" class="form-control form-control-sm agro-num" value="<?= e((string) ($editPlan['price_monthly'] ?? '499')) ?>">
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-semibold">Yearly (₹)</label>
                                <input type="number" step="1" min="0" name="price_yearly" class="form-control form-control-sm agro-num" value="<?= e((string) ($editPlan['price_yearly'] ?? '4999')) ?>">
                            </div>
                            <div class="col-4">
                                <label class="form-label small fw-semibold">Days</label>
                                <input type="number" min="1" name="duration_days" class="form-control form-control-sm agro-num" value="<?= (int) ($editPlan['duration_days'] ?? 30) ?>">
                            </div>
                        </div>
                        <div class="small fw-semibold mb-1">Included Features:</div>
                        <div class="row g-1 mb-2">
                            <?php foreach ($featureCatalog as $fKey => $fMeta): ?>
                                <?php $checked = $editPlan ? !empty($editPlan['features'][$fKey]) : (bool) $fMeta['default']; ?>
                                <div class="col-6 small">
                                    <div class="form-check">
                                        <input class="form-check-input" type="checkbox" name="plan_features[<?= e($fKey) ?>]" id="pf_<?= e($fKey) ?>" <?= $checked ? 'checked' : '' ?>>
                                        <label class="form-check-label" for="pf_<?= e($fKey) ?>"><?= e($fMeta['label']) ?></label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <div class="form-check form-switch small mb-2">
                            <input class="form-check-input" type="checkbox" name="is_active" id="planActiveSw" <?= !$editPlan || (int) $editPlan['is_active'] === 1 ? 'checked' : '' ?>>
                            <label class="form-check-label" for="planActiveSw">Plan Active है</label>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm w-100"><?= $editPlan ? 'Update Plan' : 'Create Plan' ?></button>
                    </form>

                    <?php foreach ($plans as $pl): ?>
                        <div class="d-flex justify-content-between align-items-center py-2 border-bottom small">
                            <div>
                                <strong><?= e((string) $pl['name']) ?></strong> (<code><?= e((string) $pl['plan_code']) ?></code>)
                                <div class="text-muted">₹<?= e((string) $pl['price_monthly']) ?>/mo · ₹<?= e((string) $pl['price_yearly']) ?>/yr · <?= (int) $pl['duration_days'] ?>d</div>
                            </div>
                            <div class="d-flex gap-1">
                                <a href="index.php?tab=subscriptions&edit_plan=<?= (int) $pl['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2"><i class="bi bi-pencil"></i></a>
                                <form method="post" action="index.php" class="m-0"
                                      data-swal-title="Delete Subscription Plan?"
                                      data-swal-confirm="<?= e($pl['name']) ?> प्लान हटाएं?">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="delete_plan">
                                    <input type="hidden" name="redirect_tab" value="subscriptions">
                                    <input type="hidden" name="plan_id" value="<?= (int) $pl['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-trash"></i></button>
                                </form>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>

            <div class="col-12 col-xl-7">
                <div class="agro-card p-3 p-md-4">
                    <h2 class="h6 fw-bold mb-3">Tenant Subscriptions Ledger (<?= count($subscriptions) ?>)</h2>
                    <?php if (empty($subscriptions)): ?>
                        <p class="small text-muted mb-0">अभी कोई subscription रिकॉर्ड नहीं है।</p>
                    <?php else: ?>
                        <div class="table-responsive">
                            <table class="table table-sm align-middle mb-0">
                                <thead class="table-light">
                                    <tr>
                                        <th>Business</th>
                                        <th>Plan &amp; Period</th>
                                        <th class="text-end">Amount</th>
                                        <th>Status</th>
                                        <th class="text-end">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                    <?php foreach ($subscriptions as $sub): ?>
                                        <tr>
                                            <td>
                                                <div class="small fw-semibold"><?= e((string) $sub['business_name']) ?></div>
                                                <div class="small text-muted"><code><?= e((string) $sub['business_code']) ?></code> · <?= e((string) ($sub['payment_gateway'] ?? 'manual')) ?></div>
                                            </td>
                                            <td class="small">
                                                <div class="fw-medium"><?= e((string) $sub['plan_name']) ?></div>
                                                <div class="text-muted"><?= e((string) $sub['starts_at']) ?> → <?= e((string) $sub['ends_at']) ?></div>
                                            </td>
                                            <td class="text-end small fw-bold agro-num"><?= e(format_inr((float) $sub['amount_paid'])) ?></td>
                                            <td>
                                                <span class="badge <?= $sub['status'] === 'active' ? 'bg-success-subtle text-success' : ($sub['status'] === 'trial' ? 'bg-info-subtle text-primary' : 'bg-secondary-subtle text-secondary') ?>">
                                                    <?= e(ucfirst((string) $sub['status'])) ?>
                                                </span>
                                            </td>
                                            <td class="text-end">
                                                <div class="d-inline-flex gap-1">
                                                    <form method="post" action="index.php" class="m-0">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="renew_subscription">
                                                        <input type="hidden" name="redirect_tab" value="subscriptions">
                                                        <input type="hidden" name="sub_id" value="<?= (int) $sub['id'] ?>">
                                                        <input type="hidden" name="extend_days" value="30">
                                                        <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Extend 30 days">+30d</button>
                                                    </form>
                                                    <form method="post" action="index.php" class="m-0"
                                                          data-swal-title="Delete Subscription?"
                                                          data-swal-confirm="यह subscription रिकॉर्ड हटाना चाहते हैं?">
                                                        <?= csrf_field() ?>
                                                        <input type="hidden" name="action" value="delete_subscription">
                                                        <input type="hidden" name="redirect_tab" value="subscriptions">
                                                        <input type="hidden" name="sub_id" value="<?= (int) $sub['id'] ?>">
                                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-trash"></i></button>
                                                    </form>
                                                </div>
                                            </td>
                                        </tr>
                                    <?php endforeach; ?>
                                </tbody>
                            </table>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'gateway'): ?>
        <div class="row justify-content-center">
            <div class="col-12 col-xl-8">
                <div class="agro-card p-3 p-md-4">
                    <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                        <div>
                            <h2 class="h6 fw-bold mb-0"><i class="bi bi-shield-lock text-primary me-1"></i>Universal Payment Gateway Configuration</h2>
                            <div class="small text-muted">Gateway Password / Secret Key को सर्वर पर AES-256 एन्क्रिप्शन के साथ सुरक्षित रखा जाता है और कभी वापस सादे टेक्स्ट में नहीं दिखाया जाता।</div>
                        </div>
                        <span class="badge <?= $gateway['is_enabled'] ? 'bg-success-subtle text-success' : 'bg-secondary-subtle text-secondary' ?> border">
                            <?= $gateway['is_enabled'] ? 'Gateway Enabled' : 'Gateway Off' ?>
                        </span>
                    </div>
                    <form method="post" action="index.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_gateway">
                        <input type="hidden" name="redirect_tab" value="gateway">
                        <div class="row g-2 mb-2">
                            <div class="col-md-5">
                                <label class="form-label small fw-semibold">Payment Gateway Provider *</label>
                                <select name="provider" class="form-select form-select-sm">
                                    <?php foreach ($gatewayProviders as $pKey => $pLabel): ?>
                                        <option value="<?= e($pKey) ?>" <?= $gateway['provider'] === $pKey ? 'selected' : '' ?>><?= e($pLabel) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="col-md-4">
                                <label class="form-label small fw-semibold">Display Name</label>
                                <input type="text" name="display_name" class="form-control form-control-sm" value="<?= e((string) $gateway['display_name']) ?>">
                            </div>
                            <div class="col-md-3">
                                <label class="form-label small fw-semibold">Environment Mode</label>
                                <select name="mode" class="form-select form-select-sm">
                                    <option value="test" <?= $gateway['mode'] === 'test' ? 'selected' : '' ?>>Test / Sandbox</option>
                                    <option value="live" <?= $gateway['mode'] === 'live' ? 'selected' : '' ?>>Live Production</option>
                                </select>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Universal Gateway ID / Merchant / Key ID *</label>
                                <input type="text" name="merchant_id" class="form-control form-control-sm" value="<?= e((string) $gateway['merchant_id']) ?>" placeholder="e.g. rzp_live_XXXX / MERCHANT_ID">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">
                                    Gateway Password / Secret Key
                                    <?php if ($gateway['has_password']): ?>
                                        <span class="badge bg-success-subtle text-success ms-1">Saved (<?= e((string) $gateway['masked_password']) ?>)</span>
                                    <?php endif; ?>
                                </label>
                                <input type="password" name="password_secret" class="form-control form-control-sm" placeholder="<?= $gateway['has_password'] ? 'बदलने के लिए नया password दर्ज करें (वर्ना खाली छोड़ें)' : 'Enter gateway password / API secret' ?>" autocomplete="new-password">
                                <?php if ($gateway['has_password']): ?>
                                    <div class="form-check small mt-1">
                                        <input class="form-check-input" type="checkbox" name="clear_password" id="clearGwPass">
                                        <label class="form-check-label text-danger" for="clearGwPass">Saved password हटाएं</label>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>

                        <div class="row g-2 mb-2">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">
                                    Webhook Secret (Optional)
                                    <?php if ($gateway['has_webhook_secret']): ?>
                                        <span class="badge bg-success-subtle text-success ms-1">Saved (<?= e((string) $gateway['masked_webhook_secret']) ?>)</span>
                                    <?php endif; ?>
                                </label>
                                <input type="password" name="webhook_secret" class="form-control form-control-sm" placeholder="Leave blank to keep unchanged" autocomplete="new-password">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Currency</label>
                                <input type="text" name="currency" maxlength="6" class="form-control form-control-sm text-uppercase" value="<?= e((string) $gateway['currency']) ?>">
                            </div>
                        </div>

                        <div class="row g-2 mb-3">
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Custom Checkout / API URL (Optional)</label>
                                <input type="url" name="checkout_url" class="form-control form-control-sm" value="<?= e((string) $gateway['checkout_url']) ?>" placeholder="https://gateway.example.com/pay">
                            </div>
                            <div class="col-md-6">
                                <label class="form-label small fw-semibold">Callback / Webhook URL (Optional)</label>
                                <input type="url" name="callback_url" class="form-control form-control-sm" value="<?= e((string) $gateway['callback_url']) ?>" placeholder="https://agroledger.amanprojects.com/pay.php">
                            </div>
                        </div>

                        <div class="form-check form-switch mb-3">
                            <input class="form-check-input" type="checkbox" name="is_enabled" id="gwEnabledSwitch" <?= $gateway['is_enabled'] ? 'checked' : '' ?>>
                            <label class="form-check-label small fw-semibold" for="gwEnabledSwitch">Enable Universal Payment Gateway across SaaS Platform</label>
                        </div>

                        <button type="submit" class="btn btn-primary btn-sm px-4">
                            <i class="bi bi-shield-check me-1"></i>Save Gateway Credentials Securely
                        </button>
                    </form>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'features'): ?>
        <div class="row g-3">
            <div class="col-12 col-xl-8">
                <div class="agro-card p-3 p-md-4">
                    <h2 class="h6 fw-bold mb-1">Global Platform Feature Management</h2>
                    <p class="small text-muted mb-3">यहाँ से किसी भी फीचर को पूरे SaaS प्लेटफॉर्म पर चालू या बंद करें (Per-tenant override Tenants -&gt; Edit में उपलब्ध है)।</p>
                    <form method="post" action="index.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="save_global_features">
                        <input type="hidden" name="redirect_tab" value="features">
                        <div class="row g-2 mb-3">
                            <?php foreach ($featureCatalog as $fKey => $fMeta): ?>
                                <div class="col-md-6">
                                    <div class="p-2 px-3 rounded border bg-light-subtle h-100 d-flex align-items-start gap-2">
                                        <div class="form-check form-switch m-0 mt-1">
                                            <input class="form-check-input" type="checkbox" name="global_features[<?= e($fKey) ?>]" id="gf_<?= e($fKey) ?>" <?= !empty($globalFeatures[$fKey]) ? 'checked' : '' ?>>
                                        </div>
                                        <label for="gf_<?= e($fKey) ?>" class="small">
                                            <div class="fw-semibold"><?= e($fMeta['label']) ?></div>
                                            <div class="text-muted"><?= e($fMeta['description']) ?></div>
                                        </label>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                        <button type="submit" class="btn btn-success btn-sm px-4">
                            <i class="bi bi-check2-circle me-1"></i>Save Global Features
                        </button>
                    </form>
                </div>
            </div>
            <div class="col-12 col-xl-4">
                <div class="agro-card p-3 p-md-4">
                    <h2 class="h6 fw-bold mb-2"><i class="bi bi-android2 text-success me-1"></i>APK Portal &amp; Release Link</h2>
                    <p class="small text-muted">
                        <?= $apkRelease !== null
                            ? ('Active Version: v' . e((string) $apkRelease['version_name']) . ' (' . e((string) $apkRelease['size_human']) . ')')
                            : 'कोई APK अभी प्रकाशित नहीं है।' ?>
                    </p>
                    <div class="d-flex flex-column gap-2">
                        <a href="../app.php" target="_blank" class="btn btn-success btn-sm">Open Public APK Download Page</a>
                        <a href="../login.php" target="_blank" class="btn btn-outline-primary btn-sm">Manage APK in Business Settings</a>
                    </div>
                </div>
            </div>
        </div>

    <?php elseif ($activeTab === 'security'): ?>
        <div class="row g-3">
            <div class="col-12 col-xl-6">
                <div class="agro-card p-3 p-md-4">
                    <h2 class="h6 fw-bold mb-3">Change Your Super Admin Password</h2>
                    <form method="post" action="index.php">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="change_admin_password">
                        <input type="hidden" name="redirect_tab" value="security">
                        <div class="mb-2">
                            <label class="form-label small fw-semibold">Current Password</label>
                            <input type="password" name="current_password" class="form-control form-control-sm" required>
                        </div>
                        <div class="row g-2 mb-3">
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">New Password (min 6)</label>
                                <input type="password" name="new_password" class="form-control form-control-sm" minlength="6" required>
                            </div>
                            <div class="col-sm-6">
                                <label class="form-label small fw-semibold">Confirm Password</label>
                                <input type="password" name="confirm_password" class="form-control form-control-sm" minlength="6" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary btn-sm">Update Password</button>
                    </form>
                </div>
            </div>
            <div class="col-12 col-xl-6">
                <div class="agro-card p-3 p-md-4">
                    <h2 class="h6 fw-bold mb-3">Platform Admins (<?= count($admins) ?>)</h2>
                    <form method="post" action="index.php" class="border-bottom pb-3 mb-3">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create_admin">
                        <input type="hidden" name="redirect_tab" value="security">
                        <div class="row g-2 mb-2">
                            <div class="col-sm-6">
                                <input type="text" name="name" class="form-control form-control-sm" placeholder="Full Name *" required>
                            </div>
                            <div class="col-sm-6">
                                <input type="text" name="username" class="form-control form-control-sm" placeholder="Username *" required>
                            </div>
                        </div>
                        <div class="row g-2 mb-2">
                            <div class="col-sm-6">
                                <input type="email" name="email" class="form-control form-control-sm" placeholder="Email (Optional)">
                            </div>
                            <div class="col-sm-6">
                                <input type="password" name="password" class="form-control form-control-sm" placeholder="Password (min 6) *" minlength="6" required>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-outline-success btn-sm">Add Co-Admin</button>
                    </form>
                    <?php foreach ($admins as $adm): ?>
                        <div class="small py-1 border-bottom d-flex justify-content-between">
                            <span><strong><?= e((string) $adm['name']) ?></strong> (@<?= e((string) $adm['username']) ?>)</span>
                            <span class="text-muted"><?= e((string) ($adm['last_login_at'] ?? 'Never')) ?></span>
                        </div>
                    <?php endforeach; ?>
                </div>
            </div>
        </div>
    <?php endif; ?>
</main>

<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js', '../')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/app.js', '../')) ?>"></script>
</body>
</html>
