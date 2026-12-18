<?php
/**
 * AgroLedger - MySQL PDO Database Configuration
 * Supports optional config/local.php or environment variable overrides.
 */

declare(strict_types=1);

require_once __DIR__ . '/app.php';
require_once dirname(__DIR__) . '/includes/db_installer.php';

/**
 * Load database connection settings with XAMPP defaults.
 *
 * @return array{host:string,port:string,dbname:string,username:string,password:string,charset:string}
 */
function agro_db_config(): array
{
    $defaults = [
        'host' => getenv('AGRO_DB_HOST') ?: '127.0.0.1',
        'port' => getenv('AGRO_DB_PORT') ?: '3306',
        'dbname' => getenv('AGRO_DB_NAME') ?: 'agroledger',
        'username' => getenv('AGRO_DB_USER') ?: 'root',
        'password' => getenv('AGRO_DB_PASS') ?: '',
        'charset' => 'utf8mb4',
    ];

    $localFile = __DIR__ . '/local.php';
    if (is_file($localFile)) {
        $overrides = require $localFile;
        if (is_array($overrides)) {
            return array_merge($defaults, $overrides);
        }
    }

    return $defaults;
}

/**
 * Return a shared PDO instance, or null if MySQL is not yet configured/started.
 */
function agro_db(): ?PDO
{
    static $pdo = false;
    if ($pdo !== false) {
        return $pdo;
    }

    $cfg = agro_db_config();
    $dsn = sprintf(
        'mysql:host=%s;port=%s;dbname=%s;charset=%s',
        $cfg['host'],
        $cfg['port'],
        $cfg['dbname'],
        $cfg['charset']
    );

    try {
        $pdo = new PDO($dsn, $cfg['username'], $cfg['password'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
        ]);
        try {
            agro_ensure_schema_upgrades($pdo);
        } catch (Throwable $upgradeErr) {
            // Keep active DB connection even if shared-hosting schema permissions disallow ALTER.
        }
    } catch (PDOException $e) {
        $pdo = null;
    }

    return $pdo;
}

/**
 * Check database connection status for UI indicators and API health checks.
 *
 * @return array{connected:bool,database:string}
 */
function agro_db_status(): array
{
    $cfg = agro_db_config();
    return [
        'connected' => agro_db() !== null,
        'database' => $cfg['dbname'],
    ];
}
