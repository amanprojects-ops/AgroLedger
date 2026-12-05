package com.agroledger.app

import com.agroledger.app.util.SaharsaCalculator
import org.junit.Assert.assertEquals
import org.junit.Test

class SaharsaCalculatorTest {
    @Test
    fun saharsaConversionsMatchWebBackend() {
        assertEquals(20.0, SaharsaCalculator.toKatha(1.0, 0.0, 0.0), 0.0001)
        assertEquals(100.0, SaharsaCalculator.toDecimal(1.0, 0.0, 0.0), 0.0001)
        assertEquals(5.0, SaharsaCalculator.toDecimal(0.0, 1.0, 0.0), 0.0001)
        assertEquals(0.25, SaharsaCalculator.toDecimal(0.0, 0.0, 1.0), 0.0001)
        assertEquals(5.5, SaharsaCalculator.toKatha(0.0, 5.0, 10.0), 0.0001)
        assertEquals(500.0, SaharsaCalculator.calculateAmount(SaharsaCalculator.toKatha(0.0, 5.0, 0.0), 100.0), 0.01)
    }

    @Test
    fun negativeInputsClampPerUnit() {
        assertEquals(3.0, SaharsaCalculator.toKatha(-2.0, 3.0, -5.0), 0.0001)
    }
}
