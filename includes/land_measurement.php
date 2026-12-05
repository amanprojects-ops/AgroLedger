<?php
/**
 * AgroLedger - Saharsa Land Measurement & Agriculture Work Rate Helpers
 *
 * Local Measurement Standard:
 * - 1 Acre / Bigha = 20 Katha = 100 Decimal
 * - 1 Katha        = 20 Dhur  = 5 Decimal
 * - 1 Dhur         = 0.25 Decimal
 */

declare(strict_types=1);

const KATHA_PER_BIGHA = 20.0;
const DHUR_PER_KATHA = 20.0;
const DECIMAL_PER_KATHA = 5.0;
const DECIMAL_PER_DHUR = 0.25;

/**
 * Convert Bigha, Katha, and Dhur into total Katha.
 */
function land_to_katha(float $bigha, float $katha, float $dhur): float
{
    $bigha = max(0.0, $bigha);
    $katha = max(0.0, $katha);
    $dhur = max(0.0, $dhur);
    $total = ($bigha * KATHA_PER_BIGHA) + $katha + ($dhur / DHUR_PER_KATHA);
    return round($total, 4);
}

/**
 * Convert Bigha, Katha, and Dhur into total Decimal.
 */
function land_to_decimal(float $bigha, float $katha, float $dhur): float
{
    $totalKatha = land_to_katha($bigha, $katha, $dhur);
    return round($totalKatha * DECIMAL_PER_KATHA, 4);
}

/**
 * Calculate expected work charge from total Katha and rate per Katha.
 */
function calculate_work_amount(float $totalKatha, float $ratePerKatha): float
{
    return round(max(0.0, $totalKatha) * max(0.0, $ratePerKatha), 2);
}

/**
 * Default Agriculture Work Rate Master (per Katha in INR).
 *
 * @return array<int, array{id:int,machine:string,work_type:string,rate_per_katha:float}>
 */
function default_rate_master(): array
{
    return [
        ['id' => 1, 'machine' => 'Rotavator', 'work_type' => 'Chas', 'rate_per_katha' => 80.0],
        ['id' => 2, 'machine' => 'Rotavator', 'work_type' => 'Samar', 'rate_per_katha' => 100.0],
        ['id' => 3, 'machine' => 'Cultivator', 'work_type' => 'Chas', 'rate_per_katha' => 70.0],
        ['id' => 4, 'machine' => 'Cultivator', 'work_type' => 'Samar + Chowki', 'rate_per_katha' => 90.0],
    ];
}
