<?php
/**
 * AgroLedger - Android Offline-First Sync Service (Pull Snapshot & Batch Push)
 * Tenant-isolated by business_id.
 */

declare(strict_types=1);

require_once __DIR__ . '/customer_service.php';
require_once __DIR__ . '/rate_service.php';
require_once __DIR__ . '/work_service.php';
require_once __DIR__ . '/expense_service.php';
require_once __DIR__ . '/payment_service.php';

/**
 * Pull full tenant dataset for Android local offline cache.
 *
 * @return array<string, mixed>
 */
function sync_pull_snapshot(PDO $pdo, int $businessId): array
{
    return [
        'server_time' => date(DATE_ATOM),
        'kpis' => work_dashboard_kpis($pdo, $businessId),
        'chart_7d' => dashboard_7day_series($pdo, $businessId),
        'work_types' => rate_list_work_types($pdo, $businessId),
        'rates' => rate_list_all($pdo, $businessId, true),
        'customers' => customer_list_with_hisab($pdo, $businessId),
        'works' => work_list($pdo, $businessId, ['limit' => 200]),
        'expenses' => expense_list($pdo, $businessId, ['limit' => 200]),
        'payments' => payment_list($pdo, $businessId, ['limit' => 200]),
        'advances' => advance_list($pdo, $businessId),
        'due_list' => due_list_customers($pdo, $businessId),
    ];
}

/**
 * Process a batch of offline mutations queued on Android while disconnected.
 *
 * Each item: { client_ref: string, action: string, payload: array }
 * Supported actions: customer_create, work_create, expense_create, payment_record, advance_record
 *
 * @param array<int, array<string, mixed>> $operations
 * @return array{applied:int,failed:int,results:array<int,array<string,mixed>>}
 */
function sync_push_batch(PDO $pdo, int $businessId, int $userId, array $operations): array
{
    $results = [];
    $applied = 0;
    $failed = 0;

    foreach ($operations as $idx => $op) {
        $clientRef = (string) ($op['client_ref'] ?? ('op-' . $idx));
        $action = (string) ($op['action'] ?? '');
        $payload = isset($op['payload']) && is_array($op['payload']) ? $op['payload'] : [];

        $res = match ($action) {
            'customer_create' => customer_create($pdo, $businessId, $payload),
            'work_create' => work_create($pdo, $businessId, $userId, $payload),
            'expense_create' => expense_create($pdo, $businessId, $userId, $payload),
            'payment_record' => payment_record($pdo, $businessId, $payload),
            'advance_record' => advance_record($pdo, $businessId, $payload),
            default => ['ok' => false, 'error' => "Unsupported sync action: {$action}", 'id' => null],
        };

        if (!empty($res['ok'])) {
            $applied++;
            $results[] = [
                'client_ref' => $clientRef,
                'action' => $action,
                'status' => 'ok',
                'server_id' => $res['id'] ?? null,
            ];
        } else {
            $failed++;
            $results[] = [
                'client_ref' => $clientRef,
                'action' => $action,
                'status' => 'error',
                'error' => (string) ($res['error'] ?? 'Unknown error'),
            ];
        }
    }

    return [
        'applied' => $applied,
        'failed' => $failed,
        'results' => $results,
    ];
}
