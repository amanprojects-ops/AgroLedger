<?php
/**
 * AgroLedger - Payments, Due Recovery, Advance & Payment Links Management (Phase 4/8)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/customer_service.php';
require_once __DIR__ . '/includes/services/payment_service.php';
require_once __DIR__ . '/includes/services/payment_link_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$authUser = auth_user();
$userId = $authUser && !empty($authUser['id']) ? (int) $authUser['id'] : null;
$pageTitle = 'Payments & Advance';
$activePage = 'payments';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: payments.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'record_payment') {
        $res = payment_record($pdo, $businessId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'भुगतान (Payment) दर्ज किया गया।' : (string) $res['error']);
    } elseif ($action === 'update_payment') {
        $res = payment_update($pdo, $businessId, (int) ($_POST['payment_id'] ?? 0), $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'भुगतान रिकॉर्ड अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete_payment') {
        $res = payment_delete($pdo, $businessId, (int) ($_POST['payment_id'] ?? 0));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Payment हटाया गया।' : (string) $res['error']);
    } elseif ($action === 'record_advance') {
        $res = advance_record($pdo, $businessId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Advance राशि अलग खाते में दर्ज की गई।' : (string) $res['error']);
    } elseif ($action === 'update_advance') {
        $res = advance_update($pdo, $businessId, (int) ($_POST['advance_id'] ?? 0), $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Advance रिकॉर्ड अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete_advance') {
        $res = advance_delete($pdo, $businessId, (int) ($_POST['advance_id'] ?? 0));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Advance रिकॉर्ड हटाया गया।' : (string) $res['error']);
    } elseif ($action === 'adjust_advance') {
        $res = advance_adjust_against_due(
            $pdo,
            $businessId,
            (int) ($_POST['customer_id'] ?? 0),
            (float) ($_POST['amount'] ?? 0),
            (string) ($_POST['adjust_date'] ?? date('Y-m-d'))
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Advance राशि Due में adjust की गई।' : (string) $res['error']);
    } elseif ($action === 'settle_due') {
        $res = payment_settle_customer_due($pdo, $businessId, (int) ($_POST['customer_id'] ?? 0), [
            'payment_date' => (string) ($_POST['payment_date'] ?? date('Y-m-d')),
            'payment_mode' => (string) ($_POST['payment_mode'] ?? 'cash'),
            'use_advance' => !empty($_POST['use_advance']),
            'settle_amount' => $_POST['settle_amount'] ?? null,
            'note' => (string) ($_POST['note'] ?? ''),
            'user_id' => $userId,
        ]);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'हिसाब चुकता (Settled) किया गया।' : (string) $res['error']);
    } elseif ($action === 'mark_link_paid') {
        $res = payment_link_mark_paid($pdo, $businessId, (int) ($_POST['link_id'] ?? 0));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Payment Link Paid चिह्नित किया गया और हिसाब में जोड़ा गया।' : (string) $res['error']);
    } elseif ($action === 'cancel_link') {
        $res = payment_link_cancel($pdo, $businessId, (int) ($_POST['link_id'] ?? 0));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Payment Link रद्द किया गया।' : (string) $res['error']);
    }

    header('Location: payments.php');
    exit;
}

$prefillCustomerId = (int) ($_GET['customer_id'] ?? 0);
$customers = $pdo !== null ? customer_list_with_hisab($pdo, $businessId) : [];
$adjustEligibleCustomers = [];
$advanceOnlyCustomers = [];
$dueOnlyCustomers = [];
foreach ($customers as $c) {
    $advBal = (float) ($c['advance_balance'] ?? 0);
    $dueBal = (float) ($c['due_amount'] ?? 0);
    if ($advBal > 0 && $dueBal > 0) {
        $adjustEligibleCustomers[] = $c;
    } elseif ($advBal > 0) {
        $advanceOnlyCustomers[] = $c;
    } elseif ($dueBal > 0) {
        $dueOnlyCustomers[] = $c;
    }
}
$payments = $pdo !== null ? payment_list($pdo, $businessId, ['limit' => 50]) : [];
$advances = $pdo !== null ? advance_list($pdo, $businessId) : [];
$paymentLinks = $pdo !== null ? payment_link_list($pdo, $businessId, 0, 20) : [];

$editPaymentId = (int) ($_GET['edit_payment'] ?? 0);
$editAdvanceId = (int) ($_GET['edit_advance'] ?? 0);
$editPayment = null;
foreach ($payments as $pRow) {
    if ((int) $pRow['id'] === $editPaymentId && $pRow['work_record_id'] === null) {
        $editPayment = $pRow;
        break;
    }
}
$editAdvance = null;
foreach ($advances as $aRow) {
    if ((int) $aRow['id'] === $editAdvanceId && (float) $aRow['adjusted_amount'] <= 0) {
        $editAdvance = $aRow;
        break;
    }
}

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-12 col-lg-4">
        <div class="agro-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1"><?= $editPayment ? 'Edit Recovery Payment #' . (int) $editPayment['id'] : 'Record Normal Payment (बकाया वसूली)' ?></h2>
            <div class="small text-muted mb-3">सामान्य भुगतान और Due recovery यहाँ दर्ज करें।</div>
            <form method="post" action="payments.php" id="recordPaymentForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editPayment ? 'update_payment' : 'record_payment' ?>">
                <?php if ($editPayment): ?>
                    <input type="hidden" name="payment_id" value="<?= (int) $editPayment['id'] ?>">
                <?php endif; ?>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Customer *</label>
                    <select name="customer_id" id="paymentCustomerSelect" class="form-select form-select-sm" required>
                        <option value="">Select Customer</option>
                        <?php $selPayCust = (int) ($editPayment['customer_id'] ?? $prefillCustomerId); ?>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>"
                                    data-name="<?= e((string) $c['name']) ?>"
                                    data-phone="<?= e((string) ($c['phone'] ?? '')) ?>"
                                    data-due="<?= e((string) $c['due_amount']) ?>"
                                <?= (int) $c['id'] === $selPayCust ? 'selected' : '' ?>>
                                <?= e((string) $c['name']) ?> (Due: <?= format_inr((float) $c['due_amount']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Date *</label>
                        <input type="date" name="payment_date" class="form-control form-control-sm" value="<?= e((string) ($editPayment['payment_date'] ?? date('Y-m-d'))) ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Mode</label>
                        <?php $selPayMode = (string) ($editPayment['payment_mode'] ?? 'cash'); ?>
                        <select name="payment_mode" class="form-select form-select-sm">
                            <option value="cash" <?= $selPayMode === 'cash' ? 'selected' : '' ?>>Cash</option>
                            <option value="upi" <?= $selPayMode === 'upi' ? 'selected' : '' ?>>UPI / PhonePe</option>
                            <option value="bank" <?= $selPayMode === 'bank' ? 'selected' : '' ?>>Bank Transfer</option>
                            <option value="other" <?= $selPayMode === 'other' ? 'selected' : '' ?>>Other</option>
                        </select>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Amount (₹) *</label>
                    <input type="number" step="0.01" min="1" name="amount" id="paymentAmountInput" class="form-control form-control-sm agro-num" value="<?= e((string) ($editPayment['amount'] ?? '')) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Note</label>
                    <input type="text" name="note" id="paymentNoteInput" class="form-control form-control-sm" value="<?= e((string) ($editPayment['note'] ?? '')) ?>" placeholder="Optional note">
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-success btn-sm" <?= $pdo === null || empty($customers) ? 'disabled' : '' ?>>
                        <i class="bi bi-cash-coin me-1"></i><?= $editPayment ? 'Update Payment' : 'Save Payment' ?>
                    </button>
                    <?php if ($editPayment): ?>
                        <a href="payments.php" class="btn btn-outline-secondary btn-sm">Cancel Edit</a>
                    <?php else: ?>
                        <button type="button" id="paymentsQuickQrBtn" class="btn btn-outline-primary btn-sm" <?= $pdo === null || empty($customers) ? 'disabled' : '' ?>>
                            <i class="bi bi-qr-code me-1"></i>Generate Payment Link &amp; QR
                        </button>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="agro-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1"><?= $editAdvance ? 'Edit Advance #' . (int) $editAdvance['id'] : 'Record Advance (अलग Advance खाता)' ?></h2>
            <div class="small text-muted mb-3">काम से पहले मिला Advance अलग से track होता है।</div>
            <form method="post" action="payments.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editAdvance ? 'update_advance' : 'record_advance' ?>">
                <?php if ($editAdvance): ?>
                    <input type="hidden" name="advance_id" value="<?= (int) $editAdvance['id'] ?>">
                <?php endif; ?>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Customer *</label>
                    <select name="customer_id" class="form-select form-select-sm" required>
                        <option value="">Select Customer</option>
                        <?php $selAdvCust = (int) ($editAdvance['customer_id'] ?? $prefillCustomerId); ?>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $selAdvCust ? 'selected' : '' ?>>
                                <?= e((string) $c['name']) ?> (Adv: <?= format_inr((float) $c['advance_balance']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Date *</label>
                        <input type="date" name="advance_date" class="form-control form-control-sm" value="<?= e((string) ($editAdvance['advance_date'] ?? date('Y-m-d'))) ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Advance (₹) *</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm agro-num" value="<?= e((string) ($editAdvance['amount'] ?? '')) ?>" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Note</label>
                    <input type="text" name="note" class="form-control form-control-sm" value="<?= e((string) ($editAdvance['note'] ?? '')) ?>" placeholder="जैसे: रबी सीजन एडवांस">
                </div>
                <div class="d-grid gap-2">
                    <button type="submit" class="btn btn-primary btn-sm w-100" <?= $pdo === null || empty($customers) ? 'disabled' : '' ?>>
                        <i class="bi bi-piggy-bank me-1"></i><?= $editAdvance ? 'Update Advance' : 'Save Advance' ?>
                    </button>
                    <?php if ($editAdvance): ?>
                        <a href="payments.php" class="btn btn-outline-secondary btn-sm">Cancel Edit</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="agro-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1">Adjust Advance to Due</h2>
            <div class="small text-muted mb-3">ग्राहक के उपलब्ध Advance को बकाया (Due) में समायोजित करें।</div>
            <form method="post" action="payments.php" id="adjustAdvanceForm">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="adjust_advance">
                <div class="mb-2">
                    <label class="form-label small fw-semibold" for="adjustAdvanceCustomerSelect">
                        Customer (with Advance &amp; Due) *
                        <span class="badge bg-primary-subtle text-primary ms-1"><?= count($adjustEligibleCustomers) ?> ready</span>
                    </label>
                    <select name="customer_id" id="adjustAdvanceCustomerSelect" class="form-select form-select-sm" required>
                        <option value="">
                            <?= empty($adjustEligibleCustomers) ? 'No customer has both Advance & Due yet' : 'Select Customer to Adjust' ?>
                        </option>
                        <?php if (!empty($adjustEligibleCustomers)): ?>
                            <optgroup label="Ready to Adjust (Advance &amp; Due &gt; ₹0)">
                                <?php foreach ($adjustEligibleCustomers as $c): ?>
                                    <?php
                                    $cAdv = (float) $c['advance_balance'];
                                    $cDue = (float) $c['due_amount'];
                                    $cMax = round(min($cAdv, $cDue), 2);
                                    $isSelected = ($prefillCustomerId > 0 && (int) $c['id'] === $prefillCustomerId)
                                        || ($prefillCustomerId === 0 && count($adjustEligibleCustomers) === 1);
                                    ?>
                                    <option value="<?= (int) $c['id'] ?>"
                                            data-name="<?= e((string) $c['name']) ?>"
                                            data-adv="<?= e((string) $cAdv) ?>"
                                            data-due="<?= e((string) $cDue) ?>"
                                            data-max="<?= e((string) $cMax) ?>"
                                            <?= $isSelected ? 'selected' : '' ?>>
                                        <?= e((string) $c['name']) ?> (Adv: <?= format_inr($cAdv) ?> / Due: <?= format_inr($cDue) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if (!empty($advanceOnlyCustomers)): ?>
                            <optgroup label="Advance Available Only (Due ₹0 — Add Work first)">
                                <?php foreach ($advanceOnlyCustomers as $c): ?>
                                    <option value="" disabled>
                                        <?= e((string) $c['name']) ?> (Adv: <?= format_inr((float) $c['advance_balance']) ?> · Due: ₹0)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                        <?php if (!empty($dueOnlyCustomers)): ?>
                            <optgroup label="Due Pending Only (No Advance recorded)">
                                <?php foreach ($dueOnlyCustomers as $c): ?>
                                    <option value="" disabled>
                                        <?= e((string) $c['name']) ?> (Due: <?= format_inr((float) $c['due_amount']) ?> · Adv: ₹0)
                                    </option>
                                <?php endforeach; ?>
                            </optgroup>
                        <?php endif; ?>
                    </select>
                    <div id="adjustAdvanceInfo" class="small text-muted mt-1" style="font-size: 0.76rem;">
                        <?php if (empty($adjustEligibleCustomers)): ?>
                            Adjust करने के लिए ग्राहक के पास Advance (&gt; ₹0) और Due (&gt; ₹0) दोनों होने चाहिए।
                            (अभी <?= count($advanceOnlyCustomers) ?> के पास Advance व <?= count($dueOnlyCustomers) ?> पर Due है)
                        <?php else: ?>
                            ऊपर से ग्राहक चुनें — अधिकतम adjust राशि अपने-आप भर जाएगी।
                        <?php endif; ?>
                    </div>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="adjust_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Adjust Amount (₹) *</label>
                        <input type="number" step="0.01" min="1" name="amount" id="adjustAdvanceAmountInput" class="form-control form-control-sm agro-num" required>
                    </div>
                </div>
                <button type="submit" id="adjustAdvanceSubmitBtn" class="btn btn-outline-primary btn-sm w-100" <?= $pdo === null || empty($adjustEligibleCustomers) ? 'disabled' : '' ?>>
                    <i class="bi bi-arrow-left-right me-1"></i>Adjust Advance into Due
                </button>
            </form>
        </div>
    </div>
</div>

<div class="agro-card p-3 p-md-4 mb-4" id="payment-links">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <div>
            <h2 class="h6 fw-bold mb-0">Generated UPI Payment Links &amp; QR Requests (<?= count($paymentLinks) ?>)</h2>
            <div class="small text-muted">WhatsApp या QR के जरिए ग्राहक से ऑनलाइन UPI भुगतान लें।</div>
        </div>
        <a href="settings.php#upi-settings" class="btn btn-outline-secondary btn-sm"><i class="bi bi-gear me-1"></i>UPI Settings</a>
    </div>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
            <tr>
                <th>Created</th>
                <th>Customer</th>
                <th>UPI ID &amp; Note</th>
                <th class="text-end">Amount</th>
                <th>Status</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($paymentLinks)): ?>
                <tr><td colspan="6" class="text-center text-muted py-3">अभी कोई Payment Link / QR नहीं बनाया गया है।</td></tr>
            <?php else: ?>
                <?php foreach ($paymentLinks as $pl): ?>
                    <tr>
                        <td class="text-muted text-nowrap"><?= e(substr((string) $pl['created_at'], 0, 16)) ?></td>
                        <td class="fw-semibold"><?= e((string) $pl['customer_name']) ?></td>
                        <td>
                            <code><?= e((string) $pl['upi_id']) ?></code>
                            <?php if (!empty($pl['note'])): ?>
                                <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $pl['note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end fw-bold agro-num"><?= format_inr((float) $pl['amount']) ?></td>
                        <td>
                            <?php if ($pl['status'] === 'paid'): ?>
                                <span class="badge bg-success-subtle text-success">Paid</span>
                            <?php elseif ($pl['status'] === 'cancelled'): ?>
                                <span class="badge bg-secondary-subtle text-secondary">Cancelled</span>
                            <?php else: ?>
                                <span class="badge bg-warning-subtle text-warning-emphasis">Active</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <button type="button"
                                    class="btn btn-outline-primary btn-sm py-0 px-2"
                                    data-agro-qr-btn
                                    data-existing-id="<?= (int) $pl['id'] ?>"
                                    data-customer-name="<?= e((string) $pl['customer_name']) ?>"
                                    data-amount="<?= e((string) $pl['amount']) ?>"
                                    data-upi-id="<?= e((string) $pl['upi_id']) ?>"
                                    data-note="<?= e((string) ($pl['note'] ?? '')) ?>"
                                    data-status="<?= e((string) $pl['status']) ?>"
                                    data-existing-upi-uri="<?= e((string) $pl['upi_uri']) ?>"
                                    data-existing-pay-url="<?= e((string) $pl['pay_url']) ?>"
                                    data-existing-wa-url="<?= e((string) $pl['whatsapp_url']) ?>">
                                <i class="bi bi-qr-code me-1"></i>QR / Link
                            </button>
                            <?php if ($pl['status'] === 'active'): ?>
                                <form method="post"
                                      action="payments.php"
                                      class="d-inline"
                                      data-swal-icon="question"
                                      data-swal-color="#15803d"
                                      data-swal-title="Mark UPI Payment Received?"
                                      data-swal-confirm="क्या इस Payment Link पर <?= e(format_inr((float) $pl['amount'])) ?> प्राप्त हो गया है?"
                                      data-swal-confirm-btn="हाँ, Paid चिह्नित करें">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="mark_link_paid">
                                    <input type="hidden" name="link_id" value="<?= (int) $pl['id'] ?>">
                                    <button type="submit" class="btn btn-success btn-sm py-0 px-2">Mark Paid</button>
                                </form>
                                <form method="post"
                                      action="payments.php"
                                      class="d-inline"
                                      data-swal-title="Cancel Payment Link?"
                                      data-swal-confirm="क्या आप इस Payment Link को रद्द करना चाहते हैं?"
                                      data-swal-confirm-btn="हाँ, Cancel करें">
                                    <?= csrf_field() ?>
                                    <input type="hidden" name="action" value="cancel_link">
                                    <input type="hidden" name="link_id" value="<?= (int) $pl['id'] ?>">
                                    <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-x-lg"></i></button>
                                </form>
                            <?php endif; ?>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-7">
        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">Payment Ledger (Spot &amp; Recovery)</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Type / Mode</th>
                        <th class="text-end">Amount</th>
                        <th class="text-end">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($payments)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">कोई भुगतान रिकॉर्ड नहीं मिला।</td></tr>
                    <?php else: ?>
                        <?php foreach ($payments as $p): ?>
                            <tr>
                                <td class="text-muted text-nowrap"><?= e((string) $p['payment_date']) ?></td>
                                <td>
                                    <a href="customers.php?view=<?= (int) $p['customer_id'] ?>" class="fw-semibold text-decoration-none text-dark">
                                        <?= e((string) $p['customer_name']) ?>
                                    </a>
                                    <?php if (!empty($p['note'])): ?>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $p['note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-light text-dark border text-uppercase"><?= e((string) $p['payment_mode']) ?></span>
                                    <?php if ($p['work_record_id'] !== null): ?>
                                        <span class="badge bg-info-subtle text-info-emphasis">Spot</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-success fw-semibold agro-num"><?= format_inr((float) $p['amount']) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ($p['work_record_id'] === null): ?>
                                        <a href="payments.php?edit_payment=<?= (int) $p['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Edit Payment"><i class="bi bi-pencil"></i></a>
                                        <form method="post"
                                              action="payments.php"
                                              class="d-inline"
                                              data-swal-title="Delete Recovery Payment?"
                                              data-swal-confirm="क्या आप इस भुगतान रिकॉर्ड को हटाना चाहते हैं?"
                                              data-swal-confirm-btn="हाँ, हटाएं">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_payment">
                                            <input type="hidden" name="payment_id" value="<?= (int) $p['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2"><i class="bi bi-trash"></i></button>
                                        </form>
                                    <?php else: ?>
                                        <a href="work.php?edit=<?= (int) $p['work_record_id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Edit Work</a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-5">
        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">Advance Ledger (Separate Balance)</h2>
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Customer</th>
                        <th class="text-end">Received</th>
                        <th class="text-end">Remaining</th>
                        <th class="text-end">Action</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($advances)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-4">कोई Advance रिकॉर्ड नहीं मिला।</td></tr>
                    <?php else: ?>
                        <?php foreach ($advances as $a): ?>
                            <tr>
                                <td class="text-muted text-nowrap"><?= e((string) $a['advance_date']) ?></td>
                                <td>
                                    <a href="customers.php?view=<?= (int) $a['customer_id'] ?>" class="fw-semibold text-decoration-none text-dark">
                                        <?= e((string) $a['customer_name']) ?>
                                    </a>
                                    <?php if (!empty($a['note'])): ?>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $a['note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end agro-num"><?= format_inr((float) $a['amount']) ?></td>
                                <td class="text-end fw-semibold text-primary agro-num"><?= format_inr((float) $a['remaining']) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ((float) $a['adjusted_amount'] <= 0): ?>
                                        <a href="payments.php?edit_advance=<?= (int) $a['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Edit Advance"><i class="bi bi-pencil"></i></a>
                                        <form method="post"
                                              action="payments.php"
                                              class="d-inline"
                                              data-swal-title="Delete Advance Entry?"
                                              data-swal-confirm="क्या आप इस Advance रिकॉर्ड को हटाना चाहते हैं?"
                                              data-swal-confirm-btn="हाँ, हटाएं">
                                            <?= csrf_field() ?>
                                            <input type="hidden" name="action" value="delete_advance">
                                            <input type="hidden" name="advance_id" value="<?= (int) $a['id'] ?>">
                                            <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Advance"><i class="bi bi-trash"></i></button>
                                        </form>
                                    <?php else: ?>
                                        <span class="badge bg-info-subtle text-info-emphasis">Adjusted</span>
                                    <?php endif; ?>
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

<script>
document.addEventListener('DOMContentLoaded', () => {
    const btn = document.getElementById('paymentsQuickQrBtn');
    const sel = document.getElementById('paymentCustomerSelect');
    const amt = document.getElementById('paymentAmountInput');
    const note = document.getElementById('paymentNoteInput');

    if (sel && amt) {
        const syncPayDefault = () => {
            const opt = sel.options[sel.selectedIndex];
            const dueVal = opt && opt.value ? Number(opt.dataset.due || 0) : 0;
            if (dueVal > 0 && (!amt.value || Number(amt.value) <= 0)) {
                amt.value = dueVal % 1 === 0 ? String(dueVal) : dueVal.toFixed(2);
            }
        };
        sel.addEventListener('change', () => {
            const opt = sel.options[sel.selectedIndex];
            const dueVal = opt && opt.value ? Number(opt.dataset.due || 0) : 0;
            if (dueVal > 0) {
                amt.value = dueVal % 1 === 0 ? String(dueVal) : dueVal.toFixed(2);
            }
        });
        syncPayDefault();
    }

    if (btn && sel) {
        btn.addEventListener('click', () => {
            const opt = sel.options[sel.selectedIndex];
            if (!opt || !opt.value) {
                window.AgroSwal && window.AgroSwal.alert('warning', 'Customer चुनें', 'Payment Link / QR बनाने के लिए पहले Customer चुनें।');
                return;
            }
            const chosenAmt = Number(amt && amt.value) > 0 ? amt.value : (opt.dataset.due || '0');
            // Delegate to global QR button handler via temporary trigger
            const temp = document.createElement('button');
            temp.type = 'button';
            temp.style.display = 'none';
            temp.dataset.agroQrBtn = '1';
            temp.dataset.customerId = opt.value;
            temp.dataset.customerName = opt.dataset.name || 'Customer';
            temp.dataset.customerPhone = opt.dataset.phone || '';
            temp.dataset.amount = chosenAmt;
            temp.dataset.note = (note && note.value.trim()) ? note.value.trim() : ('Payment - ' + (opt.dataset.name || ''));
            document.body.appendChild(temp);
            temp.click();
            temp.remove();
        });
    }

    const adjForm = document.getElementById('adjustAdvanceForm');
    const adjSel = document.getElementById('adjustAdvanceCustomerSelect');
    const adjAmt = document.getElementById('adjustAdvanceAmountInput');
    const adjInfo = document.getElementById('adjustAdvanceInfo');
    const adjBtn = document.getElementById('adjustAdvanceSubmitBtn');

    if (adjSel && adjAmt) {
        const updateAdjustState = () => {
            const opt = adjSel.options[adjSel.selectedIndex];
            if (!opt || !opt.value) {
                adjAmt.removeAttribute('max');
                return;
            }
            const adv = Number(opt.dataset.adv || 0);
            const due = Number(opt.dataset.due || 0);
            const maxAdj = Math.round(Math.min(adv, due) * 100) / 100;
            if (maxAdj > 0) {
                adjAmt.max = String(maxAdj);
                adjAmt.value = maxAdj % 1 === 0 ? String(maxAdj) : maxAdj.toFixed(2);
                if (adjInfo) {
                    adjInfo.innerHTML = 'उपलब्ध Advance: <strong class="text-primary">₹' + adv.toLocaleString('en-IN')
                        + '</strong> · Due: <strong class="text-danger">₹' + due.toLocaleString('en-IN')
                        + '</strong> · Max Adjust: <strong class="text-success">₹' + maxAdj.toLocaleString('en-IN') + '</strong>';
                }
            }
            if (adjBtn) {
                adjBtn.disabled = false;
            }
        };
        adjSel.addEventListener('change', updateAdjustState);
        updateAdjustState();
    }

    if (adjForm && adjSel && adjAmt) {
        adjForm.addEventListener('submit', (event) => {
            const opt = adjSel.options[adjSel.selectedIndex];
            if (!opt || !opt.value) {
                event.preventDefault();
                window.AgroSwal && window.AgroSwal.alert('warning', 'Eligible Customer चुनें', 'Adjust करने के लिए ऐसा ग्राहक चुनें जिसके खाते में Advance और Due दोनों ₹0 से अधिक हों।');
                return;
            }
            const maxAdj = Number(opt.dataset.max || 0);
            const chosen = Number(adjAmt.value || 0);
            if (chosen <= 0 || (maxAdj > 0 && chosen > maxAdj)) {
                event.preventDefault();
                window.AgroSwal && window.AgroSwal.alert('warning', 'अमान्य राशि', 'कृपया ₹1 से ₹' + maxAdj.toLocaleString('en-IN') + ' के बीच राशि दर्ज करें।');
            }
        });
    }
});
</script>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
