<?php
/**
 * AgroLedger - Add / Edit Daily Work & Saharsa Land Measurement (Phase 3)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/customer_service.php';
require_once __DIR__ . '/includes/services/rate_service.php';
require_once __DIR__ . '/includes/services/work_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$authUser = auth_user();
$userId = $authUser && !empty($authUser['id']) ? (int) $authUser['id'] : null;

$editId = (int) ($_GET['edit'] ?? 0);
$prefillCustomerId = (int) ($_GET['customer_id'] ?? 0);
$editWork = ($pdo !== null && $editId > 0) ? work_find($pdo, $businessId, $editId) : null;

$pageTitle = $editWork ? 'Edit Daily Work' : 'Add Daily Work';
$activePage = 'work';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: work.php');
        exit;
    }

    // Optional inline quick-create customer before saving work
    $customerId = (int) ($_POST['customer_id'] ?? 0);
    $newCustomerName = trim((string) ($_POST['new_customer_name'] ?? ''));
    if ($customerId === 0 && $newCustomerName !== '') {
        $cRes = customer_create($pdo, $businessId, [
            'name' => $newCustomerName,
            'phone' => (string) ($_POST['new_customer_phone'] ?? ''),
            'village' => (string) ($_POST['new_customer_village'] ?? ''),
        ]);
        if ($cRes['ok'] && $cRes['id']) {
            $customerId = (int) $cRes['id'];
        }
    }

    $payload = array_merge($_POST, ['customer_id' => $customerId]);
    $postEditId = (int) ($_POST['work_id'] ?? 0);

    if ($postEditId > 0) {
        $res = work_update($pdo, $businessId, $postEditId, $payload);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'काम का रिकॉर्ड अपडेट किया गया और हिसाब सिंक हुआ।' : (string) $res['error']);
        header('Location: ' . ($res['ok'] ? 'work_history.php' : "work.php?edit={$postEditId}"));
        exit;
    }

    $res = work_create($pdo, $businessId, $userId, $payload);
    flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया काम सफलतापूर्वक दर्ज किया गया।' : (string) $res['error']);
    header('Location: ' . ($res['ok'] ? 'work_history.php' : 'work.php'));
    exit;
}

$customers = $pdo !== null ? customer_list_with_hisab($pdo, $businessId) : [];
$rates = $pdo !== null ? rate_list_all($pdo, $businessId, true) : default_rate_master();

$selectedRateId = (int) ($editWork['work_rate_id'] ?? ($rates[1]['id'] ?? ($rates[0]['id'] ?? 0)));
$defaultRateVal = 100.0;
foreach ($rates as $r) {
    if ((int) $r['id'] === $selectedRateId) {
        $defaultRateVal = (float) $r['rate_per_katha'];
        break;
    }
}
$rateVal = $editWork ? (float) $editWork['rate_per_katha'] : $defaultRateVal;

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-xl-9">
        <div class="agro-card p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                <div>
                    <h2 class="h6 fw-bold mb-0"><?= $editWork ? 'Edit Work Record #' . (int) $editWork['id'] : 'New Daily Work Entry' ?></h2>
                    <div class="small text-muted">खेत का माप (बीघा/कट्ठा/धुर) डालने पर राशि अपने आप calculate होगी।</div>
                </div>
                <a href="work_history.php" class="btn btn-outline-secondary btn-sm">Work History</a>
            </div>

            <?php if ($pdo === null): ?>
                <div class="alert alert-warning small">
                    <i class="bi bi-database-exclamation me-1"></i>MySQL offline है। काम save करने के लिए XAMPP MySQL चालू करके <a href="install/index.php" class="alert-link">Setup Wizard</a> चलाएं।
                </div>
            <?php endif; ?>

            <form method="post" action="work.php" id="dailyWorkForm">
                <?= csrf_field() ?>
                <?php if ($editWork): ?>
                    <input type="hidden" name="work_id" value="<?= (int) $editWork['id'] ?>">
                <?php endif; ?>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Work Date *</label>
                        <input type="date" name="work_date" class="form-control form-control-sm" value="<?= e((string) ($editWork['work_date'] ?? date('Y-m-d'))) ?>" required>
                    </div>

                    <div class="col-md-5">
                        <label class="form-label small fw-semibold">Customer Name *</label>
                        <select name="customer_id" id="workCustomerSelect" class="form-select form-select-sm">
                            <option value="0">+ Add New Customer Inline...</option>
                            <?php $selCust = (int) ($editWork['customer_id'] ?? $prefillCustomerId); ?>
                            <?php foreach ($customers as $c): ?>
                                <option value="<?= (int) $c['id'] ?>" <?= (int) $c['id'] === $selCust ? 'selected' : '' ?>>
                                    <?= e((string) $c['name']) ?><?= !empty($c['village']) ? ' (' . e((string) $c['village']) . ')' : '' ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>

                    <div class="col-md-3">
                        <label class="form-label small fw-semibold">Plot / Khet Label</label>
                        <input type="text" name="plot_label" class="form-control form-control-sm" value="<?= e((string) ($editWork['plot_label'] ?? '')) ?>" placeholder="जैसे: पश्चिम वाला खेत">
                    </div>
                </div>

                <div id="inlineNewCustomerBox" class="row g-2 p-3 mb-3 rounded bg-light border <?= ($selCust > 0 || $editWork) ? 'd-none' : '' ?>">
                    <div class="col-12 small fw-semibold text-success">Quick New Customer (यदि ऊपर list में न हो):</div>
                    <div class="col-md-5">
                        <input type="text" name="new_customer_name" class="form-control form-control-sm" placeholder="Customer Name (जैसे: रामप्रसाद यादव)">
                    </div>
                    <div class="col-md-3">
                        <input type="text" name="new_customer_phone" class="form-control form-control-sm" placeholder="Mobile Number">
                    </div>
                    <div class="col-md-4">
                        <input type="text" name="new_customer_village" class="form-control form-control-sm" placeholder="Village">
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-8">
                        <label class="form-label small fw-semibold">Work Type &amp; Machine *</label>
                        <select name="work_rate_id" id="calcWorkRate" class="form-select form-select-sm">
                            <?php foreach ($rates as $r): ?>
                                <option value="<?= (int) $r['id'] ?>" data-rate="<?= e((string) $r['rate_per_katha']) ?>" <?= (int) $r['id'] === $selectedRateId ? 'selected' : '' ?>>
                                    <?= e((string) $r['machine']) ?> — <?= e((string) $r['work_type']) ?> (₹<?= e((string) $r['rate_per_katha']) ?>/कट्ठा)
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Rate (₹/कट्ठा)</label>
                        <input type="number" step="1" min="0" name="rate_per_katha" id="calcCustomRate" class="form-control form-control-sm agro-num" value="<?= e((string) $rateVal) ?>">
                    </div>
                </div>

                <div class="p-3 rounded-3 bg-light border mb-3">
                    <div class="small fw-semibold mb-2 text-dark">Saharsa Land Measurement (खेत की नापाई)</div>
                    <div class="row g-2 align-items-end">
                        <div class="col-4 col-md-3">
                            <label class="form-label small mb-1">बीघा</label>
                            <input type="number" step="0.5" min="0" name="bigha" id="calcBigha" class="form-control form-control-sm agro-num" value="<?= e((string) ($editWork['bigha'] ?? '0')) ?>">
                        </div>
                        <div class="col-4 col-md-3">
                            <label class="form-label small mb-1">कट्ठा</label>
                            <input type="number" step="0.5" min="0" name="katha" id="calcKatha" class="form-control form-control-sm agro-num" value="<?= e((string) ($editWork['katha'] ?? '5')) ?>">
                        </div>
                        <div class="col-4 col-md-3">
                            <label class="form-label small mb-1">धुर</label>
                            <input type="number" step="1" min="0" name="dhur" id="calcDhur" class="form-control form-control-sm agro-num" value="<?= e((string) ($editWork['dhur'] ?? '0')) ?>">
                        </div>
                        <div class="col-12 col-md-3 text-md-end small">
                            <div class="text-muted">Total: <strong id="outTotalKatha" class="text-dark agro-num">5 कट्ठा</strong></div>
                            <div class="text-muted">Decimal: <strong id="outTotalDecimal" class="text-dark agro-num">25 Decimal</strong></div>
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Expected Amount (₹) *</label>
                        <input type="number" step="0.01" min="0" name="expected_amount" id="workExpectedInput" class="form-control form-control-sm fw-bold agro-num" value="<?= e((string) ($editWork['expected_amount'] ?? '500')) ?>" required>
                        <div class="form-text">Auto-calculated: <span id="outExpectedAmount" class="fw-semibold text-success">₹500</span></div>
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Paid Amount (₹)</label>
                        <input type="number" step="0.01" min="0" name="paid_amount" id="workPaidInput" class="form-control form-control-sm agro-num" value="<?= e((string) ($editWork['paid_amount'] ?? '0')) ?>">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Due Amount (₹)</label>
                        <input type="text" id="workDuePreview" class="form-control form-control-sm bg-light text-danger fw-bold agro-num" value="₹<?= e((string) ($editWork['due_amount'] ?? '500')) ?>" readonly>
                    </div>
                </div>

                <div class="mb-4">
                    <label class="form-label small fw-semibold">Additional Note</label>
                    <textarea name="note" rows="2" class="form-control form-control-sm" placeholder="Optional note about field, driver, or payment"><?= e((string) ($editWork['note'] ?? '')) ?></textarea>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="work_history.php" class="btn btn-outline-secondary btn-sm px-3">Cancel</a>
                    <button type="submit" class="btn btn-success btn-sm px-4" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i><?= $editWork ? 'Update Work Record' : 'Save Daily Work' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
