<?php
/**
 * AgroLedger - Agriculture, Trolley, Product & Hourly Work Types & Rate Master
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/land_measurement.php';
require_once __DIR__ . '/includes/services/rate_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$pageTitle = 'Work Types & Rates';
$activePage = 'rates';

$categories = work_category_catalog();
$unitOptions = ['कट्ठा', 'Trip', 'Trolley', 'Bag', 'Quintal', 'Kg', 'Hour', 'Piece', 'Litre', 'Fixed'];

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: rates.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add_type') {
        $res = rate_create_work_type(
            $pdo,
            $businessId,
            (string) ($_POST['machine_name'] ?? ''),
            (string) ($_POST['description'] ?? ''),
            (string) ($_POST['category'] ?? 'land')
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया Work / Machine Type जोड़ा गया।' : (string) $res['error']);
    } elseif ($action === 'update_type') {
        $res = rate_update_work_type(
            $pdo,
            $businessId,
            (int) ($_POST['type_id'] ?? 0),
            (string) ($_POST['machine_name'] ?? ''),
            (string) ($_POST['description'] ?? ''),
            (string) ($_POST['category'] ?? 'land'),
            isset($_POST['is_active']) ? 1 : 0
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Work / Machine Type अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete_type') {
        $res = rate_delete_work_type($pdo, $businessId, (int) ($_POST['type_id'] ?? 0));
        $msg = $res['ok']
            ? ($res['archived'] ? 'काम के रिकॉर्ड जुड़े होने के कारण यह Group archive किया गया।' : 'Work / Machine Type हटाया गया।')
            : (string) $res['error'];
        flash_set($res['ok'] ? 'success' : 'danger', $msg);
    } elseif ($action === 'add_rate') {
        $res = rate_create(
            $pdo,
            $businessId,
            (int) ($_POST['work_type_id'] ?? 0),
            (string) ($_POST['operation_name'] ?? ''),
            (float) ($_POST['rate_per_katha'] ?? 0),
            (string) ($_POST['unit_label'] ?? 'कट्ठा')
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया Rate जोड़ा गया।' : (string) $res['error']);
    } elseif ($action === 'update_rate') {
        $res = rate_update(
            $pdo,
            $businessId,
            (int) ($_POST['rate_id'] ?? 0),
            (string) ($_POST['operation_name'] ?? ''),
            (float) ($_POST['rate_per_katha'] ?? 0),
            isset($_POST['is_active']) ? 1 : 0,
            isset($_POST['unit_label']) ? (string) $_POST['unit_label'] : null
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Rate अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete_rate') {
        $res = rate_delete($pdo, $businessId, (int) ($_POST['rate_id'] ?? 0));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Rate हटाया गया।' : (string) $res['error']);
    } elseif ($action === 'seed_presets') {
        $res = rate_seed_trolley_product_presets($pdo, $businessId);
        $msg = $res['added'] > 0
            ? $res['added'] . ' Trolley / Product / Hourly rates Rate Master में जोड़े गए।'
            : 'सभी Trolley / Product / Hourly presets पहले से मौजूद हैं।';
        flash_set('success', $msg);
    }

    header('Location: rates.php');
    exit;
}

$workTypes = $pdo !== null ? rate_list_work_types($pdo, $businessId) : [];
$rates = $pdo !== null ? rate_list_all($pdo, $businessId) : default_rate_master();

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-12 col-lg-5">
        <div class="agro-card p-3 p-md-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <h2 class="h6 fw-bold mb-0">Add Machine / Work Category</h2>
                <?php if ($pdo !== null): ?>
                    <form method="post" action="rates.php" class="m-0">
                        <?= csrf_field() ?>
                        <input type="hidden" name="action" value="seed_presets">
                        <button type="submit" class="btn btn-outline-primary btn-sm py-0 px-2" title="Load Trolley, Product &amp; Hourly presets">
                            <i class="bi bi-magic me-1"></i>Load Trolley/Product Presets
                        </button>
                    </form>
                <?php endif; ?>
            </div>
            <form method="post" action="rates.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_type">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Category *</label>
                    <select name="category" class="form-select form-select-sm">
                        <?php foreach ($categories as $catKey => $catMeta): ?>
                            <option value="<?= e($catKey) ?>"><?= e($catMeta['label']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Machine / Group Name *</label>
                    <input type="text" name="machine_name" class="form-control form-control-sm" placeholder="जैसे: Rotavator, Tractor Trolley, Products" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Description</label>
                    <input type="text" name="description" class="form-control form-control-sm" placeholder="Optional details">
                </div>
                <button type="submit" class="btn btn-outline-success btn-sm w-100" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-plus-lg me-1"></i>Add Work Type Group
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">Add Work / Product Rate</h2>
            <form method="post" action="rates.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_rate">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Machine / Group *</label>
                    <select name="work_type_id" class="form-select form-select-sm" required>
                        <?php if (empty($workTypes)): ?>
                            <option value="">पहले Work Type जोड़ें / MySQL चालू करें</option>
                        <?php else: ?>
                            <?php foreach ($workTypes as $wt): ?>
                                <option value="<?= (int) $wt['id'] ?>">
                                    <?= e((string) $wt['machine_name']) ?> (<?= e(ucfirst((string) ($wt['category'] ?? 'land'))) ?>)
                                </option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Work / Item / Product Name *</label>
                    <input type="text" name="operation_name" class="form-control form-control-sm" placeholder="जैसे: Chas, Samar, बालू ढुलाई, ईंट सप्लाई" required>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Unit *</label>
                        <select name="unit_label" class="form-select form-select-sm">
                            <?php foreach ($unitOptions as $uOpt): ?>
                                <option value="<?= e($uOpt) ?>"><?= e($uOpt) ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="col-6">
                        <label class="form-label small fw-semibold">Rate (₹) *</label>
                        <input type="number" step="1" min="0" name="rate_per_katha" class="form-control form-control-sm agro-num" placeholder="100" required>
                    </div>
                </div>
                <button type="submit" class="btn btn-success btn-sm w-100" <?= $pdo === null || empty($workTypes) ? 'disabled' : '' ?>>
                    <i class="bi bi-check2-circle me-1"></i>Save Work Rate
                </button>
            </form>
        </div>
    </div>

    <div class="col-12 col-lg-7">
        <div class="agro-card p-3 p-md-4 mb-3">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">Configured Work &amp; Product Rate Master</h2>
                    <div class="small text-muted">Tenant: <?= e($business['name']) ?></div>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle">Multi-Unit</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Group / Category</th>
                        <th>Work / Item</th>
                        <th style="width:95px;">Unit</th>
                        <th style="width:105px;">Rate (₹)</th>
                        <th>Active</th>
                        <th class="text-end">Save / Delete</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rates as $r): ?>
                        <?php $rUnit = (string) ($r['unit_label'] ?? 'कट्ठा'); ?>
                        <?php $rCat = (string) ($r['category'] ?? 'land'); ?>
                        <tr>
                            <td>
                                <div class="fw-semibold"><?= e((string) $r['machine']) ?></div>
                                <span class="badge bg-light text-secondary border text-capitalize" style="font-size:0.68rem;"><?= e($rCat) ?></span>
                            </td>
                            <td>
                                <?php if ($pdo !== null): ?>
                                    <form method="post" action="rates.php" id="rateForm<?= (int) $r['id'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_rate">
                                        <input type="hidden" name="rate_id" value="<?= (int) $r['id'] ?>">
                                        <input type="text" name="operation_name" value="<?= e((string) $r['work_type']) ?>" class="form-control form-control-sm">
                                    </form>
                                <?php else: ?>
                                    <?= e((string) $r['work_type']) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($pdo !== null): ?>
                                    <select name="unit_label" class="form-select form-select-sm" form="rateForm<?= (int) $r['id'] ?>">
                                        <?php foreach ($unitOptions as $uOpt): ?>
                                            <option value="<?= e($uOpt) ?>" <?= $rUnit === $uOpt ? 'selected' : '' ?>><?= e($uOpt) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                <?php else: ?>
                                    <?= e($rUnit) ?>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($pdo !== null): ?>
                                    <input type="number" step="1" min="0" name="rate_per_katha" value="<?= e((string) $r['rate_per_katha']) ?>" class="form-control form-control-sm agro-num" form="rateForm<?= (int) $r['id'] ?>">
                                <?php else: ?>
                                    <span class="agro-num"><?= format_inr((float) $r['rate_per_katha']) ?></span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($pdo !== null): ?>
                                    <input type="checkbox" name="is_active" class="form-check-input" form="rateForm<?= (int) $r['id'] ?>" <?= !empty($r['is_active']) ? 'checked' : '' ?>>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success">Active</span>
                                <?php endif; ?>
                            </td>
                            <td class="text-end text-nowrap">
                                <?php if ($pdo !== null): ?>
                                    <button type="submit" form="rateForm<?= (int) $r['id'] ?>" class="btn btn-outline-success btn-sm py-0 px-2" title="Save"><i class="bi bi-check2"></i></button>
                                    <form method="post"
                                          action="rates.php"
                                          class="d-inline"
                                          data-swal-title="Delete Work Rate?"
                                          data-swal-confirm="क्या आप इस Rate को हटाना चाहते हैं?"
                                          data-swal-confirm-btn="हाँ, हटाएं">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_rate">
                                        <input type="hidden" name="rate_id" value="<?= (int) $r['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete"><i class="bi bi-trash"></i></button>
                                    </form>
                                <?php else: ?>
                                    <span class="text-muted">Demo</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="agro-card p-3 p-md-4 mb-3">
            <h2 class="h6 fw-bold mb-3">Work &amp; Service Groups (Edit / Delete)</h2>
            <div class="table-responsive">
                <table class="table table-sm table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Group / Machine</th>
                        <th>Category</th>
                        <th>Description</th>
                        <th>Active</th>
                        <th class="text-end">Actions</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($workTypes)): ?>
                        <tr><td colspan="5" class="text-center text-muted py-3">MySQL connect होने पर यहाँ Work Groups दिखेंगे।</td></tr>
                    <?php else: ?>
                        <?php foreach ($workTypes as $wt): ?>
                            <?php $wtCat = (string) ($wt['category'] ?? 'land'); ?>
                            <tr>
                                <td>
                                    <form method="post" action="rates.php" id="wtForm<?= (int) $wt['id'] ?>">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_type">
                                        <input type="hidden" name="type_id" value="<?= (int) $wt['id'] ?>">
                                        <input type="text" name="machine_name" value="<?= e((string) $wt['machine_name']) ?>" class="form-control form-control-sm" required>
                                    </form>
                                </td>
                                <td>
                                    <select name="category" class="form-select form-select-sm" form="wtForm<?= (int) $wt['id'] ?>">
                                        <?php foreach ($categories as $catKey => $catMeta): ?>
                                            <option value="<?= e($catKey) ?>" <?= $wtCat === $catKey ? 'selected' : '' ?>><?= e($catMeta['short']) ?></option>
                                        <?php endforeach; ?>
                                    </select>
                                </td>
                                <td>
                                    <input type="text" name="description" value="<?= e((string) ($wt['description'] ?? '')) ?>" class="form-control form-control-sm" form="wtForm<?= (int) $wt['id'] ?>" placeholder="Description">
                                </td>
                                <td>
                                    <input type="checkbox" name="is_active" class="form-check-input" form="wtForm<?= (int) $wt['id'] ?>" <?= !empty($wt['is_active']) ? 'checked' : '' ?>>
                                </td>
                                <td class="text-end text-nowrap">
                                    <button type="submit" form="wtForm<?= (int) $wt['id'] ?>" class="btn btn-outline-success btn-sm py-0 px-2" title="Save Group"><i class="bi bi-check2"></i></button>
                                    <form method="post"
                                          action="rates.php"
                                          class="d-inline"
                                          data-swal-title="Delete Work Type Group?"
                                          data-swal-confirm="क्या आप इस Machine / Service Group को हटाना चाहते हैं?"
                                          data-swal-confirm-btn="हाँ, हटाएं">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="delete_type">
                                        <input type="hidden" name="type_id" value="<?= (int) $wt['id'] ?>">
                                        <button type="submit" class="btn btn-outline-danger btn-sm py-0 px-2" title="Delete Group"><i class="bi bi-trash"></i></button>
                                    </form>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>

        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-2">Saharsa Land Measurement Reference</h2>
            <div class="row g-2 small">
                <div class="col-6 col-sm-3"><div class="p-2 bg-light border rounded"><strong>1 Bigha</strong><br>20 कट्ठा (100 Dec)</div></div>
                <div class="col-6 col-sm-3"><div class="p-2 bg-light border rounded"><strong>1 कट्ठा</strong><br>20 धुर (5 Dec)</div></div>
                <div class="col-6 col-sm-3"><div class="p-2 bg-light border rounded"><strong>1 धुर</strong><br>0.25 Decimal</div></div>
                <div class="col-6 col-sm-3"><div class="p-2 bg-light border rounded"><strong>उदाहरण</strong><br>5 कट्ठा × ₹100 = ₹500</div></div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
