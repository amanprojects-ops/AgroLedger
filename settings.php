<?php
/**
 * AgroLedger - Settings, Security & Backup/Restore Inventory (Phase 6)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/settings_service.php';
require_once __DIR__ . '/includes/services/customer_service.php';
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

// Handle Customer CSV Export or Sample Template Download
if (isset($_GET['sample_customers']) && $_GET['sample_customers'] === 'csv') {
    $csv = customer_build_csv([]);
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="agroledger_customers_sample.csv"');
    header('Content-Length: ' . (string) strlen($csv));
    echo $csv;
    exit;
}

if (isset($_GET['export_customers']) && $_GET['export_customers'] === 'csv' && $pdo !== null) {
    $custRows = customer_list_with_hisab($pdo, $businessId);
    $csv = customer_build_csv($custRows);
    $csvName = 'agroledger_customers_biz' . $businessId . '_' . date('Ymd_His') . '.csv';
    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $csvName . '"');
    header('Content-Length: ' . (string) strlen($csv));
    echo $csv;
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
        if ($res['ok']) {
            record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'backup_create', (string) $res['filename']);
        }
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया backup snapshot बनाया गया: ' . $res['filename'] : (string) $res['error']);
    } elseif ($action === 'create_and_download_backup') {
        $res = settings_export_backup_json($pdo, $businessId, true);
        if (!$res['ok'] || empty($res['encoded']) || empty($res['filename'])) {
            flash_set('danger', (string) ($res['error'] ?? 'Backup download विफल रहा।'));
            header('Location: settings.php');
            exit;
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'backup_export', (string) $res['filename']);
        header('Content-Type: application/json; charset=utf-8');
        header('Content-Disposition: attachment; filename="' . basename((string) $res['filename']) . '"');
        header('Content-Length: ' . (string) strlen((string) $res['encoded']));
        echo (string) $res['encoded'];
        exit;
    } elseif ($action === 'restore_backup') {
        $filename = (string) ($_POST['filename'] ?? '');
        $res = settings_restore_backup($pdo, $businessId, $filename);
        if ($res['ok']) {
            record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'backup_restore', $filename);
        }
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Backup सफलतापूर्वक restore हो गया!' : (string) $res['error']);
    } elseif ($action === 'import_backup') {
        $file = $_FILES['backup_file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash_set('danger', 'कृपया एक मान्य .json backup फ़ाइल चुनें।');
        } else {
            $origName = (string) ($file['name'] ?? '');
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if ($ext !== 'json') {
                flash_set('danger', 'केवल .json backup फ़ाइलें ही import की जा सकती हैं।');
            } elseif ((int) ($file['size'] ?? 0) > 16777216) {
                flash_set('danger', 'Backup फ़ाइल 16 MB से बड़ी नहीं हो सकती।');
            } else {
                $rawJson = file_get_contents((string) $file['tmp_name']);
                $mode = ((string) ($_POST['import_mode'] ?? 'restore')) === 'save_only' ? 'save_only' : 'restore';
                $allowRemap = isset($_POST['allow_remap']);
                $res = settings_import_backup_json($pdo, $businessId, $rawJson !== false ? $rawJson : '', [
                    'mode' => $mode,
                    'allow_remap' => $allowRemap,
                    'original_filename' => $origName,
                ]);
                if ($res['ok']) {
                    $counts = $res['summary']['counts'] ?? [];
                    $detail = $mode === 'save_only'
                        ? ('saved:' . (string) $res['filename'])
                        : sprintf('cust:%d,work:%d,pay:%d,remap:%d', (int) ($counts['customers'] ?? 0), (int) ($counts['work_records'] ?? 0), (int) ($counts['payments'] ?? 0), $res['remapped'] ? 1 : 0);
                    record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'backup_import', $detail);
                    if ($mode === 'save_only') {
                        flash_set('success', 'Backup snapshot inventory में सहेजा गया: ' . (string) $res['filename']);
                    } else {
                        $summaryText = sprintf(
                            '%d Customers, %d Work Records, %d Payments',
                            (int) ($counts['customers'] ?? 0),
                            (int) ($counts['work_records'] ?? 0),
                            (int) ($counts['payments'] ?? 0)
                        );
                        $remapNote = $res['remapped'] ? ' (Business ID Remap सहित)' : '';
                        flash_set('success', "Backup फ़ाइल से डेटा सफलतापूर्वक Restore हो गया{$remapNote}! ({$summaryText})");
                    }
                } else {
                    flash_set('danger', (string) ($res['error'] ?? 'Backup import विफल रहा।'));
                }
            }
        }
    } elseif ($action === 'import_customers_csv') {
        $file = $_FILES['customers_csv_file'] ?? null;
        if (!is_array($file) || (int) ($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            flash_set('danger', 'कृपया एक मान्य .csv फ़ाइल चुनें।');
        } else {
            $origName = (string) ($file['name'] ?? '');
            $ext = strtolower(pathinfo($origName, PATHINFO_EXTENSION));
            if (!in_array($ext, ['csv', 'txt'], true)) {
                flash_set('danger', 'केवल .csv फ़ाइल ही import की जा सकती है।');
            } elseif ((int) ($file['size'] ?? 0) > 5242880) {
                flash_set('danger', 'CSV फ़ाइल 5 MB से बड़ी नहीं हो सकती।');
            } else {
                $rawCsv = file_get_contents((string) $file['tmp_name']);
                $res = customer_import_csv($pdo, $businessId, $rawCsv !== false ? $rawCsv : '', [
                    'update_existing' => isset($_POST['update_existing']),
                ]);
                if ($res['ok']) {
                    record_audit_log(
                        $pdo,
                        $businessId,
                        $userId > 0 ? $userId : null,
                        'customer_csv_import',
                        sprintf('imp:%d,upd:%d,skip:%d', $res['imported'], $res['updated'], $res['skipped'])
                    );
                    flash_set(
                        'success',
                        sprintf(
                            'CSV Import पूरा हुआ: %d नए ग्राहक जोड़े गए, %d अपडेट हुए, %d duplicate छोड़ दिए गए।',
                            $res['imported'],
                            $res['updated'],
                            $res['skipped']
                        )
                    );
                } else {
                    flash_set('danger', (string) ($res['error'] ?? 'CSV import विफल रहा।'));
                }
            }
        }
    } elseif ($action === 'delete_backup') {
        $filename = (string) ($_POST['filename'] ?? '');
        $res = settings_delete_backup($businessId, $filename);
        if ($res['ok']) {
            record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'backup_delete', $filename);
        }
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

        <div class="agro-card p-3 p-md-4 mb-4" id="backup-import">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">Backup, Restore &amp; JSON Import</h2>
                    <div class="small text-muted">
                        <?= count($backups) ?> snapshot(s) · Total <?= e(settings_format_bytes($totalBackupBytes)) ?>
                    </div>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <form method="post" action="settings.php" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create_backup">
                        <button type="submit" class="btn btn-outline-success btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                            <i class="bi bi-cloud-arrow-up me-1"></i>Create Snapshot
                        </button>
                    </form>
                    <form method="post" action="settings.php" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="create_and_download_backup">
                        <button type="submit" class="btn btn-success btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                            <i class="bi bi-download me-1"></i>Export &amp; Download
                        </button>
                    </form>
                </div>
            </div>

            <!-- Upload / Import Backup (.json) -->
            <div class="border rounded-3 p-3 bg-light-subtle mb-3">
                <div class="d-flex justify-content-between align-items-center mb-2">
                    <span class="fw-semibold small text-dark"><i class="bi bi-upload me-1 text-primary"></i>Import Backup File (.json)</span>
                    <span class="badge bg-info-subtle text-info-emphasis border border-info-subtle">SHA-256 Verified</span>
                </div>
                <form method="post" action="settings.php" enctype="multipart/form-data" id="agroImportBackupForm">
                    <?= csrf_field() ?>
                    <input type="hidden" name="action" value="import_backup">
                    <div class="mb-2">
                        <input type="file"
                               name="backup_file"
                               id="agroBackupFileInput"
                               class="form-control form-control-sm"
                               accept=".json,application/json"
                               <?= $pdo === null ? 'disabled' : '' ?>>
                    </div>
                    <div id="agroBackupPreviewBox" class="small alert alert-secondary py-2 px-2 mb-2 d-none"></div>
                    <div class="d-flex flex-wrap gap-3 small mb-2">
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="import_mode" id="importModeRestore" value="restore" checked>
                            <label class="form-check-label fw-medium" for="importModeRestore">Upload &amp; Restore Now</label>
                        </div>
                        <div class="form-check">
                            <input class="form-check-input" type="radio" name="import_mode" id="importModeSave" value="save_only">
                            <label class="form-check-label" for="importModeSave">Save to Inventory Only</label>
                        </div>
                    </div>
                    <div class="form-check form-switch small mb-3" id="agroRemapOptionWrap">
                        <input class="form-check-input" type="checkbox" name="allow_remap" id="allowRemapSwitch" value="1">
                        <label class="form-check-label text-muted" for="allowRemapSwitch">
                            दूसरे Business ID का backup होने पर IDs auto-remap करके इस workspace में import करें
                        </label>
                    </div>
                    <button type="submit" class="btn btn-primary btn-sm w-100" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-arrow-repeat me-1"></i>Import / Restore Backup File
                    </button>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Snapshot File</th>
                        <th>Records / Size</th>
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
                                    <div class="fw-medium text-truncate" style="max-width: 230px;" title="<?= e($bk['filename']) ?>"><?= e($bk['filename']) ?></div>
                                    <div class="text-muted" style="font-size:0.74rem;">
                                        <?= e($bk['created_at']) ?>
                                        <?php if (!empty($bk['checksum_ok'])): ?>
                                            <span class="badge bg-success-subtle text-success ms-1">SHA-256 OK</span>
                                        <?php else: ?>
                                            <span class="badge bg-danger-subtle text-danger ms-1">Invalid</span>
                                        <?php endif; ?>
                                    </div>
                                </td>
                                <td class="text-nowrap">
                                    <div><?= e($bk['size_human']) ?></div>
                                    <?php if (!empty($bk['total_records']) || isset($bk['counts']['customers'])): ?>
                                        <div class="text-muted" style="font-size:0.72rem;">
                                            <?= (int) ($bk['counts']['customers'] ?? 0) ?>C · <?= (int) ($bk['counts']['work_records'] ?? 0) ?>W · <?= (int) ($bk['counts']['payments'] ?? 0) ?>P
                                        </div>
                                    <?php endif; ?>
                                </td>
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

        <!-- Customer CSV Export & Bulk Import -->
        <div class="agro-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-people-fill text-success me-1"></i>Customer List Export &amp; CSV Import</h2>
                    <div class="small text-muted">Excel / CSV से ग्राहक सूची एक साथ import या export करें</div>
                </div>
                <div class="d-flex gap-2">
                    <a href="settings.php?sample_customers=csv" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-filetype-csv me-1"></i>Sample CSV
                    </a>
                    <a href="settings.php?export_customers=csv" class="btn btn-outline-success btn-sm <?= $pdo === null ? 'disabled' : '' ?>">
                        <i class="bi bi-download me-1"></i>Export CSV
                    </a>
                </div>
            </div>

            <form method="post" action="settings.php" enctype="multipart/form-data" id="agroImportCsvForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="import_customers_csv">
                <div class="mb-2">
                    <input type="file"
                           name="customers_csv_file"
                           id="agroCsvFileInput"
                           class="form-control form-control-sm"
                           accept=".csv,text/csv"
                           <?= $pdo === null ? 'disabled' : '' ?>>
                </div>
                <div class="form-check small mb-3">
                    <input class="form-check-input" type="checkbox" name="update_existing" id="updateExistingCsvCheck" value="1">
                    <label class="form-check-label text-muted" for="updateExistingCsvCheck">
                        यदि मोबाइल नंबर पहले से मौजूद है तो उस ग्राहक का नाम/गाँव अपडेट करें
                    </label>
                </div>
                <button type="submit" class="btn btn-outline-primary btn-sm w-100" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-file-earmark-arrow-up me-1"></i>Import Customers CSV
                </button>
            </form>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const currentBizId = <?= (int) $businessId ?>;
    const backupInput = document.getElementById('agroBackupFileInput');
    const previewBox = document.getElementById('agroBackupPreviewBox');
    const importForm = document.getElementById('agroImportBackupForm');
    const saveRadio = document.getElementById('importModeSave');
    const restoreRadio = document.getElementById('importModeRestore');
    const remapSwitch = document.getElementById('allowRemapSwitch');
    const csvForm = document.getElementById('agroImportCsvForm');
    const csvInput = document.getElementById('agroCsvFileInput');

    if (backupInput && previewBox) {
        backupInput.addEventListener('change', function () {
            const file = backupInput.files && backupInput.files[0];
            if (!file) {
                previewBox.classList.add('d-none');
                previewBox.innerHTML = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = function () {
                try {
                    const parsed = JSON.parse(String(reader.result || '{}').replace(/^\uFEFF/, ''));
                    if (!parsed || !parsed.data || !parsed.checksum) {
                        previewBox.className = 'small alert alert-danger py-2 px-2 mb-2';
                        previewBox.textContent = 'अमान्य AgroLedger backup JSON संरचना।';
                        if (window.AgroSwal) {
                            window.AgroSwal.error('अमान्य AgroLedger backup JSON संरचना।');
                        }
                        return;
                    }
                    const d = parsed.data;
                    const bizName = (d.business && d.business.name) ? d.business.name : ('Business #' + (parsed.business_id || '?'));
                    const custCnt = Array.isArray(d.customers) ? d.customers.length : 0;
                    const workCnt = Array.isArray(d.work_records) ? d.work_records.length : 0;
                    const payCnt = Array.isArray(d.payments) ? d.payments.length : 0;
                    const isOtherBiz = Number(parsed.business_id || 0) !== currentBizId;
                    previewBox.className = isOtherBiz
                        ? 'small alert alert-warning py-2 px-2 mb-2'
                        : 'small alert alert-info py-2 px-2 mb-2';
                    previewBox.textContent =
                        bizName + ' (ID ' + (parsed.business_id || '?') + ') · ' +
                        custCnt + ' Customers, ' + workCnt + ' Work, ' + payCnt + ' Payments' +
                        (isOtherBiz ? ' — अन्य Business ID! Restore के लिए Remap चालू करें।' : '');
                    if (isOtherBiz && remapSwitch) {
                        remapSwitch.checked = true;
                    }
                } catch (err) {
                    previewBox.className = 'small alert alert-danger py-2 px-2 mb-2';
                    previewBox.textContent = 'JSON फ़ाइल पढ़ने में त्रुटि।';
                }
            };
            reader.readAsText(file, 'UTF-8');
        });
    }

    if (saveRadio && remapSwitch) {
        saveRadio.addEventListener('change', function () {
            if (saveRadio.checked) {
                remapSwitch.disabled = true;
            }
        });
    }
    if (restoreRadio && remapSwitch) {
        restoreRadio.addEventListener('change', function () {
            if (restoreRadio.checked) {
                remapSwitch.disabled = false;
            }
        });
    }

    if (importForm && backupInput) {
        importForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (!backupInput.files || !backupInput.files[0]) {
                if (window.AgroSwal) {
                    await window.AgroSwal.error('कृपया पहले .json backup फ़ाइल चुनें।');
                }
                return;
            }
            const isRestore = !saveRadio || !saveRadio.checked;
            if (!isRestore) {
                HTMLFormElement.prototype.submit.call(importForm);
                return;
            }
            const fileName = backupInput.files[0].name;
            const confirmRes = window.AgroSwal
                ? await window.AgroSwal.confirm({
                    icon: 'warning',
                    title: 'Upload & Restore Backup?',
                    text: 'फ़ाइल "' + fileName + '" restore करने पर वर्तमान डेटा इस backup से बदल जाएगा। क्या आप जारी रखना चाहते हैं?',
                    confirmText: 'हाँ, Restore करें',
                    confirmColor: '#0284c7'
                })
                : { isConfirmed: false };
            if (confirmRes && confirmRes.isConfirmed) {
                if (remapSwitch) {
                    remapSwitch.disabled = false;
                }
                HTMLFormElement.prototype.submit.call(importForm);
            }
        });
    }

    if (csvForm && csvInput) {
        csvForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            if (!csvInput.files || !csvInput.files[0]) {
                if (window.AgroSwal) {
                    await window.AgroSwal.error('कृपया पहले .csv फ़ाइल चुनें।');
                }
                return;
            }
            const confirmRes = window.AgroSwal
                ? await window.AgroSwal.confirm({
                    icon: 'question',
                    title: 'Import Customers CSV?',
                    text: 'चयनित CSV फ़ाइल ("' + csvInput.files[0].name + '") से ग्राहकों की सूची import की जाएगी। जारी रखें?',
                    confirmText: 'हाँ, Import करें',
                    confirmColor: '#198754'
                })
                : { isConfirmed: false };
            if (confirmRes && confirmRes.isConfirmed) {
                HTMLFormElement.prototype.submit.call(csvForm);
            }
        });
    }
});
</script>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
