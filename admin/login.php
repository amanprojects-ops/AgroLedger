<?php
/**
 * AgroLedger - Platform Super Admin Login & First-Time Setup
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/helpers.php';
require_once dirname(__DIR__) . '/includes/services/platform_admin_service.php';

$pdo = agro_db();
if ($pdo !== null) {
    agro_ensure_schema_upgrades($pdo);
}

if (platform_admin_user() !== null) {
    header('Location: index.php');
    exit;
}

$needsSetup = $pdo !== null && platform_admin_count($pdo) === 0;
$error = null;
$flash = flash_get();
$usernameVal = trim((string) ($_POST['username'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        $error = 'Security token expired. कृपया पेज refresh करें।';
    } elseif ($pdo === null) {
        $error = 'MySQL database connected नहीं है। पहले XAMPP MySQL चालू करें।';
    } elseif ($needsSetup && ($_POST['action'] ?? '') === 'setup') {
        $pass = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if ($pass !== $confirm) {
            $error = 'Password और Confirm Password मेल नहीं खा रहे हैं।';
        } else {
            $res = platform_admin_create($pdo, [
                'name' => (string) ($_POST['name'] ?? ''),
                'username' => $usernameVal,
                'email' => (string) ($_POST['email'] ?? ''),
                'password' => $pass,
            ], true);
            if ($res['ok']) {
                flash_set('success', 'Master Admin account सफलतापूर्वक तैयार हो गया!');
                header('Location: index.php');
                exit;
            }
            $error = $res['error'];
        }
    } else {
        $res = platform_admin_login($pdo, $usernameVal, (string) ($_POST['password'] ?? ''));
        if ($res['ok']) {
            flash_set('success', 'Welcome to Platform Admin, ' . ($res['admin']['name'] ?? 'Admin') . '!');
            header('Location: index.php');
            exit;
        }
        $error = $res['error'];
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= $needsSetup ? 'Setup Super Admin' : 'Super Admin Login' ?> · <?= e(AGRO_APP_NAME) ?></title>
    <?= agro_favicon_tags('../') ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(agro_asset_url('assets/css/app.css', '../')) ?>" rel="stylesheet">
</head>
<body>
<div class="agro-login-wrap py-4">
    <div class="agro-login-card p-4 p-md-5" style="max-width: 470px;">
        <div class="d-flex align-items-center justify-content-between mb-4">
            <div class="d-flex align-items-center gap-3">
                <?= agro_logo_img('../', 'agro-brand-logo', 42) ?>
                <div>
                    <h1 class="h4 fw-bold mb-0"><?= $needsSetup ? 'Setup Master Admin' : 'Platform Admin' ?></h1>
                    <div class="small text-muted"><?= e(AGRO_APP_NAME) ?> · SaaS Control Center</div>
                </div>
            </div>
            <span class="badge rounded-pill <?= $pdo !== null ? 'bg-primary-subtle text-primary' : 'bg-danger-subtle text-danger' ?> border">
                <?= $pdo !== null ? 'Master Console' : 'DB Offline' ?>
            </span>
        </div>

        <?php if ($flash): ?>
            <div id="agroFlashData" data-type="<?= e($flash['type']) ?>" data-message="<?= e($flash['message']) ?>" hidden></div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div id="agroPageAlert" data-type="error" data-title="Authentication Error" data-message="<?= e($error) ?>" hidden></div>
        <?php endif; ?>

        <?php if ($needsSetup): ?>
            <div class="p-3 rounded-3 bg-info-subtle border border-info-subtle small mb-3">
                <i class="bi bi-shield-check text-primary me-1"></i>
                पहली बार Master Admin सेटअप करें। यह खाता सभी businesses, subscriptions, payment gateway और features को नियंत्रित करेगा।
            </div>
            <form method="post" action="login.php" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="setup">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Admin Full Name *</label>
                    <input type="text" name="name" class="form-control" value="<?= e((string) ($_POST['name'] ?? '')) ?>" placeholder="Platform Owner Name" required>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Admin Username *</label>
                        <input type="text" name="username" class="form-control" value="<?= e($usernameVal) ?>" placeholder="e.g. masteradmin" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Email (Optional)</label>
                        <input type="email" name="email" class="form-control" value="<?= e((string) ($_POST['email'] ?? '')) ?>" placeholder="admin@domain.com">
                    </div>
                </div>
                <div class="row g-2 mb-4">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Password (min 6) *</label>
                        <input type="password" name="password" class="form-control" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Confirm Password *</label>
                        <input type="password" name="confirm_password" class="form-control" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-primary w-100 fw-semibold py-2 mb-3">
                    <i class="bi bi-shield-lock me-1"></i>Create Master Admin &amp; Open Panel
                </button>
            </form>
        <?php else: ?>
            <form method="post" action="login.php" novalidate>
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="login">
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Super Admin Username</label>
                    <input type="text" name="username" class="form-control" value="<?= e($usernameVal) ?>" placeholder="Enter admin username" required>
                </div>
                <div class="mb-4">
                    <label class="form-label small fw-semibold">Password</label>
                    <input type="password" name="password" class="form-control" placeholder="••••••••" required>
                </div>
                <button type="submit" class="btn btn-primary w-100 fw-semibold py-2 mb-3" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-box-arrow-in-right me-1"></i>Sign In to Platform Admin
                </button>
            </form>
        <?php endif; ?>

        <div class="d-flex justify-content-between pt-3 border-top small">
            <a href="../login.php" class="text-decoration-none text-success fw-semibold">
                <i class="bi bi-building me-1"></i>Business Tenant Login
            </a>
            <a href="../app.php" class="text-decoration-none text-muted">
                <i class="bi bi-android2 me-1"></i>APK Portal
            </a>
        </div>
    </div>
</div>
<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js', '../')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/app.js', '../')) ?>"></script>
</body>
</html>
