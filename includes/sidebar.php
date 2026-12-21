<?php
/**
 * AgroLedger - Responsive Sidebar Navigation (Desktop & Mobile Offcanvas)
 */

declare(strict_types=1);

require_once __DIR__ . '/services/feature_service.php';

$navItems = agro_nav_items();
$business = current_business();
$featureFlags = (isset($pdo) && $pdo instanceof PDO && !empty($business['id']))
    ? tenant_effective_features($pdo, (int) $business['id'])
    : [];

$navFeatureMap = [
    'work' => 'work_khata',
    'work_history' => 'work_khata',
    'referrals' => 'referrals_fees',
    'reports' => 'reports_export',
];
if (!empty($featureFlags)) {
    $navItems = array_values(array_filter($navItems, static function (array $item) use ($featureFlags, $navFeatureMap): bool {
        $fKey = $navFeatureMap[$item['key']] ?? null;
        return $fKey === null || !empty($featureFlags[$fKey]);
    }));
}
$showApkPortal = empty($featureFlags) || !empty($featureFlags['apk_distribution']);

$renderSidebarContent = static function () use ($navItems, $activePage, $business, $showApkPortal): void {
    ?>
    <div class="agro-brand">
        <?= agro_logo_img() ?>
        <div>
            <div class="fw-bold text-dark lh-sm"><?= e(AGRO_APP_NAME) ?></div>
            <div class="agro-brand-sub">SaaS Tractor Ledger</div>
        </div>
    </div>

    <div class="agro-tenant-card mb-3">
        <div class="small text-muted">Active Business</div>
        <div class="fw-semibold text-dark text-truncate"><?= e($business['name']) ?></div>
        <div class="d-flex justify-content-between align-items-center mt-1">
            <span class="badge bg-light text-secondary border"><?= e($business['code']) ?></span>
            <span class="small text-success fw-medium">v<?= e(agro_version()) ?></span>
        </div>
    </div>

    <nav class="agro-nav flex-grow-1">
        <?php foreach ($navItems as $item): ?>
            <?php $isActive = ($activePage === $item['key']); ?>
            <a href="<?= e($item['href']) ?>" class="agro-nav-link <?= $isActive ? 'active' : '' ?>">
                <i class="bi <?= e($item['icon']) ?>"></i>
                <div class="flex-grow-1 min-w-0">
                    <div class="fw-medium lh-sm"><?= e($item['label']) ?></div>
                    <div class="agro-nav-sub"><?= e($item['sublabel']) ?></div>
                </div>
                <span class="agro-phase-pill"><?= e($item['phase']) ?></span>
            </a>
        <?php endforeach; ?>
    </nav>

    <div class="agro-sidebar-footer d-flex flex-column gap-2">
        <?php if ($showApkPortal): ?>
            <a href="app.php?code=<?= rawurlencode((string) $business['code']) ?>" target="_blank" class="btn btn-sm btn-success-subtle text-success border border-success-subtle w-100 text-start d-flex align-items-center justify-content-between">
                <span><i class="bi bi-android2 me-1"></i>Android App (.apk)</span>
                <i class="bi bi-download small"></i>
            </a>
        <?php endif; ?>
        <a href="api/v1/health.php" target="_blank" class="btn btn-sm btn-light border w-100 text-start d-flex align-items-center justify-content-between">
            <span><i class="bi bi-braces me-1 text-success"></i>REST API Health</span>
            <i class="bi bi-box-arrow-up-right small text-muted"></i>
        </a>
    </div>
    <?php
};
?>

<aside class="agro-sidebar d-none d-lg-flex flex-column">
    <?php $renderSidebarContent(); ?>
</aside>

<div class="offcanvas offcanvas-start agro-offcanvas" tabindex="-1" id="agroMobileSidebar" aria-labelledby="agroMobileSidebarLabel">
    <div class="offcanvas-header border-bottom">
        <div class="d-flex align-items-center gap-2">
            <?= agro_logo_img('', 'agro-brand-logo', 32) ?>
            <h5 class="offcanvas-title fw-bold mb-0" id="agroMobileSidebarLabel"><?= e(AGRO_APP_NAME) ?></h5>
        </div>
        <button type="button" class="btn-close" data-bs-dismiss="offcanvas" aria-label="Close"></button>
    </div>
    <div class="offcanvas-body d-flex flex-column">
        <?php $renderSidebarContent(); ?>
    </div>
</div>
