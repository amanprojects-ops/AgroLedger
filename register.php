<?php
/**
 * AgroLedger - Multi-Business SaaS Tenant Registration
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/settings_service.php';

if (auth_check()) {
    header('Location: index.php');
    exit;
}

$pdo = agro_db();
$error = null;
$form = [
    'business_name' => trim((string) ($_POST['business_name'] ?? '')),
    'owner_name' => trim((string) ($_POST['owner_name'] ?? '')),
    'phone' => trim((string) ($_POST['phone'] ?? '')),
    'district' => trim((string) ($_POST['district'] ?? 'Saharsa, Bihar')),
    'business_code' => strtoupper(trim((string) ($_POST['business_code'] ?? ''))),
];
$referralCode = strtoupper(trim((string) ($_POST['referral_code'] ?? ($_GET['ref'] ?? ''))));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        $error = 'Security token expired. कृपया दोबारा प्रयास करें।';
    } elseif ($pdo === null) {
        $error = 'MySQL database connected नहीं है। पहले XAMPP MySQL चालू करें और php database/install.php चलाएं।';
    } else {
        $password = (string) ($_POST['password'] ?? '');
        $confirm = (string) ($_POST['confirm_password'] ?? '');
        if ($password !== $confirm) {
            $error = 'Password और Confirm Password मेल नहीं खा रहे हैं।';
        } else {
            $res = auth_register_business($pdo, array_merge($form, ['password' => $password]));
            if ($res['ok']) {
                if ($referralCode !== '' && !empty($res['user']['business_id'])) {
                    settings_save_map($pdo, (int) $res['user']['business_id'], ['referred_by_code' => $referralCode]);
                }
                $code = $res['user']['business_code'] ?? '';
                flash_set('success', "Business registered! आपका Workspace Code है: {$code}");
                header('Location: index.php');
                exit;
            }
            $error = $res['error'];
        }
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register Business · <?= e(AGRO_APP_NAME) ?></title>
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
    <div class="agro-login-card p-4 p-md-5" style="max-width: 500px;">
        <div class="d-flex align-items-center gap-3 mb-3">
            <?= agro_logo_img('', 'agro-brand-logo', 42) ?>
            <div>
                <h1 class="h4 fw-bold mb-0">Register Agro Business</h1>
                <div class="small text-muted">Auto-seeds Saharsa Units &amp; Work Rates · v<?= e(agro_version()) ?></div>
            </div>
        </div>

        <?php if ($pdo === null): ?>
            <div class="p-2 px-3 rounded-3 bg-warning-subtle border border-warning-subtle text-warning-emphasis small mb-3">
                <i class="bi bi-database-exclamation me-1"></i>MySQL offline है। Registration सेव करने के लिए XAMPP MySQL चालू करके <code>php database/install.php</code> चलाएं।
            </div>
        <?php endif; ?>

        <?php if ($error): ?>
            <div id="agroPageAlert" data-type="error" data-title="Registration Error" data-message="<?= e($error) ?>" hidden></div>
        <?php endif; ?>

        <form action="register.php" method="post" novalidate>
            <?= csrf_field() ?>

            <div class="mb-3">
                <label for="regBizName" class="form-label small fw-semibold">Business / Tractor Agency Name</label>
                <input type="text" id="regBizName" name="business_name" class="form-control" value="<?= e($form['business_name']) ?>" placeholder="e.g. Maa Kali Tractor Services" required>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-sm-6">
                    <label for="regOwner" class="form-label small fw-semibold">Owner Name</label>
                    <input type="text" id="regOwner" name="owner_name" class="form-control" value="<?= e($form['owner_name']) ?>" placeholder="Owner full name" required>
                </div>
                <div class="col-sm-6">
                    <label for="regPhone" class="form-label small fw-semibold">Mobile Number</label>
                    <input type="text" id="regPhone" name="phone" class="form-control" value="<?= e($form['phone']) ?>" placeholder="10-digit mobile" required>
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-sm-6">
                    <label for="regDistrict" class="form-label small fw-semibold">District / State</label>
                    <input type="text" id="regDistrict" name="district" class="form-control" value="<?= e($form['district']) ?>" placeholder="Saharsa, Bihar">
                </div>
                <div class="col-sm-6">
                    <label for="regCode" class="form-label small fw-semibold">Workspace Code (Optional)</label>
                    <input type="text" id="regCode" name="business_code" class="form-control text-uppercase" value="<?= e($form['business_code']) ?>" placeholder="Auto-generated if blank">
                </div>
            </div>

            <div class="mb-3">
                <label for="regReferralCode" class="form-label small fw-semibold">Referral Code (Optional)</label>
                <input type="text" id="regReferralCode" name="referral_code" class="form-control text-uppercase" value="<?= e($referralCode) ?>" placeholder="जैसे: REF-AGENT-101">
            </div>

            <div class="row g-2 mb-4">
                <div class="col-sm-6">
                    <label for="regPass" class="form-label small fw-semibold">Password (min 6 chars)</label>
                    <input type="password" id="regPass" name="password" class="form-control" required>
                </div>
                <div class="col-sm-6">
                    <label for="regConfirm" class="form-label small fw-semibold">Confirm Password</label>
                    <input type="password" id="regConfirm" name="confirm_password" class="form-control" required>
                </div>
            </div>

            <button type="submit" class="btn btn-success w-100 fw-semibold py-2 mb-3" <?= $pdo === null ? 'disabled' : '' ?>>
                <i class="bi bi-check2-circle me-1"></i>Create SaaS Workspace
            </button>
        </form>

        <div class="text-center pt-3 border-top small">
            पहले से account है? <a href="login.php" class="fw-semibold text-success text-decoration-none">Sign In करें</a>
        </div>
    </div>
</div>
<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/app.js')) ?>"></script>
</body>
</html>
