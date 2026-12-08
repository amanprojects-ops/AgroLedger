<?php
/**
 * AgroLedger - Daily Work History, Filters, Payment QR, Edit & Delete (Phase 3/8)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/land_measurement.php';
require_once __DIR__ . '/includes/services/customer_service.php';
require_once __DIR__ . '/includes/services/work_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$pageTitle = 'Work History';
$activePage = 'work_history';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: work_history.php');
        exit;
    }

    if (($_POST['action'] ?? '') === 'delete') {
        $wid = (int) ($_POST['work_id'] ?? 0);
        $res = work_delete($pdo, $businessId, $wid);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'काम हटाया गया और ग्राहक हिसाब अपडेट किया गया।' : (string) $res['error']);
    }
    header('Location: work_history.php');
    exit;
}

$filters = [
    'customer_id' => (int) ($_GET['customer_id'] ?? 0),
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
    'status' => trim((string) ($_GET['status'] ?? '')),
    'category' => trim((string) ($_GET['category'] ?? '')),
];

$customers = $pdo !== null ? customer_list_with_hisab($pdo, $businessId) : [];
$works = $pdo !== null ? work_list($pdo, $businessId, $filters) : [];
$categories = work_category_catalog();

$qrWorkId = (int) ($_GET['qr_work_id'] ?? 0);
$qrWork = ($pdo !== null && $qrWorkId > 0) ? work_find($pdo, $businessId, $qrWorkId) : null;

$sumExpected = 0.0;
$sumPaid = 0.0;
$sumDue = 0.0;
foreach ($works as $w) {
    $sumExpected += $w['expected_amount'];
    $sumPaid += $w['paid_amount'];
    $sumDue += $w['due_amount'];
}

require __DIR__ . '/includes/layout_header.php';
?>

<?php if ($qrWork && (float) $qrWork['due_amount'] > 0): ?>
    <div id="agroAutoQrTrigger"
         data-customer-id="<?= (int) $qrWork['customer_id'] ?>"
         data-customer-name="<?= e((string) $qrWork['customer_name']) ?>"
         data-customer-phone="<?= e((string) ($qrWork['customer_phone'] ?? '')) ?>"
         data-amount="<?= e((string) $qrWork['due_amount']) ?>"
         data-work-id="<?= (int) $qrWork['id'] ?>"
         data-note="<?= e((string) $qrWork['work_summary']) ?>"
         hidden></div>
<?php endif; ?>

<div class="agro-card p-3 p-md-4 mb-3">
    <form method="get" action="work_history.php" class="row g-2 align-items-end">
        <div class="col-12 col-md-3">
            <label class="form-label small fw-semibold mb-1">Customer</label>
            <select name="customer_id" class="form-select form-select-sm">
                <option value="0">All Customers</option>
                <?php foreach ($customers as $c): ?>
                    <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $filters['customer_id'] ? 'selected' : '' ?>>
                        <?= e((string) $c['name']) ?>
                    </option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">Work Type</label>
            <select name="category" class="form-select form-select-sm">
                <option value="">All Types</option>
                <?php foreach ($categories as $catKey => $catMeta): ?>
                    <option value="<?= e($catKey) ?>" <?= $filters['category'] === $catKey ? 'selected' : '' ?>><?= e($catMeta['short']) ?></option>
                <?php endforeach; ?>
            </select>
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">From Date</label>
            <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
        </div>
        <div class="col-6 col-md-2">
            <label class="form-label small fw-semibold mb-1">To Date</label>
            <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
        </div>
        <div class="col-6 col-md-1">
            <label class="form-label small fw-semibold mb-1">Status</label>
            <select name="status" class="form-select form-select-sm">
                <option value="">All</option>
                <option value="due" <?= $filters['status'] === 'due' ? 'selected' : '' ?>>Due</option>
                <option value="settled" <?= $filters['status'] === 'settled' ? 'selected' : '' ?>>Settled</option>
            </select>
        </div>
        <div class="col-12 col-md-2 d-flex gap-2">
            <button type="submit" class="btn btn-outline-secondary btn-sm flex-grow-1">Filter</button>
            <a href="work.php" class="btn btn-success btn-sm"><i class="bi bi-plus-lg"></i></a>
        </div>
    </form>
</div>

<div class="agro-card p-3 p-md-4">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <h2 class="h6 fw-bold mb-0">Work Records (<?= count($works) ?>)</h2>
        <div class="d-flex flex-wrap gap-3 small">
            <span>Total: <strong class="agro-num"><?= format_inr($sumExpected) ?></strong></span>
            <span>Paid: <strong class="text-success agro-num"><?= format_inr($sumPaid) ?></strong></span>
            <span>Due: <strong class="text-danger agro-num"><?= format_inr($sumDue) ?></strong></span>
        </div>
    </div>

    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
            <tr>
                <th>Date</th>
                <th>Customer</th>
                <th>Work Type</th>
                <th class="text-end">Area / Qty</th>
                <th class="text-end">Expected</th>
                <th class="text-end">Paid</th>
                <th class="text-end">Due</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($works)): ?>
                <tr>
                    <td colspan="8" class="text-center text-muted py-4">
                        <?= $pdo === null ? 'MySQL connect होने पर यहाँ काम का इतिहास दिखेगा।' : 'कोई work record नहीं मिला।' ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($works as $w): ?>
                    <tr>
                        <td class="text-nowrap text-muted"><?= e((string) $w['work_date']) ?></td>
                        <td>
                            <a href="customers.php?view=<?= (int) $w['customer_id'] ?>" class="fw-semibold text-decoration-none text-dark">
                                <?= e((string) $w['customer_name']) ?>
                            </a>
                            <?php if (!empty($w['plot_label'])): ?>
                                <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $w['plot_label']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td>
                            <span class="badge bg-light text-secondary border me-1 text-capitalize"><?= e((string) ($w['work_category'] ?? 'land')) ?></span>
                            <?= e((string) $w['work_summary']) ?>
                            <?php if (!empty($w['note'])): ?>
                                <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $w['note']) ?></div>
                            <?php endif; ?>
                        </td>
                        <td class="text-end agro-num text-nowrap">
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
                        <td class="text-end agro-num">
                            <?php if ($w['due_amount'] > 0): ?>
                                <span class="badge bg-danger-subtle text-danger"><?= format_inr((float) $w['due_amount']) ?></span>
                            <?php else: ?>
                                <span class="badge bg-success-subtle text-success">Settled</span>
                            <?php endif; ?>
                        </td>
                        <td class="text-end text-nowrap">
                            <?php if ((float) $w['due_amount'] > 0): ?>
                                <button type="button"
                                        class="btn btn-outline-primary btn-sm py-0 px-2"
                                        title="Generate Payment Link &amp; QR"
                                        data-agro-qr-btn
                                        data-customer-id="<?= (int) $w['customer_id'] ?>"
                                        data-customer-name="<?= e((string) $w['customer_name']) ?>"
                                        data-customer-phone="<?= e((string) ($w['customer_phone'] ?? '')) ?>"
                                        data-amount="<?= e((string) $w['due_amount']) ?>"
                                        data-work-id="<?= (int) $w['id'] ?>"
                                        data-note="<?= e((string) $w['work_summary']) ?>">
                                    <i class="bi bi-qr-code"></i>
                                </button>
                            <?php endif; ?>
                            <a href="work.php?edit=<?= (int) $w['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2" title="Edit"><i class="bi bi-pencil"></i></a>
                            <form method="post"
                                  action="work_history.php"
                                  class="d-inline"
                                  data-swal-title="Delete Work Record?"
                                  data-swal-confirm="यह काम हटाने पर ग्राहक का हिसाब अपने आप अपडेट हो जाएगा। क्या आप जारी रखना चाहते हैं?"
                                  data-swal-confirm-btn="हाँ, हटाएं">
                                <?= csrf_field() ?>
                                <input type="hidden" name="action" value="delete">
                                <input type="hidden" name="work_id" value="<?= (int) $w['id'] ?>">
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

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
