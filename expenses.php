<?php
/**
 * AgroLedger - Expense Management (Tractor, Driver, Other) (Phase 4)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/expense_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$authUser = auth_user();
$userId = $authUser && !empty($authUser['id']) ? (int) $authUser['id'] : null;

$pageTitle = 'Expense Management';
$activePage = 'expenses';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: expenses.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'create') {
        $res = expense_create($pdo, $businessId, $userId, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'खर्च सफलतापूर्वक दर्ज किया गया।' : (string) $res['error']);
    } elseif ($action === 'update') {
        $eid = (int) ($_POST['expense_id'] ?? 0);
        $res = expense_update($pdo, $businessId, $eid, $_POST);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'खर्च अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete') {
        $eid = (int) ($_POST['expense_id'] ?? 0);
        $res = expense_delete($pdo, $businessId, $eid);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'खर्च हटाया गया।' : (string) $res['error']);
    }

    header('Location: expenses.php');
    exit;
}

$filters = [
    'category' => trim((string) ($_GET['category'] ?? '')),
    'date_from' => trim((string) ($_GET['date_from'] ?? '')),
    'date_to' => trim((string) ($_GET['date_to'] ?? '')),
];
$editId = (int) ($_GET['edit'] ?? 0);

$categories = expense_categories();
$expenses = $pdo !== null ? expense_list($pdo, $businessId, $filters) : [];
$summary = $pdo !== null
    ? expense_summary_by_category($pdo, $businessId, $filters['date_from'], $filters['date_to'])
    : ['tractor' => 0.0, 'driver' => 0.0, 'other' => 0.0, 'total' => 0.0];
$editExpense = ($pdo !== null && $editId > 0) ? expense_find($pdo, $businessId, $editId) : null;

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-6 col-md-3">
        <div class="agro-card p-3">
            <div class="small text-muted">Tractor Expenses</div>
            <div class="fs-5 fw-bold text-dark agro-num"><?= format_inr($summary['tractor']) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="agro-card p-3">
            <div class="small text-muted">Driver Expenses</div>
            <div class="fs-5 fw-bold text-dark agro-num"><?= format_inr($summary['driver']) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="agro-card p-3">
            <div class="small text-muted">Other Expenses</div>
            <div class="fs-5 fw-bold text-dark agro-num"><?= format_inr($summary['other']) ?></div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="agro-card p-3 bg-warning-subtle border-warning-subtle">
            <div class="small text-warning-emphasis fw-medium">Total Filtered Expense</div>
            <div class="fs-5 fw-bold text-warning-emphasis agro-num"><?= format_inr($summary['total']) ?></div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-12 col-xl-4">
        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3"><?= $editExpense ? 'Edit Expense' : 'Add Daily Expense' ?></h2>
            <form method="post" action="expenses.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="<?= $editExpense ? 'update' : 'create' ?>">
                <?php if ($editExpense): ?>
                    <input type="hidden" name="expense_id" value="<?= (int) $editExpense['id'] ?>">
                <?php endif; ?>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Date *</label>
                    <input type="date" name="expense_date" class="form-control form-control-sm" value="<?= e((string) ($editExpense['expense_date'] ?? date('Y-m-d'))) ?>" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Category *</label>
                    <select name="category" class="form-select form-select-sm">
                        <?php $selCat = (string) ($editExpense['category'] ?? 'tractor'); ?>
                        <?php foreach ($categories as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= $selCat === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Expense Title *</label>
                    <input type="text" name="title" class="form-control form-control-sm" value="<?= e((string) ($editExpense['title'] ?? '')) ?>" placeholder="जैसे: Diesel 10L / Driver Khuraki" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Amount (₹) *</label>
                    <input type="number" step="0.01" min="1" name="amount" class="form-control form-control-sm agro-num" value="<?= e((string) ($editExpense['amount'] ?? '')) ?>" placeholder="0.00" required>
                </div>

                <div class="mb-3">
                    <label class="form-label small fw-semibold">Note</label>
                    <textarea name="note" rows="2" class="form-control form-control-sm" placeholder="Optional details"><?= e((string) ($editExpense['note'] ?? '')) ?></textarea>
                </div>

                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-success btn-sm flex-grow-1" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i><?= $editExpense ? 'Update Expense' : 'Save Expense' ?>
                    </button>
                    <?php if ($editExpense): ?>
                        <a href="expenses.php" class="btn btn-outline-secondary btn-sm">Cancel</a>
                    <?php endif; ?>
                </div>
            </form>
        </div>
    </div>

    <div class="col-12 col-xl-8">
        <div class="agro-card p-3 p-md-4">
            <form method="get" action="expenses.php" class="row g-2 align-items-end mb-3">
                <div class="col-12 col-md-4">
                    <label class="form-label small fw-semibold mb-1">Category</label>
                    <select name="category" class="form-select form-select-sm">
                        <option value="">All Categories</option>
                        <?php foreach ($categories as $key => $label): ?>
                            <option value="<?= e($key) ?>" <?= $filters['category'] === $key ? 'selected' : '' ?>><?= e(ucfirst($key)) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">From</label>
                    <input type="date" name="date_from" class="form-control form-control-sm" value="<?= e($filters['date_from']) ?>">
                </div>
                <div class="col-6 col-md-3">
                    <label class="form-label small fw-semibold mb-1">To</label>
                    <input type="date" name="date_to" class="form-control form-control-sm" value="<?= e($filters['date_to']) ?>">
                </div>
                <div class="col-12 col-md-2">
                    <button type="submit" class="btn btn-outline-secondary btn-sm w-100">Filter</button>
                </div>
            </form>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Category</th>
                        <th>Title &amp; Note</th>
                        <th class="text-end">Amount</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($expenses)): ?>
                        <tr>
                            <td colspan="5" class="text-center text-muted py-4">
                                <?= $pdo === null ? 'MySQL connect होने पर यहाँ खर्च दिखेगा।' : 'कोई खर्च रिकॉर्ड नहीं मिला।' ?>
                            </td>
                        </tr>
                    <?php else: ?>
                        <?php foreach ($expenses as $eRow): ?>
                            <tr>
                                <td class="text-muted text-nowrap"><?= e((string) $eRow['expense_date']) ?></td>
                                <td><span class="badge bg-light text-dark border text-capitalize"><?= e((string) $eRow['category']) ?></span></td>
                                <td>
                                    <div class="fw-medium"><?= e((string) $eRow['title']) ?></div>
                                    <?php if (!empty($eRow['note'])): ?>
                                        <div class="text-muted" style="font-size:0.74rem;"><?= e((string) $eRow['note']) ?></div>
                                    <?php endif; ?>
                                </td>
                                <td class="text-end fw-semibold agro-num"><?= format_inr((float) $eRow['amount']) ?></td>
                                <td class="text-end text-nowrap">
                                    <a href="expenses.php?edit=<?= (int) $eRow['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2"><i class="bi bi-pencil"></i></a>
                                    <form method="post"
                                          action="expenses.php"
                                          class="d-inline"
                                          data-swal-title="Delete Expense?"
                                          data-swal-confirm="क्या आप इस खर्च रिकॉर्ड को स्थायी रूप से हटाना चाहते हैं?"
                                          data-swal-confirm-btn="हाँ, हटाएं">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete">
                                        <input type="hidden" name="expense_id" value="<?= (int) $eRow['id'] ?>">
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
