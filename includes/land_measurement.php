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

/**
 * Supported Daily Work Categories (Field Land, Trolley/Saman, Products, Hourly, Custom).
 *
 * @return array<string, array{label:string,short:string,icon:string,default_unit:string,hint:string}>
 */
function work_category_catalog(): array
{
    return [
        'land' => [
            'label' => 'खेत की जुताई (Field / Land)',
            'short' => 'Field Work',
            'icon' => 'bi-rulers',
            'default_unit' => 'कट्ठा',
            'hint' => 'Rotavator / Cultivator · बीघा, कट्ठा, धुर के अनुसार गणना',
        ],
        'trolley' => [
            'label' => 'ट्रॉली / सामान ढुलाई (Trolley & Saman)',
            'short' => 'Trolley / Saman',
            'icon' => 'bi-truck',
            'default_unit' => 'Trip',
            'hint' => 'बालू, ईंट, मिट्टी, अनाज, सीमेंट आदि ट्रॉली ढुलाई',
        ],
        'product' => [
            'label' => 'प्रोडक्ट / सामग्री सप्लाई (Products)',
            'short' => 'Products / Supply',
            'icon' => 'bi-box-seam',
            'default_unit' => 'Trolley',
            'hint' => 'बालू, मिट्टी, ईंट, खाद, बीज, भूसा आदि सामग्री बिक्री',
        ],
        'hourly' => [
            'label' => 'घंटा / मशीन किराया (Hourly Rent)',
            'short' => 'Hourly Machine',
            'icon' => 'bi-clock-history',
            'default_unit' => 'Hour',
            'hint' => 'थ्रेसर, सिंचाई पंप, हार्वेस्टर, ट्रैक्टर किराया प्रति घंटा',
        ],
        'custom' => [
            'label' => 'अन्य / तय काम (Custom / Fixed)',
            'short' => 'Custom Work',
            'icon' => 'bi-tools',
            'default_unit' => 'Fixed',
            'hint' => 'कोई भी अन्य काम या एकमुश्त तय राशि (Fixed Contract)',
        ],
    ];
}

/**
 * Built-in presets for non-land work types (Trolley/Saman, Products, Hourly, Custom).
 *
 * @return array<string, array<int, array{name:string,unit:string,rate:float}>>
 */
function work_type_presets(): array
{
    return [
        'trolley' => [
            ['name' => 'बालू ढुलाई (Sand Trolley)', 'unit' => 'Trip', 'rate' => 600.0],
            ['name' => 'ईंट ढुलाई (Bricks Trolley)', 'unit' => 'Trip', 'rate' => 550.0],
            ['name' => 'मिट्टी भराई (Soil / Earth Trolley)', 'unit' => 'Trip', 'rate' => 500.0],
            ['name' => 'गिट्टी / सीमेंट / सरिया ढुलाई', 'unit' => 'Trip', 'rate' => 650.0],
            ['name' => 'धान / गेहूँ / अनाज ढुलाई (Crop Trolley)', 'unit' => 'Trip', 'rate' => 500.0],
            ['name' => 'भूसा / चारा ढुलाई (Straw Trolley)', 'unit' => 'Trip', 'rate' => 450.0],
        ],
        'product' => [
            ['name' => 'बालू सप्लाई (Sand)', 'unit' => 'Trolley', 'rate' => 3500.0],
            ['name' => 'मिट्टी सप्लाई (Soil)', 'unit' => 'Trolley', 'rate' => 1200.0],
            ['name' => 'ईंट सप्लाई (Bricks)', 'unit' => 'Trolley', 'rate' => 7500.0],
            ['name' => 'गिट्टी सप्लाई (Stone Chips)', 'unit' => 'Trolley', 'rate' => 4500.0],
            ['name' => 'खाद / बीज (Fertilizer / Seed)', 'unit' => 'Bag', 'rate' => 350.0],
            ['name' => 'भूसा / पशु चारा (Fodder)', 'unit' => 'Quintal', 'rate' => 600.0],
        ],
        'hourly' => [
            ['name' => 'थ्रेसर मशीन (Thresher)', 'unit' => 'Hour', 'rate' => 800.0],
            ['name' => 'सिंचाई पंप (Water Pump)', 'unit' => 'Hour', 'rate' => 250.0],
            ['name' => 'हार्वेस्टर (Harvester)', 'unit' => 'Hour', 'rate' => 1800.0],
            ['name' => 'ट्रैक्टर किराया (Tractor Rent)', 'unit' => 'Hour', 'rate' => 600.0],
        ],
        'custom' => [
            ['name' => 'तय ठेका काम (Fixed Contract)', 'unit' => 'Fixed', 'rate' => 0.0],
            ['name' => 'खेत समतलीकरण / मेड़बंदी', 'unit' => 'Fixed', 'rate' => 0.0],
        ],
    ];
}
