<?php
/**
 * AgroLedger - Phase 1 Light Professional Multi-Business SaaS Login Screen
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';

$tenants = demo_businesses();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Login · <?= e(AGRO_APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/app.css?v=<?= e(agro_version()) ?>" rel="stylesheet">
</head>
<body>
<div class="agro-login-wrap">
    <div class="agro-login-card p-4 p-md-5">
        <div class="d-flex align-items-center gap-3 mb-4">
            <div class="agro-brand-icon">
                <i class="bi bi-leaf-fill"></i>
            </div>
            <div>
                <h1 class="h4 fw-bold mb-0"><?= e(AGRO_APP_NAME) ?></h1>
                <div class="small text-muted">Multi-Business SaaS · v<?= e(agro_version()) ?></div>
            </div>
        </div>

        <form action="index.php" method="get">
            <div class="mb-3">
                <label for="businessSelect" class="form-label small fw-semibold">Business Workspace (SaaS Tenant)</label>
                <select id="businessSelect" name="business_id" class="form-select">
                    <?php foreach ($tenants as $tenant): ?>
                        <option value="<?= (int) $tenant['id'] ?>">
                            <?= e($tenant['name']) ?> (<?= e($tenant['code']) ?>)
                        </option>
                    <?php endforeach; ?>
                </select>
            </div>

            <div class="mb-3">
                <label for="phoneInput" class="form-label small fw-semibold">Mobile Number / Username</label>
                <input type="text" id="phoneInput" class="form-control" placeholder="e.g. 9800000001" value="9800000001">
            </div>

            <div class="mb-4">
                <label for="passwordInput" class="form-label small fw-semibold">Password</label>
                <input type="password" id="passwordInput" class="form-control" placeholder="••••••••" value="demo1234">
                <div class="form-text">Phase 2 में MySQL `users` table + `password_hash()` से जुड़ा जाएगा।</div>
            </div>

            <button type="submit" class="btn btn-success w-100 fw-semibold py-2">
                <i class="bi bi-box-arrow-in-right me-1"></i>Open Business Dashboard
            </button>
        </form>
    </div>
</div>
</body>
</html>
