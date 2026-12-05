<?php
/**
 * AgroLedger - Payments, Due Recovery & Separate Advance Management (Phase 4)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/customer_service.php';
require_once __DIR__ . '/includes/services/payment_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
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
    } elseif ($action === 'delete_payment') {
        $res = payment_delete($pdo, $businessId, (int) ($_POST['payment_id'] ?? 0));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Payment हटाया गया।' : (string) $res['error']);
    } elseif ($action === 'record_advance') {
        $res = advance_record($pdo, $businessId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Advance राशि अलग खाते में दर्ज की गई।' : (string) $res['error']);
    } elseif ($action === 'adjust_advance') {
        $res = advance_adjust_against_due(
            $pdo,
            $businessId,
            (int) ($_POST['customer_id'] ?? 0),
            (float) ($_POST['amount'] ?? 0),
            (string) ($_POST['adjust_date'] ?? date('Y-m-d'))
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Advance राशि Due में adjust की गई।' : (string) $res['error']);
    }

    header('Location: payments.php');
    exit;
}

$prefillCustomerId = (int) ($_GET['customer_id'] ?? 0);
$customers = $pdo !== null ? customer_list_with_hisab($pdo, $businessId) : [];
$payments = $pdo !== null ? payment_list($pdo, $businessId, ['limit' => 50]) : [];
$advances = $pdo !== null ? advance_list($pdo, $businessId) : [];

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-12 col-lg-4">
        <div class="agro-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1">Record Normal Payment (बकाया वसूली)</h2>
            <div class="small text-muted mb-3">सामान्य भुगतान और Due recovery यहाँ दर्ज करें।</div>
            <form method="post" action="payments.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_payment">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Customer *</label>
                    <select name="customer_id" class="form-select form-select-sm" required>
                        <option value="">Select Customer</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $prefillCustomerId ? 'selected' : '' ?>>
                                <?= e((string) $c['name']) ?> (Due: <?= format_inr((float) $c['due_amount']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Date *</label>
                        <input type="date" name="payment_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Mode</label>
                        <select name="payment_mode" class="form-select form-select-sm">
                            <option value="cash">Cash</option>
                            <option value="upi">UPI / PhonePe</option>
                            <option value="bank">Bank Transfer</option>
                            <option value="other">Other</option>
                        </select>
                    </div>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Amount (₹) *</label>
                    <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm agro-num" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Note</label>
                    <input type="text" name="note" class="form-control form-control-sm" placeholder="Optional note">
                </div>
                <button type="submit" class="btn btn-success btn-sm w-100" <?= $pdo === null || empty($customers) ? 'disabled' : '' ?>>
                    <i class="bi bi-cash-coin me-1"></i>Save Payment
                </button>
            </form>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="agro-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1">Record Advance (अलग Advance खाता)</h2>
            <div class="small text-muted mb-3">काम से पहले मिला Advance अलग से track होता है।</div>
            <form method="post" action="payments.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="record_advance">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Customer *</label>
                    <select name="customer_id" class="form-select form-select-sm" required>
                        <option value="">Select Customer</option>
                        <?php foreach ($customers as $c): ?>
                            <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $prefillCustomerId ? 'selected' : '' ?>>
                                <?= e((string) $c['name']) ?> (Adv: <?= format_inr((float) $c['advance_balance']) ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-2">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Date *</label>
                        <input type="date" name="advance_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>" required>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Advance (₹) *</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm agro-num" required>
                    </div>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Note</label>
                    <input type="text" name="note" class="form-control form-control-sm" placeholder="जैसे: रबी सीजन एडवांस">
                </div>
                <button type="submit" class="btn btn-primary btn-sm w-100" <?= $pdo === null || empty($customers) ? 'disabled' : '' ?>>
                    <i class="bi bi-piggy-bank me-1"></i>Save Advance
                </button>
            </form>
        </div>
    </div>

    <div class="col-12 col-lg-4">
        <div class="agro-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-1">Adjust Advance to Due</h2>
            <div class="small text-muted mb-3">ग्राहक के उपलब्ध Advance को बकाया (Due) में समायोजित करें।</div>
            <form method="post" action="payments.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="adjust_advance">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Customer (with Advance &amp; Due) *</label>
                    <select name="customer_id" class="form-select form-select-sm" required>
                        <option value="">Select Customer</option>
                        <?php foreach ($customers as $c): ?>
                            <?php if ($c['advance_balance'] > 0 && $c['due_amount'] > 0): ?>
                                <option value="<?= (int) $c['id'] ?>">
                                    <?= e((string) $c['name']) ?> (Adv: <?= format_inr((float) $c['advance_balance']) ?> / Due: <?= format_inr((float) $c['due_amount']) ?>)
                                </option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Date</label>
                        <input type="date" name="adjust_date" class="form-control form-control-sm" value="<?= date('Y-m-d') ?>">
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Adjust Amount (₹) *</label>
                        <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm agro-num" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-outline-primary btn-sm w-100" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-arrow-left-right me-1"></i>Adjust Advance into Due
                </button>
            </form>
        </div>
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
                                <td class="text-end">
                                    <?php if ($p['work_record_id'] === null): ?>
                                        <form method="post" action="payments.php" class="d-inline" onsubmit="return confirm('Delete this recovery payment?');">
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
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($advances)): ?>
                        <tr><td colspan="4" class="text-center text-muted py-4">कोई Advance रिकॉर्ड नहीं मिला।</td></tr>
                    <?php else: ?>
                        <?php foreach ($advances as $a): ?>
                            <tr>
                                <td class="text-muted text-nowrap"><?= e((string) $a['advance_date']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e((string) $a['customer_name']) ?></div>
                                    <?php if (!empty($a['note'])): ?>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $a['note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end agro-num"><?= format_inr((float) $a['amount']) ?></td>
                                <td class="text-end fw-semibold text-primary agro-num"><?= format_inr((float) $a['remaining']) ?></td>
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
