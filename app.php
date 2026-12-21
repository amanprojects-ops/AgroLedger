<?php
/**
 * AgroLedger - Public Business Android App (.apk) Download & Install Portal
 * Accessible publicly without login. Never exposes internal API URLs or client tokens.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/services/app_release_service.php';

$pdo = agro_db();
$businessCode = strtoupper(trim((string) ($_GET['code'] ?? '')));
$refCode = strtoupper(trim((string) ($_GET['ref'] ?? '')));

$business = null;
$partner = null;

if ($pdo !== null && $businessCode !== '') {
    try {
        $stmt = $pdo->prepare(
            'SELECT id, name, owner_name, district, business_code
             FROM businesses WHERE business_code = ? AND is_active = 1 LIMIT 1'
        );
        $stmt->execute([$businessCode]);
        $row = $stmt->fetch();
        if ($row) {
            $business = $row;
            if ($refCode !== '' && agro_table_exists($pdo, 'referral_partners')) {
                $pStmt = $pdo->prepare(
                    'SELECT id, name, referral_code FROM referral_partners WHERE business_id = ? AND referral_code = ? AND is_active = 1 LIMIT 1'
                );
                $pStmt->execute([(int) $row['id'], $refCode]);
                $partner = $pStmt->fetch() ?: null;
            }
        }
    } catch (Throwable $e) {
        $business = null;
    }
}

$release = app_release_get_current();

if (isset($_GET['download']) && $_GET['download'] === '1') {
    if ($release === null || !is_file((string) $release['file_path'])) {
        http_response_code(404);
    } else {
        app_release_increment_downloads();
        while (ob_get_level() > 0) {
            ob_end_clean();
        }
        $safeVer = preg_replace('/[^0-9A-Za-z._\-]/', '', (string) $release['version_name']) ?: agro_version();
        $codeSuffix = $businessCode !== '' ? ('-' . preg_replace('/[^0-9A-Za-z_\-]/', '', $businessCode)) : '';
        $downloadName = 'AgroLedger-v' . $safeVer . $codeSuffix . '.apk';

        header('Content-Description: File Transfer');
        header('Content-Type: application/vnd.android.package-archive');
        header('Content-Disposition: attachment; filename="' . $downloadName . '"');
        header('Content-Length: ' . (string) filesize((string) $release['file_path']));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: no-store, no-cache, must-revalidate');
        readfile((string) $release['file_path']);
        exit;
    }
}

$publicUrl = app_release_public_url($business ? (string) $business['business_code'] : $businessCode, $refCode);
$directUrl = app_release_direct_apk_url($business ? (string) $business['business_code'] : $businessCode);
$displayBizName = $business ? (string) $business['name'] : AGRO_APP_NAME;
$registerUrl = 'register.php' . ($refCode !== '' ? ('?ref=' . rawurlencode($refCode)) : '');
$whatsappShareUrl = app_release_whatsapp_url(
    $displayBizName,
    $business ? (string) $business['business_code'] : $businessCode,
    $publicUrl,
    $release ? (string) $release['version_name'] : agro_version()
);
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Download Android App · <?= e($displayBizName) ?></title>
    <?= agro_favicon_tags() ?>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(agro_asset_url('assets/css/app.css')) ?>" rel="stylesheet">
</head>
<body>
<div class="agro-login-wrap py-4">
    <div class="agro-login-card p-4 p-md-5" style="max-width: 580px;">
        <div class="d-flex flex-wrap align-items-center justify-content-between gap-3 mb-3 pb-3 border-bottom">
            <div class="d-flex align-items-center gap-3">
                <?= agro_logo_img('', 'agro-brand-logo', 46) ?>
                <div>
                    <h1 class="h4 fw-bold mb-0"><?= e($displayBizName) ?></h1>
                    <div class="small text-muted">
                        Official <?= e(AGRO_APP_NAME) ?> Android App Portal
                        <?php if ($business && !empty($business['district'])): ?>
                            · <?= e((string) $business['district']) ?>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
            <?php if ($business): ?>
                <span class="badge bg-success-subtle text-success border border-success-subtle px-3 py-2">
                    Workspace: <strong><?= e((string) $business['business_code']) ?></strong>
                </span>
            <?php elseif ($businessCode !== ''): ?>
                <span class="badge bg-warning-subtle text-warning-emphasis border px-3 py-2">
                    Code <?= e($businessCode) ?> not found
                </span>
            <?php endif; ?>
        </div>

        <?php if ($refCode !== ''): ?>
            <div class="p-3 rounded-3 bg-info-subtle border border-info-subtle small mb-3 d-flex flex-wrap align-items-center justify-content-between gap-2">
                <div>
                    <i class="bi bi-gift-fill text-primary me-1"></i>
                    Referral Code Active: <strong class="text-dark"><?= e($refCode) ?></strong>
                    <?php if ($partner): ?>
                        (Partner: <strong><?= e((string) $partner['name']) ?></strong>)
                    <?php endif; ?>
                </div>
                <a href="<?= e($registerUrl) ?>" class="btn btn-sm btn-outline-primary py-0 px-2">
                    Register New Business
                </a>
            </div>
        <?php endif; ?>

        <?php if ($release !== null): ?>
            <div class="p-3 p-md-4 rounded-3 bg-light border mb-3">
                <div class="d-flex flex-wrap align-items-center justify-content-between gap-2 mb-2">
                    <div>
                        <span class="badge bg-success mb-1"><i class="bi bi-android2 me-1"></i>Latest Release Ready</span>
                        <h2 class="h5 fw-bold mb-0">AgroLedger v<?= e((string) $release['version_name']) ?></h2>
                    </div>
                    <div class="text-md-end small text-muted">
                        <div>Size: <strong class="text-dark"><?= e((string) $release['size_human']) ?></strong></div>
                        <div>Downloads: <strong class="text-dark"><?= (int) $release['download_count'] ?></strong></div>
                    </div>
                </div>

                <?php if (!empty($release['release_notes'])): ?>
                    <div class="small text-secondary mb-3"><?= e((string) $release['release_notes']) ?></div>
                <?php endif; ?>

                <div class="small text-muted mb-3">
                    <div><i class="bi bi-clock me-1"></i>Updated: <?= e((string) $release['uploaded_at']) ?></div>
                    <div class="text-break"><i class="bi bi-shield-check me-1 text-success"></i>SHA-256: <code><?= e(substr((string) $release['sha256'], 0, 24)) ?>…</code></div>
                </div>

                <a href="<?= e($directUrl) ?>" class="btn btn-success btn-lg w-100 fw-semibold mb-2">
                    <i class="bi bi-download me-2"></i>Download &amp; Install Latest APK
                </a>

                <div class="d-flex flex-wrap gap-2">
                    <button type="button" id="copyPublicAppLinkBtn" class="btn btn-outline-secondary btn-sm flex-fill">
                        <i class="bi bi-clipboard me-1"></i>Copy Public Link
                    </button>
                    <a href="<?= e($whatsappShareUrl) ?>" target="_blank" rel="noopener" class="btn btn-outline-success btn-sm flex-fill">
                        <i class="bi bi-whatsapp me-1"></i>Share on WhatsApp
                    </a>
                </div>
            </div>

            <div class="row g-3 align-items-center mb-3">
                <div class="col-auto mx-auto mx-sm-0">
                    <div class="p-2 bg-white border rounded-3 text-center">
                        <div id="publicAppQrBox"></div>
                        <div class="small text-muted mt-1">Scan to Download</div>
                    </div>
                </div>
                <div class="col">
                    <h3 class="h6 fw-bold mb-2"><i class="bi bi-phone me-1 text-success"></i>Install Guide (Android)</h3>
                    <ol class="small text-muted ps-3 mb-0">
                        <li>ऊपर <strong>Download &amp; Install Latest APK</strong> बटन पर टैप करें।</li>
                        <li>फ़ाइल डाउनलोड होने के बाद उसे खोलें और यदि पूछा जाए तो <strong>Allow from this source</strong> चालू करें।</li>
                        <li>ऐप खोलकर अपने <strong>Business Workspace Code<?= $business ? ' (' . e((string) $business['business_code']) . ')' : '' ?></strong>, मोबाइल नंबर और पासवर्ड से लॉगिन करें।</li>
                    </ol>
                </div>
            </div>
        <?php else: ?>
            <div class="p-4 rounded-3 bg-warning-subtle border border-warning-subtle text-center mb-3">
                <i class="bi bi-cloud-slash fs-2 text-warning-emphasis d-block mb-2"></i>
                <h2 class="h6 fw-bold mb-1">APK फ़ाइल अभी Admin Panel से प्रकाशित नहीं की गई है</h2>
                <p class="small text-muted mb-2">
                    Business Admin कृपया पहले <strong>Settings &amp; Backup</strong> में जाकर नवीनतम <code>.apk</code> फ़ाइल upload या publish करें।
                </p>
                <a href="login.php" class="btn btn-sm btn-outline-dark">Admin Login</a>
            </div>
        <?php endif; ?>

        <form method="get" action="app.php" class="p-3 rounded-3 bg-white border mb-3">
            <label for="lookupBizCode" class="form-label small fw-semibold mb-1">Find Business App Link by Workspace Code</label>
            <div class="input-group input-group-sm">
                <input type="text" id="lookupBizCode" name="code" class="form-control text-uppercase" value="<?= e($businessCode) ?>" placeholder="Enter workspace code">
                <?php if ($refCode !== ''): ?>
                    <input type="hidden" name="ref" value="<?= e($refCode) ?>">
                <?php endif; ?>
                <button type="submit" class="btn btn-outline-success">Open Link</button>
            </div>
        </form>

        <div class="d-flex justify-content-between align-items-center pt-3 border-top small">
            <a href="login.php" class="text-decoration-none text-success fw-semibold"><i class="bi bi-box-arrow-in-right me-1"></i>Web Login</a>
            <a href="<?= e($registerUrl) ?>" class="text-decoration-none text-muted">Register New Business <i class="bi bi-arrow-right"></i></a>
        </div>
    </div>
</div>

<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/lib/qrcode.min.js')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/app.js')) ?>"></script>
<script>
document.addEventListener('DOMContentLoaded', function () {
    const shareUrl = <?= json_encode($publicUrl, JSON_UNESCAPED_SLASHES) ?>;
    const qrBox = document.getElementById('publicAppQrBox');
    if (qrBox && window.QRCode) {
        new window.QRCode(qrBox, {
            text: shareUrl,
            width: 120,
            height: 120,
            correctLevel: window.QRCode.CorrectLevel.M
        });
    }
    const copyBtn = document.getElementById('copyPublicAppLinkBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', async function () {
            try {
                await navigator.clipboard.writeText(shareUrl);
                if (window.AgroSwal) {
                    window.AgroSwal.toast('success', 'Public App Download Link कॉपी हो गया।');
                }
            } catch (err) {
                if (window.AgroSwal) {
                    window.AgroSwal.alert('info', 'Copy Link', shareUrl);
                }
            }
        });
    }
    <?php if (isset($_GET['download']) && $release === null): ?>
    if (window.AgroSwal) {
        window.AgroSwal.error('कोई published .apk फ़ाइल उपलब्ध नहीं है। Admin से पहले APK publish करने को कहें।');
    }
    <?php endif; ?>
});
</script>
</body>
</html>
