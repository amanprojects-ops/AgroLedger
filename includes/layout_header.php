<?php
/**
 * AgroLedger - Shared Light Professional Layout Header
 */

declare(strict_types=1);

$pageTitle = $pageTitle ?? AGRO_APP_NAME;
$activePage = $activePage ?? 'dashboard';
$business = current_business();
$allBusinesses = demo_businesses();
$dbStatus = agro_db_status();
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?> · <?= e(AGRO_APP_NAME) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="assets/css/app.css?v=<?= e(agro_version()) ?>" rel="stylesheet">
</head>
<body class="agro-body">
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
                <form method="get" action="index.php" class="d-none d-md-flex align-items-center gap-2">
                    <select name="business_id" class="form-select form-select-sm agro-tenant-select" onchange="this.form.submit()" aria-label="Switch Business Tenant">
                        <?php foreach ($allBusinesses as $tenant): ?>
                            <option value="<?= (int) $tenant['id'] ?>" <?= $tenant['id'] === $business['id'] ? 'selected' : '' ?>>
                                <?= e($tenant['name']) ?> (<?= e($tenant['code']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </form>

                <span class="badge rounded-pill <?= $dbStatus['connected'] ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> border px-2 py-1" title="MySQL Connection Status">
                    <i class="bi bi-database me-1"></i><?= $dbStatus['connected'] ? 'MySQL Ready' : 'Preview Mode' ?>
                </span>

                <a href="login.php" class="btn btn-outline-secondary btn-sm">
                    <i class="bi bi-box-arrow-in-right me-1"></i>Login
                </a>
            </div>
        </header>

        <main class="agro-content">
