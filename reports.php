<?php
/**
 * AgroLedger - Reports & Export (Daily, Monthly, Income vs Expense, Customer Due, Work Type)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/report_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];

$tab = (string) ($_GET['tab'] ?? 'daily');
if (!in_array($tab, ['daily', 'monthly', 'income_expense', 'due', 'work_type'], true)) {
    $tab = 'daily';
}

$dateFrom = trim((string) ($_GET['date_from'] ?? date('Y-m-01')));
$dateTo = trim((string) ($_GET['date_to'] ?? date('Y-m-d')));
$year = max(2020, min(2099, (int) ($_GET['year'] ?? date('Y'))));
$export = (string) ($_GET['export'] ?? '');
$printMode = isset($_GET['print']) && $_GET['print'] === '1';

$summary = [
    'total_work_amount' => 0.0,
    'total_katha' => 0.0,
    'work_count' => 0,
    'total_collected' => 0.0,
    'total_expense' => 0.0,
    'net_profit' => 0.0,
    'net_cash_flow' => 0.0,
];
$expenseCatSummary = ['tractor' => 0.0, 'driver' => 0.0, 'other' => 0.0, 'total' => 0.0];
$dailyRows = [];
$monthlyRows = [];
$dueRows = [];
$workTypeRows = [];

if ($pdo !== null) {
    $summary = report_summary_metrics($pdo, $businessId, $dateFrom, $dateTo);
    $expenseCatSummary = expense_summary_by_category($pdo, $businessId, $dateFrom, $dateTo);
    $dailyRows = report_daily_breakdown($pdo, $businessId, $dateFrom, $dateTo);
    $monthlyRows = report_monthly_breakdown($pdo, $businessId, $year);
    $dueRows = due_list_customers($pdo, $businessId);
    $workTypeRows = report_by_work_type($pdo, $businessId, $dateFrom, $dateTo);
}

// Handle Excel (UTF-8 CSV) Export
if ($export === 'csv') {
    $headers = [];
    $csvRows = [];
    $filename = "agroledger_{$tab}_{$business['code']}_" . date('Ymd') . '.csv';

    if ($tab === 'monthly') {
        $headers = ['Month', 'Jobs', 'Total Katha', 'Work Income (INR)', 'Collected (INR)', 'Expense (INR)', 'Net Profit (INR)'];
        foreach ($monthlyRows as $r) {
            $csvRows[] = [$r['label'], $r['jobs'], $r['katha'], $r['work_amount'], $r['collected'], $r['expense'], $r['net_profit']];
        }
    } elseif ($tab === 'due') {
        $headers = ['Customer', 'Mobile', 'Village', 'Total Work (INR)', 'Total Paid (INR)', 'Due Amount (INR)', 'Advance Balance (INR)'];
        foreach ($dueRows as $r) {
            $csvRows[] = [$r['name'], $r['phone'] ?? '', $r['village'] ?? '', $r['total_work'], $r['total_paid'], $r['due_amount'], $r['advance_balance']];
        }
    } elseif ($tab === 'work_type') {
        $headers = ['Work Type', 'Jobs', 'Total Katha', 'Expected Amount (INR)', 'Spot Paid (INR)', 'Work Due (INR)'];
        foreach ($workTypeRows as $r) {
            $csvRows[] = [$r['work_summary'], $r['jobs'], $r['total_katha'], $r['expected_amount'], $r['spot_paid'], $r['work_due']];
        }
    } else {
        $headers = ['Date', 'Jobs', 'Total Katha', 'Work Income (INR)', 'Collected (INR)', 'Expense (INR)', 'Net Profit (INR)'];
        foreach ($dailyRows as $r) {
            $csvRows[] = [$r['date'], $r['jobs'], $r['katha'], $r['work_amount'], $r['collected'], $r['expense'], $r['net_profit']];
        }
    }

    header('Content-Type: text/csv; charset=utf-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    echo report_build_csv($headers, $csvRows);
    exit;
}

$pageTitle = 'Reports & Export';
$activePage = 'reports';

require __DIR__ . '/includes/layout_header.php';
?>

<div class="d-print-block d-none mb-3 pb-2 border-bottom">
    <h2 class="h4 fw-bold mb-0"><?= e($business['name']) ?> (<?= e($business['code']) ?>)</h2>
    <div class="small text-muted">
        Report: <?= e(ucwords(str_replace('_', ' ', $tab))) ?> · Range: <?= e($dateFrom) ?> to <?= e($dateTo) ?> · Printed <?= date('d M Y H:i') ?>
    </div>
</div>

<div class="agro-card p-3 p-md-4 mb-3 no-print">
    <div class="d-flex flex-wrap justify-content-between align-items-center gap-2 mb-3">
        <ul class="nav nav-pills small gap-1">
            <li class="nav-item"><a class="nav-link <?= $tab === 'daily' ? 'active bg-success' : 'text-dark' ?>" href="?tab=daily&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>">Daily Report</a></li>
            <li class="nav-item"><a class="nav-link <?= $tab === 'monthly' ? 'active bg-success' : 'text-dark' ?>" href="?tab=monthly&year=<?= $year ?>">Monthly Report</a></li>
            <li class="nav-item"><a class="nav-link <?= $tab === 'income_expense' ? 'active bg-success' : 'text-dark' ?>" href="?tab=income_expense&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>">Income vs Expense</a></li>
            <li class="nav-item"><a class="nav-link <?= $tab === 'due' ? 'active bg-success' : 'text-dark' ?>" href="?tab=due">Customer Due</a></li>
            <li class="nav-item"><a class="nav-link <?= $tab === 'work_type' ? 'active bg-success' : 'text-dark' ?>" href="?tab=work_type&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>">Work Type</a></li>
        </ul>

        <div class="d-flex gap-2">
            <a href="?tab=<?= e($tab) ?>&date_from=<?= e($dateFrom) ?>&date_to=<?= e($dateTo) ?>&year=<?= $year ?>&export=csv" class="btn btn-outline-success btn-sm">
                <i class="bi bi-file-earmark-excel me-1"></i>Export Excel (CSV)
            </a>
            <button type="button" onclick="window.print()" class="btn btn-outline-secondary btn-sm">
                <i class="bi bi-printer me-1"></i>Print / Save PDF
            </button>
        </div>
    </div>

    <?php if ($tab === 'monthly'): ?>
        <form method="get" action="reports.php" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="monthly">
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">Year</label>
                <input type="number" name="year" min="2020" max="2099" value="<?= $year ?>" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-2">
                <button type="submit" class="btn btn-success btn-sm w-100">Load Year</button>
            </div>
        </form>
    <?php elseif ($tab !== 'due'): ?>
        <form method="get" action="reports.php" class="row g-2 align-items-end">
            <input type="hidden" name="tab" value="<?= e($tab) ?>">
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">From Date</label>
                <input type="date" name="date_from" value="<?= e($dateFrom) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-6 col-md-3">
                <label class="form-label small fw-semibold mb-1">To Date</label>
                <input type="date" name="date_to" value="<?= e($dateTo) ?>" class="form-control form-control-sm">
            </div>
            <div class="col-12 col-md-2">
                <button type="submit" class="btn btn-success btn-sm w-100">Apply</button>
            </div>
        </form>
    <?php endif; ?>
</div>

<div class="row g-3 mb-3">
    <div class="col-6 col-md-3">
        <div class="agro-card p-3">
            <div class="small text-muted">Total Work Billed</div>
            <div class="fs-5 fw-bold agro-num"><?= format_inr($summary['total_work_amount']) ?></div>
            <div class="small text-muted"><?= (int) $summary['work_count'] ?> jobs · <?= e((string) $summary['total_katha']) ?> कट्ठा</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="agro-card p-3">
            <div class="small text-muted">Cash Collected</div>
            <div class="fs-5 fw-bold text-success agro-num"><?= format_inr($summary['total_collected']) ?></div>
            <div class="small text-muted">Spot + Recovery</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="agro-card p-3">
            <div class="small text-muted">Total Expenses</div>
            <div class="fs-5 fw-bold text-warning-emphasis agro-num"><?= format_inr($summary['total_expense']) ?></div>
            <div class="small text-muted">Tractor + Driver + Other</div>
        </div>
    </div>
    <div class="col-6 col-md-3">
        <div class="agro-card p-3">
            <div class="small text-muted">Net Profit (Work - Expense)</div>
            <div class="fs-5 fw-bold <?= $summary['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?> agro-num"><?= format_inr($summary['net_profit']) ?></div>
            <div class="small text-muted">Cash Flow: <?= format_inr($summary['net_cash_flow']) ?></div>
        </div>
    </div>
</div>

<?php if ($tab === 'monthly'): ?>
    <div class="agro-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-3">Monthly Report — <?= $year ?></h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                <tr>
                    <th>Month</th>
                    <th class="text-end">Jobs</th>
                    <th class="text-end">Katha</th>
                    <th class="text-end">Work Income</th>
                    <th class="text-end">Collected</th>
                    <th class="text-end">Expense</th>
                    <th class="text-end">Net Profit</th>
                </tr>
                </thead>
                <tbody>
                <?php foreach ($monthlyRows as $r): ?>
                    <tr>
                        <td class="fw-semibold"><?= e($r['label']) ?></td>
                        <td class="text-end agro-num"><?= (int) $r['jobs'] ?></td>
                        <td class="text-end agro-num"><?= e((string) $r['katha']) ?></td>
                        <td class="text-end agro-num"><?= format_inr((float) $r['work_amount']) ?></td>
                        <td class="text-end text-success agro-num"><?= format_inr((float) $r['collected']) ?></td>
                        <td class="text-end text-warning-emphasis agro-num"><?= format_inr((float) $r['expense']) ?></td>
                        <td class="text-end fw-semibold agro-num <?= $r['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= format_inr((float) $r['net_profit']) ?></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'due'): ?>
    <div class="agro-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-3">Customer Due Report (<?= count($dueRows) ?>)</h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                <tr>
                    <th>Customer</th>
                    <th>Mobile</th>
                    <th>Village</th>
                    <th class="text-end">Total Work</th>
                    <th class="text-end">Total Paid</th>
                    <th class="text-end">Due Amount</th>
                    <th class="text-end">Advance</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($dueRows)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">कोई बकाया नहीं है।</td></tr>
                <?php else: ?>
                    <?php foreach ($dueRows as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= e((string) $r['name']) ?></td>
                            <td><?= e((string) ($r['phone'] ?? '—')) ?></td>
                            <td><?= e((string) ($r['village'] ?? '—')) ?></td>
                            <td class="text-end agro-num"><?= format_inr((float) $r['total_work']) ?></td>
                            <td class="text-end text-success agro-num"><?= format_inr((float) $r['total_paid']) ?></td>
                            <td class="text-end text-danger fw-bold agro-num"><?= format_inr((float) $r['due_amount']) ?></td>
                            <td class="text-end text-primary agro-num"><?= format_inr((float) $r['advance_balance']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php elseif ($tab === 'work_type'): ?>
    <div class="agro-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-3">Work Type Performance Report</h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                <tr>
                    <th>Machine &amp; Work Type</th>
                    <th class="text-end">Jobs</th>
                    <th class="text-end">Total Katha</th>
                    <th class="text-end">Expected Amount</th>
                    <th class="text-end">Spot Paid</th>
                    <th class="text-end">Due</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($workTypeRows)): ?>
                    <tr><td colspan="6" class="text-center text-muted py-4">इस अवधि में कोई work रिकॉर्ड नहीं मिला।</td></tr>
                <?php else: ?>
                    <?php foreach ($workTypeRows as $r): ?>
                        <tr>
                            <td class="fw-semibold"><?= e((string) $r['work_summary']) ?></td>
                            <td class="text-end agro-num"><?= (int) $r['jobs'] ?></td>
                            <td class="text-end agro-num"><?= e((string) $r['total_katha']) ?></td>
                            <td class="text-end agro-num"><?= format_inr((float) $r['expected_amount']) ?></td>
                            <td class="text-end text-success agro-num"><?= format_inr((float) $r['spot_paid']) ?></td>
                            <td class="text-end text-danger agro-num"><?= format_inr((float) $r['work_due']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>

<?php else: ?>
    <?php if ($tab === 'income_expense'): ?>
        <div class="agro-card p-3 p-md-4 mb-3">
            <h2 class="h6 fw-bold mb-3">Expense Category Breakdown (<?= e($dateFrom) ?> to <?= e($dateTo) ?>)</h2>
            <div class="row g-2 small">
                <div class="col-4"><div class="p-2 bg-light border rounded">Tractor: <strong class="agro-num"><?= format_inr($expenseCatSummary['tractor']) ?></strong></div></div>
                <div class="col-4"><div class="p-2 bg-light border rounded">Driver: <strong class="agro-num"><?= format_inr($expenseCatSummary['driver']) ?></strong></div></div>
                <div class="col-4"><div class="p-2 bg-light border rounded">Other: <strong class="agro-num"><?= format_inr($expenseCatSummary['other']) ?></strong></div></div>
            </div>
        </div>
    <?php endif; ?>

    <div class="agro-card p-3 p-md-4">
        <h2 class="h6 fw-bold mb-3"><?= $tab === 'income_expense' ? 'Income vs Expense Daily Breakdown' : 'Daily Report' ?></h2>
        <div class="table-responsive">
            <table class="table table-hover align-middle mb-0 small">
                <thead class="table-light">
                <tr>
                    <th>Date</th>
                    <th class="text-end">Jobs</th>
                    <th class="text-end">Katha</th>
                    <th class="text-end">Work Income</th>
                    <th class="text-end">Collected</th>
                    <th class="text-end">Expense</th>
                    <th class="text-end">Net Profit</th>
                </tr>
                </thead>
                <tbody>
                <?php if (empty($dailyRows)): ?>
                    <tr><td colspan="7" class="text-center text-muted py-4">इस अवधि में कोई डेटा नहीं मिला।</td></tr>
                <?php else: ?>
                    <?php foreach ($dailyRows as $r): ?>
                        <tr>
                            <td class="fw-semibold text-nowrap"><?= e((string) $r['date']) ?></td>
                            <td class="text-end agro-num"><?= (int) $r['jobs'] ?></td>
                            <td class="text-end agro-num"><?= e((string) $r['katha']) ?></td>
                            <td class="text-end agro-num"><?= format_inr((float) $r['work_amount']) ?></td>
                            <td class="text-end text-success agro-num"><?= format_inr((float) $r['collected']) ?></td>
                            <td class="text-end text-warning-emphasis agro-num"><?= format_inr((float) $r['expense']) ?></td>
                            <td class="text-end fw-semibold agro-num <?= $r['net_profit'] >= 0 ? 'text-success' : 'text-danger' ?>"><?= format_inr((float) $r['net_profit']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
<?php endif; ?>

<?php if ($printMode): ?>
<script>window.addEventListener('load', () => window.print());</script>
<?php endif; ?>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
