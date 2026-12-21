<?php
/**
 * AgroLedger - Minimum Service Fee & Referral Commission Manager (Full CRUD + SweetAlert2)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/customer_service.php';
require_once __DIR__ . '/includes/services/referral_service.php';
require_once __DIR__ . '/includes/services/app_release_service.php';
require_once __DIR__ . '/includes/services/settings_service.php';
require_once __DIR__ . '/includes/services/feature_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$authUser = auth_user();
$userId = $authUser && !empty($authUser['id']) ? (int) $authUser['id'] : null;

if ($pdo !== null && !tenant_has_feature($pdo, $businessId, 'referrals_fees')) {
    flash_set('warning', 'Referrals & Minimum Fee सुविधा आपके plan या Platform Admin द्वारा बंद है।');
    header('Location: index.php');
    exit;
}

$pageTitle = 'Referrals & Minimum Fee';
$activePage = 'referrals';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: referrals.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'save_fee_settings') {
        $res = referral_save_fee_settings($pdo, $businessId, $_POST);
        if ($res['ok']) {
            record_audit_log($pdo, $businessId, $userId, 'fee_referral_settings_saved', 'Min service fee & referral rules saved');
        }
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Minimum Fee और Referral नियम सहेजे गए।' : (string) $res['error']);
    } elseif ($action === 'create_partner') {
        $res = referral_partner_create($pdo, $businessId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया Referral Partner जोड़ा गया।' : (string) $res['error']);
    } elseif ($action === 'update_partner') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = referral_partner_update($pdo, $businessId, $id, [
            'name' => $_POST['name'] ?? '',
            'phone' => $_POST['phone'] ?? '',
            'referral_code' => $_POST['referral_code'] ?? '',
            'commission_type' => $_POST['commission_type'] ?? 'percent',
            'commission_rate' => $_POST['commission_rate'] ?? 5,
            'notes' => $_POST['notes'] ?? '',
            'is_active' => isset($_POST['is_active']) ? 1 : 0,
        ]);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Referral Partner अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete_partner') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = referral_partner_delete($pdo, $businessId, $id);
        if ($res['ok']) {
            $msg = $res['archived'] ? 'Partner के पुराने कमीशन रिकॉर्ड थे, इसलिए उसे Inactive किया गया।' : 'Referral Partner सफलतापूर्वक हटाया गया।';
            flash_set('success', $msg);
        } else {
            flash_set('danger', (string) $res['error']);
        }
    } elseif ($action === 'create_commission') {
        $res = referral_commission_create($pdo, $businessId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Referral Commission दर्ज किया गया।' : (string) $res['error']);
    } elseif ($action === 'update_commission') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = referral_commission_update($pdo, $businessId, $id, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Commission रिकॉर्ड अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'mark_paid') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = referral_commission_mark_paid(
            $pdo,
            $businessId,
            $id,
            (string) ($_POST['paid_date'] ?? date('Y-m-d')),
            (string) ($_POST['payment_mode'] ?? 'cash'),
            (string) ($_POST['note'] ?? '')
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Commission भुगतान (Paid) दर्ज किया गया।' : (string) $res['error']);
    } elseif ($action === 'settle_partner') {
        $partnerId = (int) ($_POST['partner_id'] ?? 0);
        $res = referral_commission_settle_partner(
            $pdo,
            $businessId,
            $partnerId,
            (string) ($_POST['paid_date'] ?? date('Y-m-d')),
            (string) ($_POST['payment_mode'] ?? 'cash'),
            (string) ($_POST['note'] ?? '')
        );
        flash_set(
            $res['ok'] ? 'success' : 'danger',
            $res['ok']
                ? sprintf('%s (%d entries · ₹%.2f) का कुल कमीशन सेटल किया गया।', 'Partner Payout', $res['settled_count'], $res['settled_amount'])
                : (string) $res['error']
        );
    } elseif ($action === 'delete_commission') {
        $id = (int) ($_POST['id'] ?? 0);
        $res = referral_commission_delete($pdo, $businessId, $id);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Commission रिकॉर्ड हटाया गया।' : (string) $res['error']);
    }

    header('Location: referrals.php');
    exit;
}

$statusFilter = trim((string) ($_GET['status'] ?? ''));
$editPartnerId = (int) ($_GET['edit_partner'] ?? 0);
$editCommId = (int) ($_GET['edit_comm'] ?? 0);

$summary = $pdo !== null ? referral_summary($pdo, $businessId) : [
    'active_partners' => 0, 'total_partners' => 0, 'total_earned' => 0, 'total_paid' => 0, 'total_pending' => 0,
    'min_service_fee' => 0, 'min_referral_payout' => 0, 'default_commission_type' => 'percent', 'default_commission_value' => 5,
];
$feeCfg = $pdo !== null ? referral_fee_settings($pdo, $businessId) : $summary;
$partners = $pdo !== null ? referral_partner_list($pdo, $businessId) : [];
$commissions = $pdo !== null ? referral_commission_list($pdo, $businessId, ['status' => $statusFilter, 'limit' => 200]) : [];
$customers = $pdo !== null ? customer_list_with_hisab($pdo, $businessId) : [];
$settingsMap = $pdo !== null ? settings_get_map($pdo, $businessId) : [];
$basePublicUrl = (string) ($settingsMap['public_base_url'] ?? '');

$editPartner = null;
foreach ($partners as $p) {
    if ((int) $p['id'] === $editPartnerId) {
        $editPartner = $p;
        break;
    }
}

$editComm = null;
foreach ($commissions as $c) {
    if ((int) $c['id'] === $editCommId) {
        $editComm = $c;
        break;
    }
}

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-6 col-xl-3">
        <div class="agro-card p-3 h-100">
            <div class="small text-muted">Active Referral Partners</div>
            <div class="h4 fw-bold text-primary mb-0"><?= (int) $summary['active_partners'] ?> / <?= (int) $summary['total_partners'] ?></div>
            <div class="small text-muted mt-1">Default: <?= e($feeCfg['default_commission_value'] . ($feeCfg['default_commission_type'] === 'percent' ? '%' : ' ₹')) ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="agro-card p-3 h-100">
            <div class="small text-muted">Total Commission Earned</div>
            <div class="h4 fw-bold text-dark agro-num mb-0"><?= e(format_inr((float) $summary['total_earned'])) ?></div>
            <div class="small text-success mt-1">Paid: <?= e(format_inr((float) $summary['total_paid'])) ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="agro-card p-3 h-100">
            <div class="small text-muted">Pending Referral Payout</div>
            <div class="h4 fw-bold text-danger agro-num mb-0"><?= e(format_inr((float) $summary['total_pending'])) ?></div>
            <div class="small text-muted mt-1">Min Payout: <?= e(format_inr((float) $feeCfg['min_referral_payout'])) ?></div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="agro-card p-3 h-100">
            <div class="small text-muted">Minimum Service Fee</div>
            <div class="h4 fw-bold text-success agro-num mb-0"><?= e(format_inr((float) $feeCfg['min_service_fee'])) ?></div>
            <div class="small text-muted mt-1">Auto-applied on small jobs</div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <!-- Left Column: Minimum Fee Rules + Referral Partner CRUD -->
    <div class="col-12 col-xl-5">
        <div class="agro-card p-3 p-md-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0"><i class="bi bi-sliders me-1 text-success"></i>Minimum Fee &amp; Commission Rules</h2>
                <?php if (!empty($feeCfg['referred_by_code'])): ?>
                    <span class="badge bg-info-subtle text-primary border">Ref: <?= e($feeCfg['referred_by_code']) ?></span>
                <?php endif; ?>
            </div>
            <form method="post" action="referrals.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="save_fee_settings">
                <div class="row g-2 mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Minimum Service Fee (₹)</label>
                        <input type="number" step="1" min="0" name="min_service_fee" class="form-control form-control-sm agro-num" value="<?= e((string) $feeCfg['min_service_fee']) ?>">
                        <div class="form-text">छोटे काम पर न्यूनतम शुल्क (0 = बंद)</div>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Min Referral Payout (₹)</label>
                        <input type="number" step="1" min="0" name="min_referral_payout" class="form-control form-control-sm agro-num" value="<?= e((string) $feeCfg['min_referral_payout']) ?>">
                        <div class="form-text">Payout निकालने की न्यूनतम सीमा</div>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Default Commission Type</label>
                        <select name="default_referral_commission_type" class="form-select form-select-sm">
                            <option value="percent" <?= $feeCfg['default_commission_type'] === 'percent' ? 'selected' : '' ?>>Percentage (%)</option>
                            <option value="fixed" <?= $feeCfg['default_commission_type'] === 'fixed' ? 'selected' : '' ?>>Fixed (₹ per entry)</option>
                        </select>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Default Commission Value</label>
                        <input type="number" step="0.5" min="0" name="default_referral_commission_value" class="form-control form-control-sm agro-num" value="<?= e((string) $feeCfg['default_commission_value']) ?>">
                    </div>
                </div>
                <button type="submit" class="btn btn-success btn-sm w-100" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-check2-circle me-1"></i>Save Fee &amp; Commission Settings
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0">
                    <?= $editPartner ? 'Edit Partner: ' . e((string) $editPartner['name']) : 'Add Referral Partner' ?>
                </h2>
                <?php if ($editPartner): ?>
                    <a href="referrals.php" class="btn btn-outline-secondary btn-sm py-0 px-2">Cancel Edit</a>
                <?php endif; ?>
            </div>
            <form method="post" action="referrals.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editPartner ? 'update_partner' : 'create_partner' ?>">
                <?php if ($editPartner): ?>
                    <input type="hidden" name="id" value="<?= (int) $editPartner['id'] ?>">
                <?php endif; ?>
                <div class="row g-2 mb-2">
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Partner Name *</label>
                        <input type="text" name="name" class="form-control form-control-sm" value="<?= e((string) ($editPartner['name'] ?? '')) ?>" placeholder="जैसे: संतोष एजेंट" required>
                    </div>
                    <div class="col-sm-6">
                        <label class="form-label small fw-semibold">Mobile Number</label>
                        <input type="text" name="phone" class="form-control form-control-sm" value="<?= e((string) ($editPartner['phone'] ?? '')) ?>" placeholder="10-digit mobile">
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Referral Code</label>
                        <input type="text" name="referral_code" class="form-control form-control-sm text-uppercase" value="<?= e((string) ($editPartner['referral_code'] ?? '')) ?>" placeholder="Auto if blank">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Type</label>
                        <?php $pType = (string) ($editPartner['commission_type'] ?? $feeCfg['default_commission_type']); ?>
                        <select name="commission_type" class="form-select form-select-sm">
                            <option value="percent" <?= $pType === 'percent' ? 'selected' : '' ?>>Percent (%)</option>
                            <option value="fixed" <?= $pType === 'fixed' ? 'selected' : '' ?>>Fixed (₹)</option>
                        </select>
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Rate *</label>
                        <input type="number" step="0.5" min="0" name="commission_rate" class="form-control form-control-sm agro-num" value="<?= e((string) ($editPartner['commission_rate'] ?? $feeCfg['default_commission_value'])) ?>" required>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Notes</label>
                    <input type="text" name="notes" class="form-control form-control-sm" value="<?= e((string) ($editPartner['notes'] ?? '')) ?>" placeholder="गाँव / एरिया / शर्तें">
                </div>
                <?php if ($editPartner): ?>
                    <div class="form-check form-switch mb-3 small">
                        <input class="form-check-input" type="checkbox" name="is_active" id="partnerActiveSw" <?= (int) $editPartner['is_active'] === 1 ? 'checked' : '' ?>>
                        <label class="form-check-label" for="partnerActiveSw">Partner Active है</label>
                    </div>
                <?php endif; ?>
                <button type="submit" class="btn btn-primary btn-sm w-100 mt-1" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-person-plus me-1"></i><?= $editPartner ? 'Update Partner' : 'Add Referral Partner' ?>
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">Referral Partners (<?= count($partners) ?>)</h2>
            <?php if (empty($partners)): ?>
                <p class="small text-muted mb-0">अभी कोई referral partner नहीं जोड़ा गया है।</p>
            <?php else: ?>
                <div class="d-flex flex-column gap-2">
                    <?php foreach ($partners as $p): ?>
                        <?php $partnerApkUrl = app_release_public_url((string) $business['code'], (string) $p['referral_code'], $basePublicUrl); ?>
                        <div class="p-2 px-3 rounded border bg-light-subtle">
                            <div class="d-flex justify-content-between align-items-start gap-2">
                                <div>
                                    <div class="fw-semibold small">
                                        <?= e((string) $p['name']) ?>
                                        <span class="badge bg-white text-dark border ms-1"><?= e((string) $p['referral_code']) ?></span>
                                        <?php if ((int) $p['is_active'] === 0): ?>
                                            <span class="badge bg-secondary-subtle text-secondary">Inactive</span>
                                        <?php endif; ?>
                                    </div>
                                    <div class="small text-muted">
                                        Rate: <?= e((string) $p['commission_rate']) ?><?= $p['commission_type'] === 'percent' ? '%' : ' ₹ fixed' ?>
                                        · Entries: <?= (int) $p['referral_count'] ?>
                                        <?php if (!empty($p['phone'])): ?>· <?= e((string) $p['phone']) ?><?php endif; ?>
                                    </div>
                                    <div class="small mt-1">
                                        Earned: <strong><?= e(format_inr((float) $p['total_earned'])) ?></strong> ·
                                        Pending: <strong class="text-danger"><?= e(format_inr((float) $p['pending_amount'])) ?></strong>
                                    </div>
                                </div>
                                <div class="d-flex flex-wrap gap-1">
                                    <button type="button"
                                            class="btn btn-outline-success btn-sm py-0 px-2 copy-partner-link-btn"
                                            data-url="<?= e($partnerApkUrl) ?>"
                                            title="Copy Partner APK Download Link">
                                        <i class="bi bi-link-45deg"></i>
                                    </button>
                                    <a href="referrals.php?edit_partner=<?= (int) $p['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2" title="Edit Partner">
                                        <i class="bi bi-pencil"></i>
                                    </a>
                                    <?php if ((float) $p['pending_amount'] > 0): ?>
                                        <form method="post" action="referrals.php" class="m-0"
                                              data-swal-title="Settle Partner Payout?"
                                              data-swal-confirm="<?= e($p['name'] . ' को ₹' . number_format((float) $p['pending_amount'], 2) . ' का कुल pending payout PAID चिह्नित करें?') ?>"
                                              data-swal-confirm-btn="हाँ, Pay करें"
                                              data-swal-icon="question"
                                              data-swal-color="#198754">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="settle_partner">
                                            <input type="hidden" name="partner_id" value="<?= (int) $p['id'] ?>">
                                            <input type="hidden" name="payment_mode" value="cash">
                                            <button type="submit" class="btn btn-success btn-sm py-0 px-2" title="Settle All Pending">Pay</button>
                                        </form>
                                    <?php endif; ?>
                                    <form method="post" action="referrals.php" class="m-0"
                                          data-swal-title="Delete Referral Partner?"
                                          data-swal-confirm="<?= e($p['name'] . ' को हटाना चाहते हैं?') ?>"
                                          data-swal-confirm-btn="हाँ, हटाएं">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_partner">
                                        <input type="hidden" name="id" value="<?= (int) $p['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Partner">
                                            <i class="bi bi-trash"></i>
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Right Column: Record Commission + Commission Ledger -->
    <div class="col-12 col-xl-7">
        <div class="agro-card p-3 p-md-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-2">
                <h2 class="h6 fw-bold mb-0">
                    <?= $editComm ? 'Edit Commission #' . (int) $editComm['id'] : 'Record Referral Commission' ?>
                </h2>
                <?php if ($editComm): ?>
                    <a href="referrals.php" class="btn btn-outline-secondary btn-sm py-0 px-2">Cancel Edit</a>
                <?php endif; ?>
            </div>
            <form method="post" action="referrals.php" id="commissionEntryForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editComm ? 'update_commission' : 'create_commission' ?>">
                <?php if ($editComm): ?>
                    <input type="hidden" name="id" value="<?= (int) $editComm['id'] ?>">
                <?php endif; ?>
                <div class="row g-2 mb-2">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Referral Partner *</label>
                        <select name="partner_id" id="commPartnerSel" class="form-select form-select-sm" required>
                            <option value="">-- Select Partner --</option>
                            <?php foreach ($partners as $p): ?>
                                <option value="<?= (int) $p['id'] ?>"
                                        data-type="<?= e((string) $p['commission_type']) ?>"
                                        data-rate="<?= e((string) $p['commission_rate']) ?>"
                                        <?= (int) ($editComm['partner_id'] ?? 0) === (int) $p['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $p['name']) ?> (<?= e((string) $p['commission_rate']) ?><?= $p['commission_type'] === 'percent' ? '%' : '₹' ?>)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Customer (Optional)</label>
                        <select name="customer_id" class="form-select form-select-sm">
                            <option value="">-- General / Registration --</option>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= (int) ($editComm['customer_id'] ?? 0) === (int) $c['id'] ? 'selected' : '' ?>>
                                    <?= e((string) $c['name']) ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Date *</label>
                        <input type="date" name="commission_date" class="form-control form-control-sm" value="<?= e((string) ($editComm['commission_date'] ?? date('Y-m-d'))) ?>" required>
                    </div>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Base Work Amount (₹)</label>
                        <input type="number" step="0.01" min="0" name="base_amount" id="commBaseInput" class="form-control form-control-sm agro-num" value="<?= e((string) ($editComm['base_amount'] ?? '1000')) ?>">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Rate (% or ₹)</label>
                        <input type="number" step="0.5" min="0" name="commission_rate" id="commRateInput" class="form-control form-control-sm agro-num" value="<?= e((string) ($editComm['commission_rate'] ?? $feeCfg['default_commission_value'])) ?>">
                    </div>
                    <div class="col-sm-4">
                        <label class="form-label small fw-semibold">Commission Amount (₹)</label>
                        <input type="number" step="0.01" min="0" name="commission_amount" id="commAmountInput" class="form-control form-control-sm fw-bold agro-num" value="<?= e((string) ($editComm['commission_amount'] ?? '')) ?>" placeholder="Auto calculated">
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Note</label>
                    <input type="text" name="note" class="form-control form-control-sm" value="<?= e((string) ($editComm['note'] ?? '')) ?>" placeholder="काम या ग्राहक रेफ़रल विवरण">
                </div>
                <button type="submit" class="btn btn-success btn-sm" <?= ($pdo === null || empty($partners)) ? 'disabled' : '' ?>>
                    <i class="bi bi-plus-circle me-1"></i><?= $editComm ? 'Update Commission Entry' : 'Save Commission Entry' ?>
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h6 fw-bold mb-0">Referral Commission Ledger (<?= count($commissions) ?>)</h2>
                <div class="btn-group btn-group-sm">
                    <a href="referrals.php" class="btn <?= $statusFilter === '' ? 'btn-dark' : 'btn-outline-secondary' ?>">All</a>
                    <a href="referrals.php?status=pending" class="btn <?= $statusFilter === 'pending' ? 'btn-warning' : 'btn-outline-secondary' ?>">Pending</a>
                    <a href="referrals.php?status=paid" class="btn <?= $statusFilter === 'paid' ? 'btn-success' : 'btn-outline-secondary' ?>">Paid</a>
                </div>
            </div>

            <?php if (empty($commissions)): ?>
                <p class="small text-muted mb-0">कोई referral commission रिकॉर्ड नहीं मिला।</p>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Date &amp; Partner</th>
                                <th>Customer / Note</th>
                                <th class="text-end">Base (₹)</th>
                                <th class="text-end">Commission</th>
                                <th>Status</th>
                                <th class="text-end">Actions</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($commissions as $c): ?>
                                <tr>
                                    <td>
                                        <div class="small fw-semibold"><?= e((string) $c['partner_name']) ?></div>
                                        <div class="small text-muted"><?= e((string) $c['commission_date']) ?> · <?= e((string) $c['referral_code']) ?></div>
                                    </td>
                                    <td class="small">
                                        <?php if (!empty($c['customer_name'])): ?>
                                            <div class="fw-medium"><?= e((string) $c['customer_name']) ?></div>
                                        <?php endif; ?>
                                        <div class="text-muted"><?= e((string) ($c['note'] ?? '')) ?></div>
                                    </td>
                                    <td class="text-end small agro-num">
                                        <?= e(format_inr((float) $c['base_amount'])) ?>
                                        <?php if ((float) $c['min_fee_applied'] > 0): ?>
                                            <div class="badge bg-info-subtle text-primary">Min Fee</div>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end fw-bold agro-num">
                                        <?= e(format_inr((float) $c['commission_amount'])) ?>
                                        <div class="small text-muted fw-normal"><?= e((string) $c['commission_rate']) ?><?= $c['commission_type'] === 'percent' ? '%' : '₹' ?></div>
                                    </td>
                                    <td>
                                        <?php if ($c['status'] === 'paid'): ?>
                                            <span class="badge bg-success-subtle text-success">Paid</span>
                                        <?php else: ?>
                                            <span class="badge bg-warning-subtle text-warning-emphasis">Pending</span>
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end">
                                        <div class="d-inline-flex gap-1">
                                            <?php if ($c['status'] === 'pending'): ?>
                                                <form method="post" action="referrals.php" class="m-0"
                                                      data-swal-title="Mark Commission Paid?"
                                                      data-swal-confirm="<?= e($c['partner_name'] . ' को ₹' . number_format((float) $c['commission_amount'], 2) . ' का भुगतान Paid चिह्नित करें?') ?>"
                                                      data-swal-confirm-btn="हाँ, Mark Paid"
                                                      data-swal-icon="question"
                                                      data-swal-color="#198754">
                                                    <?= csrf_field() ?>
                                                    <input type="hidden" name="action" value="mark_paid">
                                                    <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                                    <button type="submit" class="btn btn-outline-success btn-sm py-0 px-2" title="Mark Paid">
                                                        <i class="bi bi-check2"></i>
                                                    </button>
                                                </form>
                                                <a href="referrals.php?edit_comm=<?= (int) $c['id'] ?>" class="btn btn-outline-primary btn-sm py-0 px-2" title="Edit">
                                                    <i class="bi bi-pencil"></i>
                                                </a>
                                            <?php endif; ?>
                                            <form method="post" action="referrals.php" class="m-0"
                                                  data-swal-title="Delete Commission?"
                                                  data-swal-confirm="यह referral commission प्रविष्टि हटाना चाहते हैं?"
                                                  data-swal-confirm-btn="हाँ, हटाएं">
                                                <?= csrf_field() ?>
                                                <input type="hidden" name="action" value="delete_commission">
                                                <input type="hidden" name="id" value="<?= (int) $c['id'] ?>">
                                                <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete">
                                                    <i class="bi bi-trash"></i>
                                                </button>
                                            </form>
                                        </div>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function () {
    const partnerSel = document.getElementById('commPartnerSel');
    const baseInp = document.getElementById('commBaseInput');
    const rateInp = document.getElementById('commRateInput');
    const amtInp = document.getElementById('commAmountInput');
    const minServiceFee = <?= json_encode((float) $feeCfg['min_service_fee']) ?>;

    function recalcCommPreview() {
        if (!partnerSel || !baseInp || !rateInp || !amtInp) {
            return;
        }
        const opt = partnerSel.options[partnerSel.selectedIndex];
        const pType = opt ? (opt.dataset.type || 'percent') : 'percent';
        let base = Math.max(0, parseFloat(baseInp.value) || 0);
        if (minServiceFee > 0 && base > 0 && base < minServiceFee) {
            base = minServiceFee;
        }
        const rate = Math.max(0, parseFloat(rateInp.value) || 0);
        const calc = pType === 'fixed' ? rate : Math.round((base * rate)) / 100;
        amtInp.placeholder = calc.toFixed(2);
    }

    if (partnerSel) {
        partnerSel.addEventListener('change', function () {
            const opt = partnerSel.options[partnerSel.selectedIndex];
            if (opt && opt.dataset.rate && rateInp) {
                rateInp.value = opt.dataset.rate;
            }
            recalcCommPreview();
        });
    }
    if (baseInp) {
        baseInp.addEventListener('input', recalcCommPreview);
    }
    if (rateInp) {
        rateInp.addEventListener('input', recalcCommPreview);
    }
    recalcCommPreview();

    document.querySelectorAll('.copy-partner-link-btn').forEach(function (btn) {
        btn.addEventListener('click', async function () {
            const url = btn.dataset.url || '';
            if (!url) {
                return;
            }
            try {
                await navigator.clipboard.writeText(url);
                if (window.AgroSwal) {
                    window.AgroSwal.toast('success', 'Partner Public APK Link कॉपी हो गया!');
                }
            } catch (err) {
                if (window.AgroSwal) {
                    window.AgroSwal.alert('info', 'Partner APK Link', url);
                }
            }
        });
    });
});
</script>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
