package com.agroledger.app.ui.components

import android.content.ClipData
import android.content.ClipboardManager
import android.content.Context
import android.content.Intent
import android.graphics.Bitmap
import android.graphics.Color as AndroidColor
import android.net.Uri
import androidx.compose.foundation.Image
import androidx.compose.foundation.background
import androidx.compose.foundation.clickable
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.heightIn
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.ArrowDropDown
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Share
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.CircularProgressIndicator
import androidx.compose.material3.Icon
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.draw.clip
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.graphics.ImageBitmap
import androidx.compose.ui.graphics.asImageBitmap
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.res.painterResource
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.Dp
import androidx.compose.ui.unit.dp
import androidx.compose.ui.window.Dialog
import androidx.compose.ui.window.DialogProperties
import com.agroledger.app.R
import com.agroledger.app.model.PaymentLinkItem
import com.agroledger.app.ui.theme.AgroEmerald
import com.google.zxing.BarcodeFormat
import com.google.zxing.qrcode.QRCodeWriter
import java.text.DecimalFormat
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

fun formatInr(amount: Double): String {
    val safe = if (amount.isNaN() || amount.isInfinite()) 0.0 else amount
    val df = if (safe % 1.0 == 0.0) DecimalFormat("#,##0") else DecimalFormat("#,##0.00")
    return "₹${df.format(safe)}"
}

fun todayIsoDate(): String = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())

fun copyToClipboard(
    context: Context,
    label: String,
    text: String,
    onAlert: (SweetAlertData) -> Unit
) {
    val copied = runCatching {
        val cm = context.getSystemService(Context.CLIPBOARD_SERVICE) as? ClipboardManager
        cm?.setPrimaryClip(ClipData.newPlainText(label, text))
        cm != null
    }.getOrDefault(false)
    if (copied) {
        onAlert(
            SweetAlertData(
                type = SweetAlertType.SUCCESS,
                title = "Copied!",
                message = "$label copied to clipboard."
            )
        )
    } else {
        onAlert(
            SweetAlertData(
                type = SweetAlertType.INFO,
                title = label,
                message = text
            )
        )
    }
}

fun generateQrBitmap(content: String, sizePx: Int = 512): ImageBitmap? {
    if (content.isBlank()) return null
    return runCatching {
        val matrix = QRCodeWriter().encode(content, BarcodeFormat.QR_CODE, sizePx, sizePx)
        val bmp = Bitmap.createBitmap(sizePx, sizePx, Bitmap.Config.RGB_565)
        for (x in 0 until sizePx) {
            for (y in 0 until sizePx) {
                bmp.setPixel(x, y, if (matrix[x, y]) AndroidColor.BLACK else AndroidColor.WHITE)
            }
        }
        bmp.asImageBitmap()
    }.getOrNull()
}

@Composable
fun AgroBrandLogo(
    size: Dp = 40.dp,
    modifier: Modifier = Modifier
) {
    Image(
        painter = painterResource(id = R.drawable.agro_logo),
        contentDescription = "AgroLedger Logo",
        modifier = modifier
            .size(size)
            .clip(RoundedCornerShape(10.dp))
    )
}

@Composable
fun AgroInlineLoader(
    message: String = "Loading...",
    modifier: Modifier = Modifier
) {
    Card(
        modifier = modifier.fillMaxWidth(),
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
    ) {
        Row(
            modifier = Modifier.fillMaxWidth().padding(14.dp),
            verticalAlignment = Alignment.CenterVertically,
            horizontalArrangement = Arrangement.spacedBy(12.dp)
        ) {
            CircularProgressIndicator(
                color = AgroEmerald,
                strokeWidth = 3.dp,
                modifier = Modifier.size(22.dp)
            )
            Text(
                text = message,
                style = MaterialTheme.typography.bodyMedium,
                fontWeight = FontWeight.Medium,
                color = Color(0xFF1E293B)
            )
        }
    }
}

