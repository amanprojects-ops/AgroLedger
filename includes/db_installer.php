<?php
/**
 * AgroLedger - Shared Database Schema & Seed Importer
 */

declare(strict_types=1);

/**
 * Sanitize a MySQL database name safely while allowing letters, digits, underscores, and hyphens.
 */
function agro_sanitize_db_name(string $dbname): string
{
    $clean = preg_replace('/[^A-Za-z0-9_\-]/', '', trim($dbname));
    return ($clean !== null && $clean !== '') ? $clean : 'agroledger';
}

/**
 * Execute a .sql file against an active PDO connection.
 * When $targetDb is provided, hardcoded CREATE DATABASE / USE statements in the SQL file
 * are skipped so installation strictly targets the user-configured dynamic database.
 */
function agro_execute_sql_file(PDO $pdo, string $sqlFile, ?string $targetDb = null): void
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
        if ($targetDb !== null && preg_match('/^\s*(CREATE\s+DATABASE|USE)\b/i', $statement)) {
            continue;
        }
        $pdo->exec($statement);
    }

    if ($targetDb !== null && (string) $pdo->getAttribute(PDO::ATTR_DRIVER_NAME) === 'mysql') {
        $safeDb = agro_sanitize_db_name($targetDb);
        $pdo->exec("USE `{$safeDb}`");
    }
}

/**
 * Connect to MySQL server, create database if missing, and import schema + optional seed.
 * Supports both local root MySQL and pre-provisioned shared hosting databases.
 *
 * @param array{host:string,port:string,dbname:string,username:string,password:string} $cfg
 */
