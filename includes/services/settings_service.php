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
 * Inspect and verify a decoded AgroLedger backup payload (schema metadata, checksum & record counts).
 *
 * @param mixed $decoded
 * @return array{
 *     valid:bool,
 *     checksum_ok:bool,
 *     error:?string,
 *     business_id:int,
 *     business_name:string,
 *     schema_version:int,
 *     created_at:string,
 *     counts:array<string, int>,
 *     total_records:int
 * }
 */
function settings_inspect_backup_payload(mixed $decoded): array
{
    $emptyCounts = [
        'customers' => 0,
        'work_types' => 0,
        'work_rates' => 0,
        'land_measurements' => 0,
        'work_records' => 0,
        'expenses' => 0,
        'payments' => 0,
        'advances' => 0,
        'settings' => 0,
        'payment_links' => 0,
    ];

    if (!is_array($decoded) || !isset($decoded['data'], $decoded['checksum'], $decoded['business_id']) || !is_array($decoded['data'])) {
        return [
            'valid' => false,
            'checksum_ok' => false,
            'error' => 'Corrupted or unsupported backup JSON format.',
            'business_id' => 0,
            'business_name' => '',
            'schema_version' => 0,
            'created_at' => '',
            'counts' => $emptyCounts,
            'total_records' => 0,
        ];
    }

    if (isset($decoded['app']) && (string) $decoded['app'] !== 'AgroLedger') {
        return [
            'valid' => false,
            'checksum_ok' => false,
            'error' => 'यह फ़ाइल AgroLedger backup नहीं है।',
            'business_id' => 0,
            'business_name' => '',
            'schema_version' => 0,
            'created_at' => '',
            'counts' => $emptyCounts,
            'total_records' => 0,
        ];
    }

    $data = $decoded['data'];
    $expectedChecksum = hash('sha256', (string) json_encode($data, JSON_UNESCAPED_UNICODE));
    $checksumOk = hash_equals((string) $decoded['checksum'], $expectedChecksum);

    $counts = $emptyCounts;
    $total = 0;
    foreach (array_keys($counts) as $table) {
        if (!empty($data[$table]) && is_array($data[$table])) {
            $c = count($data[$table]);
            $counts[$table] = $c;
            $total += $c;
        }
    }

    $bizName = '';
    if (!empty($data['business']) && is_array($data['business'])) {
        $bizName = (string) ($data['business']['name'] ?? '');
    }

    return [
        'valid' => true,
        'checksum_ok' => $checksumOk,
        'error' => $checksumOk ? null : 'Backup checksum mismatch (file modified or corrupted).',
        'business_id' => (int) $decoded['business_id'],
        'business_name' => $bizName,
        'schema_version' => max(1, (int) ($decoded['schema_version'] ?? 1)),
        'created_at' => (string) ($decoded['created_at'] ?? ''),
        'counts' => $counts,
        'total_records' => $total,
    ];
}

/**
 * List existing backup snapshots for the business tenant, newest first.
 *
 * @return array<int, array<string, mixed>>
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

        $meta = [
            'valid' => false,
            'checksum_ok' => false,
            'schema_version' => 1,
            'total_records' => 0,
            'counts' => [],
        ];
        if ($size > 0 && $size <= 16777216) {
            $raw = file_get_contents($full);
            if ($raw !== false) {
                $decoded = json_decode($raw, true);
                if (is_array($decoded)) {
                    $meta = settings_inspect_backup_payload($decoded);
                }
            }
        }

        $snapshots[] = [
            'filename' => $entry,
            'size_bytes' => $size,
            'size_human' => settings_format_bytes($size),
            'created_at' => date('d M Y, H:i:s', $mtime),
            'mtime' => $mtime,
            'checksum_ok' => (bool) ($meta['checksum_ok'] ?? false),
            'schema_version' => (int) ($meta['schema_version'] ?? 1),
            'total_records' => (int) ($meta['total_records'] ?? 0),
            'counts' => is_array($meta['counts'] ?? null) ? $meta['counts'] : [],
        ];
    }

    usort($snapshots, static fn(array $a, array $b): int => $b['mtime'] <=> $a['mtime']);
    return $snapshots;
}

/**
 * Build an in-memory tenant JSON backup payload + encoded JSON string.
 *
 * @return array{ok:bool,error:?string,filename:?string,encoded:?string,summary:?array<string, mixed>}
 */