@Composable
fun AgroLoaderDialog(
    visible: Boolean,
    message: String = "Loading..."
) {
    if (!visible) return
    Dialog(
        onDismissRequest = {},
        properties = DialogProperties(dismissOnBackPress = false, dismissOnClickOutside = false)
    ) {
        Card(
            shape = RoundedCornerShape(18.dp),
            colors = CardDefaults.cardColors(containerColor = Color.White),
            elevation = CardDefaults.cardElevation(defaultElevation = 8.dp)
        ) {
            Column(
                modifier = Modifier.padding(horizontal = 28.dp, vertical = 22.dp),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(12.dp)
            ) {
                AgroBrandLogo(size = 46.dp)
                CircularProgressIndicator(
                    color = AgroEmerald,
                    strokeWidth = 3.dp,
                    modifier = Modifier.size(30.dp)
                )
                Text(
                    text = message,
                    style = MaterialTheme.typography.bodyMedium,
                    fontWeight = FontWeight.SemiBold,
                    color = Color(0xFF0F172A)
                )
            }
        }
    }
}

@Composable
fun AgroKpiCard(
    title: String,
    value: String,
    subtitle: String = "",
    valueColor: Color = Color(0xFF1E293B),
    modifier: Modifier = Modifier
) {
    Card(
        modifier = modifier,
        shape = RoundedCornerShape(12.dp),
        colors = CardDefaults.cardColors(containerColor = Color.White),
        elevation = CardDefaults.cardElevation(defaultElevation = 1.dp)
    ) {
        Column(modifier = Modifier.padding(12.dp)) {
            Text(title, style = MaterialTheme.typography.labelSmall, color = Color.Gray)
            Spacer(modifier = Modifier.height(4.dp))
            Text(
                text = value,
                style = MaterialTheme.typography.titleLarge,
                fontWeight = FontWeight.Bold,
                color = valueColor
            )
            if (subtitle.isNotBlank()) {
                Spacer(modifier = Modifier.height(2.dp))
                Text(subtitle, style = MaterialTheme.typography.labelSmall, color = Color(0xFF64748B))
            }
        }
    }
}

