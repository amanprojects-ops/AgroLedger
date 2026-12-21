<?php
/**
 * AgroLedger - Add / Edit Daily Work (Field Land, Trolley/Saman, Products, Hourly & Custom)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/land_measurement.php';
require_once __DIR__ . '/includes/services/customer_service.php';
require_once __DIR__ . '/includes/services/rate_service.php';
require_once __DIR__ . '/includes/services/work_service.php';
require_once __DIR__ . '/includes/services/referral_service.php';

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

$categories = work_category_catalog();
$presets = work_type_presets();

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

    $workCategory = work_normalize_category((string) ($_POST['work_category'] ?? 'land'));
    $resolvedRateId = $workCategory === 'land'
        ? (int) ($_POST['land_work_rate_id'] ?? 0)
        : (int) ($_POST['non_land_work_rate_id'] ?? 0);

    $payload = array_merge($_POST, [
        'customer_id' => $customerId,
        'work_category' => $workCategory,
        'work_rate_id' => $resolvedRateId > 0 ? $resolvedRateId : null,
    ]);
    $postEditId = (int) ($_POST['work_id'] ?? 0);
    $openQrAfterSave = !empty($_POST['save_and_qr']);

    if ($postEditId > 0) {
        $res = work_update($pdo, $businessId, $postEditId, $payload);
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'काम का रिकॉर्ड अपडेट किया गया और हिसाब सिंक हुआ।' : (string) $res['error']);
        $target = $res['ok']
            ? ($openQrAfterSave ? "work_history.php?qr_work_id={$postEditId}" : 'work_history.php')
            : "work.php?edit={$postEditId}";
        header('Location: ' . $target);
        exit;
    }

    $res = work_create($pdo, $businessId, $userId, $payload);
    flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया काम सफलतापूर्वक दर्ज किया गया।' : (string) $res['error']);
    $target = 'work.php';
    if ($res['ok']) {
        $target = ($openQrAfterSave && !empty($res['id']))
            ? 'work_history.php?qr_work_id=' . (int) $res['id']
            : 'work_history.php';
    }
    header('Location: ' . $target);
    exit;
}

$customers = $pdo !== null ? customer_list_with_hisab($pdo, $businessId) : [];
$rates = $pdo !== null ? rate_list_all($pdo, $businessId, true) : default_rate_master();
$feeCfg = $pdo !== null ? referral_fee_settings($pdo, $businessId) : ['min_service_fee' => 0.0];
$referralPartners = $pdo !== null ? referral_partner_list($pdo, $businessId, '', true) : [];

$landRates = array_values(array_filter($rates, static fn(array $r): bool => ($r['category'] ?? 'land') === 'land'));
if (empty($landRates)) {
    $landRates = $rates;
}
$nonLandRates = array_values(array_filter($rates, static fn(array $r): bool => ($r['category'] ?? 'land') !== 'land'));

$activeCategory = $editWork ? work_normalize_category((string) ($editWork['work_category'] ?? 'land')) : 'land';
$selectedRateId = (int) ($editWork['work_rate_id'] ?? ($landRates[1]['id'] ?? ($landRates[0]['id'] ?? 0)));
$defaultRateVal = 100.0;
foreach ($landRates as $r) {
    if ((int) $r['id'] === $selectedRateId) {
        $defaultRateVal = (float) $r['rate_per_katha'];
        break;
    }
}
$rateVal = ($editWork && $activeCategory === 'land') ? (float) $editWork['rate_per_katha'] : $defaultRateVal;
$nonLandItemName = ($editWork && $activeCategory !== 'land') ? (string) ($editWork['work_summary'] ?? '') : '';
$nonLandQty = ($editWork && $activeCategory !== 'land' && (float) ($editWork['quantity'] ?? 0) > 0)
    ? (float) $editWork['quantity']
    : 1;
$nonLandUnit = ($editWork && $activeCategory !== 'land' && !empty($editWork['unit_label']))
    ? (string) $editWork['unit_label']
    : 'Trip';
$nonLandUnitRate = ($editWork && $activeCategory !== 'land')
    ? (float) ($editWork['unit_rate'] ?? $editWork['rate_per_katha'])
    : 600.0;

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row justify-content-center">
    <div class="col-12 col-xl-9">
        <div class="agro-card p-3 p-md-4">
            <div class="d-flex justify-content-between align-items-center mb-3 pb-2 border-bottom">
                <div>
                    <h2 class="h6 fw-bold mb-0"><?= $editWork ? 'Edit Work Record #' . (int) $editWork['id'] : 'New Daily Work Entry' ?></h2>
                    <div class="small text-muted">खेत की जुताई, ट्रॉली/सामान ढुलाई, प्रोडक्ट सप्लाई या घंटा आधारित काम चुनें।</div>
                </div>
                <a href="work_history.php" class="btn btn-outline-secondary btn-sm">Work History</a>
            </div>

            <?php if ($pdo === null): ?>
                <div class="agro-card p-3 mb-3 bg-warning-subtle border-warning-subtle text-warning-emphasis small">
                    <i class="bi bi-database-exclamation me-1"></i>MySQL offline है। काम save करने के लिए XAMPP MySQL चालू करके <a href="install/index.php" class="fw-semibold text-dark">Setup Wizard</a> चलाएं।
                </div>
            <?php endif; ?>

            <form method="post" action="work.php" id="dailyWorkForm" data-min-fee="<?= e((string) ($feeCfg['min_service_fee'] ?? 0)) ?>">
                <?= csrf_field() ?>
                <?php if ((float) ($feeCfg['min_service_fee'] ?? 0) > 0): ?>
                    <input type="hidden" name="apply_min_fee" value="1">
                <?php endif; ?>
                <?php if ($editWork): ?>
                    <input type="hidden" name="work_id" value="<?= (int) $editWork['id'] ?>">
                <?php endif; ?>
                <input type="hidden" name="work_category" id="workCategoryInput" value="<?= e($activeCategory) ?>">

                <div class="mb-3">
                    <label class="form-label small fw-semibold d-block mb-2">1. Choose Work Type (काम का प्रकार चुनें) *</label>
                    <div class="d-flex flex-wrap gap-2">
                        <?php foreach ($categories as $catKey => $catMeta): ?>
                            <button type="button"
                                    class="agro-cat-pill <?= $activeCategory === $catKey ? 'active' : '' ?>"
                                    data-work-cat="<?= e($catKey) ?>">
                                <i class="bi <?= e($catMeta['icon']) ?>"></i>
                                <span><?= e($catMeta['short']) ?></span>
                            </button>
                        <?php endforeach; ?>
                    </div>
                </div>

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
                        <label class="form-label small fw-semibold">Plot / Location / Route</label>
                        <input type="text" name="plot_label" class="form-control form-control-sm" value="<?= e((string) ($editWork['plot_label'] ?? '')) ?>" placeholder="जैसे: पश्चिम खेत / मार्केट रोड">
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

                <!-- LAND / FIELD WORK SECTION -->
                <div id="landWorkSection" class="<?= $activeCategory !== 'land' ? 'd-none' : '' ?>">
                    <div class="row g-3 mb-3">
                        <div class="col-md-8">
                            <label class="form-label small fw-semibold">Machine &amp; Field Operation *</label>
                            <select name="land_work_rate_id" id="calcWorkRate" class="form-select form-select-sm">
                                <?php foreach ($landRates as $r): ?>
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
                </div>

                <!-- TROLLEY / SAMAN / PRODUCTS / HOURLY / CUSTOM SECTION -->
                <div id="nonLandWorkSection" class="p-3 rounded-3 bg-light border mb-3 <?= $activeCategory === 'land' ? 'd-none' : '' ?>">
                    <div class="small fw-semibold text-dark mb-2">Quick Work / Product / Saman Presets (चुनें या नीचे लिखें)</div>
                    <?php foreach ($presets as $pCat => $items): ?>
                        <div class="d-flex flex-wrap gap-2 mb-3 <?= $activeCategory === $pCat ? '' : 'd-none' ?>" data-preset-cat="<?= e($pCat) ?>">
                            <?php foreach ($items as $item): ?>
                                <button type="button"
                                        class="agro-preset-chip"
                                        data-preset-name="<?= e($item['name']) ?>"
                                        data-preset-unit="<?= e($item['unit']) ?>"
                                        data-preset-rate="<?= e((string) $item['rate']) ?>">
                                    <?= e($item['name']) ?>
                                    <?php if ($item['rate'] > 0): ?>
                                        <span class="text-muted">(₹<?= e((string) $item['rate']) ?>/<?= e($item['unit']) ?>)</span>
                                    <?php endif; ?>
                                </button>
                            <?php endforeach; ?>
                        </div>
                    <?php endforeach; ?>

                    <?php if (!empty($nonLandRates)): ?>
                        <div class="mb-2">
                            <label class="form-label small fw-semibold mb-1">Or Select Configured Rate Master Item</label>
                            <select name="non_land_work_rate_id" id="nonLandRateSelect" class="form-select form-select-sm">
                                <option value="">-- Custom / Preset above --</option>
                                <?php foreach ($nonLandRates as $nlr): ?>
                                    <option value="<?= (int) $nlr['id'] ?>"
                                            data-category="<?= e((string) ($nlr['category'] ?? 'trolley')) ?>"
                                            data-name="<?= e((string) $nlr['machine'] . ' · ' . (string) $nlr['work_type']) ?>"
                                            data-unit="<?= e((string) ($nlr['unit_label'] ?? 'Trip')) ?>"
                                            data-rate="<?= e((string) $nlr['rate_per_katha']) ?>"
                                            <?= (int) ($editWork['work_rate_id'] ?? 0) === (int) $nlr['id'] ? 'selected' : '' ?>>
                                        <?= e((string) $nlr['machine']) ?> — <?= e((string) $nlr['work_type']) ?> (₹<?= e((string) $nlr['rate_per_katha']) ?>/<?= e((string) ($nlr['unit_label'] ?? 'Unit')) ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    <?php endif; ?>

                    <div class="row g-2 align-items-end">
                        <div class="col-12 col-md-5">
                            <label class="form-label small fw-semibold mb-1">Work / Saman / Product Name *</label>
                            <input type="text" name="item_name" id="workItemNameInput" class="form-control form-control-sm" value="<?= e($nonLandItemName) ?>" placeholder="जैसे: बालू ढुलाई, ईंट सप्लाई, थ्रेसर">
                        </div>
                        <div class="col-4 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Quantity</label>
                            <input type="number" step="0.5" min="0" name="quantity" id="workQtyInput" class="form-control form-control-sm agro-num" value="<?= e((string) $nonLandQty) ?>">
                        </div>
                        <div class="col-4 col-md-2">
                            <label class="form-label small fw-semibold mb-1">Unit</label>
                            <select name="unit_label" id="workUnitInput" class="form-select form-select-sm">
                                <?php
                                $workUnits = ['Trip', 'Trolley', 'Bag', 'Quintal', 'Kg', 'Hour', 'Piece', 'Litre', 'Fixed'];
                                if ($nonLandUnit !== '' && !in_array($nonLandUnit, $workUnits, true)) {
                                    $workUnits[] = $nonLandUnit;
                                }
                                ?>
                                <?php foreach ($workUnits as $u): ?>
                                    <option value="<?= e($u) ?>" <?= $nonLandUnit === $u ? 'selected' : '' ?>><?= e($u) ?></option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="col-4 col-md-3">
                            <label class="form-label small fw-semibold mb-1">Rate (₹/Unit)</label>
                            <input type="number" step="1" min="0" name="unit_rate" id="workUnitRateInput" class="form-control form-control-sm agro-num" value="<?= e((string) $nonLandUnitRate) ?>">
                        </div>
                    </div>
                </div>

                <div class="row g-3 mb-3">
                    <div class="col-md-4">
                        <label class="form-label small fw-semibold">Expected Amount (₹) *</label>
                        <input type="number" step="0.01" min="0" name="expected_amount" id="workExpectedInput" class="form-control form-control-sm fw-bold agro-num" value="<?= e((string) ($editWork['expected_amount'] ?? '500')) ?>" required>
                        <div class="form-text">
                            Auto: <span id="outExpectedAmount" class="fw-semibold text-success">₹500</span>
                            <?php if ((float) ($feeCfg['min_service_fee'] ?? 0) > 0): ?>
                                · Min Fee: <strong>₹<?= e((string) $feeCfg['min_service_fee']) ?></strong>
                            <?php endif; ?>
                        </div>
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

                <?php if (!$editWork && !empty($referralPartners)): ?>
                    <div class="row g-3 mb-3">
                        <div class="col-md-6">
                            <label class="form-label small fw-semibold">Referral Partner (Optional Commission)</label>
                            <select name="referral_partner_id" class="form-select form-select-sm">
                                <option value="">-- Direct Work (No Referral) --</option>
                                <?php foreach ($referralPartners as $rp): ?>
                                    <option value="<?= (int) $rp['id'] ?>">
                                        <?= e((string) $rp['name']) ?> (<?= e((string) $rp['referral_code']) ?> · <?= e((string) $rp['commission_rate']) ?><?= $rp['commission_type'] === 'percent' ? '%' : '₹' ?>)
                                    </option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                    </div>
                <?php endif; ?>

                <div class="mb-4">
                    <label class="form-label small fw-semibold">Additional Note</label>
                    <textarea name="note" rows="2" class="form-control form-control-sm" placeholder="Optional note about field, trolley route, material quantity, driver, or payment"><?= e((string) ($editWork['note'] ?? '')) ?></textarea>
                </div>

                <div class="d-flex flex-wrap justify-content-end gap-2">
                    <a href="work_history.php" class="btn btn-outline-secondary btn-sm px-3">Cancel</a>
                    <button type="submit" name="save_and_qr" value="1" id="saveAndQrBtn" class="btn btn-outline-primary btn-sm px-3" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-qr-code me-1"></i>Save &amp; Payment Link / QR
                    </button>
                    <button type="submit" class="btn btn-success btn-sm px-4" <?= $pdo === null ? 'disabled' : '' ?>>
                        <i class="bi bi-check2-circle me-1"></i><?= $editWork ? 'Update Work Record' : 'Save Daily Work' ?>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
