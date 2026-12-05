<?php
/**
 * AgroLedger - Agriculture Work Types & Saharsa Rate Master (Phase 3)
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
$pageTitle = 'Agriculture Work & Rates';
$activePage = 'rates';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: rates.php');
        exit;
    }

    $action = (string) ($_POST['action'] ?? '');
    if ($action === 'add_type') {
        $res = rate_create_work_type($pdo, $businessId, (string) ($_POST['machine_name'] ?? ''), (string) ($_POST['description'] ?? ''));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया Machine Type जोड़ा गया।' : (string) $res['error']);
    } elseif ($action === 'add_rate') {
        $res = rate_create(
            $pdo,
            $businessId,
            (int) ($_POST['work_type_id'] ?? 0),
            (string) ($_POST['operation_name'] ?? ''),
            (float) ($_POST['rate_per_katha'] ?? 0)
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'नया Rate जोड़ा गया।' : (string) $res['error']);
    } elseif ($action === 'update_rate') {
        $res = rate_update(
            $pdo,
            $businessId,
            (int) ($_POST['rate_id'] ?? 0),
            (string) ($_POST['operation_name'] ?? ''),
            (float) ($_POST['rate_per_katha'] ?? 0),
            isset($_POST['is_active']) ? 1 : 0
        );
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Rate अपडेट किया गया।' : (string) $res['error']);
    } elseif ($action === 'delete_rate') {
        $res = rate_delete($pdo, $businessId, (int) ($_POST['rate_id'] ?? 0));
        flash_set($res['ok'] ? 'success' : 'danger', $res['ok'] ? 'Rate हटाया गया।' : (string) $res['error']);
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
            <h2 class="h6 fw-bold mb-3">Add Machine Type (e.g. Rotavator / Harrow)</h2>
            <form method="post" action="rates.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_type">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Machine Name *</label>
                    <input type="text" name="machine_name" class="form-control form-control-sm" placeholder="जैसे: Rotavator, Cultivator, Harrow" required>
                </div>
                <div class="mb-3">
                    <label class="form-label small fw-semibold">Description</label>
                    <input type="text" name="description" class="form-control form-control-sm" placeholder="Optional details">
                </div>
                <button type="submit" class="btn btn-outline-success btn-sm w-100" <?= $pdo === null ? 'disabled' : '' ?>>
                    <i class="bi bi-plus-lg me-1"></i>Add Machine Type
                </button>
            </form>
        </div>

        <div class="agro-card p-3 p-md-4">
            <h2 class="h6 fw-bold mb-3">Add Work Rate (प्रति कट्ठा)</h2>
            <form method="post" action="rates.php">
                <?= csrf_field() ?>
                <input type="hidden" name="action" value="add_rate">
                <div class="mb-2">
                    <label class="form-label small fw-semibold">Machine *</label>
                    <select name="work_type_id" class="form-select form-select-sm" required>
                        <?php if (empty($workTypes)): ?>
                            <option value="">पहले Machine जोड़ें / MySQL चालू करें</option>
                        <?php else: ?>
                            <?php foreach ($workTypes as $wt): ?>
                                <option value="<?= (int) $wt['id'] ?>"><?= e((string) $wt['machine_name']) ?></option>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </select>
                </div>
                <div class="row g-2 mb-3">
                    <div class="col-7">
                        <label class="form-label small fw-semibold">Work Type *</label>
                        <input type="text" name="operation_name" class="form-control form-control-sm" placeholder="Chas / Samar" required>
                    </div>
                    <div class="col-5">
                        <label class="form-label small fw-semibold">Rate (₹/कट्ठा) *</label>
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
                    <h2 class="h6 fw-bold mb-0">Configured Work Rate Master</h2>
                    <div class="small text-muted">Tenant: <?= e($business['name']) ?></div>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle">Per कट्ठा</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Machine</th>
                        <th>Work Type</th>
                        <th style="width:120px;">Rate (₹)</th>
                        <th>Active</th>
                        <th class="text-end">Save / Delete</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($rates as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= e((string) $r['machine']) ?></td>
                            <td>
                                <?php if ($pdo !== null): ?>
                                    <form method="post" action="rates.php" id="rateForm<?= (int) $r['id'] ?>" class="d-flex gap-2 align-items-center">
                                        <?= csrf_field() ?>
                                        <input type="hidden" name="action" value="update_rate">
                                        <input type="hidden" name="rate_id" value="<?= (int) $r['id'] ?>">
                                        <input type="text" name="operation_name" value="<?= e((string) $r['work_type']) ?>" class="form-control form-control-sm">
                                <?php else: ?>
                                    <?= e((string) $r['work_type']) ?>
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
                                    </form>
                                    <form method="post" action="rates.php" class="d-inline" onsubmit="return confirm('Delete this rate?');">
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
