<?php
/**
 * AgroLedger - Automated Smoke Tests (Executed by CI & local CLI)
 */

declare(strict_types=1);

require_once dirname(__DIR__) . '/config/app.php';
require_once dirname(__DIR__) . '/includes/land_measurement.php';

function assert_equals(mixed $expected, mixed $actual, string $label): void
{
    if ($expected !== $actual) {
        fwrite(STDERR, "[FAIL] {$label}: expected " . var_export($expected, true) . ', got ' . var_export($actual, true) . PHP_EOL);
        exit(1);
    }
    echo "[PASS] {$label}" . PHP_EOL;
}

// 1. Version format check
assert_equals(1, preg_match('/^\d+\.\d+\.\d+$/', agro_version()), 'VERSION follows SemVer');

// 2. Saharsa land measurement conversions (researchs.md Section 3)
assert_equals(20.0, land_to_katha(1, 0, 0), '1 Bigha = 20 Katha');
assert_equals(100.0, land_to_decimal(1, 0, 0), '1 Bigha = 100 Decimal');
assert_equals(5.0, land_to_decimal(0, 1, 0), '1 Katha = 5 Decimal');
assert_equals(0.25, land_to_decimal(0, 0, 1), '1 Dhur = 0.25 Decimal');
assert_equals(5.5, land_to_katha(0, 5, 10), '5 Katha 10 Dhur = 5.5 Katha');

// 3. Agriculture rate calculation (researchs.md Section 4: 5 Katha Rotavator Samar @ 100 = 500)
assert_equals(500.0, calculate_work_amount(land_to_katha(0, 5, 0), 100.0), '5 Katha Rotavator Samar = ₹500');

echo "All AgroLedger smoke tests passed." . PHP_EOL;
