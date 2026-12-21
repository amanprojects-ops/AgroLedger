package com.agroledger.app.ui.components

import androidx.compose.animation.core.Animatable
import androidx.compose.animation.core.Spring
import androidx.compose.animation.core.spring
import androidx.compose.foundation.background
import androidx.compose.foundation.border
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.shape.CircleShape
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.Close
import androidx.compose.material.icons.filled.Info
import androidx.compose.material.icons.filled.PriorityHigh
import androidx.compose.material.icons.filled.QuestionMark
import androidx.compose.material3.Button
import androidx.compose.material3.ButtonDefaults
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.Text
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.remember
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.scale
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextAlign
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties

enum class SweetAlertType {
    SUCCESS,
    ERROR,
    WARNING,
    INFO,
    QUESTION
}

data class SweetAlertData(
    val type: SweetAlertType,
    val title: String,
    val message: String,
    val confirmText: String = "OK",
    val cancelText: String? = null,
    val confirmColor: Color? = null,
    val onConfirm: (() -> Unit)? = null
)

/**
 * SweetAlert2-style modal alert & confirmation dialog used across the entire Android app.
 */
@Composable
fun AgroSweetAlertDialog(
    data: SweetAlertData,
    onDismiss: () -> Unit
) {
    val scale = remember(data) { Animatable(0.6f) }
    LaunchedEffect(data) {
        scale.animateTo(
            targetValue = 1f,
            animationSpec = spring(
                dampingRatio = Spring.DampingRatioMediumBouncy,
                stiffness = Spring.StiffnessMedium
            )
        )
    }

    val (accent, bgTint, iconVector) = when (data.type) {
        SweetAlertType.SUCCESS -> Triple(Color(0xFF15803D), Color(0xFFDCFCE7), Icons.Default.Check)
        SweetAlertType.ERROR -> Triple(Color(0xFFDC2626), Color(0xFFFEE2E2), Icons.Default.Close)
        SweetAlertType.WARNING -> Triple(Color(0xFFD97706), Color(0xFFFEF3C7), Icons.Default.PriorityHigh)
        SweetAlertType.INFO -> Triple(Color(0xFF0284C7), Color(0xFFE0F2FE), Icons.Default.Info)
        SweetAlertType.QUESTION -> Triple(Color(0xFF0D9488), Color(0xFFCCFBF1), Icons.Default.QuestionMark)
    }

    val btnColor = data.confirmColor ?: when (data.type) {
        SweetAlertType.ERROR -> Color(0xFFDC2626)
        SweetAlertType.WARNING -> if (data.cancelText != null) Color(0xFFDC2626) else Color(0xFFD97706)
        SweetAlertType.INFO -> Color(0xFF0284C7)
        else -> Color(0xFF15803D)
    }

    Dialog(
        onDismissRequest = onDismiss,
        properties = DialogProperties(dismissOnBackPress = true, dismissOnClickOutside = data.cancelText == null)
    ) {
        Card(
            shape = RoundedCornerShape(22.dp),
            colors = CardDefaults.cardColors(containerColor = Color.White),
            elevation = CardDefaults.cardElevation(defaultElevation = 8.dp),
            modifier = Modifier.fillMaxWidth()
        ) {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .padding(horizontal = 22.dp, vertical = 24.dp),
                horizontalAlignment = Alignment.CenterHorizontally
            ) {
                Box(
                    modifier = Modifier
                        .size(72.dp)
                        .scale(scale.value)
                        .background(bgTint, CircleShape)
                        .border(3.dp, accent, CircleShape),
                    contentAlignment = Alignment.Center
                ) {
                    Icon(
                        imageVector = iconVector,
                        contentDescription = data.type.name,
                        tint = accent,
                        modifier = Modifier.size(38.dp)
                    )
                }

                Spacer(modifier = Modifier.height(16.dp))

                Text(
                    text = data.title,
                    style = MaterialTheme.typography.titleLarge,
                    fontWeight = FontWeight.Bold,
                    color = Color(0xFF1E293B),
                    textAlign = TextAlign.Center
                )

                if (data.message.isNotBlank()) {
                    Spacer(modifier = Modifier.height(8.dp))
                    Text(
                        text = data.message,
                        style = MaterialTheme.typography.bodyMedium,
                        color = Color(0xFF475569),
                        textAlign = TextAlign.Center
                    )
                }

                Spacer(modifier = Modifier.height(22.dp))

                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(10.dp, Alignment.CenterHorizontally)
                ) {
                    if (data.cancelText != null) {
                        OutlinedButton(
                            onClick = onDismiss,
                            shape = RoundedCornerShape(12.dp),
                            modifier = Modifier.weight(1f)
                        ) {
                            Text(data.cancelText, color = Color(0xFF475569))
                        }
                    }
                    Button(
                        onClick = {
                            val cb = data.onConfirm
                            onDismiss()
                            cb?.invoke()
                        },
                        shape = RoundedCornerShape(12.dp),
                        colors = ButtonDefaults.buttonColors(containerColor = btnColor),
                        modifier = if (data.cancelText != null) Modifier.weight(1f) else Modifier.fillMaxWidth(0.7f)
                    ) {
                        Text(data.confirmText, color = Color.White, fontWeight = FontWeight.SemiBold)
                    }
                }
            }
        }
    }
}
