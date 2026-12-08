<?php
/**
 * AgroLedger - Settings, Security & Backup/Restore Inventory (Phase 6)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/settings_service.php';
require_once __DIR__ . '/includes/services/payment_link_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$authUser = auth_user();
$userId = $authUser && !empty($authUser['id']) ? (int) $authUser['id'] : 0;

$pageTitle = 'Settings & Backup';
$activePage = 'settings';

// Handle safe snapshot download
if (isset($_GET['download']) && $pdo !== null) {
    $file = (string) $_GET['download'];
    $safePath = settings_safe_backup_path($businessId, $file);
    if ($safePath === null) {
        flash_set('danger', 'Backup file not found.');
        header('Location: settings.php');
        exit;
    }
    header('Content-Type: application/json; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . basename($safePath) . '"');
    header('Content-Length: ' . (string) filesize($safePath));
    readfile($safePath);
    exit;
}

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: settings.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'update_profile') {
        $res = settings_update_business_profile($pdo, $businessId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Business profile अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'update_units') {
        settings_save_map($pdo, $businessId, [
            'land_bigha_to_katha' => (string) max(1, (int) ($_POST['land_bigha_to_katha'] ?? 20)),
            'land_katha_to_dhur' => (string) max(1, (int) ($_POST['land_katha_to_dhur'] ?? 20)),
            'land_katha_to_decimal' => (string) max(1, (float) ($_POST['land_katha_to_decimal'] ?? 5)),
        ]);
        flash_set('success', 'Land measurement configuration सहेजा गया।');
    } elseif ($action === 'update_upi') {
        $upiId = trim((string) ($_POST['upi_id'] ?? ''));
        if ($upiId !== '' && !payment_link_is_valid_upi($upiId)) {
            flash_set('danger', 'कृपया सही UPI ID दर्ज करें (जैसे: 9800000001@ybl या name@okaxis)।');
        } else {
            settings_save_map($pdo, $businessId, [
                'upi_id' => $upiId,
                'upi_payee_name' => trim((string) ($_POST['upi_payee_name'] ?? '')),
                'upi_merchant_code' => preg_replace('/[^0-9]/', '', (string) ($_POST['upi_merchant_code'] ?? '')),
                'upi_include_tr' => isset($_POST['upi_include_tr']) ? '1' : '0',
                'public_base_url' => rtrim(trim((string) ($_POST['public_base_url'] ?? '')), '/'),
            ]);
            flash_set('success', 'UPI Payment Link और QR सेटिंग्स सहेजी गईं।');
        }
    } elseif ($action === 'change_password') {
        if ($userId <= 0) {
            flash_set('danger', 'Password बदलने के लिए real MySQL user से login होना जरूरी है।');
        } else {
            $newPass = (string) ($_POST['new_password'] ?? '');
            $confirm = (string) ($_POST['confirm_password'] ?? '');
            if ($newPass !== $confirm) {
                flash_set('danger', 'नया Password और Confirm Password मेल नहीं खाते।');
            } else {
                $res = settings_change_password($pdo, $businessId, $userId, (string) ($_POST['current_password'] ?? ''), $newPass);
                flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Password सफलतापूर्वक बदल दिया गया।' : (string) $res['error']);
            }
        }
    } elseif ($action === 'create_backup') {
        $res = settings_create_backup($pdo, $businessId);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया backup snapshot बनाया गया: ' . $res['filename'] : (string) $res['error']);
    } elseif ($action === 'restore_backup') {
        $res = settings_restore_backup($pdo, $businessId, (string) ($_POST['filename'] ?? ''));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Backup सफलतापूर्वक restore हो गया!' : (string) $res['error']);
    } elseif ($action === 'delete_backup') {
        $res = settings_delete_backup($businessId, (string) ($_POST['filename'] ?? ''));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Backup file हटाई गई।' : (string) $res['error']);
    }

    header('Location: settings.php');
    exit;
}

$profile = $pdo !== null ? settings_get_business_profile($pdo, $businessId) : null;
$settingsMap = $pdo !== null ? settings_get_map($pdo, $businessId) : [];
$backups = settings_list_backups($businessId);

$totalBackupBytes = 0;
foreach ($backups as $bk) {
    $totalBackupBytes += $bk['size_bytes'];
}

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-6">
        <div class="agro-card p-3 p-md-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Business Details (Multi-Tenant Profile)</h2>
                <span class="badge bg-light text-dark border"><?= e((string) ($profile['business_code'] ?? $business['code'])) ?></span>
            </div>
            <form method="post" action="settings.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_profile">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Business Name *</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e((string) ($profile['name'] ?? $business['name'])) ?>" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Owner Name *</label>
                        <input type="text" name="owner_name" class="form-control form-control-sm" value="<?= e((string) ($profile['owner_name'] ?? $business['owner'])) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Mobile *</label>
                        <input type="text" name="phone" class="form-control form-control-sm" value="<?= e((string) ($profile['phone'] ?? '')) ?>" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">District</label>
                        <input type="text" name="district" class="form-control form-control-sm" value="<?= e((string) ($profile['district'] ?? $business['district'])) ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-success btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-check2-circle me-1"></i>Save Business Profile
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Land Measurement Units &amp; Rates</h2>
                <a href="rates.php" class="btn btn-outline-success btn-sm">Edit Work Rates</a>
            </div>
            <form method="post" action="settings.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_units">
                <div class="row g-2 mb-3">
                    <div class="col-4">
                        <label class="form-label small fw-semibold">1 Bigha = Katha</label>
                        <input type="number" name="land_bigha_to_katha" class="form-control form-control-sm agro-num" value="<?= e($settingsMap['land_bigha_to_katha'] ?? '20') ?>">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">1 Katha = Dhur</label>
                        <input type="number" name="land_katha_to_dhur" class="form-control form-control-sm agro-num" value="<?= e($settingsMap['land_katha_to_dhur'] ?? '20') ?>">
                    </div>
                    <div class="col-4">
                        <label class="form-label small fw-semibold">1 Katha = Decimal</label>
                        <input type="number" step="0.5" name="land_katha_to_decimal" class="form-control form-control-sm agro-num" value="<?= e($settingsMap['land_katha_to_decimal'] ?? '5') ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-outline-secondary btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                    Save Measurement Units
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4 mt-3" id="upi-settings">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-qr-code text-success me-1"></i>UPI Payment Link &amp; QR Settings</h2>
                <span class="badge bg-success-subtle text-success border border-success-subtle">NPCI UPI</span>
            </div>
            <div class="small text-muted mb-3">यहाँ सेव की गई UPI ID का उपयोग सभी Payment Links और QR Codes में अपने आप होगा।</div>
            <form method="post" action="settings.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_upi">
                <div class="row g-2 mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Business / Personal UPI ID (VPA)</label>
                        <input type="text" name="upi_id" class="form-control form-control-sm" value="<?= e($settingsMap['upi_id'] ?? '') ?>" placeholder="e.g. 9800000001@ybl">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Payee Display Name</label>
                        <input type="text" name="upi_payee_name" class="form-control form-control-sm" value="<?= e($settingsMap['upi_payee_name'] ?? ($profile['name'] ?? $business['name'])) ?>">
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Public Base URL (Optional)</label>
                        <input type="url" name="public_base_url" class="form-control form-control-sm" value="<?= e($settingsMap['public_base_url'] ?? '') ?>" placeholder="Auto-detected if blank">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Merchant MCC (Optional)</label>
                        <input type="text" name="upi_merchant_code" maxlength="4" class="form-control form-control-sm" value="<?= e($settingsMap['upi_merchant_code'] ?? '') ?>" placeholder="e.g. 0763 (Merchant VPA only)">
                    </div>
                </div>
                <div class="form-check mb-3 small">
                    <input class="form-check-input" type="checkbox" name="upi_include_tr" id="upiIncludeTr" <?= ($settingsMap['upi_include_tr'] ?? '0') === '1' ? 'checked' : '' ?>>
                    <label class="form-check-label" for="upiIncludeTr">
                        Include Transaction Reference (<code>tr</code>) — केवल Business/Merchant UPI ID के लिए चालू करें
                    </label>
                </div>
                <button type="submit" class="btn btn-success btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-check2-circle me-1"></i>Save UPI &amp; QR Settings
                </button>
            </form>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="agro-card p-3 p-md-4 mb-3">
            <h2 class="h6 fw-bold mb-3">Profile &amp; Security (Change Password)</h2>
            <form method="post" action="settings.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="change_password">
                <div class="row g-2 mb-3">
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Current Password</label>
                        <input type="password" name="current_password" class="form-control form-control-sm" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">New Password</label>
                        <input type="password" name="new_password" class="form-control form-control-sm" minlength="6" required>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Confirm New</label>
                        <input type="password" name="confirm_password" class="form-control form-control-sm" minlength="6" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-outline-primary btn-sm" <?= ($pdo === null || $userId <= 0) ? 'disabled' : '' ?>>
                    <i class="bi bi-shield-lock me-1"></i>Update Password
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">Backup Snapshot Inventory &amp; Restore</h2>
                    <div class="small text-muted">
                        <?= count($backups) ?> snapshot(s) · Total <?= e(settings_format_bytes($totalBackupBytes)) ?>
                    </div>
                </div>
                <form method="post" action="settings.php" class="m-0">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="create_backup">
                    <button type="submit" class="btn btn-success btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-cloud-arrow-up me-1"></i>Create Backup
                    </button>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Snapshot File</th>
                        <th>Size</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($backups)): ?>
                        <tr><td colspan="3" class="text-center text-muted py-3">अभी कोई backup snapshot नहीं बना है।</td></tr>
                    <?php else: ?>
                        <?php foreach ($backups as $bk): ?>
                            <tr>
                                <td>
                                    <div class="fw-medium text-truncate" style="max-width: 240px;"><?= e($bk['filename']) ?></div>
                                    <div class="text-muted" style="font-size:0.74rem;"><?= e($bk['created_at']) ?></div>
                                </td>
                                <td class="text-nowrap"><?= e($bk['size_human']) ?></td>
                                <td class="text-end text-nowrap">
                                    <a href="settings.php?download=<?= urlencode($bk['filename']) ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Download"><i class="bi bi-download"></i></a>
                                    <form method="post"
                                          action="settings.php"
                                          class="d-inline"
                                          data-swal-icon="warning"
                                          data-swal-color="#0284c7"
                                          data-swal-title="Restore Backup Snapshot?"
                                          data-swal-confirm="यह snapshot restore करने पर वर्तमान डेटा इस backup से बदल जाएगा। क्या आप जारी रखना चाहते हैं?"
                                          data-swal-confirm-btn="हाँ, Restore करें">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="restore_backup">
                                        <input type="hidden" name="filename" value="<?= e($bk['filename']) ?>">
                                        <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2" <?= $pdo === null ? 'disabled' : '' ?>>Restore</button>
                                    </form>
                                    <form method="post"
                                          action="settings.php"
                                          class="d-inline"
                                          data-swal-title="Delete Backup Snapshot?"
                                          data-swal-confirm="क्या आप इस backup snapshot को स्थायी रूप से हटाना चाहते हैं?"
                                          data-swal-confirm-btn="हाँ, हटाएं">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_backup">
                                        <input type="hidden" name="filename" value="<?= e($bk['filename']) ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