function settings_build_backup_payload(PDO $pdo, int $businessId): array
{
    $profile = settings_get_business_profile($pdo, $businessId);
    if ($profile === null) {
        return ['ok' => false, 'error' => 'Business tenant not found.', 'filename' => null, 'encoded' => null, 'summary' => null];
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
        'schema_version' => 2,
        'business_id' => $businessId,
        'created_at' => date(DATE_ATOM),
        'checksum' => hash('sha256', $dataJson),
        'data' => $data,
    ];

    $filename = sprintf('agroledger_biz%d_%s.json', $businessId, date('Ymd_His'));
    $encoded = (string) json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);

    return [
        'ok' => true,
        'error' => null,
        'filename' => $filename,
        'encoded' => $encoded,
        'summary' => settings_inspect_backup_payload($payload),
    ];
}

/**
 * Generate a backup snapshot (optionally persisting it to server inventory) and return encoded JSON.
 *
 * @return array{ok:bool,error:?string,filename:?string,encoded:?string,summary:?array<string, mixed>}
 */
function settings_export_backup_json(PDO $pdo, int $businessId, bool $saveSnapshot = true, ?string $baseDir = null): array
{
    $built = settings_build_backup_payload($pdo, $businessId);
    if (!$built['ok']) {
        return $built;
    }

    $filename = (string) $built['filename'];
    $encoded = (string) $built['encoded'];

    if ($saveSnapshot) {
        $dir = settings_backup_dir($businessId, $baseDir);
        $path = $dir . DIRECTORY_SEPARATOR . $filename;
        if (is_file($path)) {
            $filename = sprintf('agroledger_biz%d_%s_%s.json', $businessId, date('Ymd_His'), substr(bin2hex(random_bytes(2)), 0, 4));
            $path = $dir . DIRECTORY_SEPARATOR . $filename;
        }
        if (file_put_contents($path, $encoded) === false) {
            return ['ok' => false, 'error' => 'Failed to write backup file.', 'filename' => null, 'encoded' => null, 'summary' => null];
        }
    }

    return [
        'ok' => true,
        'error' => null,
        'filename' => $filename,
        'encoded' => $encoded,
        'summary' => $built['summary'],
    ];
}

/**
 * Create a tenant-isolated JSON backup snapshot with SHA-256 integrity checksum.
 *
 * @return array{ok:bool,error:?string,filename:?string}
 */
