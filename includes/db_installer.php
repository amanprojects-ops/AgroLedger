<?php
/**
 * AgroLedger - Shared Database Schema & Seed Importer
 */

declare(strict_types=1);

/**
 * Execute a .sql file against an active PDO connection.
 */
function agro_execute_sql_file(PDO $pdo, string $sqlFile): void
{
    if (!is_file($sqlFile)) {
        throw new RuntimeException("SQL file not found: {$sqlFile}");
    }

    $sql = (string) file_get_contents($sqlFile);
    $lines = preg_split('/\R/', $sql) ?: [];
    $clean = [];
    foreach ($lines as $line) {
        if (preg_match('/^\s*--/', $line)) {
            continue;
        }
        $clean[] = $line;
    }

    $statements = array_filter(
        array_map('trim', explode(';', implode("\n", $clean))),
        static fn(string $stmt): bool => $stmt !== ''
    );

    foreach ($statements as $statement) {
        $pdo->exec($statement);
    }
}

/**
 * Connect to MySQL server, create database if missing, and import schema + optional seed.
 *
 * @param array{host:string,port:string,dbname:string,username:string,password:string} $cfg
 */
function agro_install_database(array $cfg, bool $importSchema = true, bool $importSeed = true): PDO
{
    $host = trim((string) ($cfg['host'] ?? '127.0.0.1'));
    $port = trim((string) ($cfg['port'] ?? '3306'));
    $dbname = preg_replace('/[^A-Za-z0-9_]/', '', (string) ($cfg['dbname'] ?? 'agroledger')) ?: 'agroledger';
    $username = (string) ($cfg['username'] ?? 'root');
    $password = (string) ($cfg['password'] ?? '');

    $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port);
    $pdo = new PDO($serverDsn, $username, $password, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ]);

    $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
    $pdo->exec("USE `{$dbname}`");

    $dbDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
    if ($importSchema) {
        agro_execute_sql_file($pdo, $dbDir . DIRECTORY_SEPARATOR . 'schema.sql');
        $pdo->exec("USE `{$dbname}`");
        agro_ensure_schema_upgrades($pdo);
    }
    if ($importSeed) {
        agro_execute_sql_file($pdo, $dbDir . DIRECTORY_SEPARATOR . 'seed.sql');
        $pdo->exec("USE `{$dbname}`");
    }

    return $pdo;
}

/**
 * Check whether a table exists on MySQL or SQLite PDO connections.
 */
function agro_table_exists(PDO $pdo, string $table): bool
{
    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->prepare("SELECT name FROM sqlite_master WHERE type = 'table' AND name = ? LIMIT 1");
        $stmt->execute([$table]);
        return (bool) $stmt->fetchColumn();
    }

    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? LIMIT 1'
    );
    $stmt->execute([$table]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Check whether a table has a specific column on MySQL or SQLite PDO connections.
 */
function agro_table_has_column(PDO $pdo, string $table, string $column): bool
{
    $safeTable = preg_replace('/[^A-Za-z0-9_]/', '', $table) ?: '';
    if ($safeTable === '') {
        return false;
    }

    $driver = (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME);
    if ($driver === 'sqlite') {
        $stmt = $pdo->query("PRAGMA table_info(`{$safeTable}`)");
        foreach ($stmt->fetchAll() as $col) {
            if (($col['name'] ?? '') === $column) {
                return true;
            }
        }
        return false;
    }

    $stmt = $pdo->prepare(
        'SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = ? AND COLUMN_NAME = ? LIMIT 1'
    );
    $stmt->execute([$safeTable, $column]);
    return (bool) $stmt->fetchColumn();
}

/**
 * Idempotently upgrade existing MySQL databases with Work Type & Payment Link schema enhancements.
 */
function agro_ensure_schema_upgrades(PDO $pdo): void
{
    if ((string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) !== 'mysql') {
        return;
    }

    if (agro_table_exists($pdo, 'work_types') && !agro_table_has_column($pdo, 'work_types', 'category')) {
        $pdo->exec("ALTER TABLE `work_types` ADD COLUMN `category` VARCHAR(40) NOT NULL DEFAULT 'land' AFTER `machine_name`");
    }
    if (agro_table_exists($pdo, 'work_rates') && !agro_table_has_column($pdo, 'work_rates', 'unit_label')) {
        $pdo->exec("ALTER TABLE `work_rates` ADD COLUMN `unit_label` VARCHAR(30) NOT NULL DEFAULT 'कट्ठा' AFTER `operation_name`");
    }
    if (agro_table_exists($pdo, 'work_records')) {
        if (!agro_table_has_column($pdo, 'work_records', 'work_category')) {
            $pdo->exec("ALTER TABLE `work_records` ADD COLUMN `work_category` VARCHAR(40) NOT NULL DEFAULT 'land' AFTER `work_date`");
        }
        if (!agro_table_has_column($pdo, 'work_records', 'quantity')) {
            $pdo->exec("ALTER TABLE `work_records` ADD COLUMN `quantity` DECIMAL(12,2) NOT NULL DEFAULT 0.00 AFTER `rate_per_katha`");
        }
        if (!agro_table_has_column($pdo, 'work_records', 'unit_label')) {
            $pdo->exec("ALTER TABLE `work_records` ADD COLUMN `unit_label` VARCHAR(30) NOT NULL DEFAULT 'कट्ठा' AFTER `quantity`");
        }
        if (!agro_table_has_column($pdo, 'work_records', 'unit_rate')) {
            $pdo->exec("ALTER TABLE `work_records` ADD COLUMN `unit_rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER `unit_label`");
        }
    }

    if (!agro_table_exists($pdo, 'payment_links') && agro_table_exists($pdo, 'customers')) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `payment_links` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `business_id` BIGINT UNSIGNED NOT NULL,
              `customer_id` BIGINT UNSIGNED NOT NULL,
              `work_record_id` BIGINT UNSIGNED DEFAULT NULL,
              `token` VARCHAR(64) NOT NULL,
              `amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
              `upi_id` VARCHAR(120) NOT NULL,
              `payee_name` VARCHAR(150) NOT NULL,
              `note` VARCHAR(255) DEFAULT NULL,
              `upi_uri` TEXT NOT NULL,
              `status` ENUM('active', 'paid', 'cancelled') NOT NULL DEFAULT 'active',
              `paid_payment_id` BIGINT UNSIGNED DEFAULT NULL,
              `paid_at` DATETIME DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_payment_links_token` (`token`),
              KEY `idx_payment_links_business_cust` (`business_id`, `customer_id`),
              CONSTRAINT `fk_paylinks_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_paylinks_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_paylinks_work` FOREIGN KEY (`work_record_id`) REFERENCES `work_records` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }
}

/**
 * Persist local DB credentials in config/local.php (gitignored).
 *
 * @param array{host:string,port:string,dbname:string,username:string,password:string} $cfg
 */
function agro_write_local_config(array $cfg): void
{
    $content = "<?php\n/**\n * AgroLedger - Local MySQL Configuration (Generated by Installer)\n */\n\nreturn "
        . var_export([
            'host' => (string) $cfg['host'],
            'port' => (string) $cfg['port'],
            'dbname' => (string) $cfg['dbname'],
            'username' => (string) $cfg['username'],
            'password' => (string) $cfg['password'],
            'charset' => 'utf8mb4',
        ], true)
        . ";\n";

    $target = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'local.php';
    if (file_put_contents($target, $content) === false) {
        throw new RuntimeException('Unable to write config/local.php');
    }
}
