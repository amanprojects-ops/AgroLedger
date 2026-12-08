<?php
/**
 * AgroLedger - Business Settings, Security & Backup/Restore Service
 * Tenant-isolated by business_id with directory traversal & integrity verification.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/db_installer.php';
require_once dirname(__DIR__) . '/security.php';

/**
 * Fetch current tenant business profile.
 *
 * @return array<string, mixed>|null
 */
function settings_get_business_profile(PDO $pdo, int $businessId): ?array
{
    $stmt = $pdo->prepare('SELECT id, business_code, name, owner_name, phone, district, plan_tier, status FROM businesses WHERE id = ? LIMIT 1');
    $stmt->execute([$businessId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/**
 * Update tenant business details.
 *
 * @param array{name?:string,owner_name?:string,phone?:string,district?:string} $input
 * @return array{ok:bool,error:?string}
 */
function settings_update_business_profile(PDO $pdo, int $businessId, array $input): array
{
    $name = trim((string) ($input['name'] ?? ''));
    $owner = trim((string) ($input['owner_name'] ?? ''));
    $phone = sanitize_phone((string) ($input['phone'] ?? ''));
    $district = trim((string) ($input['district'] ?? 'Saharsa, Bihar'));

    if ($name === '' || $owner === '' || strlen($phone) < 10) {
        return ['ok' => false, 'error' => 'Business Name, Owner Name, और 10-digit Mobile Number भरें।'];
    }

    $stmt = $pdo->prepare(
        'UPDATE businesses SET name = ?, owner_name = ?, phone = ?, district = ? WHERE id = ?'
    );
    $stmt->execute([$name, $owner, $phone, $district ?: 'Saharsa, Bihar', $businessId]);

    if (!empty($_SESSION['auth_user']) && (int) $_SESSION['auth_user']['business_id'] === $businessId) {
        $_SESSION['auth_user']['business_name'] = $name;
        $_SESSION['auth_user']['district'] = $district ?: 'Saharsa, Bihar';
    }

    return ['ok' => true, 'error' => null];
}

/**
 * Fetch key-value settings for a business tenant.
 *
 * @return array<string, string>
 */
function settings_get_map(PDO $pdo, int $businessId): array
{
    $stmt = $pdo->prepare('SELECT setting_key, setting_value FROM settings WHERE business_id = ?');
    $stmt->execute([$businessId]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[(string) $row['setting_key']] = (string) ($row['setting_value'] ?? '');
    }
    return $map;
}

/**
 * Save key-value settings portably (works on both MySQL and SQLite).
 *
 * @param array<string, string> $pairs
 */
function settings_save_map(PDO $pdo, int $businessId, array $pairs): void
{
    $sel = $pdo->prepare('SELECT id FROM settings WHERE business_id = ? AND setting_key = ? LIMIT 1');
    $upd = $pdo->prepare('UPDATE settings SET setting_value = ? WHERE business_id = ? AND setting_key = ?');
    $ins = $pdo->prepare('INSERT INTO settings (business_id, setting_key, setting_value) VALUES (?, ?, ?)');

    foreach ($pairs as $key => $value) {
        $k = trim((string) $key);
        if ($k === '') {
            continue;
        }
        $sel->execute([$businessId, $k]);
        if ($sel->fetchColumn()) {
            $upd->execute([(string) $value, $businessId, $k]);
        } else {
            $ins->execute([$businessId, $k, (string) $value]);
        }
    }
}

/**
 * Change authenticated user password with current password verification.
 *
 * @return array{ok:bool,error:?string}
 */
function settings_change_password(PDO $pdo, int $businessId, int $userId, string $currentPassword, string $newPassword): array
{
    if (strlen($newPassword) < 6) {
        return ['ok' => false, 'error' => 'नया Password कम से कम 6 अक्षरों का होना चाहिए।'];
    }

    $stmt = $pdo->prepare('SELECT id, password_hash FROM users WHERE business_id = ? AND id = ? AND is_active = 1 LIMIT 1');
    $stmt->execute([$businessId, $userId]);
    $user = $stmt->fetch();

    if (!$user || !password_verify($currentPassword, (string) $user['password_hash'])) {
        return ['ok' => false, 'error' => 'वर्तमान (Current) Password गलत है।'];
    }

    $upd = $pdo->prepare('UPDATE users SET password_hash = ? WHERE business_id = ? AND id = ?');
    $upd->execute([password_hash($newPassword, PASSWORD_BCRYPT), $businessId, $userId]);
    record_audit_log($pdo, $businessId, $userId, 'password_changed', 'User updated password');

    return ['ok' => true, 'error' => null];
}

/**
 * Return and auto-create tenant-specific backup directory.
 */
function settings_backup_dir(int $businessId, ?string $baseDir = null): string
{
    $root = $baseDir ?? (dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'backups');
    $tenantDir = rtrim($root, '\\/') . DIRECTORY_SEPARATOR . 'biz_' . $businessId;
    if (!is_dir($tenantDir)) {
        mkdir($tenantDir, 0775, true);
    }
    return $tenantDir;
}

/**
 * Resolve a safe backup file path inside the tenant backup directory (prevents path traversal).
 */
function settings_safe_backup_path(int $businessId, string $filename, ?string $baseDir = null): ?string
{
    $cleanName = basename($filename);
    if ($cleanName !== $filename || !preg_match('/^[A-Za-z0-9_.\-]+\.json$/', $cleanName)) {
        return null;
    }
    $dir = settings_backup_dir($businessId, $baseDir);
    $full = $dir . DIRECTORY_SEPARATOR . $cleanName;
    if (!is_file($full)) {
        return null;
    }
    $realDir = realpath($dir);
    $realFile = realpath($full);
    if ($realDir === false || $realFile === false || !str_starts_with($realFile, $realDir)) {
        return null;
    }
    return $realFile;
}

/**
 * Format byte count into human-readable string.
 */
function settings_format_bytes(int $bytes): string
{
    if ($bytes < 1024) {
        return $bytes . ' B';
    }
    if ($bytes < 1048576) {
        return round($bytes / 1024, 1) . ' KB';
    }
    return round($bytes / 1048576, 2) . ' MB';
}

/**
 * List existing backup snapshots for the business tenant, newest first.
 *
 * @return array<int, array{filename:string,size_bytes:int,size_human:string,created_at:string,mtime:int}>
 */
function settings_list_backups(int $businessId, ?string $baseDir = null): array
{
    $dir = settings_backup_dir($businessId, $baseDir);
    $entries = scandir($dir) ?: [];
    $snapshots = [];

    foreach ($entries as $entry) {
        if ($entry === '.' || $entry === '..' || !str_ends_with($entry, '.json')) {
            continue;
        }
        $full = $dir . DIRECTORY_SEPARATOR . $entry;
        if (!is_file($full)) {
            continue;
        }
        $size = (int) filesize($full);
        $mtime = (int) filemtime($full);
        $snapshots[] = [
            'filename' => $entry,
            'size_bytes' => $size,
            'size_human' => settings_format_bytes($size),
            'created_at' => date('d M Y, H:i:s', $mtime),
            'mtime' => $mtime,
        ];
    }

    usort($snapshots, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
    return $snapshots;
}

/**
 * Create a tenant-isolated JSON backup snapshot with SHA-256 integrity checksum.
 *
 * @return array{ok:bool,error:?string,filename:?string}
 */
function settings_create_backup(PDO $pdo, int $businessId, ?string $baseDir = null): array
{
    $profile = settings_get_business_profile($pdo, $businessId);
    if ($profile === null) {
        return ['ok' => false, 'error' => 'Business tenant not found.', 'filename' => null];
    }

    $tables = [
        'customers',
        'work_types',
        'work_rates',
        'land_measurements',
        'work_records',
        'expenses',
        'payments',
        'advances',
        'settings',
    ];
    if (agro_table_exists($pdo, 'payment_links')) {
        $tables[] = 'payment_links';
    }

    $data = ['business' => $profile];
    foreach ($tables as $table) {
        $stmt = $pdo->prepare("SELECT * FROM {$table} WHERE business_id = ? ORDER BY id ASC");
        $stmt->execute([$businessId]);
        $data[$table] = $stmt->fetchAll();
    }

    $dataJson = (string) json_encode($data, JSON_UNESCAPED_UNICODE);
    $payload = [
        'app' => 'AgroLedger',
        'schema_version' => 1,
        'business_id' => $businessId,
        'created_at' => date(DATE_ATOM),
        'checksum' => hash('sha256', $dataJson),
        'data' => $data,
    ];

    $dir = settings_backup_dir($businessId, $baseDir);
    $filename = sprintf('agroledger_biz%d_%s.json', $businessId, date('Ymd_His'));
    $path = $dir . DIRECTORY_SEPARATOR . $filename;
    if (is_file($path)) {
        $filename = sprintf('agroledger_biz%d_%s_%s.json', $businessId, date('Ymd_His'), substr(bin2hex(random_bytes(2)), 0, 4));
        $path = $dir . DIRECTORY_SEPARATOR . $filename;
    }

    $encoded = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
    if (file_put_contents($path, $encoded) === false) {
        return ['ok' => false, 'error' => 'Failed to write backup file.', 'filename' => null];
    }

    return ['ok' => true, 'error' => null, 'filename' => $filename];
}

/**
 * Delete a tenant backup snapshot safely.
 *
 * @return array{ok:bool,error:?string}
 */
function settings_delete_backup(int $businessId, string $filename, ?string $baseDir = null): array
{
    $path = settings_safe_backup_path($businessId, $filename, $baseDir);
    if ($path === null) {
        return ['ok' => false, 'error' => 'Invalid or missing backup file.'];
    }
    if (!unlink($path)) {
        return ['ok' => false, 'error' => 'Could not delete backup file.'];
    }
    return ['ok' => true, 'error' => null];
}

/**
 * Helper to bulk-insert rows into a table preserving primary IDs from snapshot.
 *
 * @param array<int, array<string, mixed>> $rows
 */
function settings_restore_table_rows(PDO $pdo, string $table, array $rows): void
{
    if (empty($rows)) {
        return;
    }
    $columns = array_keys($rows[0]);
    $colList = implode(', ', $columns);
    $placeholders = implode(', ', array_fill(0, count($columns), '?'));
    $stmt = $pdo->prepare("INSERT INTO {$table} ({$colList}) VALUES ({$placeholders})");

    foreach ($rows as $row) {
        $values = [];
        foreach ($columns as $col) {
            $values[] = $row[$col] ?? null;
        }
        $stmt->execute($values);
    }
}

/**
 * Restore a tenant backup snapshot atomically after checksum & business_id verification.
 *
 * @return array{ok:bool,error:?string}
 */
function settings_restore_backup(PDO $pdo, int $businessId, string $filename, ?string $baseDir = null): array
{
    $path = settings_safe_backup_path($businessId, $filename, $baseDir);
    if ($path === null) {
        return ['ok' => false, 'error' => 'Invalid or missing backup file.'];
    }

    $decoded = json_decode((string) file_get_contents($path), true);
    if (!is_array($decoded) || !isset($decoded['data'], $decoded['checksum'], $decoded['business_id'])) {
        return ['ok' => false, 'error' => 'Corrupted backup format.'];
    }

    if ((int) $decoded['business_id'] !== $businessId) {
        return ['ok' => false, 'error' => 'Cross-tenant restore blocked.'];
    }

    $expectedChecksum = hash('sha256', (string) json_encode($decoded['data'], JSON_UNESCAPED_UNICODE));
    if (!hash_equals((string) $decoded['checksum'], $expectedChecksum)) {
        return ['ok' => false, 'error' => 'Backup checksum mismatch (file modified or corrupted).'];
    }

    $data = $decoded['data'];
    $hasPayLinks = agro_table_exists($pdo, 'payment_links');
    $deleteOrder = ['payments', 'advances', 'expenses', 'work_records', 'land_measurements', 'work_rates', 'work_types', 'customers', 'settings'];
    $insertOrder = ['customers', 'work_types', 'work_rates', 'land_measurements', 'work_records', 'expenses', 'payments', 'advances', 'settings'];
    if ($hasPayLinks) {
        array_unshift($deleteOrder, 'payment_links');
        $insertOrder[] = 'payment_links';
    }

    try {
        $pdo->beginTransaction();

        foreach ($deleteOrder as $table) {
            $del = $pdo->prepare("DELETE FROM {$table} WHERE business_id = ?");
            $del->execute([$businessId]);
        }

        if (!empty($data['business']) && is_array($data['business'])) {
            $b = $data['business'];
            $updBiz = $pdo->prepare('UPDATE businesses SET name = ?, owner_name = ?, phone = ?, district = ? WHERE id = ?');
            $updBiz->execute([
                (string) ($b['name'] ?? ''),
                (string) ($b['owner_name'] ?? ''),
                (string) ($b['phone'] ?? ''),
                (string) ($b['district'] ?? ''),
                $businessId,
            ]);
        }

        foreach ($insertOrder as $table) {
            if (!empty($data[$table]) && is_array($data[$table])) {
                settings_restore_table_rows($pdo, $table, $data[$table]);
            }
        }

        $pdo->commit();
        return ['ok' => true, 'error' => null];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Restore failed: ' . $e->getMessage()];
    }
}