function settings_create_backup(PDO $pdo, int $businessId, ?string $baseDir = null): array
{
    $res = settings_export_backup_json($pdo, $businessId, true, $baseDir);
    return [
        'ok' => $res['ok'],
        'error' => $res['error'],
        'filename' => $res['filename'],
    ];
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
 * Return list of actual columns in a whitelisted table on MySQL or SQLite.
 *
 * @return array<int, string>
 */
function settings_table_columns(PDO $pdo, string $table): array
{
    $allowed = [
        'businesses', 'customers', 'work_types', 'work_rates', 'land_measurements',
        'work_records', 'expenses', 'payments', 'advances', 'settings', 'payment_links',
    ];
    if (!in_array($table, $allowed, true) || !agro_table_exists($pdo, $table)) {
        return [];
    }

    $driver = strtolower((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME));
    if ($driver === 'sqlite') {
        $stmt = $pdo->query("PRAGMA table_info(`{$table}`)");
        $cols = [];
        foreach ($stmt->fetchAll() as $colInfo) {
            if (isset($colInfo['name'])) {
                $cols[] = (string) $colInfo['name'];
            }
        }
        return $cols;
    }

    $stmt = $pdo->prepare(
        'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? ORDER BY ORDINAL_POSITION'
    );
    $stmt->execute([$table]);
    $cols = [];
    foreach ($stmt->fetchAll() as $colInfo) {
        if (isset($colInfo['COLUMN_NAME'])) {
            $cols[] = (string) $colInfo['COLUMN_NAME'];
        }
    }
    return $cols;
}

/**
 * Helper to bulk-insert rows into a table preserving primary IDs from snapshot,
 * filtering columns safely against the target schema for cross-version compatibility.
 *
 * @param array<int, array<string, mixed>> $rows
 */
function settings_restore_table_rows(PDO $pdo, string $table, array $rows): void
{
    if (empty($rows)) {
        return;
    }

    $validCols = settings_table_columns($pdo, $table);
    $validMap = array_flip($validCols);
    $columns = array_values(array_filter(array_keys($rows[0]), static fn(string $c): bool => isset($validMap[$c])));
    if (empty($columns)) {
        return;
    }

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
 * Map a nullable or required foreign key ID using the remapped old->new ID table.
 */
function _settings_map_fk(array $map, mixed $rawId): ?int
{
    if ($rawId === null || $rawId === '') {
        return null;
    }
    $intId = (int) $rawId;
    if ($intId <= 0) {
        return null;
    }
    return $map[$intId] ?? null;
}

/**
 * Insert snapshot tables into a different business_id workspace while allocating fresh IDs
 * and remapping all internal foreign-key references cleanly.
 *
 * @param array<string, mixed> $data
 * @param array<int, string> $insertOrder
 */
function _settings_insert_remapped_tables(PDO $pdo, int $targetBusinessId, array $data, array $insertOrder): void
{
    $idMaps = [
        'customers' => [],
        'work_types' => [],
        'work_rates' => [],
        'land_measurements' => [],
        'work_records' => [],
        'expenses' => [],
        'payments' => [],
        'advances' => [],
        'payment_links' => [],
    ];

    $tokenExistsStmt = agro_table_exists($pdo, 'payment_links')
        ? $pdo->prepare('SELECT id FROM payment_links WHERE token = ? LIMIT 1')
        : null;

    foreach ($insertOrder as $table) {
        if (empty($data[$table]) || !is_array($data[$table])) {
            continue;
        }
        $rows = $data[$table];
        $validMap = array_flip(settings_table_columns($pdo, $table));
        $columns = array_values(array_filter(
            array_keys($rows[0]),
            static fn(string $c): bool => $c !== 'id' && isset($validMap[$c])
        ));
        if (!in_array('business_id', $columns, true) && isset($validMap['business_id'])) {
            $columns[] = 'business_id';
        }
        if (empty($columns)) {
            continue;
        }

        $colList = implode(', ', $columns);
        $placeholders = implode(', ', array_fill(0, count($columns), '?'));
        $stmt = $pdo->prepare("INSERT INTO {$table} ({$colList}) VALUES ({$placeholders})");

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $oldId = isset($row['id']) ? (int) $row['id'] : 0;
            $remapped = $row;
            $remapped['business_id'] = $targetBusinessId;

            if ($table === 'work_rates') {
                $mappedType = _settings_map_fk($idMaps['work_types'], $row['work_type_id'] ?? null);
                if ($mappedType === null) {
                    throw new RuntimeException('Missing parent work_type while remapping work_rates.');
                }
                $remapped['work_type_id'] = $mappedType;
            } elseif ($table === 'land_measurements') {
                $remapped['customer_id'] = _settings_map_fk($idMaps['customers'], $row['customer_id'] ?? null);
            } elseif ($table === 'work_records') {
                $mappedCust = _settings_map_fk($idMaps['customers'], $row['customer_id'] ?? null);
                if ($mappedCust === null) {
                    throw new RuntimeException('Missing parent customer while remapping work_records.');
                }
                $remapped['customer_id'] = $mappedCust;
                $remapped['work_rate_id'] = _settings_map_fk($idMaps['work_rates'], $row['work_rate_id'] ?? null);
                $remapped['land_measurement_id'] = _settings_map_fk($idMaps['land_measurements'], $row['land_measurement_id'] ?? null);
            } elseif ($table === 'payments') {
                $mappedCust = _settings_map_fk($idMaps['customers'], $row['customer_id'] ?? null);
                if ($mappedCust === null) {
                    throw new RuntimeException('Missing parent customer while remapping payments.');
                }
                $remapped['customer_id'] = $mappedCust;
                $remapped['work_record_id'] = _settings_map_fk($idMaps['work_records'], $row['work_record_id'] ?? null);
            } elseif ($table === 'advances') {
                $mappedCust = _settings_map_fk($idMaps['customers'], $row['customer_id'] ?? null);
                if ($mappedCust === null) {
                    throw new RuntimeException('Missing parent customer while remapping advances.');
                }
                $remapped['customer_id'] = $mappedCust;
            } elseif ($table === 'payment_links') {
                $mappedCust = _settings_map_fk($idMaps['customers'], $row['customer_id'] ?? null);
                if ($mappedCust === null) {
                    throw new RuntimeException('Missing parent customer while remapping payment_links.');
                }
                $remapped['customer_id'] = $mappedCust;
                $remapped['work_record_id'] = _settings_map_fk($idMaps['work_records'], $row['work_record_id'] ?? null);
                $remapped['paid_payment_id'] = _settings_map_fk($idMaps['payments'], $row['paid_payment_id'] ?? null);
                if ($tokenExistsStmt !== null && !empty($remapped['token'])) {
                    $tokenExistsStmt->execute([(string) $remapped['token']]);
                    if ($tokenExistsStmt->fetch()) {
                        $remapped['token'] = 'pay_' . bin2hex(random_bytes(10));
                    }
                }
            }

            $values = [];
            foreach ($columns as $col) {
                $values[] = $remapped[$col] ?? null;
            }
            $stmt->execute($values);
            if ($oldId > 0 && array_key_exists($table, $idMaps)) {
                $idMaps[$table][$oldId] = (int) $pdo->lastInsertId();
            }
        }
    }
}

/**
 * Validate and atomically execute a restore from a decoded backup array.
 *
 * @param array<string, mixed> $decoded
 * @return array{ok:bool,error:?string,remapped:bool,summary:?array<string, mixed>}
 */
function _settings_execute_restore_payload(PDO $pdo, int $businessId, array $decoded, bool $allowRemap = false): array
{
    $meta = settings_inspect_backup_payload($decoded);
    if (!$meta['valid']) {
        return ['ok' => false, 'error' => $meta['error'] ?? 'Corrupted backup format.', 'remapped' => false, 'summary' => null];
    }

    $isCrossTenant = ($meta['business_id'] !== $businessId);
    if ($isCrossTenant && !$allowRemap) {
        return [
            'ok' => false,
            'error' => 'Cross-tenant restore blocked (backup belongs to Business ID ' . $meta['business_id'] . ').',
            'remapped' => false,
            'summary' => $meta,
        ];
    }

    if (!$meta['checksum_ok']) {
        return [
            'ok' => false,
            'error' => 'Backup checksum mismatch (file modified or corrupted).',
            'remapped' => false,
            'summary' => $meta,
        ];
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
            $bizName = trim((string) ($b['name'] ?? ''));
            $ownerName = trim((string) ($b['owner_name'] ?? ''));
            $phone = trim((string) ($b['phone'] ?? ''));
            $district = trim((string) ($b['district'] ?? ''));
            if ($bizName !== '' && $ownerName !== '' && $phone !== '') {
                $updBiz = $pdo->prepare('UPDATE businesses SET name = ?, owner_name = ?, phone = ?, district = ? WHERE id = ?');
                $updBiz->execute([
                    $bizName,
                    $ownerName,
                    $phone,
                    $district !== '' ? $district : 'Saharsa, Bihar',
                    $businessId,
                ]);

                if (!empty($_SESSION['auth_user']) && (int) ($_SESSION['auth_user']['business_id'] ?? 0) === $businessId) {
                    $_SESSION['auth_user']['business_name'] = $bizName;
                    $_SESSION['auth_user']['district'] = $district !== '' ? $district : 'Saharsa, Bihar';
                }
            }
        }

        if ($isCrossTenant) {
            _settings_insert_remapped_tables($pdo, $businessId, $data, $insertOrder);
        } else {
            foreach ($insertOrder as $table) {
                if (!empty($data[$table]) && is_array($data[$table])) {
                    settings_restore_table_rows($pdo, $table, $data[$table]);
                }
            }
        }

        $pdo->commit();
        return ['ok' => true, 'error' => null, 'remapped' => $isCrossTenant, 'summary' => $meta];
    } catch (Throwable $e) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['ok' => false, 'error' => 'Restore failed: ' . $e->getMessage(), 'remapped' => false, 'summary' => $meta];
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

    $raw = file_get_contents($path);
    $decoded = $raw !== false ? json_decode($raw, true) : null;
    if (!is_array($decoded)) {
        return ['ok' => false, 'error' => 'Corrupted backup format.'];
    }

    $res = _settings_execute_restore_payload($pdo, $businessId, $decoded, false);
    return ['ok' => $res['ok'], 'error' => $res['error']];
}

