<?php
/**
 * AgroLedger - Dynamic Installer Tests
 * Verifies dynamic database naming, SQL CREATE DATABASE / USE filtering, and schema checks.
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/includes/db_installer.php';

function assert_inst(bool $cond, string $label): void
{
    if (!$cond) {
        fwrite(STDERR, "[FAIL] {$label}" . PHP_EOL);
        exit(1);
    }
    echo "[PASS] {$label}" . PHP_EOL;
}

// 1. Database name sanitization
assert_inst(agro_sanitize_db_name('my_custom_db') === 'my_custom_db', 'Valid underscore DB name preserved');
assert_inst(agro_sanitize_db_name('u12345-agro') === 'u12345-agro', 'Valid hyphen DB name preserved');
assert_inst(agro_sanitize_db_name('bad; DROP TABLE users;--') === 'badDROPTABLEusers--', 'Unsafe SQL characters stripped from DB name');
assert_inst(agro_sanitize_db_name('   ') === 'agroledger', 'Blank DB name falls back safely');

// 2. Dynamic target DB ignores hardcoded CREATE DATABASE / USE statements in SQL files
$pdo = new PDO('sqlite::memory:', null, null, [
    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
]);

$tmpSql = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'agro_dyn_sql_' . bin2hex(random_bytes(4)) . '.sql';
file_put_contents($tmpSql, "-- Comment\nCREATE DATABASE IF NOT EXISTS `agroledger`;\nUSE `agroledger`;\nCREATE TABLE demo_check (id INTEGER PRIMARY KEY, label TEXT);\nINSERT INTO demo_check (id, label) VALUES (1, 'dynamic_ok');\n");

agro_execute_sql_file($pdo, $tmpSql, 'custom_target_db');
@unlink($tmpSql);

assert_inst(agro_table_exists($pdo, 'demo_check'), 'SQL executed in active target DB while skipping static CREATE DATABASE / USE');
assert_inst(agro_table_has_column($pdo, 'demo_check', 'label'), 'Table column check works on created table');
$val = (string) $pdo->query('SELECT label FROM demo_check WHERE id = 1')->fetchColumn();
assert_inst($val === 'dynamic_ok', 'Seed insert executed inside active target DB');

echo 'All AgroLedger installer tests passed.' . PHP_EOL;
