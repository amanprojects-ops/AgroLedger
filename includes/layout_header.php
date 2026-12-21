<?php
/**
 * AgroLedger - Shared Light Professional Layout Header
 */

declare(strict_types=1);

require_once __DIR__ . '/auth.php';

$pageTitle = $pageTitle ?? AGRO_APP_NAME;
$activePage = $activePage ?? 'dashboard';
$business = current_business();
$allBusinesses = demo_businesses();
$dbStatus = agro_db_status();
$authUser = auth_user();
$flash = flash_get();

$headerUpiId = '';
$headerUpiName = $business['name'];
if ($dbStatus['connected']) {
    try {
        require_once __DIR__ . '/services/settings_service.php';
        $hdrPdo = agro_db();
        if ($hdrPdo !== null) {
            $hdrSettings = settings_get_map($hdrPdo, (int) $business['id']);
            $headerUpiId = (string) ($hdrSettings['upi_id'] ?? '');
            if (!empty($hdrSettings['upi_payee_name'])) {
                $headerUpiName = (string) $hdrSettings['upi_payee_name'];
            }
        }
    } catch (Throwable $e) {
        // Ignore gracefully if settings table is unavailable.
    }
}
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <meta name="csrf-token" content="<?= e(csrf_token()) ?>">
    <title><?= e($pageTitle) ?> · <?= e(AGRO_APP_NAME) ?></title>
    <?= agro_favicon_tags() ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(agro_asset_url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body class="agro-body"
      data-upi-id="<?= e($headerUpiId) ?>"
      data-upi-name="<?= e($headerUpiName) ?>"
      data-business-name="<?= e($business['name']) ?>">
<div class="agro-shell">
    <?php require __DIR__ . '/sidebar.php'; ?>
    <div class="agro-main">
        <header class="agro-topbar">
            <div class="d-flex align-items-center gap-3">
                <button class="btn btn-outline-secondary btn-sm d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#agroMobileSidebar" aria-label="Toggle Menu">
                    <i class="bi bi-list fs-5"></i>
                </button>
                <div>
                    <h1 class="h5 mb-0 fw-semibold text-dark"><?= e($pageTitle) ?></h1>
                    <div class="small text-muted d-none d-sm-block">
                        <span class="badge bg-success-subtle text-success border border-success-subtle me-1"><?= e($business['plan']) ?></span>
                        <?= e($business['name']) ?> · <?= e($business['district']) ?>
                    </div>
                </div>
            </div>

            <div class="d-flex align-items-center gap-2">
                <?php if (!$authUser): ?>
                    <form method="get" action="index.php" class="d-none d-md-flex align-items-center gap-2">
                        <select name="business_id" class="form-select form-select-sm agro-tenant-select" onchange="this.form.submit()" aria-label="Switch Business Tenant">
                            <?php foreach ($allBusinesses as $tenant): ?>
                                <option value="<?= (int) $tenant['id'] ?>" <?= $tenant['id'] === $business['id'] ? 'selected' : '' ?>>
                                    <?= e($tenant['name']) ?> (<?= e($tenant['code']) ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </form>
                <?php else: ?>
                    <span class="d-none d-md-inline-flex align-items-center gap-1 small text-dark bg-light border rounded-pill px-2 py-1">
                        <i class="bi bi-person-circle text-success"></i>
                        <span class="fw-medium"><?= e((string) $authUser['name']) ?></span>
                        <span class="text-muted">(<?= e(ucfirst((string) $authUser['role'])) ?>)</span>
                    </span>
                <?php endif; ?>

                <span class="badge rounded-pill <?= $dbStatus['connected'] ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> border px-2 py-1" title="MySQL Connection Status">
                    <i class="bi bi-database me-1"></i><?= $dbStatus['connected'] ? 'MySQL Online' : 'Preview Mode' ?>
                </span>

                <?php if ($authUser): ?>
                    <form method="post"
                          action="logout.php"
                          class="m-0"
                          data-swal-icon="question"
                          data-swal-color="#dc2626"
                          data-swal-title="Logout from Workspace?"
                          data-swal-confirm="क्या आप AgroLedger से लॉगआउट करना चाहते हैं?"
                          data-swal-confirm-btn="हाँ, Logout करें">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-box-arrow-right me-1"></i>Logout
                        </button>
                    </form>
                <?php else: ?>
                    <a href="login.php" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-box-arrow-in-right me-1"></i>Login
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <main class="agro-content">
            <?php if ($flash): ?>
                <div id="agroFlashData"
                     data-type="<?= e($flash['type']) ?>"
                     data-message="<?= e($flash['message']) ?>"
                     hidden></div>
            <?php endif; ?>
