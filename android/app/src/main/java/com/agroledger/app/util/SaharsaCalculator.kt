package com.agroledger.app.util

import kotlin.math.max
import kotlin.math.round

/**
 * Saharsa Land Measurement & Rate Calculator.
 * - 1 Bigha / Acre = 20 Katha = 100 Decimal
 * - 1 Katha        = 20 Dhur  = 5 Decimal
 * - 1 Dhur         = 0.25 Decimal
 */
object SaharsaCalculator {
    const val KATHA_PER_BIGHA = 20.0
    const val DHUR_PER_KATHA = 20.0
    const val DECIMAL_PER_KATHA = 5.0

    fun toKatha(bigha: Double, katha: Double, dhur: Double): Double {
        val safeBigha = max(0.0, bigha)
        val safeKatha = max(0.0, katha)
        val safeDhur = max(0.0, dhur)
        val total = (safeBigha * KATHA_PER_BIGHA) + safeKatha + (safeDhur / DHUR_PER_KATHA)
        return round(total * 10000.0) / 10000.0
    }

    fun toDecimal(bigha: Double, katha: Double, dhur: Double): Double {
        val total = toKatha(bigha, katha, dhur) * DECIMAL_PER_KATHA
        return round(total * 10000.0) / 10000.0
    }

    fun calculateAmount(totalKatha: Double, ratePerKatha: Double): Double {
        val amount = max(0.0, totalKatha) * max(0.0, ratePerKatha)
        return round(amount * 100.0) / 100.0
    }
}
