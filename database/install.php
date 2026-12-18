<?php
/**
 * AgroLedger - CLI MySQL Database Schema & Seed Installer
 * Usage: php database/install.php
 */

declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit('CLI execution only.');
}

require_once dirname(__DIR__) . '/config/database.php';
require_once dirname(__DIR__) . '/includes/db_installer.php';

$cfg = agro_db_config();
foreach ($argv ?? [] as $arg) {
    if (str_starts_with($arg, '--db=')) {
        $cfg['dbname'] = agro_sanitize_db_name(substr($arg, 5));
    }
}

try {
    $pdo = agro_install_database($cfg, true, true);
    echo '[OK] Executed schema.sql and seed.sql' . PHP_EOL;
} catch (Throwable $e) {
    fwrite(STDERR, '[ERROR] Database installation failed: ' . $e->getMessage() . PHP_EOL);
    fwrite(STDERR, 'Make sure MySQL is started in XAMPP Control Panel.' . PHP_EOL);
    exit(1);
}

$countBusinesses = (int) $pdo->query('SELECT COUNT(*) FROM `businesses`')->fetchColumn();
$countUsers = (int) $pdo->query('SELECT COUNT(*) FROM `users`')->fetchColumn();

echo "AgroLedger database '{$cfg['dbname']}' is ready. Businesses: {$countBusinesses}, Users: {$countUsers}." . PHP_EOL;
