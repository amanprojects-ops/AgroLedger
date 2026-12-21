package com.agroledger.app.ui.theme

import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.lightColorScheme
import androidx.compose.runtime.Composable
import androidx.compose.ui.graphics.Color

val AgroEmerald = Color(0xFF15803D)
val AgroEmeraldDark = Color(0xFF166534)
val AgroCanvas = Color(0xFFF4F7F4)
val AgroSurface = Color(0xFFFFFFFF)
val AgroAmber = Color(0xFFD97706)
val AgroText = Color(0xFF1E293B)

private val LightColors = lightColorScheme(
    primary = AgroEmerald,
    onPrimary = Color.White,
    secondary = AgroAmber,
    background = AgroCanvas,
    surface = AgroSurface,
    onBackground = AgroText,
    onSurface = AgroText
)

@Composable
fun AgroTheme(content: @Composable () -> Unit) {
    MaterialTheme(
        colorScheme = LightColors,
        content = content
    )
}
