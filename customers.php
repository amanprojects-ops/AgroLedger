<?php
/**
 * AgroLedger - Customers & Hisab Management with Direct Settle & UPI QR (Phase 3/8)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/customer_service.php';
require_once __DIR__ . '/includes/services/work_service.php';
require_once __DIR__ . '/includes/services/payment_service.php';
require_once __DIR__ . '/includes/services/payment_link_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$authUser = auth_user();
$userId = $authUser && !empty($authUser['id']) ? (int) $authUser['id'] : null;
$pageTitle = 'Customers & Hisab';
$activePage = 'customers';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired. कृपया दोबारा प्रयास करें।');
        header('Location: customers.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    $returnTo = trim((string) ($_POST['return_to'] ?? ''));

    if ($action === 'create') {
        $res = customer_create($pdo, $businessId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया ग्राहक जोड़ा गया।' : (string) $res['error']);
    } elseif ($action === 'update') {
        $cid = (int) ($_POST['customer_id'] ?? 0);
        $res = customer_update($pdo, $businessId, $cid, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'ग्राहक विवरण अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete') {
        $cid = (int) ($_POST['customer_id'] ?? 0);
        $res = customer_delete($pdo, $businessId, $cid);
        $msg = $res['ok']
            ? ($res['archived'] ? 'काम का रिकॉर्ड होने के कारण ग्राहक archive किया गया।' : 'ग्राहक हटाया गया।')
            : (string) $res['error'];
        flash_set($res['ok'] ? 'success' : 'danger', $msg);
    } elseif ($action === 'settle_due') {
        $cid = (int) ($_POST['customer_id'] ?? 0);
        $res = payment_settle_customer_due($pdo, $businessId, $cid, [
            'payment_date' => (string) ($_POST['payment_date'] ?? date('Y-m-d')),
            'payment_mode' => (string) ($_POST['payment_mode'] ?? 'cash'),
            'use_advance' => !empty($_POST['use_advance']),
            'settle_amount' => $_POST['settle_amount'] ?? null,
            'note' => (string) ($_POST['note'] ?? ''),
            'user_id' => $userId,
        ]);
        if ($res['ok']) {
            $msg = 'हिसाब चुकता (Settled)! कुल ' . format_inr($res['settled_amount']) . ' समायोजित हुए।';
            flash_set('success', $msg);
        } else {
            flash_set('danger', (string) $res['error']);
        }
        $safeRedirect = ($returnTo !== '' && preg_match('/^customers\.php(\?view=\d+)?$/', $returnTo))
            ? $returnTo
            : 'customers.php';
        header('Location: ' . $safeRedirect);
        exit;
    }

    header('Location: customers.php');
    exit;
}

$search = trim((string) ($_GET['q'] ?? ''));
$viewId = (int) ($_GET['view'] ?? 0);
$editId = (int) ($_GET['edit'] ?? 0);

$customers = [];
$selectedCustomer = null;
$customerWorks = [];
$customerPayments = [];
$customerAdvances = [];
$editCustomer = null;

if ($pdo !== null) {
    $customers = customer_list_with_hisab($pdo, $businessId, $search);
    if ($viewId > 0) {
        $selectedCustomer = customer_find($pdo, $businessId, $viewId);
        if ($selectedCustomer !== null) {
            $customerWorks = work_list($pdo, $businessId, ['customer_id' => $viewId]);
            $customerPayments = payment_list($pdo, $businessId, ['customer_id' => $viewId]);
            $customerAdvances = advance_list($pdo, $businessId, $viewId);
        }
    }
    if ($editId > 0) {
        $editCustomer = customer_find($pdo, $businessId, $editId);
    }
}

require __DIR__ . '/includes/layout_header.php';
?>

<?php if ($pdo === null): ?>
    <div class="agro-card p-3 mb-3 bg-warning-subtle border-warning-subtle text-warning-emphasis small">
        <i class="bi bi-database-exclamation me-1"></i>MySQL offline है। Customer &amp; Hisab save करने के लिए XAMPP MySQL चालू करके <a href="install/index.php" class="fw-semibold text-dark">Setup Wizard</a> या <code>php database/install.php</code> चलाएं।
    </div>
<?php endif; ?>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">
                <?= $editCustomer ? 'Edit Customer' : 'Add New Customer' ?>
            </h2>
            <form method="post" action="customers.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editCustomer ? 'update' : 'create' ?>">
                <?php if ($editCustomer): ?>
                    <input type="hidden" name="customer_id" value="<?= (int) $editCustomer['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Customer Name *</label>
                    <input type="text" name="name" class="form-control form-control-sm" value="<?= e((string) ($editCustomer['name'] ?? '')) ?>" placeholder="जैसे: सुरेश मंडल" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Mobile Number</label>
                    <input type="text" name="phone" class="form-control form-control-sm" value="<?= e((string) ($editCustomer['phone'] ?? '')) ?>" placeholder="10-digit mobile">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Village / Area</label>
                    <input type="text" name="village" class="form-control form-control-sm" value="<?= e((string) ($editCustomer['village'] ?? '')) ?>" placeholder="गांव / पंचायत">
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Notes</label>
                    <textarea name="notes" rows="2" class="form-control form-control-sm" placeholder="Optional note"><?= e((string) ($editCustomer['notes'] ?? '')) ?></textarea>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-success btn-sm flex-grow-1" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i><?= $editCustomer ? 'Update Customer' : 'Save Customer' ?>
                    </button>
                    <?php if ($editCustomer): ?>
                        <a href="customers.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <?php if ($selectedCustomer): ?>
            <div class="agro-card p-3 p-md-4 mb-3">
                <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                    <div>
                        <h2 class="h6 fw-bold mb-0"><?= e((string) $selectedCustomer['name']) ?> — Customer Hisab</h2>
                        <div class="small text-muted">
                            <?= e((string) ($selectedCustomer['village'] ?? '—')) ?> · <?= e((string) ($selectedCustomer['phone'] ?? 'No phone')) ?>
                        </div>
                    </div>
                    <div class="d-flex flex-wrap gap-2">
                        <?php if ((float) $selectedCustomer['due_amount'] > 0): ?>
                            <button type="button"
                                    class="btn btn-success btn-sm"
                                    data-agro-settle-btn
                                    data-customer-id="<?= (int) $selectedCustomer['id'] ?>"
                                    data-customer-name="<?= e((string) $selectedCustomer['name']) ?>"
                                    data-customer-phone="<?= e((string) ($selectedCustomer['phone'] ?? '')) ?>"
                                    data-total-work="<?= e((string) $selectedCustomer['total_work']) ?>"
                                    data-total-paid="<?= e((string) $selectedCustomer['total_paid']) ?>"
                                    data-due="<?= e((string) $selectedCustomer['due_amount']) ?>"
                                    data-advance="<?= e((string) $selectedCustomer['advance_balance']) ?>"
                                    data-action-url="customers.php"
                                    data-return-url="customers.php?view=<?= (int) $selectedCustomer['id'] ?>">
                                <i class="bi bi-check2-all me-1"></i>Direct Settle (<?= format_inr((float) $selectedCustomer['due_amount']) ?>)
                            </button>
                            <button type="button"
                                    class="btn btn-outline-primary btn-sm"
                                    data-agro-qr-btn
                                    data-customer-id="<?= (int) $selectedCustomer['id'] ?>"
                                    data-customer-name="<?= e((string) $selectedCustomer['name']) ?>"
                                    data-customer-phone="<?= e((string) ($selectedCustomer['phone'] ?? '')) ?>"
                                    data-amount="<?= e((string) $selectedCustomer['due_amount']) ?>"
                                    data-note="Hisab Settlement - <?= e((string) $selectedCustomer['name']) ?>">
                                <i class="bi bi-qr-code me-1"></i>Payment Link / QR
                            </button>
                        <?php endif; ?>
                        <a href="work.php?customer_id=<?= (int) $selectedCustomer['id'] ?>" class="btn btn-outline-success btn-sm">
                            <i class="bi bi-plus-lg me-1"></i>Add Work
                        </a>
                        <a href="customers.php" class="btn btn-outline-secondary btn-sm">All Customers</a>
                    </div>
                </div>

                <div class="row g-2 mb-3">
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-light border">
                            <div class="small text-muted">Total Work</div>
                            <div class="fw-bold agro-num"><?= format_inr((float) $selectedCustomer['total_work']) ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-light border">
                            <div class="small text-muted">Paid Amount</div>
                            <div class="fw-bold text-success agro-num"><?= format_inr((float) $selectedCustomer['total_paid']) ?></div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-light border">
                            <div class="small text-muted">Due Balance</div>
                            <div class="fw-bold <?= (float) $selectedCustomer['due_amount'] > 0 ? 'text-danger' : 'text-success' ?> agro-num">
                                <?= (float) $selectedCustomer['due_amount'] > 0 ? format_inr((float) $selectedCustomer['due_amount']) : '₹0 (Clear)' ?>
                            </div>
                        </div>
                    </div>
                    <div class="col-6 col-md-3">
                        <div class="p-2 rounded bg-light border">
                            <div class="small text-muted">Advance</div>
                            <div class="fw-bold text-primary agro-num"><?= format_inr((float) $selectedCustomer['advance_balance']) ?></div>
                        </div>
                    </div>
                </div>

                <h3 class="small fw-bold text-muted text-uppercase mb-2">Work Records</h3>
                <div class="table-responsive mb-3">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Work Type</th>
                            <th class="text-end">Qty / Area</th>
                            <th class="text-end">Expected</th>
                            <th class="text-end">Paid</th>
                            <th class="text-end">Due</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($customerWorks)): ?>
                            <tr><td colspan="6" class="text-center text-muted py-3">इस ग्राहक का अभी कोई काम दर्ज नहीं है।</td></tr>
                        <?php else: ?>
                            <?php foreach ($customerWorks as $w): ?>
                                <tr>
                                    <td class="text-nowrap"><?= e((string) $w['work_date']) ?></td>
                                    <td>
                                        <span class="badge bg-light text-dark border me-1 text-capitalize"><?= e((string) ($w['work_category'] ?? 'land')) ?></span>
                                        <?= e((string) $w['work_summary']) ?>
                                    </td>
                                    <td class="text-end agro-num">
                                        <?php if ((float) $w['total_katha'] > 0): ?>
                                            <?= e((string) $w['total_katha']) ?> कट्ठा
                                        <?php elseif ((float) ($w['quantity'] ?? 0) > 0): ?>
                                            <?= e((string) $w['quantity']) ?> <?= e((string) ($w['unit_label'] ?? '')) ?>
                                        <?php else: ?>
                                            Fixed
                                        <?php endif; ?>
                                    </td>
                                    <td class="text-end agro-num"><?= format_inr((float) $w['expected_amount']) ?></td>
                                    <td class="text-end text-success agro-num"><?= format_inr((float) $w['paid_amount']) ?></td>
                                    <td class="text-end text-danger agro-num"><?= format_inr((float) $w['due_amount']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <h3 class="small fw-bold text-muted text-uppercase mb-2">Payments &amp; Settlement Ledger</h3>
                <div class="table-responsive">
                    <table class="table table-sm table-hover align-middle mb-0 small">
                        <thead class="table-light">
                        <tr>
                            <th>Date</th>
                            <th>Mode / Type</th>
                            <th>Note</th>
                            <th class="text-end">Amount</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (empty($customerPayments)): ?>
                            <tr><td colspan="4" class="text-center text-muted py-2">कोई भुगतान या Settlement रिकॉर्ड नहीं है।</td></tr>
                        <?php else: ?>
                            <?php foreach ($customerPayments as $cp): ?>
                                <tr>
                                    <td class="text-nowrap text-muted"><?= e((string) $cp['payment_date']) ?></td>
                                    <td>
                                        <span class="badge bg-light text-dark border text-uppercase"><?= e((string) $cp['payment_mode']) ?></span>
                                        <?= $cp['work_record_id'] !== null ? '<span class="badge bg-info-subtle text-info-emphasis">Spot</span>' : '<span class="badge bg-success-subtle text-success">Recovery / Settle</span>' ?>
                                    </td>
                                    <td class="text-muted"><?= e((string) ($cp['note'] ?? '—')) ?></td>
                                    <td class="text-end fw-semibold text-success agro-num"><?= format_inr((float) $cp['amount']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        <?php endif; ?>

        <div class="agro-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <h2 class="h6 fw-bold mb-0">Customer List &amp; Balance Summary</h2>
                <form method="get" action="customers.php" class="d-flex gap-2">
                    <input type="search" name="q" value="<?= e($search) ?>" class="form-control form-control-sm" placeholder="Search name / phone / village">
                    <button type="submit" class="btn btn-outline-secondary btn-sm">Search</button>
                </form>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Customer</th>
                        <th>Village</th>
                        <th class="text-end">Work</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Due</th>
                        <th class="text-end">Advance</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($customers)): ?>
                        <tr>
                            <td colspan="7" class="text-center text-muted py-4">
                                <?= $pdo === null ? 'MySQL connect होने पर यहाँ ग्राहकों की सूची दिखेगी।' : 'कोई ग्राहक नहीं मिला। बाईं ओर से पहला ग्राहक जोड़ें।' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($customers as $c): ?>
                            <tr>
                                <td>
                                    <a href="customers.php?view=<?= (int) $c['id'] ?>" class="fw-semibold text-decoration-none text-dark">
                                        <?= e((string) $c['name']) ?>
                                    </a>
                                    <?php if (!empty($c['phone'])): ?>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $c['phone']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-muted"><?= e((string) ($c['village'] ?? '—')) ?></td>
                                <td class="text-end agro-num"><?= format_inr((float) $c['total_work']) ?></td>
                                <td class="text-end text-success agro-num"><?= format_inr((float) $c['total_paid']) ?></td>
                                <td class="text-end agro-num">
                                    <?php if ($c['due_amount'] > 0): ?>
                                        <span class="badge bg-danger-subtle text-danger"><?= format_inr((float) $c['due_amount']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success">Clear</span>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end text-primary agro-num"><?= format_inr((float) $c['advance_balance']) ?></td>
                                <td class="text-end text-nowrap">
                                    <?php if ((float) $c['due_amount'] > 0): ?>
                                        <button type="button"
                                                class="btn btn-success btn-sm py-0 px-2"
                                                title="Direct Settle Due"
                                                data-agro-settle-btn
                                                data-customer-id="<?= (int) $c['id'] ?>"
                                                data-customer-name="<?= e((string) $c['name']) ?>"
                                                data-customer-phone="<?= e((string) ($c['phone'] ?? '')) ?>"
                                                data-total-work="<?= e((string) $c['total_work']) ?>"
                                                data-total-paid="<?= e((string) $c['total_paid']) ?>"
                                                data-due="<?= e((string) $c['due_amount']) ?>"
                                                data-advance="<?= e((string) $c['advance_balance']) ?>"
                                                data-action-url="customers.php"
                                                data-return-url="customers.php">
                                            <i class="bi bi-check2-all me-1"></i>Settle
                                        </button>
                                        <button type="button"
                                                class="btn btn-outline-primary btn-sm py-0 px-2"
                                                title="Payment Link &amp; QR"
                                                data-agro-qr-btn
                                                data-customer-id="<?= (int) $c['id'] ?>"
                                                data-customer-name="<?= e((string) $c['name']) ?>"
                                                data-customer-phone="<?= e((string) ($c['phone'] ?? '')) ?>"
                                                data-amount="<?= e((string) $c['due_amount']) ?>"
                                                data-note="Hisab Due - <?= e((string) $c['name']) ?>">
                                            <i class="bi bi-qr-code"></i>
                                        </button>
                                    <?php endif; ?>
                                    <a href="customers.php?view=<?= (int) $c['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" title="View Hisab">Hisab</a>
                                    <a href="customers.php?edit=<?= (int) $c['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                                    <form method="post"
                                          action="customers.php"
                                          class="d-inline"
                                          data-swal-title="Delete Customer?"
                                          data-swal-confirm="क्या आप इस ग्राहक को हटाना / archive करना चाहते हैं?"
                                          data-swal-confirm-btn="हाँ, हटाएं">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="customer_id" value="<?= (int) $c['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete"><i class="bi bi-trash"></i></button>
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