@Composable
fun <T> AgroSelectorField(
    label: String,
    selectedText: String,
    items: List<T>,
    itemLabel: (T) -> String,
    itemSubLabel: (T) -> String = { "" },
    onSelected: (T) -> Unit,
    modifier: Modifier = Modifier,
    searchable: Boolean = true
) {
    var open by remember { mutableStateOf(false) }
    var search by remember { mutableStateOf("") }

    Box(modifier = modifier) {
        OutlinedTextField(
            value = selectedText,
            onValueChange = {},
            label = { Text(label) },
            readOnly = true,
            singleLine = true,
            trailingIcon = { Icon(Icons.Default.ArrowDropDown, contentDescription = null) },
            modifier = Modifier.fillMaxWidth()
        )
        Box(
            modifier = Modifier
                .matchParentSize()
                .clickable {
                    search = ""
                    open = true
                }
        )
    }

    if (open) {
        val filtered = if (searchable && search.isNotBlank()) {
            val q = search.trim().lowercase()
            items.filter {
                itemLabel(it).lowercase().contains(q) || itemSubLabel(it).lowercase().contains(q)
            }
        } else {
            items
        }
        AlertDialog(
            onDismissRequest = { open = false },
            title = { Text(label, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold) },
            text = {
                Column(modifier = Modifier.fillMaxWidth()) {
                    if (searchable && items.size > 5) {
                        OutlinedTextField(
                            value = search,
                            onValueChange = { search = it },
                            label = { Text("Search") },
                            singleLine = true,
                            modifier = Modifier.fillMaxWidth().padding(bottom = 8.dp)
                        )
                    }
                    LazyColumn(modifier = Modifier.heightIn(max = 320.dp)) {
                        if (filtered.isEmpty()) {
                            item {
                                Text(
                                    "No items available",
                                    color = Color.Gray,
                                    modifier = Modifier.padding(12.dp)
                                )
                            }
                        } else {
                            items(filtered) { item ->
                                Column(
                                    modifier = Modifier
                                        .fillMaxWidth()
                                        .clickable {
                                            onSelected(item)
                                            open = false
                                        }
                                        .padding(vertical = 10.dp, horizontal = 6.dp)
                                ) {
                                    Text(itemLabel(item), fontWeight = FontWeight.Medium)
                                    val sub = itemSubLabel(item)
                                    if (sub.isNotBlank()) {
                                        Text(sub, style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                    }
                                }
                            }
                        }
                    }
                }
            },
            confirmButton = {
                TextButton(onClick = { open = false }) { Text("Close") }
            }
        )
    }
}

@Composable
fun AgroConfirmDialog(
    title: String,
    message: String,
    confirmLabel: String = "Yes, Delete",
    confirmColor: Color = Color(0xFFDC2626),
    alertType: SweetAlertType = SweetAlertType.WARNING,
    onConfirm: () -> Unit,
    onDismiss: () -> Unit
) {
    AgroSweetAlertDialog(
        data = SweetAlertData(
            type = alertType,
            title = title,
            message = message,
            confirmText = confirmLabel,
            cancelText = "Cancel",
            confirmColor = confirmColor,
            onConfirm = onConfirm
        ),
        onDismiss = onDismiss
    )
}

@Composable
fun PaymentLinkQrDialog(
    link: PaymentLinkItem,
    onAlert: (SweetAlertData) -> Unit,
    onDismiss: () -> Unit,
    onMarkPaid: ((Int) -> Unit)? = null,
    onCancelLink: ((Int) -> Unit)? = null
) {
    val context = LocalContext.current
    val qrBmp = remember(link.upiUri) { generateQrBitmap(link.upiUri, 440) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = {
            Text("UPI Payment Link & QR", fontWeight = FontWeight.Bold)
        },
        text = {
            Column(
                modifier = Modifier.fillMaxWidth(),
                horizontalAlignment = Alignment.CenterHorizontally,
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Text(link.customerName, fontWeight = FontWeight.SemiBold)
                Text(
                    formatInr(link.amount),
                    style = MaterialTheme.typography.headlineSmall,
                    fontWeight = FontWeight.Bold,
                    color = AgroEmerald
                )
                if (link.note.isNotBlank()) {
                    Text(link.note, style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                }
                if (qrBmp != null) {
                    Box(
                        modifier = Modifier
                            .background(Color.White, RoundedCornerShape(12.dp))
                            .padding(10.dp)
                    ) {
                        Image(
                            bitmap = qrBmp,
                            contentDescription = "UPI QR",
                            modifier = Modifier.size(190.dp)
                        )
                    }
                }
                Text("UPI: ${link.upiId} · Status: ${link.status.uppercase()}", style = MaterialTheme.typography.labelSmall)

                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.spacedBy(8.dp)
                ) {
                    OutlinedButton(
                        onClick = { copyToClipboard(context, "Payment Link", link.payUrl, onAlert) },
                        modifier = Modifier.weight(1f)
                    ) {
                        Icon(Icons.Default.ContentCopy, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(modifier = Modifier.size(4.dp))
                        Text("Copy Link", maxLines = 1)
                    }
                    OutlinedButton(
                        onClick = {
                            runCatching {
                                context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(link.whatsappUrl)))
                            }.onFailure {
                                onAlert(
                                    SweetAlertData(
                                        type = SweetAlertType.WARNING,
                                        title = "WhatsApp Unavailable",
                                        message = "WhatsApp app is not installed on this device."
                                    )
                                )
                            }
                        },
                        modifier = Modifier.weight(1f)
                    ) {
                        Icon(Icons.Default.Share, contentDescription = null, modifier = Modifier.size(16.dp))
                        Spacer(modifier = Modifier.size(4.dp))
                        Text("WhatsApp", maxLines = 1)
                    }
                }

                if (link.status == "active") {
                    Button(
                        onClick = {
                            runCatching {
                                context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(link.upiUri)))
                            }.onFailure {
                                onAlert(
                                    SweetAlertData(
                                        type = SweetAlertType.WARNING,
                                        title = "No UPI App Found",
                                        message = "Please install PhonePe, GPay, Paytm, or BHIM to pay directly."
                                    )
                                )
                            }
                        },
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text("Open UPI App to Pay")
                    }
                    if (onMarkPaid != null || onCancelLink != null) {
                        Row(
                            modifier = Modifier.fillMaxWidth(),
                            horizontalArrangement = Arrangement.spacedBy(8.dp)
                        ) {
                            if (onMarkPaid != null) {
                                OutlinedButton(
                                    onClick = { onMarkPaid(link.id) },
                                    modifier = Modifier.weight(1f)
                                ) {
                                    Text("Mark Paid")
                                }
                            }
                            if (onCancelLink != null) {
                                OutlinedButton(
                                    onClick = { onCancelLink(link.id) },
                                    modifier = Modifier.weight(1f)
                                ) {
                                    Text("Cancel", color = Color(0xFFDC2626))
                                }
                            }
                        }
                    }
                }
            }
        },
        confirmButton = {
            TextButton(onClick = onDismiss) { Text("Close") }
        }
    )
}
