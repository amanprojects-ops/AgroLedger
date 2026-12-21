package com.agroledger.app.ui.screens

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Check
import androidx.compose.material.icons.filled.ContentCopy
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.Share
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.IconButton
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Switch
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.LaunchedEffect
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.platform.LocalContext
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.model.AppReleaseInfo
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.FeeReferralSettings
import com.agroledger.app.model.ReferralCommissionItem
import com.agroledger.app.model.ReferralPartnerItem
import com.agroledger.app.ui.components.AgroConfirmDialog
import com.agroledger.app.ui.components.AgroInlineLoader
import com.agroledger.app.ui.components.AgroKpiCard
import com.agroledger.app.ui.components.AgroLoaderDialog
import com.agroledger.app.ui.components.AgroSelectorField
import com.agroledger.app.ui.components.SweetAlertData
import com.agroledger.app.ui.components.SweetAlertType
import com.agroledger.app.ui.components.copyToClipboard
import com.agroledger.app.ui.components.formatInr
import com.agroledger.app.ui.components.todayIsoDate
import com.agroledger.app.ui.theme.AgroAmber
import com.agroledger.app.ui.theme.AgroEmerald
import kotlinx.coroutines.launch

/**
 * Full Referral Partners, Referral Commission Ledger, & Minimum Fee Rules Tab.
 * All alerts and confirmations use SweetAlert.
 */
