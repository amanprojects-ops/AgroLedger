<?php
/**
 * AgroLedger - Public UPI Payment Link & QR Checkout Page
 * - With ?token=... : Customer-facing UPI Payment & QR Checkout page (no login needed).
 * - Without ?token= (if owner logged in) : Redirects to Payments & Payment Links Generator.
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/payment_link_service.php';

$pdo = agro_db();
$token = trim((string) ($_GET['token'] ?? ''));

if ($token === '' && auth_check()) {
    header('Location: payments.php#payment-links');
    exit;
}

$link = ($pdo !== null && $token !== '') ? payment_link_find_by_token($pdo, $token) : null;
$pageTitle = $link ? ('Pay ' . format_inr((float) $link['amount']) . ' · ' . $link['business_name']) : 'Payment Link';
?>
<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title><?= e($pageTitle) ?></title>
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
    <div class="agro-login-card p-4 p-md-5 text-center" style="max-width: 460px;">
        <?php if ($link === null): ?>
            <div class="agro-brand-icon mx-auto mb-3 bg-danger"><i class="bi bi-x-lg"></i></div>
            <h1 class="h5 fw-bold mb-2">Invalid or Missing Payment Link</h1>
            <p class="small text-muted mb-3">यह भुगतान लिंक उपलब्ध नहीं है या गलत है। Payment Link और QR बनाने के लिए अपने खाते में लॉगिन करें।</p>
            <div class="d-flex justify-content-center gap-2">
                <a href="login.php" class="btn btn-success btn-sm px-3">Login to Generate Link</a>
            </div>
        <?php else: ?>
            <?php $status = (string) $link['status']; ?>
            <div class="d-flex align-items-center justify-content-between mb-3 pb-3 border-bottom text-start">
                <div class="d-flex align-items-center gap-2">
                    <?= agro_logo_img('', 'agro-brand-logo', 38) ?>
                    <div>
                        <div class="fw-bold text-dark lh-sm"><?= e((string) $link['business_name']) ?></div>
                        <div class="small text-muted"><?= e((string) ($link['district'] ?? '')) ?></div>
                    </div>
                </div>
                <?php if ($status === 'paid'): ?>
                    <span class="badge bg-success-subtle text-success border border-success-subtle">PAID</span>
                <?php elseif ($status === 'cancelled'): ?>
                    <span class="badge bg-secondary-subtle text-secondary border">CANCELLED</span>
                <?php else: ?>
                    <span class="badge bg-warning-subtle text-warning-emphasis border border-warning-subtle">PAYMENT DUE</span>
                <?php endif; ?>
            </div>

            <div class="small text-muted mb-1">ग्राहक (Customer): <strong class="text-dark"><?= e((string) $link['customer_name']) ?></strong></div>
            <div class="display-6 fw-bold text-success agro-num mb-1"><?= format_inr((float) $link['amount']) ?></div>
            <?php if (!empty($link['note'])): ?>
                <div class="small text-muted mb-3"><?= e((string) $link['note']) ?></div>
            <?php endif; ?>

            <?php if ($status === 'active'): ?>
                <div class="agro-qr-box mb-3" id="publicPayQrBox"></div>
                <div class="small text-muted mb-3">
                    PhonePe, Google Pay, Paytm या BHIM से QR स्कैन करें
                </div>

                <div class="d-grid gap-2 mb-3">
                    <a href="<?= e((string) $link['upi_uri']) ?>" class="btn btn-success fw-semibold py-2">
                        <i class="bi bi-phone me-1"></i>Pay Now with UPI App
                    </a>
                    <div class="d-flex gap-2">
                        <button type="button" id="publicCopyUpiBtn" class="btn btn-outline-secondary btn-sm flex-grow-1">
                            <i class="bi bi-clipboard me-1"></i>Copy UPI: <?= e((string) $link['upi_id']) ?>
                        </button>
                        <button type="button" id="publicDownloadQrBtn" class="btn btn-outline-primary btn-sm" title="Download QR PNG">
                            <i class="bi bi-download"></i>
                        </button>
                    </div>
                </div>
            <?php elseif ($status === 'paid'): ?>
                <div class="p-3 rounded-3 bg-success-subtle text-success-emphasis border border-success-subtle small mb-3">
                    <i class="bi bi-check-circle-fill me-1"></i>इस भुगतान लिंक का पेमेंट प्राप्त हो चुका है। धन्यवाद!
                </div>
            <?php else: ?>
                <div class="p-3 rounded-3 bg-light text-muted border small mb-3">
                    यह भुगतान लिंक रद्द (Cancelled) कर दिया गया है।
                </div>
            <?php endif; ?>

            <div class="pt-3 border-top small text-muted">
                Powered by <strong><?= e(AGRO_APP_NAME) ?></strong>
            </div>
        <?php endif; ?>
    </div>
</div>

<script src="<?= e(agro_asset_url('assets/js/lib/sweetalert2.all.min.js')) ?>"></script>
<script src="<?= e(agro_asset_url('assets/js/lib/qrcode.min.js')) ?>"></script>
<?php if ($link !== null && $link['status'] === 'active'): ?>
<script>
document.addEventListener('DOMContentLoaded', () => {
    const qrBox = document.getElementById('publicPayQrBox');
    const upiUri = <?= json_encode((string) $link['upi_uri'], JSON_UNESCAPED_SLASHES) ?>;
    const upiId = <?= json_encode((string) $link['upi_id']) ?>;
    const bizName = <?= json_encode((string) $link['business_name']) ?>;

    function copyFallback(text) {
        if (navigator.clipboard && window.isSecureContext) {
            return navigator.clipboard.writeText(text);
        }
        return new Promise((resolve, reject) => {
            const ta = document.createElement('textarea');
            ta.value = text;
            ta.style.position = 'fixed';
            ta.style.left = '-9999px';
            document.body.appendChild(ta);
            ta.select();
            try {
                document.execCommand('copy') ? resolve() : reject();
            } catch (err) {
                reject(err);
            } finally {
                ta.remove();
            }
        });
    }

    if (qrBox && typeof QRCode !== 'undefined') {
        new QRCode(qrBox, {
            text: upiUri,
            width: 220,
            height: 220,
            colorDark: '#0f172a',
            colorLight: '#ffffff',
            correctLevel: QRCode.CorrectLevel.M
        });
    }

    const copyBtn = document.getElementById('publicCopyUpiBtn');
    if (copyBtn) {
        copyBtn.addEventListener('click', () => {
            copyFallback(upiId).then(() => {
                Swal.fire({
                    toast: true,
                    position: 'top-end',
                    icon: 'success',
                    title: 'UPI ID copied: ' + upiId,
                    showConfirmButton: false,
                    timer: 2600
                });
            });
        });
    }

    const dlBtn = document.getElementById('publicDownloadQrBtn');
    if (dlBtn && qrBox) {
        dlBtn.addEventListener('click', () => {
            const src = qrBox.querySelector('canvas') || qrBox.querySelector('img');
            if (!src) return;
            const c = document.createElement('canvas');
            c.width = 320;
            c.height = 360;
            const ctx = c.getContext('2d');
            ctx.fillStyle = '#ffffff';
            ctx.fillRect(0, 0, 320, 360);
            ctx.fillStyle = '#0f172a';
            ctx.font = 'bold 15px Inter, Arial, sans-serif';
            ctx.textAlign = 'center';
            ctx.fillText(bizName, 160, 28);
            ctx.drawImage(src, 40, 44, 240, 240);
            ctx.font = '13px Inter, Arial, sans-serif';
            ctx.fillText('UPI: ' + upiId, 160, 316);
            const a = document.createElement('a');
            a.href = c.toDataURL('image/png');
            a.download = 'upi_payment_qr.png';
            a.click();
        });
    }
});
</script>
<?php endif; ?>
</body>
</html>
