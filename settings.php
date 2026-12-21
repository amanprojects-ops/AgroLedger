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
require_once __DIR__ . '/includes/services/referral_service.php';
require_once __DIR__ . '/includes/services/app_release_service.php';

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
    $isAjaxRequest = (($_GET['ajax'] ?? '') === '1') || (($_POST['ajax'] ?? '') === '1');
    $contentLen = (int) ($_SERVER['CONTENT_LENGTH'] ?? 0);
    if (empty($_POST) && empty($_FILES) && $contentLen > 0) {
        $maxPost = (string) ini_get('post_max_size');
        $limitMsg = "फ़ाइल का आकार server की PHP POST सीमा ({$maxPost}) से अधिक है। कृपया chunked upload का उपयोग करें।";
        if ($isAjaxRequest) {
            json_response(['status' => 'error', 'message' => $limitMsg], 413);
        }
        flash_set('danger', $limitMsg);
        header('Location: settings.php');
        exit;
    }

    $submittedCsrf = $_POST['_csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
    if (!verify_csrf(is_string($submittedCsrf) ? $submittedCsrf : null)) {
        if ($isAjaxRequest) {
            json_response(['status' => 'error', 'message' => 'Security token expired. कृपया पेज refresh करके दोबारा प्रयास करें।'], 403);
        }
        flash_set('danger', 'Security token expired.');
        header('Location: settings.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'upload_apk_chunk') {
        $uploadId = (string) ($_POST['upload_id'] ?? '');
        $chunkIndex = (int) ($_POST['chunk_index'] ?? -1);
        $totalChunks = (int) ($_POST['total_chunks'] ?? 0);
        $chunkFile = $_FILES['apk_chunk'] ?? null;
        if (!is_array($chunkFile) || (int) ($chunkFile['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            json_response(['status' => 'error', 'message' => 'APK chunk upload विफल रहा।'], 422);
        }
        $tmpChunk = (string) ($chunkFile['tmp_name'] ?? '');
        $chunkRes = app_release_store_chunk($uploadId, $chunkIndex, $totalChunks, $tmpChunk, is_uploaded_file($tmpChunk));
        if (!$chunkRes['ok']) {
            json_response(['status' => 'error', 'message' => $chunkRes['error']], 422);
        }
        json_response(['status' => 'ok', 'chunk_index' => $chunkIndex]);
    } elseif ($action === 'finalize_apk_chunks') {
        $uploadId = (string) ($_POST['upload_id'] ?? '');
        $totalChunks = (int) ($_POST['total_chunks'] ?? 0);
        $origName = (string) ($_POST['original_filename'] ?? 'app.apk');
        $ver = trim((string) ($_POST['version_name'] ?? agro_version()));
        $verCode = max(1, (int) ($_POST['version_code'] ?? 10));
        $notes = trim((string) ($_POST['release_notes'] ?? ''));

        $res = app_release_finalize_chunks($uploadId, $totalChunks, $origName, $ver, $verCode, $notes);
        if (!$res['ok']) {
            json_response(['status' => 'error', 'message' => $res['error']], 422);
        }
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'apk_uploaded', (string) ($res['release']['filename'] ?? 'apk'));
        flash_set('success', 'नया Android .apk सफलतापूर्वक Upload और Publish हो गया!');
        json_response([
            'status' => 'ok',
            'message' => 'नया Android .apk सफलतापूर्वक Upload और Publish हो गया!',
            'filename' => (string) ($res['release']['filename'] ?? ''),
        ]);
    }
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
    } elseif ($action === 'update_fees_referral') {
        $res = referral_save_fee_settings($pdo, $businessId, $_POST);
        if ($res['ok']) {
            record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'fee_referral_updated', 'Fee & referral rules saved from settings');
        }
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Minimum Fee और Referral Commission सेटिंग्स सहेजी गईं।' : (string) $res['error']);
    } elseif ($action === 'upload_apk') {
        $file = $_FILES['apk_file'] ?? null;
        if (!is_array($file)) {
            flash_set('danger', 'कृपया एक मान्य .apk फ़ाइल चुनें।');
        } else {
            $res = app_release_upload_apk(
                $file,
                (string) ($_POST['version_name'] ?? agro_version()),
                max(1, (int) ($_POST['version_code'] ?? 10)),
                (string) ($_POST['release_notes'] ?? '')
            );
            if ($res['ok']) {
                record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'apk_uploaded', (string) ($res['release']['filename'] ?? 'apk'));
            }
            flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया Android .apk सफलतापूर्वक Upload और Publish हो गया!' : (string) $res['error']);
        }
    } elseif ($action === 'publish_local_apk') {
        $res = app_release_publish_local_build(
            (string) ($_POST['version_name'] ?? agro_version()),
            max(1, (int) ($_POST['version_code'] ?? 10)),
            (string) ($_POST['release_notes'] ?? '')
        );
        if ($res['ok']) {
            record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'apk_published_local', (string) ($res['release']['filename'] ?? 'apk'));
        }
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नवीनतम Build से .apk सफलतापूर्वक Publish हो गया!' : (string) $res['error']);
    } elseif ($action === 'delete_apk') {
        app_release_delete();
        record_audit_log($pdo, $businessId, $userId > 0 ? $userId : null, 'apk_deleted', 'Published APK removed');
        flash_set('success', 'Published APK फ़ाइल हटा दी गई।');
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
$feeReferral = $pdo !== null ? referral_fee_settings($pdo, $businessId) : [
    'min_service_fee' => 0.0,
    'min_referral_payout' => 0.0,
    'default_commission_type' => 'percent',
    'default_commission_value' => 5.0,
];
$appRelease = app_release_get_current();
$localApkCandidate = app_release_local_build_candidate();
$bizCodeStr = (string) ($profile['business_code'] ?? $business['code']);
$bizNameStr = (string) ($profile['name'] ?? $business['name']);
$publicAppUrl = app_release_public_url($bizCodeStr, '', (string) ($settingsMap['public_base_url'] ?? ''));
$directApkUrl = app_release_direct_apk_url($bizCodeStr, (string) ($settingsMap['public_base_url'] ?? ''));
$waApkUrl = app_release_whatsapp_url($bizNameStr, $bizCodeStr, $publicAppUrl, (string) ($appRelease['version_name'] ?? agro_version()));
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

        <div class="agro-card p-3 p-md-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">Minimum Fee &amp; Referral Commission Rules</h2>
                    <div class="small text-muted">छोटे काम का न्यूनतम शुल्क और रेफ़रल कमीशन सीमा</div>
                </div>
                <a href="referrals.php" class="btn btn-outline-primary btn-sm">Open Referral Ledger</a>
            </div>
            <form method="post" action="settings.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="update_fees_referral">
                <div class="row g-2 mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Minimum Service Fee (₹)</label>
                        <input type="number" step="1" min="0" name="min_service_fee" class="form-control form-control-sm agro-num" value="<?= e((string) $feeReferral['min_service_fee']) ?>">
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Min Referral Payout (₹)</label>
                        <input type="number" step="1" min="0" name="min_referral_payout" class="form-control form-control-sm agro-num" value="<?= e((string) $feeReferral['min_referral_payout']) ?>">
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Default Commission Type</label>
                        <select name="default_referral_commission_type" class="form-select form-select-sm">
                            <option value="percent" <?= $feeReferral['default_commission_type'] === 'percent' ? 'selected' : '' ?>>Percentage (%)</option>
                            <option value="fixed" <?= $feeReferral['default_commission_type'] === 'fixed' ? 'selected' : '' ?>>Fixed (₹)</option>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Default Commission Value</label>
                        <input type="number" step="0.5" min="0" name="default_referral_commission_value" class="form-control form-control-sm agro-num" value="<?= e((string) $feeReferral['default_commission_value']) ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-success btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-check2-circle me-1"></i>Save Fee &amp; Referral Settings
                </button>
            </form>
        </div>
    </div>

    <div class="col-12 col-xl-6">
        <div class="agro-card p-3 p-md-4 mb-3" id="apk-release">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-2">
                <div>
                    <h2 class="h6 fw-bold mb-0"><i class="bi bi-android2 text-success me-1"></i>Android App (.apk) &amp; Public Business Link</h2>
                    <div class="small text-muted">Users बिना login किए नीचे दिए लिंक से अपने business का APK download व install कर सकते हैं</div>
                </div>
                <span class="badge <?= $appRelease !== null ? 'bg-success-subtle text-success' : 'bg-warning-subtle text-warning-emphasis' ?> border">
                    <?= $appRelease !== null ? ('Published v' . e((string) $appRelease['version_name'])) : 'Not Published' ?>
                </span>
            </div>

            <div class="p-2 px-3 rounded bg-light border mb-3">
                <div class="small fw-semibold text-dark mb-1">Public Business App Download Link:</div>
                <div class="input-group input-group-sm mb-2">
                    <input type="text" id="publicAppShareUrlInput" class="form-control bg-white" value="<?= e($publicAppUrl) ?>" readonly>
                    <button type="button" id="copyPublicAppUrlBtn" class="btn btn-outline-primary">Copy Link</button>
                    <button type="button" id="showPublicAppQrBtn" class="btn btn-outline-dark"><i class="bi bi-qr-code"></i> QR</button>
                </div>
                <div class="d-flex flex-wrap gap-2">
                    <a href="<?= e($publicAppUrl) ?>" target="_blank" class="btn btn-outline-secondary btn-sm">
                        <i class="bi bi-box-arrow-up-right me-1"></i>Open Public Page
                    </a>
                    <a href="<?= e($waApkUrl) ?>" target="_blank" class="btn btn-outline-success btn-sm">
                        <i class="bi bi-whatsapp me-1"></i>Share on WhatsApp
                    </a>
                    <?php if ($appRelease !== null): ?>
                        <a href="<?= e($directApkUrl) ?>" class="btn btn-success btn-sm">
                            <i class="bi bi-download me-1"></i>Download APK (<?= e((string) $appRelease['size_human']) ?>)
                        </a>
                    <?php endif; ?>
                </div>
            </div>

            <?php if ($appRelease !== null): ?>
                <div class="small text-muted mb-3">
                    Active File: <code><?= e((string) $appRelease['filename']) ?></code> ·
                    Updated: <?= e((string) $appRelease['uploaded_at']) ?> ·
                    Downloads: <strong><?= (int) $appRelease['download_count'] ?></strong>
                </div>
            <?php endif; ?>

            <form method="post"
                  action="settings.php"
                  enctype="multipart/form-data"
                  id="agroApkUploadForm"
                  data-chunk-bytes="<?= (int) app_release_effective_chunk_bytes() ?>"
                  data-csrf="<?= e(csrf_token()) ?>"
                  class="border-top pt-3 mb-2">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="upload_apk">
                <div class="row g-2 mb-2">
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Version Name</label>
                        <input type="text" name="version_name" id="apkVersionNameInput" class="form-control form-control-sm" value="<?= e((string) ($appRelease['version_name'] ?? agro_version())) ?>" required>
                    </div>
                    <div class="col-sm-3">
                        <label class="form-label small fw-semibold">Version Code</label>
                        <input type="number" min="1" name="version_code" id="apkVersionCodeInput" class="form-control form-control-sm agro-num" value="<?= (int) ($appRelease['version_code'] ?? 10) ?>" required>
                    </div>
                    <div class="col-sm-5">
                        <label class="form-label small fw-semibold">Release Notes</label>
                        <input type="text" name="release_notes" id="apkReleaseNotesInput" class="form-control form-control-sm" value="<?= e((string) ($appRelease['release_notes'] ?? 'Latest stability & referral updates')) ?>">
                    </div>
                </div>
                <div class="input-group input-group-sm">
                    <input type="file" name="apk_file" id="apkFileUploadInput" class="form-control" accept=".apk,application/vnd.android.package-archive" <?= $pdo === null ? 'disabled' : '' ?> required>
                    <button type="submit" class="btn btn-primary" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-cloud-upload me-1"></i>Upload &amp; Publish .apk
                    </button>
                </div>
            </form>

            <div class="d-flex flex-wrap gap-2 mt-2">
                <?php if ($localApkCandidate !== null): ?>
                    <form method="post" action="settings.php" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="publish_local_apk">
                        <input type="hidden" name="version_name" value="<?= e(agro_version()) ?>">
                        <input type="hidden" name="version_code" value="<?= (int) ($appRelease['version_code'] ?? 10) ?>">
                        <button type="submit" class="btn btn-outline-success btn-sm" <?= $pdo === null ? 'disabled' : '' ?>>
                            <i class="bi bi-lightning-charge me-1"></i>Publish Built APK (<?= e($localApkCandidate['variant']) ?> · <?= e(settings_format_bytes((int) $localApkCandidate['size'])) ?>)
                        </button>
                    </form>
                <?php endif; ?>
                <?php if ($appRelease !== null): ?>
                    <form method="post" action="settings.php" class="m-0"
                          data-swal-title="Delete Published APK?"
                          data-swal-confirm="Published Android APK हटाने पर public download link तब तक काम नहीं करेगा जब तक नया APK upload न हो।"
                          data-swal-confirm-btn="हाँ, हटाएं">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="delete_apk">
                        <button type="submit" class="btn btn-outline-danger btn-sm">
                            <i class="bi bi-trash me-1"></i>Remove Published APK
                        </button>
                    </form>
                <?php endif; ?>
            </div>
        </div>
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

    const publicUrlInput = document.getElementById('publicAppShareUrlInput');
    const copyPublicBtn = document.getElementById('copyPublicAppUrlBtn');
    const showQrBtn = document.getElementById('showPublicAppQrBtn');
    if (copyPublicBtn && publicUrlInput) {
        copyPublicBtn.addEventListener('click', async function () {
            try {
                await navigator.clipboard.writeText(publicUrlInput.value);
                if (window.AgroSwal) {
                    window.AgroSwal.toast('success', 'Public App Link कॉपी हो गया!');
                }
            } catch (err) {
                if (window.AgroSwal) {
                    window.AgroSwal.alert('info', 'Public App Link', publicUrlInput.value);
                }
            }
        });
    }
    if (showQrBtn && publicUrlInput) {
        showQrBtn.addEventListener('click', function () {
            if (!window.Swal) {
                return;
            }
            window.Swal.fire({
                title: 'Scan to Download Android App',
                html: '<div class="d-flex flex-column align-items-center gap-2"><div id="swalApkQrTarget" class="p-2 bg-white border rounded"></div><div class="small text-muted text-break">' + publicUrlInput.value + '</div></div>',
                confirmButtonText: 'Close',
                confirmButtonColor: '#15803d',
                didOpen: function () {
                    const target = document.getElementById('swalApkQrTarget');
                    if (target && window.QRCode) {
                        new window.QRCode(target, { text: publicUrlInput.value, width: 180, height: 180 });
                    }
                }
            });
        });
    }

    const apkForm = document.getElementById('agroApkUploadForm');
    const apkFileInput = document.getElementById('apkFileUploadInput');
    if (apkForm && apkFileInput && window.fetch && window.Blob) {
        apkForm.addEventListener('submit', async function (event) {
            event.preventDefault();
            const file = apkFileInput.files && apkFileInput.files[0];
            if (!file) {
                if (window.AgroSwal) {
                    await window.AgroSwal.error('कृपया पहले .apk फ़ाइल चुनें।');
                }
                return;
            }
            if (!/\.apk$/i.test(file.name)) {
                if (window.AgroSwal) {
                    await window.AgroSwal.error('केवल .apk फ़ाइलें ही upload की जा सकती हैं।');
                }
                return;
            }

            const chunkBytes = Math.max(65536, parseInt(apkForm.dataset.chunkBytes || '524288', 10) || 524288);
            const totalChunks = Math.max(1, Math.ceil(file.size / chunkBytes));
            const uploadId = 'apk_' + Date.now() + '_' + Math.random().toString(36).slice(2, 10);
            const metaCsrf = document.querySelector('meta[name="csrf-token"]');
            const csrfToken = (metaCsrf && metaCsrf.getAttribute('content')) || apkForm.dataset.csrf || '';
            const verName = (document.getElementById('apkVersionNameInput')?.value || '').trim();
            const verCode = (document.getElementById('apkVersionCodeInput')?.value || '10').trim();
            const relNotes = (document.getElementById('apkReleaseNotesInput')?.value || '').trim();

            if (window.Swal) {
                window.Swal.fire({
                    title: 'Uploading APK...',
                    html: '<div id="apkChunkProgressText" class="small text-muted">Starting chunked upload (' + file.name + ')...</div>',
                    allowOutsideClick: false,
                    allowEscapeKey: false,
                    showConfirmButton: false,
                    didOpen: function () {
                        window.Swal.showLoading();
                    }
                });
            }

            try {
                for (let idx = 0; idx < totalChunks; idx++) {
                    const start = idx * chunkBytes;
                    const end = Math.min(file.size, start + chunkBytes);
                    const slice = file.slice(start, end);
                    const fd = new FormData();
                    fd.append('_csrf_token', csrfToken);
                    fd.append('action', 'upload_apk_chunk');
                    fd.append('upload_id', uploadId);
                    fd.append('chunk_index', String(idx));
                    fd.append('total_chunks', String(totalChunks));
                    fd.append('apk_chunk', slice, 'chunk_' + idx + '.part');

                    const res = await fetch('settings.php?ajax=1', {
                        method: 'POST',
                        credentials: 'same-origin',
                        headers: { 'X-CSRF-Token': csrfToken },
                        body: fd
                    });
                    const payload = await res.json().catch(() => ({}));
                    if (!res.ok || payload.status !== 'ok') {
                        throw new Error(payload.message || ('Chunk #' + idx + ' upload failed (' + res.status + ')'));
                    }

                    const pct = Math.round(((idx + 1) / totalChunks) * 100);
                    const progEl = document.getElementById('apkChunkProgressText');
                    if (progEl) {
                        progEl.textContent = 'Uploading: ' + pct + '% (' + (idx + 1) + ' / ' + totalChunks + ' parts)';
                    }
                }

                const finProg = document.getElementById('apkChunkProgressText');
                if (finProg) {
                    finProg.textContent = 'Verifying APK signature & publishing...';
                }

                const finFd = new FormData();
                finFd.append('_csrf_token', csrfToken);
                finFd.append('action', 'finalize_apk_chunks');
                finFd.append('upload_id', uploadId);
                finFd.append('total_chunks', String(totalChunks));
                finFd.append('original_filename', file.name);
                finFd.append('version_name', verName);
                finFd.append('version_code', verCode);
                finFd.append('release_notes', relNotes);

                const finRes = await fetch('settings.php?ajax=1', {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'X-CSRF-Token': csrfToken },
                    body: finFd
                });
                const finPayload = await finRes.json().catch(() => ({}));
                if (!finRes.ok || finPayload.status !== 'ok') {
                    throw new Error(finPayload.message || 'APK publish failed.');
                }

                if (window.Swal) {
                    await window.Swal.fire({
                        icon: 'success',
                        title: 'APK Published!',
                        text: finPayload.message || 'नया Android APK सफलतापूर्वक प्रकाशित हो गया।',
                        confirmButtonColor: '#15803d'
                    });
                }
                window.location.href = 'settings.php#apk-release';
            } catch (err) {
                if (window.Swal) {
                    window.Swal.fire({
                        icon: 'error',
                        title: 'APK Upload Failed',
                        text: (err && err.message) ? err.message : 'APK upload विफल रहा।',
                        confirmButtonColor: '#15803d'
                    });
                }
            }
        });
    }
});
</script>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
