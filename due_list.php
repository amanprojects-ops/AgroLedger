<?php
/**
 * AgroLedger - Customer Due List (बकाया सूची) with Direct Settle & UPI QR (Phase 4/8)
 */

declare(strict_types=1);

require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/includes/helpers.php';
require_once __DIR__ . '/includes/auth.php';
require_once __DIR__ . '/includes/services/payment_service.php';

$pdo = agro_page_bootstrap();
$business = current_business();
$businessId = (int) $business['id'];
$authUser = auth_user();
$userId = $authUser && !empty($authUser['id']) ? (int) $authUser['id'] : null;
$pageTitle = 'Due List (बकाया सूची)';
$activePage = 'due_list';

if ($_SERVER['REQUEST_METHOD'] === 'POST' && $pdo !== null) {
    if (!verify_csrf($_POST['_csrf_token'] ?? null)) {
        flash_set('danger', 'Security token expired.');
        header('Location: due_list.php');
        exit;
    }

    if (($_POST['action'] ?? '') === 'settle_due') {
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
            flash_set('success', 'बकाया चुकता (Settled)! कुल ' . format_inr($res['settled_amount']) . ' दर्ज हुए।');
        } else {
            flash_set('danger', (string) $res['error']);
        }
    }

    header('Location: due_list.php');
    exit;
}

$dueCustomers = $pdo !== null ? due_list_customers($pdo, $businessId) : [];
$totalOutstanding = 0.0;
foreach ($dueCustomers as $c) {
    $totalOutstanding += (float) $c['due_amount'];
}

require __DIR__ . '/includes/layout_header.php';
?>

<div class="agro-card p-3 p-md-4 mb-3 d-flex flex-wrap justify-content-between align-items-center gap-2">
    <div>
        <div class="small text-muted">कुल बकाया राशि (Total Outstanding Due)</div>
        <div class="fs-3 fw-bold text-danger agro-num"><?= format_inr($totalOutstanding) ?></div>
    </div>
    <div class="d-flex gap-2">
        <a href="payments.php" class="btn btn-success btn-sm"><i class="bi bi-cash-coin me-1"></i>Collect Payment</a>
        <a href="customers.php" class="btn btn-outline-secondary btn-sm">All Customers</a>
    </div>
</div>

<div class="agro-card p-3 p-md-4">
    <h2 class="h6 fw-bold mb-3">Customers with Pending Due (<?= count($dueCustomers) ?>)</h2>
    <div class="table-responsive">
        <table class="table table-hover align-middle mb-0 small">
            <thead class="table-light">
            <tr>
                <th>Customer</th>
                <th>Village / Mobile</th>
                <th class="text-end">Total Work</th>
                <th class="text-end">Paid</th>
                <th class="text-end">Due Amount</th>
                <th class="text-end">Advance</th>
                <th class="text-end">Actions</th>
            </tr>
            </thead>
            <tbody>
            <?php if (empty($dueCustomers)): ?>
                <tr>
                    <td colspan="7" class="text-center text-muted py-4">
                        <?= $pdo === null ? 'MySQL connect होने पर यहाँ बकाया सूची दिखेगी।' : 'कोई बकाया राशि शेष नहीं है!' ?>
                    </td>
                </tr>
            <?php else: ?>
                <?php foreach ($dueCustomers as $c): ?>
                    <tr>
                        <td class="fw-semibold">
                            <a href="customers.php?view=<?= (int) $c['id'] ?>" class="text-decoration-none text-dark">
                                <?= e((string) $c['name']) ?>
                            </a>
                        </td>
                        <td class="text-muted">
                            <?= e((string) ($c['village'] ?? '—')) ?>
                            <?= !empty($c['phone']) ? ' · ' . e((string) $c['phone']) : '' ?>
                        </td>
                        <td class="text-end agro-num"><?= format_inr((float) $c['total_work']) ?></td>
                        <td class="text-end text-success agro-num"><?= format_inr((float) $c['total_paid']) ?></td>
                        <td class="text-end"><span class="badge bg-danger-subtle text-danger fs-6 agro-num"><?= format_inr((float) $c['due_amount']) ?></span></td>
                        <td class="text-end text-primary agro-num"><?= format_inr((float) $c['advance_balance']) ?></td>
                        <td class="text-end text-nowrap">
                            <button type="button"
                                    class="btn btn-success btn-sm py-0 px-2"
                                    data-agro-settle-btn
                                    data-customer-id="<?= (int) $c['id'] ?>"
                                    data-customer-name="<?= e((string) $c['name']) ?>"
                                    data-customer-phone="<?= e((string) ($c['phone'] ?? '')) ?>"
                                    data-total-work="<?= e((string) $c['total_work']) ?>"
                                    data-total-paid="<?= e((string) $c['total_paid']) ?>"
                                    data-due="<?= e((string) $c['due_amount']) ?>"
                                    data-advance="<?= e((string) $c['advance_balance']) ?>"
                                    data-action-url="due_list.php"
                                    data-return-url="due_list.php">
                                <i class="bi bi-check2-all me-1"></i>Direct Settle
                            </button>
                            <button type="button"
                                    class="btn btn-outline-primary btn-sm py-0 px-2"
                                    title="Generate Payment Link &amp; QR"
                                    data-agro-qr-btn
                                    data-customer-id="<?= (int) $c['id'] ?>"
                                    data-customer-name="<?= e((string) $c['name']) ?>"
                                    data-customer-phone="<?= e((string) ($c['phone'] ?? '')) ?>"
                                    data-amount="<?= e((string) $c['due_amount']) ?>"
                                    data-note="Due Collection - <?= e((string) $c['name']) ?>">
                                <i class="bi bi-qr-code me-1"></i>Pay / QR
                            </button>
                            <a href="payments.php?customer_id=<?= (int) $c['id'] ?>" class="btn btn-outline-success btn-sm py-0 px-2">Collect</a>
                            <a href="customers.php?view=<?= (int) $c['id'] ?>" class="btn btn-outline-secondary btn-sm py-0 px-2">Hisab</a>
                        </td>
                    </tr>
                <?php endforeach; ?>
            <?php endif; ?>
            </tbody>
        </table>
    </div>
</div>

<?php require __DIR__ . '/includes/layout_footer.php'; ?>
