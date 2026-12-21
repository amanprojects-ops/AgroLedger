<?php
/**
 * AgroLedger - Multi-Business SaaS Login
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';

if (auth_check()) {
    header('Location: index.php');
    exit;
}

$pdo = agro_db();
$error = null;
$flash = flash_get();
$businessCode = strtoupper(trim((string) ($_POST['business_code'] ?? 'SHS-AGRO-01')));
$phone = trim((string) ($_POST['phone'] ?? '9800000001'));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        $error = 'Security token expired. कृपया दोबारा प्रयास करें।';
    } elseif ($pdo !== null) {
        $result = auth_login($pdo, $businessCode, $phone, (string) ($_POST['password'] ?? ''));
        if ($result['ok']) {
            flash_set('success', 'Welcome back, ' . ($result['user']['name'] ?? 'Owner') . '!');
            header('Location: index.php');
            exit;
        }
        $error = $result['error'];
    } else {
        // Fallback Demo Preview session when XAMPP MySQL has not been started yet
        $matchedTenant = null;
        foreach (demo_businesses() as $tenant) {
            if (strcasecmp($tenant['code'], $businessCode) === 0) {
                $matchedTenant = $tenant;
                break;
            }
        }
        if ($matchedTenant === null) {
            $matchedTenant = demo_businesses()[0];
        }
        $_SESSION['auth_user'] = [
            'id' => 0,
            'business_id' => $matchedTenant['id'],
            'name' => $matchedTenant['owner'],
            'phone' => sanitize_phone($phone) ?: '9800000001',
            'role' => 'owner',
            'business_code' => $matchedTenant['code'],
            'business_name' => $matchedTenant['name'],
            'district' => $matchedTenant['district'],
            'plan' => $matchedTenant['plan'],
            'demo_mode' => true,
        ];
        $_SESSION['business_id'] = $matchedTenant['id'];
        flash_set('warning', 'Demo Preview Mode active (MySQL offline). Database features ke liye XAMPP MySQL start karein.');
        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login · <?= e(AGRO_APP_NAME) ?></title>
    <?= agro_favicon_tags() ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(agro_asset_url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="agro-login-wrap">
    <div class="agro-login-card p-4 p-md-5">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div class="d-flex align-items-center gap-3">
                <?= agro_logo_img('', 'agro-brand-logo', 42) ?>
                <div>
                    <h1 class="h4 fw-bold mb-0"><?= e(AGRO_APP_NAME) ?></h1>
                    <div class="small text-muted">Multi-Business SaaS · v<?= e(agro_version()) ?></div>
                </div>
            </div>
            <span class="badge rounded-pill <?= $pdo !== null ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> border">
                <?= $pdo !== null ? 'MySQL Online' : 'Demo Mode' ?>
            </span>
        </div>

        <?php if ($flash): ?>
            <div id="agroFlashData" data-type="<?= e($flash['type']) ?>" data-message="<?= e($flash['message']) ?>" hidden></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div id="agroPageAlert" data-type="error" data-title="Login Failed" data-message="<?= e($error) ?>" hidden></div>
        <?php endif; ?>

        <form action="login.php" method="post" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="businessCodeInput" class="form-label small fw-semibold">Business Workspace Code</label>
                <input type="text" id="businessCodeInput" name="business_code" class="form-control text-uppercase" value="<?= e($businessCode) ?>" placeholder="e.g. SHS-AGRO-01" required>
            </div>

            <div class="mb-3">
                <label for="phoneInput" class="form-label small fw-semibold">Mobile Number</label>
                <input type="text" id="phoneInput" name="phone" class="form-control" value="<?= e($phone) ?>" placeholder="10-digit mobile number" required>
            </div>

            <div class="mb-4">
                <label for="passwordInput" class="form-label small fw-semibold">Password</label>
                <input type="password" id="passwordInput" name="password" class="form-control" placeholder="••••••••" value="<?= $pdo === null ? 'demo1234' : '' ?>" required>
                <div class="form-text">
                    Demo Tenant: <code>SHS-AGRO-01</code> · Mobile: <code>9800000001</code> · Pass: <code>demo1234</code>
                </div>
            </div>

            <button type="submit" class="btn btn-success w-100 fw-semibold py-2 mb-3">
                <i class="bi bi-box-arrow-in-right me-1"></i>Sign In to Workspace
            </button>
        </form>

        <div class="text-center pt-3 border-top small">
            नया ट्रैक्टर / कृषि बिजनेस शुरू करना चाहते हैं?
            <a href="register.php" class="fw-semibold text-success text-decoration-none d-block mt-1">
                Register New SaaS Business <i class="bi bi-arrow-right"></i>
            </a>
            <a href="app.php<?= $businessCode !== '' ? ('?code=' . rawurlencode($businessCode)) : '' ?>" class="btn btn-outline-success btn-sm w-100 mt-3">
                <i class="bi bi-android2 me-1"></i>Download &amp; Install Android App (.apk)
            </a>
        </div>
    </div>
</div>
<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