/**
 * Validate and import an uploaded/raw AgroLedger JSON backup string.
 * Supports saving to snapshot inventory (`mode = 'save_only'`) or restoring immediately (`mode = 'restore'`),
 * with optional cross-workspace ID remapping (`allow_remap = true`).
 *
 * @param array{mode?:string,allow_remap?:bool,original_filename?:string} $options
 * @return array{ok:bool,error:?string,mode:string,filename:?string,remapped:bool,summary:?array<string, mixed>}
 */
function settings_import_backup_json(PDO $pdo, int $businessId, string $jsonContent, array $options = [], ?string $baseDir = null): array
{
    $mode = (($options['mode'] ?? 'restore') === 'save_only') ? 'save_only' : 'restore';
    $allowRemap = !empty($options['allow_remap']);

    if (str_starts_with($jsonContent, "\xEF\xBB\xBF")) {
        $jsonContent = substr($jsonContent, 3);
    }

    $trimmed = trim($jsonContent);
    if ($trimmed === '') {
        return ['ok' => false, 'error' => 'Uploaded backup file is empty.', 'mode' => $mode, 'filename' => null, 'remapped' => false, 'summary' => null];
    }
    if (strlen($trimmed) > 16777216) {
        return ['ok' => false, 'error' => 'Backup file exceeds 16 MB limit.', 'mode' => $mode, 'filename' => null, 'remapped' => false, 'summary' => null];
    }

    $decoded = json_decode($trimmed, true);
    if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
        return ['ok' => false, 'error' => 'अमान्य JSON फ़ाइल: ' . json_last_error_msg(), 'mode' => $mode, 'filename' => null, 'remapped' => false, 'summary' => null];
    }

    $meta = settings_inspect_backup_payload($decoded);
    if (!$meta['valid']) {
        return ['ok' => false, 'error' => $meta['error'] ?? 'Invalid backup structure.', 'mode' => $mode, 'filename' => null, 'remapped' => false, 'summary' => null];
    }
    if (!$meta['checksum_ok']) {
        return ['ok' => false, 'error' => 'Backup checksum mismatch (file modified or corrupted).', 'mode' => $mode, 'filename' => null, 'remapped' => false, 'summary' => $meta];
    }

    if ($mode === 'save_only') {
        if ($meta['business_id'] !== $businessId) {
            return [
                'ok' => false,
                'error' => 'यह backup दूसरे Business ID (' . $meta['business_id'] . ') का है। Inventory में सहेजने के बजाय "Upload & Restore Now" और "Remap Business ID" विकल्प चुनें।',
                'mode' => $mode,
                'filename' => null,
                'remapped' => false,
                'summary' => $meta,
            ];
        }

        $orig = preg_replace('/[^A-Za-z0-9_.\-]+/', '_', pathinfo((string) ($options['original_filename'] ?? 'imported'), PATHINFO_FILENAME));
        $orig = trim((string) $orig, '._-');
        if ($orig === '' || str_starts_with($orig, 'agroledger_')) {
            $saveName = sprintf('agroledger_import_biz%d_%s.json', $businessId, date('Ymd_His'));
        } else {
            $saveName = sprintf('import_%s_%s.json', substr($orig, 0, 32), date('Ymd_His'));
        }

        $dir = settings_backup_dir($businessId, $baseDir);
        $path = $dir . DIRECTORY_SEPARATOR . $saveName;
        if (is_file($path)) {
            $saveName = sprintf('import_biz%d_%s_%s.json', $businessId, date('Ymd_His'), substr(bin2hex(random_bytes(2)), 0, 4));
            $path = $dir . DIRECTORY_SEPARATOR . $saveName;
        }

        $encoded = (string) json_encode($decoded, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        if (file_put_contents($path, $encoded) === false) {
            return ['ok' => false, 'error' => 'Failed to save imported backup file.', 'mode' => $mode, 'filename' => null, 'remapped' => false, 'summary' => $meta];
        }

        return ['ok' => true, 'error' => null, 'mode' => 'save_only', 'filename' => $saveName, 'remapped' => false, 'summary' => $meta];
    }

    $res = _settings_execute_restore_payload($pdo, $businessId, $decoded, $allowRemap);
    return [
        'ok' => $res['ok'],
        'error' => $res['error'],
        'mode' => 'restore',
        'filename' => null,
        'remapped' => $res['remapped'],
        'summary' => $res['summary'],
    ];
}