@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ReferralsTab(
    partners: List<ReferralPartnerItem>,
    commissions: List<ReferralCommissionItem>,
    feeSettings: FeeReferralSettings,
    appRelease: AppReleaseInfo,
    customers: List<CustomerItem>,
    apiClient: AgroApiClient,
    onAlert: (SweetAlertData) -> Unit,
    onSuccessRefresh: (String) -> Unit
) {
    val context = LocalContext.current
    val scope = rememberCoroutineScope()

    var subTab by remember { mutableStateOf(0) } // 0=Partners, 1=Commissions, 2=Fee Rules
    var localPartners by remember(partners) { mutableStateOf(partners) }
    var localCommissions by remember(commissions) { mutableStateOf(commissions) }
    var localFee by remember(feeSettings) { mutableStateOf(feeSettings) }

    var showPartnerDialog by remember { mutableStateOf(false) }
    var editingPartner by remember { mutableStateOf<ReferralPartnerItem?>(null) }
    var deletePartnerTarget by remember { mutableStateOf<ReferralPartnerItem?>(null) }
    var settlePartnerTarget by remember { mutableStateOf<ReferralPartnerItem?>(null) }

    var showCommDialog by remember { mutableStateOf(false) }
    var editingComm by remember { mutableStateOf<ReferralCommissionItem?>(null) }
    var markPaidTarget by remember { mutableStateOf<ReferralCommissionItem?>(null) }
    var deleteCommTarget by remember { mutableStateOf<ReferralCommissionItem?>(null) }
    var isLoadingReferrals by remember { mutableStateOf(false) }

    LaunchedEffect(Unit) {
        isLoadingReferrals = true
        apiClient.fetchReferrals().onSuccess { b ->
            localPartners = b.partners
            localCommissions = b.commissions
            localFee = b.feeSettings
        }
        isLoadingReferrals = false
    }

    val totalEarned = localPartners.sumOf { it.totalEarned }
    val totalPending = localPartners.sumOf { it.pendingAmount }

    Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            AgroKpiCard(
                title = "Total Commission",
                value = formatInr(totalEarned),
                subtitle = "${localPartners.count { it.isActive == 1 }} active partners",
                valueColor = AgroEmerald,
                modifier = Modifier.weight(1f)
            )
            AgroKpiCard(
                title = "Pending Payout",
                value = formatInr(totalPending),
                subtitle = "Min Fee ${formatInr(localFee.minServiceFee)}",
                valueColor = AgroAmber,
                modifier = Modifier.weight(1f)
            )
        }

        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            FilterChip(selected = subTab == 0, onClick = { subTab = 0 }, label = { Text("Partners (${localPartners.size})") })
            FilterChip(selected = subTab == 1, onClick = { subTab = 1 }, label = { Text("Commissions (${localCommissions.size})") })
            FilterChip(selected = subTab == 2, onClick = { subTab = 2 }, label = { Text("Min Fee") })
        }

        if (isLoadingReferrals && localPartners.isEmpty()) {
            AgroInlineLoader("Loading referrals...")
        }

        when (subTab) {
            0 -> {
                Button(
                    onClick = {
                        editingPartner = null
                        showPartnerDialog = true
                    },
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Icon(Icons.Default.Add, contentDescription = null, modifier = Modifier.size(18.dp))
                    Text(" Add Referral Partner")
                }

                LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (localPartners.isEmpty()) {
                        item {
                            Text("No referral partners yet. Tap + Add Referral Partner to create one.", color = Color.Gray, modifier = Modifier.padding(12.dp))
                        }
                    } else {
                        itemsIndexed(localPartners, key = { idx, item -> "${item.id}_$idx" }) { _, p ->
                            val baseShare = appRelease.publicUrl
                            val partnerShareUrl = if (baseShare.isNotBlank() && p.referralCode.isNotBlank()) {
                                val sep = if (baseShare.contains("?")) "&" else "?"
                                "${baseShare}${sep}ref=${Uri.encode(p.referralCode)}"
                            } else {
                                ""
                            }

                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                    Row(
                                        modifier = Modifier.fillMaxWidth(),
                                        horizontalArrangement = Arrangement.SpaceBetween,
                                        verticalAlignment = Alignment.CenterVertically
                                    ) {
                                        Column(modifier = Modifier.weight(1f)) {
                                            Text("${p.name} (${p.referralCode})", fontWeight = FontWeight.SemiBold)
                                            Text(
                                                "Rate: ${p.commissionRate}${if (p.commissionType == "percent") "%" else " ₹"}" +
                                                    (if (p.phone.isNotBlank()) " · ${p.phone}" else "") +
                                                    (if (p.isActive == 0) " · Inactive" else ""),
                                                style = MaterialTheme.typography.bodySmall,
                                                color = Color.Gray
                                            )
                                            Text(
                                                "Earned ${formatInr(p.totalEarned)} · Pending ${formatInr(p.pendingAmount)}",
                                                style = MaterialTheme.typography.labelSmall,
                                                color = if (p.pendingAmount > 0.0) Color(0xFFDC2626) else AgroEmerald
                                            )
                                        }
                                        Row {
                                            IconButton(onClick = {
                                                editingPartner = p
                                                showPartnerDialog = true
                                            }) {
                                                Icon(Icons.Default.Edit, contentDescription = "Edit")
                                            }
                                            IconButton(onClick = { deletePartnerTarget = p }) {
                                                Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                                            }
                                        }
                                    }

                                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                        if (partnerShareUrl.isNotBlank()) {
                                            OutlinedButton(
                                                onClick = { copyToClipboard(context, "Partner APK Link", partnerShareUrl, onAlert) },
                                                modifier = Modifier.weight(1f)
                                            ) {
                                                Icon(Icons.Default.ContentCopy, contentDescription = null, modifier = Modifier.size(16.dp))
                                                Text(" Copy Link", maxLines = 1)
                                            }
                                            OutlinedButton(
                                                onClick = {
                                                    val waMsg = "AgroLedger Android App डाउनलोड करें:\n$partnerShareUrl\nReferral Code: ${p.referralCode}"
                                                    runCatching {
                                                        context.startActivity(
                                                            Intent(Intent.ACTION_VIEW, Uri.parse("https://wa.me/?text=" + Uri.encode(waMsg)))
                                                        )
                                                    }.onFailure {
                                                        onAlert(SweetAlertData(SweetAlertType.WARNING, "WhatsApp Unavailable", "WhatsApp app is not installed on this device."))
                                                    }
                                                }
                                            ) {
                                                Icon(Icons.Default.Share, contentDescription = "WhatsApp", modifier = Modifier.size(16.dp))
                                            }
                                        }
                                        if (p.pendingAmount > 0.0) {
                                            Button(onClick = { settlePartnerTarget = p }) {
                                                Text("Settle")
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            1 -> {
                Button(
                    onClick = {
                        editingComm = null
                        showCommDialog = true
                    },
                    enabled = localPartners.isNotEmpty(),
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Icon(Icons.Default.Add, contentDescription = null, modifier = Modifier.size(18.dp))
                    Text(" Record Commission")
                }

                LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (localCommissions.isEmpty()) {
                        item {
                            Text("No referral commissions recorded yet.", color = Color.Gray, modifier = Modifier.padding(12.dp))
                        }
                    } else {
                        itemsIndexed(localCommissions, key = { idx, item -> "${item.id}_$idx" }) { _, c ->
                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Row(
                                    modifier = Modifier.fillMaxWidth().padding(12.dp),
                                    horizontalArrangement = Arrangement.SpaceBetween,
                                    verticalAlignment = Alignment.CenterVertically
                                ) {
                                    Column(modifier = Modifier.weight(1f)) {
                                        Text(c.partnerName.ifBlank { "Partner #${c.partnerId}" }, fontWeight = FontWeight.SemiBold)
                                        Text(
                                            "${c.commissionDate} · Base ${formatInr(c.baseAmount)} · ${c.status.uppercase()}",
                                            style = MaterialTheme.typography.bodySmall,
                                            color = if (c.status == "paid") AgroEmerald else Color.Gray
                                        )
                                        if (c.customerName.isNotBlank() || c.note.isNotBlank()) {
                                            Text(
                                                listOf(c.customerName, c.note).filter { it.isNotBlank() }.joinToString(" · "),
                                                style = MaterialTheme.typography.labelSmall,
                                                color = Color.Gray
                                            )
                                        }
                                    }
                                    Column(horizontalAlignment = Alignment.End) {
                                        Text(formatInr(c.commissionAmount), fontWeight = FontWeight.Bold, color = AgroEmerald)
                                        Row {
                                            if (c.status == "pending") {
                                                IconButton(onClick = { markPaidTarget = c }) {
                                                    Icon(Icons.Default.Check, contentDescription = "Mark Paid", tint = AgroEmerald)
                                                }
                                                IconButton(onClick = {
                                                    editingComm = c
                                                    showCommDialog = true
                                                }) {
                                                    Icon(Icons.Default.Edit, contentDescription = "Edit")
                                                }
                                            }
                                            IconButton(onClick = { deleteCommTarget = c }) {
                                                Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                                            }
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            2 -> {
                var minFeeStr by remember(localFee) { mutableStateOf(localFee.minServiceFee.toString()) }
                var minPayStr by remember(localFee) { mutableStateOf(localFee.minReferralPayout.toString()) }
                var defType by remember(localFee) { mutableStateOf(localFee.defaultCommissionType) }
                var defValStr by remember(localFee) { mutableStateOf(localFee.defaultCommissionValue.toString()) }

                Column(modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState())) {
                    Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                        Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                            Text("Minimum Fee & Default Commission Rules", fontWeight = FontWeight.Bold)
                            OutlinedTextField(
                                value = minFeeStr,
                                onValueChange = { minFeeStr = it },
                                label = { Text("Minimum Service Fee (₹)") },
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                singleLine = true,
                                modifier = Modifier.fillMaxWidth()
                            )
                            OutlinedTextField(
                                value = minPayStr,
                                onValueChange = { minPayStr = it },
                                label = { Text("Minimum Referral Payout (₹)") },
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                singleLine = true,
                                modifier = Modifier.fillMaxWidth()
                            )
                            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                FilterChip(selected = defType == "percent", onClick = { defType = "percent" }, label = { Text("Percent (%)") })
                                FilterChip(selected = defType == "fixed", onClick = { defType = "fixed" }, label = { Text("Fixed (₹)") })
                            }
                            OutlinedTextField(
                                value = defValStr,
                                onValueChange = { defValStr = it },
                                label = { Text("Default Commission Value") },
                                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                                singleLine = true,
                                modifier = Modifier.fillMaxWidth()
                            )
                            Button(
                                onClick = {
                                    scope.launch {
                                        apiClient.updateFeeReferralSettings(
                                            minServiceFee = minFeeStr.toDoubleOrNull() ?: 0.0,
                                            minReferralPayout = minPayStr.toDoubleOrNull() ?: 0.0,
                                            defaultCommissionType = defType,
                                            defaultCommissionValue = defValStr.toDoubleOrNull() ?: 5.0
                                        ).onSuccess { updated ->
                                            localFee = updated
                                            onSuccessRefresh("Minimum fee and referral settings saved.")
                                        }.onFailure {
                                            onAlert(SweetAlertData(SweetAlertType.ERROR, "Save Failed", it.message ?: "Failed to save settings."))
                                        }
                                    }
                                },
                                modifier = Modifier.fillMaxWidth()
                            ) {
                                Text("Save Fee & Referral Settings")
                            }
                        }
                    }
                    Spacer(modifier = Modifier.height(12.dp))
                }
            }
        }
    }

    if (showPartnerDialog) {
        PartnerEditorDialog(
            editing = editingPartner,
            defaultType = localFee.defaultCommissionType,
            defaultRate = localFee.defaultCommissionValue,
            onDismiss = { showPartnerDialog = false },
            onSave = { name, phone, code, type, rate, notes, active ->
                showPartnerDialog = false
                scope.launch {
                    val existing = editingPartner
                    val res = if (existing == null) {
                        apiClient.createReferralPartner(name, phone, code, type, rate, notes).map { Unit }
                    } else {
                        apiClient.updateReferralPartner(existing.id, name, phone, code, type, rate, notes, active)
                    }
                    res.onSuccess {
                        apiClient.fetchReferrals().onSuccess { b ->
                            localPartners = b.partners
                            localCommissions = b.commissions
                        }
                        onSuccessRefresh(if (existing == null) "Referral partner added." else "Referral partner updated.")
                    }.onFailure {
                        onAlert(SweetAlertData(SweetAlertType.ERROR, "Save Failed", it.message ?: "Unable to save partner."))
                    }
                }
            }
        )
    }

    if (showCommDialog) {
        CommissionEditorDialog(
            editing = editingComm,
            partners = localPartners.filter { it.isActive == 1 || it.id == editingComm?.partnerId },
            customers = customers,
            onDismiss = { showCommDialog = false },
            onSave = { partnerId, custId, date, baseAmt, rate, amtOverride, note ->
                showCommDialog = false
                scope.launch {
                    val existing = editingComm
                    val res = if (existing == null) {
                        apiClient.createReferralCommission(partnerId, custId, date, baseAmt, rate, amtOverride, note).map { Unit }
                    } else {
                        apiClient.updateReferralCommission(existing.id, partnerId, date, baseAmt, rate, amtOverride, note)
                    }
                    res.onSuccess {
                        apiClient.fetchReferrals().onSuccess { b ->
                            localPartners = b.partners
                            localCommissions = b.commissions
                        }
                        onSuccessRefresh(if (existing == null) "Referral commission recorded." else "Referral commission updated.")
                    }.onFailure {
                        onAlert(SweetAlertData(SweetAlertType.ERROR, "Save Failed", it.message ?: "Unable to save commission."))
                    }
                }
            }
        )
    }

    deletePartnerTarget?.let { target ->
        AgroConfirmDialog(
            title = "Delete Partner?",
            message = "Remove referral partner '${target.name}'?",
            confirmLabel = "Yes, Delete",
            onConfirm = {
                deletePartnerTarget = null
                scope.launch {
                    apiClient.deleteReferralPartner(target.id).onSuccess {
                        apiClient.fetchReferrals().onSuccess { b ->
                            localPartners = b.partners
                            localCommissions = b.commissions
                        }
                        onSuccessRefresh("Referral partner removed.")
                    }.onFailure {
                        onAlert(SweetAlertData(SweetAlertType.ERROR, "Delete Failed", it.message ?: "Unable to delete partner."))
                    }
                }
            },
            onDismiss = { deletePartnerTarget = null }
        )
    }

    settlePartnerTarget?.let { target ->
        AgroConfirmDialog(
            title = "Settle Partner Payout?",
            message = "Mark all pending commissions (${formatInr(target.pendingAmount)}) for '${target.name}' as Paid?",
            confirmLabel = "Yes, Settle Paid",
            confirmColor = AgroEmerald,
            alertType = SweetAlertType.QUESTION,
            onConfirm = {
                settlePartnerTarget = null
                scope.launch {
                    apiClient.settleReferralPartner(target.id, todayIsoDate(), "cash", "Settled from app").onSuccess {
                        apiClient.fetchReferrals().onSuccess { b ->
                            localPartners = b.partners
                            localCommissions = b.commissions
                        }
                        onSuccessRefresh("Partner payout settled cleanly.")
                    }.onFailure {
                        onAlert(SweetAlertData(SweetAlertType.ERROR, "Payout Blocked", it.message ?: "Unable to settle payout."))
                    }
                }
            },
            onDismiss = { settlePartnerTarget = null }
        )
    }

    markPaidTarget?.let { target ->
        AgroConfirmDialog(
            title = "Mark Commission Paid?",
            message = "Mark ${formatInr(target.commissionAmount)} for ${target.partnerName} as Paid?",
            confirmLabel = "Yes, Mark Paid",
            confirmColor = AgroEmerald,
            alertType = SweetAlertType.QUESTION,
            onConfirm = {
                markPaidTarget = null
                scope.launch {
                    apiClient.markReferralCommissionPaid(target.id, todayIsoDate(), "cash").onSuccess {
                        apiClient.fetchReferrals().onSuccess { b ->
                            localPartners = b.partners
                            localCommissions = b.commissions
                        }
                        onSuccessRefresh("Commission marked as paid.")
                    }.onFailure {
                        onAlert(SweetAlertData(SweetAlertType.ERROR, "Cannot Mark Paid", it.message ?: "Failed to mark paid."))
                    }
                }
            },
            onDismiss = { markPaidTarget = null }
        )
    }

    deleteCommTarget?.let { target ->
        AgroConfirmDialog(
            title = "Delete Commission?",
            message = "Delete this commission entry of ${formatInr(target.commissionAmount)}?",
            confirmLabel = "Yes, Delete",
            onConfirm = {
                deleteCommTarget = null
                scope.launch {
                    apiClient.deleteReferralCommission(target.id).onSuccess {
                        apiClient.fetchReferrals().onSuccess { b ->
                            localPartners = b.partners
                            localCommissions = b.commissions
                        }
                        onSuccessRefresh("Commission record deleted.")
                    }.onFailure {
                        onAlert(SweetAlertData(SweetAlertType.ERROR, "Delete Failed", it.message ?: "Unable to delete commission."))
                    }
                }
            },
            onDismiss = { deleteCommTarget = null }
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun PartnerEditorDialog(
    editing: ReferralPartnerItem?,
    defaultType: String,
    defaultRate: Double,
    onDismiss: () -> Unit,
    onSave: (name: String, phone: String, code: String, type: String, rate: Double, notes: String, active: Boolean) -> Unit
) {
    var name by remember { mutableStateOf(editing?.name ?: "") }
    var phone by remember { mutableStateOf(editing?.phone ?: "") }
    var code by remember { mutableStateOf(editing?.referralCode ?: "") }
    var type by remember { mutableStateOf(editing?.commissionType ?: defaultType) }
    var rateStr by remember { mutableStateOf((editing?.commissionRate ?: defaultRate).toString()) }
    var notes by remember { mutableStateOf(editing?.notes ?: "") }
    var active by remember { mutableStateOf((editing?.isActive ?: 1) == 1) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Partner" else "Add Referral Partner", fontWeight = FontWeight.Bold) },
        text = {
            Column(modifier = Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = name, onValueChange = { name = it }, label = { Text("Partner Name *") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = phone, onValueChange = { phone = it }, label = { Text("Mobile") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = code, onValueChange = { code = it.uppercase() }, label = { Text("Referral Code (Auto if blank)") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    FilterChip(selected = type == "percent", onClick = { type = "percent" }, label = { Text("Percent (%)") })
                    FilterChip(selected = type == "fixed", onClick = { type = "fixed" }, label = { Text("Fixed (₹)") })
                }
                OutlinedTextField(value = rateStr, onValueChange = { rateStr = it }, label = { Text("Rate *") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = notes, onValueChange = { notes = it }, label = { Text("Notes") }, modifier = Modifier.fillMaxWidth())
                if (editing != null) {
                    Row(verticalAlignment = Alignment.CenterVertically, horizontalArrangement = Arrangement.SpaceBetween, modifier = Modifier.fillMaxWidth()) {
                        Text("Active Partner")
                        Switch(checked = active, onCheckedChange = { active = it })
                    }
                }
            }
        },
        confirmButton = {
            Button(
                onClick = {
                    val r = rateStr.toDoubleOrNull() ?: defaultRate
                    if (name.isNotBlank()) {
                        onSave(name.trim(), phone.trim(), code.trim(), type, r, notes.trim(), active)
                    }
                },
                enabled = name.isNotBlank()
            ) { Text("Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )
}

@Composable
private fun CommissionEditorDialog(
    editing: ReferralCommissionItem?,
    partners: List<ReferralPartnerItem>,
    customers: List<CustomerItem>,
    onDismiss: () -> Unit,
    onSave: (partnerId: Int, customerId: Int?, date: String, baseAmount: Double, rate: Double, amountOverride: Double?, note: String) -> Unit
) {
    var selectedPartner by remember { mutableStateOf(partners.firstOrNull { it.id == editing?.partnerId } ?: partners.firstOrNull()) }
    var selectedCustomer by remember { mutableStateOf(customers.firstOrNull { it.id == editing?.customerId }) }
    var date by remember { mutableStateOf(editing?.commissionDate ?: todayIsoDate()) }
    var baseStr by remember { mutableStateOf((editing?.baseAmount ?: 1000.0).toString()) }
    var rateStr by remember { mutableStateOf((editing?.commissionRate ?: selectedPartner?.commissionRate ?: 5.0).toString()) }
    var amtOverrideStr by remember { mutableStateOf(if (editing != null) editing.commissionAmount.toString() else "") }
    var note by remember { mutableStateOf(editing?.note ?: "") }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Commission" else "Record Commission", fontWeight = FontWeight.Bold) },
        text = {
            Column(modifier = Modifier.verticalScroll(rememberScrollState()), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                AgroSelectorField(
                    label = "Referral Partner *",
                    selectedText = selectedPartner?.let { "${it.name} (${it.referralCode})" } ?: "Select Partner",
                    items = partners,
                    itemLabel = { it.name },
                    itemSubLabel = { "${it.referralCode} · ${it.commissionRate}${if (it.commissionType == "percent") "%" else " ₹"}" },
                    onSelected = {
                        selectedPartner = it
                        rateStr = it.commissionRate.toString()
                    },
                    modifier = Modifier.fillMaxWidth()
                )
                if (editing == null && customers.isNotEmpty()) {
                    AgroSelectorField(
                        label = "Customer (Optional)",
                        selectedText = selectedCustomer?.name ?: "None (Direct / Signup)",
                        items = customers,
                        itemLabel = { it.name },
                        itemSubLabel = { it.village },
                        onSelected = { selectedCustomer = it },
                        modifier = Modifier.fillMaxWidth()
                    )
                }
                OutlinedTextField(value = date, onValueChange = { date = it }, label = { Text("Date (YYYY-MM-DD)") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = baseStr, onValueChange = { baseStr = it }, label = { Text("Base Amount ₹") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(value = rateStr, onValueChange = { rateStr = it }, label = { Text("Rate") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                }
                OutlinedTextField(value = amtOverrideStr, onValueChange = { amtOverrideStr = it }, label = { Text("Commission Override ₹ (Optional)") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text("Note") }, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            Button(
                onClick = {
                    val partner = selectedPartner ?: return@Button
                    onSave(
                        partner.id,
                        selectedCustomer?.id,
                        date.trim(),
                        baseStr.toDoubleOrNull() ?: 0.0,
                        rateStr.toDoubleOrNull() ?: partner.commissionRate,
                        amtOverrideStr.toDoubleOrNull(),
                        note.trim()
                    )
                },
                enabled = selectedPartner != null
            ) { Text("Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )
}
