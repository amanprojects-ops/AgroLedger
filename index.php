<?php
/**
 * AgroLedger - Phase 1 Light Professional Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/land_measurement.php';
require_once __DIR__ . '/includes/auth.php';

$pdo = agro_db();
if ($pdo !== null && !auth_check()) {
    header('Location: login.php');
    exit;
}

$pageTitle = 'Business Overview';
$activePage = 'dashboard';
$business = current_business();
$rateMaster = default_rate_master();

// Load live tenant-specific work rates when MySQL is online
if ($pdo !== null) {
    try {
        $stmt = $pdo->prepare(
            'SELECT r.id, t.machine_name AS machine, r.operation_name AS work_type, r.rate_per_katha
             FROM work_rates r
             INNER JOIN work_types t ON t.id = r.work_type_id
             WHERE r.business_id = ? AND r.is_active = 1
             ORDER BY r.id ASC'
        );
        $stmt->execute([$business['id']]);
        $dbRates = $stmt->fetchAll();
        if (!empty($dbRates)) {
            $rateMaster = array_map(static fn(array $row): array => [
                'id' => (int) $row['id'],
                'machine' => (string) $row['machine'],
                'work_type' => (string) $row['work_type'],
                'rate_per_katha' => (float) $row['rate_per_katha'],
            ], $dbRates);
        }
    } catch (Throwable $e) {
        // Keep default rate master if schema has not been imported yet.
    }
}

// Sample preview records aligned with Multi-Business SaaS tenants
$recentWorks = [
    ['date' => date('d M Y'), 'customer' => 'Suresh Mandal', 'work' => 'Rotavator · Samar', 'land' => '5 कट्ठा (25 Dec)', 'expected' => 500, 'paid' => 500, 'due' => 0],
    ['date' => date('d M Y'), 'customer' => 'Mahesh Yadav', 'work' => 'Cultivator · Samar + Chowki', 'land' => '10 कट्ठा (50 Dec)', 'expected' => 900, 'paid' => 500, 'due' => 400],
    ['date' => date('d M Y', strtotime('-1 day')), 'customer' => 'Rajesh Bhagat', 'work' => 'Rotavator · Chas', 'land' => '1 बीघा (20 कट्ठा)', 'expected' => 1600, 'paid' => 1000, 'due' => 600],
    ['date' => date('d M Y', strtotime('-1 day')), 'customer' => 'Dinesh Jha', 'work' => 'Cultivator · Chas', 'land' => '8 कट्ठा 10 धुर', 'expected' => 595, 'paid' => 595, 'due' => 0],
];

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="agro-card agro-kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="small text-muted fw-medium">आज का काम और कमाई</div>
                    <div class="agro-kpi-value text-dark mt-1"><?= format_inr(4650) ?></div>
                    <div class="small text-success mt-1"><i class="bi bi-check-circle me-1"></i>6 खेत · 52 कट्ठा</div>
                </div>
                <div class="agro-kpi-icon bg-success-subtle text-success">
                    <i class="bi bi-tractor"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="agro-card agro-kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="small text-muted fw-medium">आज का खर्च (Diesel/Driver)</div>
                    <div class="agro-kpi-value text-dark mt-1"><?= format_inr(1150) ?></div>
                    <div class="small text-warning-emphasis mt-1"><i class="bi bi-fuel-pump me-1"></i>डीजल ₹900 · ड्राइवर ₹250</div>
                </div>
                <div class="agro-kpi-icon bg-warning-subtle text-warning-emphasis">
                    <i class="bi bi-wallet2"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="agro-card agro-kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="small text-muted fw-medium">कुल बकाया राशि (Due)</div>
                    <div class="agro-kpi-value text-danger mt-1"><?= format_inr(14850) ?></div>
                    <div class="small text-muted mt-1"><i class="bi bi-people me-1"></i>11 ग्राहकों पर बकाया</div>
                </div>
                <div class="agro-kpi-icon bg-danger-subtle text-danger">
                    <i class="bi bi-exclamation-circle"></i>
                </div>
            </div>
        </div>
    </div>

    <div class="col-12 col-sm-6 col-xl-3">
        <div class="agro-card agro-kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="small text-muted fw-medium">Advance प्राप्त राशि</div>
                    <div class="agro-kpi-value text-primary mt-1"><?= format_inr(3200) ?></div>
                    <div class="small text-muted mt-1"><i class="bi bi-shield-check me-1"></i>अलग Advance खाते में</div>
                </div>
                <div class="agro-kpi-icon bg-primary-subtle text-primary">
                    <i class="bi bi-piggy-bank"></i>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-12 col-xl-7">
        <div class="agro-card p-3 p-md-4 h-100">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">Income vs Expense (7 Days)</h2>
                    <div class="small text-muted">Tenant: <?= e($business['name']) ?></div>
                </div>
                <span class="badge bg-light text-dark border">Chart.js Preview</span>
            </div>
            <div style="height: 260px;">
                <canvas id="incomeExpenseChart"></canvas>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-5" id="calculator-section">
        <div class="agro-card p-3 p-md-4 h-100">
            <div class="d-flex justify-content-between align-items-center mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">Saharsa Land &amp; Rate Calculator</h2>
                    <div class="small text-muted">1 बीघा = 20 कट्ठा = 100 Decimal · 1 कट्ठा = 20 धुर</div>
                </div>
                <span class="badge bg-success-subtle text-success border border-success-subtle">Live</span>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-4">
                    <label for="calcBigha" class="form-label small fw-medium mb-1">बीघा / Acre</label>
                    <input type="number" step="0.5" min="0" value="0" id="calcBigha" class="form-control form-control-sm agro-num">
                </div>
                <div class="col-4">
                    <label for="calcKatha" class="form-label small fw-medium mb-1">कट्ठा</label>
                    <input type="number" step="0.5" min="0" value="5" id="calcKatha" class="form-control form-control-sm agro-num">
                </div>
                <div class="col-4">
                    <label for="calcDhur" class="form-label small fw-medium mb-1">धुर</label>
                    <input type="number" step="1" min="0" value="0" id="calcDhur" class="form-control form-control-sm agro-num">
                </div>
            </div>

            <div class="row g-2 mb-3">
                <div class="col-8">
                    <label for="calcWorkRate" class="form-label small fw-medium mb-1">Machine &amp; Work Type</label>
                    <select id="calcWorkRate" class="form-select form-select-sm">
                        <?php foreach ($rateMaster as $rate): ?>
                            <option value="<?= (int) $rate['id'] ?>" data-rate="<?= e((string) $rate['rate_per_katha']) ?>" <?= $rate['id'] === 2 ? 'selected' : '' ?>>
                                <?= e($rate['machine']) ?> — <?= e($rate['work_type']) ?> (₹<?= e((string) $rate['rate_per_katha']) ?>/कट्ठा)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-4">
                    <label for="calcCustomRate" class="form-label small fw-medium mb-1">Rate (₹/कट्ठा)</label>
                    <input type="number" step="5" min="0" value="100" id="calcCustomRate" class="form-control form-control-sm agro-num">
                </div>
            </div>

            <div class="p-3 rounded-3 border bg-light">
                <div class="d-flex justify-content-between small mb-1">
                    <span class="text-muted">कुल क्षेत्रफल (कट्ठा):</span>
                    <strong id="outTotalKatha" class="agro-num">5 कट्ठा</strong>
                </div>
                <div class="d-flex justify-content-between small mb-2">
                    <span class="text-muted">Decimal में:</span>
                    <strong id="outTotalDecimal" class="agro-num">25 Decimal</strong>
                </div>
                <div class="d-flex justify-content-between align-items-center pt-2 border-top">
                    <span class="fw-semibold text-dark">अनुमानित राशि (Expected):</span>
                    <span id="outExpectedAmount" class="fs-4 fw-bold text-success agro-num">₹500</span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3" id="daily-work">
    <div class="col-12 col-xl-8">
        <div class="agro-card p-3 p-md-4">
            <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
                <div>
                    <h2 class="h6 fw-bold mb-0">हाल के काम (Recent Daily Work Preview)</h2>
                    <div class="small text-muted">Phase 3 में MySQL CRUD, Customer Hisab और Payment Split से जुड़ेगा</div>
                </div>
                <span class="badge bg-primary-subtle text-primary border border-primary-subtle">Phase 1 Shell</span>
            </div>

            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0 small">
                    <thead class="table-light">
                    <tr>
                        <th>Date</th>
                        <th>Customer</th>
                        <th>Work Type</th>
                        <th>Area</th>
                        <th class="text-end">Expected</th>
                        <th class="text-end">Paid</th>
                        <th class="text-end">Due</th>
                    </tr>
                    </thead>
                    <tbody>
                    <?php foreach ($recentWorks as $row): ?>
                        <tr>
                            <td class="text-muted text-nowrap"><?= e($row['date']) ?></td>
                            <td class="fw-medium"><?= e($row['customer']) ?></td>
                            <td><?= e($row['work']) ?></td>
                            <td class="text-nowrap"><?= e($row['land']) ?></td>
                            <td class="text-end agro-num"><?= format_inr((float) $row['expected']) ?></td>
                            <td class="text-end text-success agro-num"><?= format_inr((float) $row['paid']) ?></td>
                            <td class="text-end agro-num">
                                <?php if ($row['due'] > 0): ?>
                                    <span class="badge bg-danger-subtle text-danger"><?= format_inr((float) $row['due']) ?></span>
                                <?php else: ?>
                                    <span class="badge bg-success-subtle text-success">Settled</span>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <div class="col-12 col-xl-4">
        <div class="agro-card p-3 p-md-4 h-100">
            <h2 class="h6 fw-bold mb-3">Agriculture Rate Master</h2>
            <div class="list-group list-group-flush small">
                <?php foreach ($rateMaster as $rate): ?>
                    <div class="list-group-item px-0 d-flex justify-content-between align-items-center">
                        <div>
                            <div class="fw-semibold text-dark"><?= e($rate['machine']) ?></div>
                            <div class="text-muted"><?= e($rate['work_type']) ?></div>
                        </div>
                        <span class="badge bg-success-subtle text-success border border-success-subtle fs-6 agro-num">
                            <?= format_inr((float) $rate['rate_per_katha']) ?>/कट्ठा
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
