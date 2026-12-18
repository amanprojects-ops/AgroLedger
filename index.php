<?php
/**
 * AgroLedger - Phase 1 Light Professional Dashboard
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/land_measurement.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/rate_service.php';
require_once __DIR__ . '/includes/services/work_service.php';
require_once __DIR__ . '/includes/services/expense_service.php';

$pdo = agro_page_bootstrap();

$pageTitle = 'Business Overview';
$activePage = 'dashboard';
$business = current_business();
$businessId = (int) $business['id'];
$rateMaster = default_rate_master();

$kpis = [
    'today_work' => 4650.0,
    'today_katha' => 52.0,
    'today_count' => 6,
    'today_expense' => 1150.0,
    'total_due' => 14850.0,
    'due_customers' => 11,
    'advance_balance' => 3200.0,
];

// Sample preview records when MySQL is offline
$recentWorks = [
    ['id' => 0, 'work_date' => date('d M Y'), 'customer_name' => 'Suresh Mandal', 'work_summary' => 'Rotavator · Samar', 'total_katha' => 5, 'expected_amount' => 500, 'paid_amount' => 500, 'due_amount' => 0],
    ['id' => 0, 'work_date' => date('d M Y'), 'customer_name' => 'Mahesh Yadav', 'work_summary' => 'Cultivator · Samar + Chowki', 'total_katha' => 10, 'expected_amount' => 900, 'paid_amount' => 500, 'due_amount' => 400],
    ['id' => 0, 'work_date' => date('d M Y', strtotime('-1 day')), 'customer_name' => 'Rajesh Bhagat', 'work_summary' => 'Rotavator · Chas', 'total_katha' => 20, 'expected_amount' => 1600, 'paid_amount' => 1000, 'due_amount' => 600],
    ['id' => 0, 'work_date' => date('d M Y', strtotime('-1 day')), 'customer_name' => 'Dinesh Jha', 'work_summary' => 'Cultivator · Chas', 'total_katha' => 8.5, 'expected_amount' => 595, 'paid_amount' => 595, 'due_amount' => 0],
];

$chartSeries = [
    'labels' => ['Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat', 'Today'],
    'income' => [3200, 4100, 2850, 5400, 4800, 6200, 4650],
    'expense' => [1100, 1450, 900, 1800, 1250, 1900, 1150],
];

// Load live tenant KPIs, work rates, and recent work records when MySQL is online
if ($pdo !== null) {
    try {
        $dbRates = rate_list_all($pdo, $businessId, true);
        if (!empty($dbRates)) {
            $rateMaster = $dbRates;
        }
        $kpis = work_dashboard_kpis($pdo, $businessId);
        $recentWorks = work_list($pdo, $businessId, ['limit' => 8]);
        $chartSeries = dashboard_7day_series($pdo, $businessId);
    } catch (Throwable $e) {
        // Fallback gracefully if tables are not yet imported.
    }
}

// Filter agriculture land rates for the Saharsa Land & Rate Calculator
$landRates = array_values(array_filter(
    $rateMaster,
    static fn(array $r): bool => ($r['category'] ?? 'land') === 'land'
));
if (empty($landRates)) {
    $landRates = default_rate_master();
}
$calcSelectedRateId = (int) ($landRates[0]['id'] ?? 0);
$calcInitialRate = (float) ($landRates[0]['rate_per_katha'] ?? 100.0);
foreach ($landRates as $lr) {
    if (stripos((string) ($lr['work_type'] ?? ''), 'samar') !== false) {
        $calcSelectedRateId = (int) $lr['id'];
        $calcInitialRate = (float) $lr['rate_per_katha'];
        break;
    }
}

require __DIR__ . '/includes/layout_header.php';
?>

<div class="row g-3 mb-4">
    <div class="col-12 col-sm-6 col-xl-3">
        <div class="agro-card agro-kpi-card">
            <div class="d-flex justify-content-between align-items-start">
                <div>
                    <div class="small text-muted fw-medium">आज का काम और कमाई</div>
                    <div class="agro-kpi-value text-dark mt-1"><?= format_inr((float) $kpis['today_work']) ?></div>
                    <div class="small text-success mt-1"><i class="bi bi-check-circle me-1"></i><?= (int) $kpis['today_count'] ?> खेत · <?= e((string) $kpis['today_katha']) ?> कट्ठा</div>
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
                    <div class="agro-kpi-value text-dark mt-1"><?= format_inr((float) $kpis['today_expense']) ?></div>
                    <div class="small text-warning-emphasis mt-1"><i class="bi bi-fuel-pump me-1"></i>Tractor &amp; Driver Expenses</div>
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
                    <div class="agro-kpi-value text-danger mt-1"><?= format_inr((float) $kpis['total_due']) ?></div>
                    <div class="small text-muted mt-1"><i class="bi bi-people me-1"></i><?= (int) $kpis['due_customers'] ?> ग्राहकों पर बकाया</div>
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
                    <div class="agro-kpi-value text-primary mt-1"><?= format_inr((float) $kpis['advance_balance']) ?></div>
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
                <span class="badge bg-light text-dark border"><?= $pdo !== null ? 'Live MySQL' : 'Preview' ?></span>
            </div>
            <div style="height: 260px;">
                <canvas id="incomeExpenseChart"
                        data-labels="<?= e((string) json_encode($chartSeries['labels'])) ?>"
                        data-income="<?= e((string) json_encode($chartSeries['income'])) ?>"
                        data-expense="<?= e((string) json_encode($chartSeries['expense'])) ?>"></canvas>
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
                        <?php foreach ($landRates as $rate): ?>
                            <option value="<?= (int) $rate['id'] ?>" data-rate="<?= e((string) $rate['rate_per_katha']) ?>" <?= (int) $rate['id'] === $calcSelectedRateId ? 'selected' : '' ?>>
                                <?= e($rate['machine']) ?> — <?= e($rate['work_type']) ?> (₹<?= e((string) $rate['rate_per_katha']) ?>/कट्ठा)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-4">
                    <label for="calcCustomRate" class="form-label small fw-medium mb-1">Rate (₹/कट्ठा)</label>
                    <input type="number" step="5" min="0" value="<?= e((string) $calcInitialRate) ?>" id="calcCustomRate" class="form-control form-control-sm agro-num">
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
                    <h2 class="h6 fw-bold mb-0">हाल के काम (Recent Daily Work)</h2>
                    <div class="small text-muted"><?= $pdo !== null ? 'Live MySQL tenant records' : 'Demo Preview (MySQL offline)' ?></div>
                </div>
                <div class="d-flex gap-2">
                    <a href="work.php" class="btn btn-success btn-sm"><i class="bi bi-plus-lg me-1"></i>Add Work</a>
                    <a href="work_history.php" class="btn btn-outline-secondary btn-sm">View All</a>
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
                    </tr>
                    </thead>
                    <tbody>
                    <?php if (empty($recentWorks)): ?>
                        <tr><td colspan="7" class="text-center text-muted py-4">अभी कोई काम दर्ज नहीं है। <a href="work.php">पहला काम जोड़ें</a>।</td></tr>
                    <?php else: ?>
                        <?php foreach ($recentWorks as $row): ?>
                            <tr>
                                <td class="text-muted text-nowrap"><?= e((string) $row['work_date']) ?></td>
                                <td class="fw-medium"><?= e((string) $row['customer_name']) ?></td>
                                <td><?= e((string) $row['work_summary']) ?></td>
                                <td class="text-end text-nowrap agro-num">
                                    <?php if ((float) $row['total_katha'] > 0): ?>
                                        <?= e((string) $row['total_katha']) ?> कट्ठा
                                    <?php elseif ((float) ($row['quantity'] ?? 0) > 0): ?>
                                        <?= e((string) $row['quantity']) ?> <?= e((string) ($row['unit_label'] ?? '')) ?>
                                    <?php else: ?>
                                        Fixed
                                    <?php endif; ?>
                                </td>
                                <td class="text-end agro-num"><?= format_inr((float) $row['expected_amount']) ?></td>
                                <td class="text-end text-success agro-num"><?= format_inr((float) $row['paid_amount']) ?></td>
                                <td class="text-end agro-num">
                                    <?php if ((float) $row['due_amount'] > 0): ?>
                                        <span class="badge bg-danger-subtle text-danger"><?= format_inr((float) $row['due_amount']) ?></span>
                                    <?php else: ?>
                                        <span class="badge bg-success-subtle text-success">Settled</span>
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
                            <?= format_inr((float) $rate['rate_per_katha']) ?>/<?= e((string) ($rate['unit_label'] ?? 'कट्ठा')) ?>
                        </span>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