function agro_install_database(array $cfg, bool $importSchema = true, bool $importSeed = true): PDO
{
    $host = trim((string) ($cfg['host'] ?? '127.0.0.1'));
    $port = trim((string) ($cfg['port'] ?? '3306'));
    $dbname = agro_sanitize_db_name((string) ($cfg['dbname'] ?? 'agroledger'));
    $username = (string) ($cfg['username'] ?? 'root');
    $password = (string) ($cfg['password'] ?? '');

    $pdoOpts = [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
    ];

    try {
        // Prefer connecting directly to the target database (works even without CREATE DATABASE privilege)
        $dbDsn = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $dbname);
        $pdo = new PDO($dbDsn, $username, $password, $pdoOpts);
    } catch (PDOException $directErr) {
        $serverDsn = sprintf('mysql:host=%s;port=%s;charset=utf8mb4', $host, $port);
        $pdo = new PDO($serverDsn, $username, $password, $pdoOpts);
        $pdo->exec("CREATE DATABASE IF NOT EXISTS `{$dbname}` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci");
        $pdo->exec("USE `{$dbname}`");
    }

    $dbDir = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'database';
    if ($importSchema) {
        agro_execute_sql_file($pdo, $dbDir . DIRECTORY_SEPARATOR . 'schema.sql', $dbname);
        agro_ensure_schema_upgrades($pdo);
    }
    if ($importSeed) {
        agro_execute_sql_file($pdo, $dbDir . DIRECTORY_SEPARATOR . 'seed.sql', $dbname);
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

    static $upgradedConnIds = [];
    $connId = spl_object_id($pdo);
    if (isset($upgradedConnIds[$connId])) {
        return;
    }
    $upgradedConnIds[$connId] = true;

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

    if (!agro_table_exists($pdo, 'referral_partners') && agro_table_exists($pdo, 'businesses')) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `referral_partners` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `business_id` BIGINT UNSIGNED NOT NULL,
              `name` VARCHAR(120) NOT NULL,
              `phone` VARCHAR(20) DEFAULT NULL,
              `referral_code` VARCHAR(40) NOT NULL,
              `commission_type` ENUM('percent', 'fixed') NOT NULL DEFAULT 'percent',
              `commission_rate` DECIMAL(10,2) NOT NULL DEFAULT 5.00,
              `notes` TEXT DEFAULT NULL,
              `is_active` TINYINT(1) NOT NULL DEFAULT 1,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_ref_partner_code` (`business_id`, `referral_code`),
              CONSTRAINT `fk_ref_partner_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!agro_table_exists($pdo, 'referral_commissions') && agro_table_exists($pdo, 'referral_partners')) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `referral_commissions` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `business_id` BIGINT UNSIGNED NOT NULL,
              `partner_id` BIGINT UNSIGNED NOT NULL,
              `customer_id` BIGINT UNSIGNED DEFAULT NULL,
              `work_record_id` BIGINT UNSIGNED DEFAULT NULL,
              `commission_date` DATE NOT NULL,
              `base_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
              `min_fee_applied` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
              `commission_rate` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
              `commission_amount` DECIMAL(12,2) NOT NULL DEFAULT 0.00,
              `status` ENUM('pending', 'paid', 'cancelled') NOT NULL DEFAULT 'pending',
              `paid_date` DATE DEFAULT NULL,
              `payment_mode` ENUM('cash', 'upi', 'bank', 'other') NOT NULL DEFAULT 'cash',
              `note` VARCHAR(255) DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_ref_comm_business_partner` (`business_id`, `partner_id`),
              CONSTRAINT `fk_ref_comm_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_ref_comm_partner` FOREIGN KEY (`partner_id`) REFERENCES `referral_partners` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_ref_comm_customer` FOREIGN KEY (`customer_id`) REFERENCES `customers` (`id`) ON DELETE SET NULL,
              CONSTRAINT `fk_ref_comm_work` FOREIGN KEY (`work_record_id`) REFERENCES `work_records` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!agro_table_exists($pdo, 'platform_admins')) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `platform_admins` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `name` VARCHAR(120) NOT NULL,
              `username` VARCHAR(80) NOT NULL,
              `email` VARCHAR(150) DEFAULT NULL,
              `password_hash` VARCHAR(255) NOT NULL,
              `is_active` TINYINT(1) NOT NULL DEFAULT 1,
              `last_login_at` DATETIME DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_platform_admins_username` (`username`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!agro_table_exists($pdo, 'subscription_plans')) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `subscription_plans` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `plan_code` VARCHAR(40) NOT NULL,
              `name` VARCHAR(100) NOT NULL,
              `price_monthly` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
              `price_yearly` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
              `billing_cycle` ENUM('monthly', 'yearly', 'lifetime') NOT NULL DEFAULT 'monthly',
              `duration_days` INT NOT NULL DEFAULT 30,
              `max_customers` INT NOT NULL DEFAULT 0,
              `max_users` INT NOT NULL DEFAULT 5,
              `features_json` TEXT DEFAULT NULL,
              `description` VARCHAR(255) DEFAULT NULL,
              `is_active` TINYINT(1) NOT NULL DEFAULT 1,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_subscription_plans_code` (`plan_code`)
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!agro_table_exists($pdo, 'tenant_subscriptions') && agro_table_exists($pdo, 'businesses')) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `tenant_subscriptions` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `business_id` BIGINT UNSIGNED NOT NULL,
              `plan_id` BIGINT UNSIGNED DEFAULT NULL,
              `plan_code` VARCHAR(40) NOT NULL DEFAULT 'starter',
              `plan_name` VARCHAR(100) NOT NULL DEFAULT 'Starter',
              `amount_paid` DECIMAL(10,2) NOT NULL DEFAULT 0.00,
              `billing_cycle` ENUM('monthly', 'yearly', 'lifetime') NOT NULL DEFAULT 'monthly',
              `starts_at` DATE NOT NULL,
              `ends_at` DATE NOT NULL,
              `status` ENUM('active', 'trial', 'expired', 'cancelled') NOT NULL DEFAULT 'active',
              `payment_gateway` VARCHAR(60) DEFAULT NULL,
              `gateway_txn_id` VARCHAR(120) DEFAULT NULL,
              `notes` VARCHAR(255) DEFAULT NULL,
              `created_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              KEY `idx_tenant_subs_business_status` (`business_id`, `status`),
              CONSTRAINT `fk_tenant_subs_business` FOREIGN KEY (`business_id`) REFERENCES `businesses` (`id`) ON DELETE CASCADE,
              CONSTRAINT `fk_tenant_subs_plan` FOREIGN KEY (`plan_id`) REFERENCES `subscription_plans` (`id`) ON DELETE SET NULL
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci"
        );
    }

    if (!agro_table_exists($pdo, 'platform_settings')) {
        $pdo->exec(
            "CREATE TABLE IF NOT EXISTS `platform_settings` (
              `id` BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
              `setting_key` VARCHAR(100) NOT NULL,
              `setting_value` TEXT DEFAULT NULL,
              `is_secret` TINYINT(1) NOT NULL DEFAULT 0,
              `updated_at` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
              PRIMARY KEY (`id`),
              UNIQUE KEY `uk_platform_settings_key` (`setting_key`)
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
    $dbname = agro_sanitize_db_name((string) ($cfg['dbname'] ?? 'agroledger'));
    $content = "<?php\n/**\n * AgroLedger - Local MySQL Configuration (Generated by Installer)\n */\n\nreturn "
        . var_export([
            'host' => trim((string) ($cfg['host'] ?? '127.0.0.1')),
            'port' => trim((string) ($cfg['port'] ?? '3306')),
            'dbname' => $dbname,
            'username' => (string) ($cfg['username'] ?? 'root'),
            'password' => (string) ($cfg['password'] ?? ''),
            'charset' => 'utf8mb4',
        ], true)
        . ";\n";

    $target = dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'local.php';
    if (file_put_contents($target, $content) === false) {
        throw new RuntimeException('Unable to write config/local.php');
    }
}
