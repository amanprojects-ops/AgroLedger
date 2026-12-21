package com.agroledger.app.ui.screens

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.height
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Text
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
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.text.input.PasswordVisualTransformation
import androidx.compose.ui.unit.dp
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.model.BusinessProfile
import com.agroledger.app.model.FullReportBundle
import com.agroledger.app.model.SyncMode
import com.agroledger.app.model.TenantSettingsBundle
import com.agroledger.app.ui.components.AgroKpiCard
import com.agroledger.app.ui.components.SweetAlertData
import com.agroledger.app.ui.components.SweetAlertType
import com.agroledger.app.ui.components.formatInr
import com.agroledger.app.ui.components.todayIsoDate
import com.agroledger.app.ui.theme.AgroAmber
import com.agroledger.app.ui.theme.AgroEmerald
import kotlinx.coroutines.launch
import java.util.Calendar

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ReportsTab(
    apiClient: AgroApiClient,
    onAlert: (SweetAlertData) -> Unit
) {
    val cal = remember { Calendar.getInstance() }
    val curYear = cal.get(Calendar.YEAR)
    val monthStart = String.format("%04d-%02d-01", curYear, cal.get(Calendar.MONTH) + 1)

    var dateFrom by remember { mutableStateOf(monthStart) }
    var dateTo by remember { mutableStateOf(todayIsoDate()) }
    var yearStr by remember { mutableStateOf(curYear.toString()) }
    var subTab by remember { mutableStateOf(0) } // 0=Summary, 1=Daily, 2=Monthly, 3=Due, 4=WorkType
    var bundle by remember { mutableStateOf<FullReportBundle?>(null) }
    var loading by remember { mutableStateOf(false) }
    val scope = rememberCoroutineScope()

    fun load(showErrorAlert: Boolean) {
        loading = true
        scope.launch {
            apiClient.fetchReports(dateFrom, dateTo, yearStr.toIntOrNull() ?: curYear)
                .onSuccess { bundle = it }
                .onFailure {
                    if (showErrorAlert) {
                        onAlert(
                            SweetAlertData(
                                type = SweetAlertType.ERROR,
                                title = "Report Load Failed",
                                message = it.message ?: "Unable to fetch reports."
                            )
                        )
                    }
                }
            loading = false
        }
    }

    LaunchedEffect(Unit) { load(false) }

    Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(horizontalArrangement = Arrangement.spacedBy(6.dp), verticalAlignment = Alignment.CenterVertically) {
            OutlinedTextField(value = dateFrom, onValueChange = { dateFrom = it }, label = { Text("From") }, singleLine = true, modifier = Modifier.weight(1f))
            OutlinedTextField(value = dateTo, onValueChange = { dateTo = it }, label = { Text("To") }, singleLine = true, modifier = Modifier.weight(1f))
            OutlinedTextField(
                value = yearStr,
                onValueChange = { yearStr = it },
                label = { Text("Year") },
                keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number),
                singleLine = true,
                modifier = Modifier.weight(0.65f)
            )
            Button(onClick = { load(true) }, enabled = !loading) { Text("Go") }
        }

        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(6.dp)
        ) {
            listOf("Income vs Expense", "Daily", "Monthly", "Customer Due", "Work Type").forEachIndexed { idx, label ->
                FilterChip(selected = subTab == idx, onClick = { subTab = idx }, label = { Text(label) })
            }
        }

        val rep = bundle
        if (rep == null) {
            Text(if (loading) "Loading reports..." else "Tap Go to load reports.", color = Color.Gray)
        } else {
            LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                item {
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        AgroKpiCard("Work Billed", formatInr(rep.summary.totalWorkAmount), "${rep.summary.workCount} jobs", modifier = Modifier.weight(1f))
                        AgroKpiCard("Collected", formatInr(rep.summary.totalCollected), modifier = Modifier.weight(1f), valueColor = AgroEmerald)
                    }
                }
                item {
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        AgroKpiCard("Expenses", formatInr(rep.summary.totalExpense), modifier = Modifier.weight(1f), valueColor = AgroAmber)
                        AgroKpiCard(
                            "Net Profit",
                            formatInr(rep.summary.netProfit),
                            "Cash ${formatInr(rep.summary.netCashFlow)}",
                            valueColor = if (rep.summary.netProfit >= 0) AgroEmerald else Color(0xFFDC2626),
                            modifier = Modifier.weight(1f)
                        )
                    }
                }

                when (subTab) {
                    0 -> {
                        item {
                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(6.dp)) {
                                    Text("Expense Breakdown", fontWeight = FontWeight.Bold)
                                    Text("Tractor: ${formatInr(rep.expenseCategories.tractor)}")
                                    Text("Driver: ${formatInr(rep.expenseCategories.driver)}")
                                    Text("Other: ${formatInr(rep.expenseCategories.other)}")
                                    Text("Total Expense: ${formatInr(rep.expenseCategories.total)}", fontWeight = FontWeight.Bold, color = AgroAmber)
                                }
                            }
                        }
                    }

                    1 -> {
                        items(rep.daily) { d ->
                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Row(modifier = Modifier.fillMaxWidth().padding(12.dp), horizontalArrangement = Arrangement.SpaceBetween) {
                                    Column {
                                        Text(d.date, fontWeight = FontWeight.SemiBold)
                                        Text("${d.jobs} jobs · ${d.katha} कट्ठा · Coll ${formatInr(d.collected)}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                    }
                                    Column(horizontalAlignment = Alignment.End) {
                                        Text("Work ${formatInr(d.workAmount)}", fontWeight = FontWeight.Medium)
                                        Text("Exp ${formatInr(d.expense)} · Net ${formatInr(d.netProfit)}", style = MaterialTheme.typography.labelSmall, color = if (d.netProfit >= 0) AgroEmerald else Color(0xFFDC2626))
                                    }
                                }
                            }
                        }
                    }

                    2 -> {
                        items(rep.monthly) { m ->
                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Row(modifier = Modifier.fillMaxWidth().padding(12.dp), horizontalArrangement = Arrangement.SpaceBetween) {
                                    Column {
                                        Text(m.label, fontWeight = FontWeight.SemiBold)
                                        Text("${m.jobs} jobs · Coll ${formatInr(m.collected)}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                    }
                                    Column(horizontalAlignment = Alignment.End) {
                                        Text("Work ${formatInr(m.workAmount)}", fontWeight = FontWeight.Medium)
                                        Text("Net ${formatInr(m.netProfit)}", style = MaterialTheme.typography.labelSmall, color = if (m.netProfit >= 0) AgroEmerald else Color(0xFFDC2626))
                                    }
                                }
                            }
                        }
                    }

                    3 -> {
                        items(rep.customerDue) { c ->
                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Row(modifier = Modifier.fillMaxWidth().padding(12.dp), horizontalArrangement = Arrangement.SpaceBetween) {
                                    Column {
                                        Text(c.name, fontWeight = FontWeight.SemiBold)
                                        Text("${c.village} · ${c.phone}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                    }
                                    Text(formatInr(c.dueAmount), fontWeight = FontWeight.Bold, color = Color(0xFFDC2626))
                                }
                            }
                        }
                    }

                    4 -> {
                        items(rep.workTypes) { wt ->
                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Row(modifier = Modifier.fillMaxWidth().padding(12.dp), horizontalArrangement = Arrangement.SpaceBetween) {
                                    Column(modifier = Modifier.weight(1f)) {
                                        Text(wt.workSummary, fontWeight = FontWeight.SemiBold)
                                        Text("${wt.jobs} jobs · ${wt.totalKatha} कट्ठा", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                    }
                                    Column(horizontalAlignment = Alignment.End) {
                                        Text(formatInr(wt.expectedAmount), fontWeight = FontWeight.Bold)
                                        Text("Due ${formatInr(wt.workDue)}", style = MaterialTheme.typography.labelSmall, color = Color(0xFFDC2626))
                                    }
                                }
                            }
                        }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun SettingsTab(
    initialBundle: TenantSettingsBundle,
    initialBusiness: BusinessProfile,
    syncMode: SyncMode,
    pendingSyncCount: Int,
    apiClient: AgroApiClient,
    onChangeSyncMode: (SyncMode) -> Unit,
    onSyncNow: () -> Unit,
    onRefreshSettings: (TenantSettingsBundle) -> Unit,
    onAlert: (SweetAlertData) -> Unit,
    onSuccessRefresh: (String) -> Unit
) {
    var bizName by remember(initialBusiness) { mutableStateOf(initialBusiness.name.ifBlank { initialBundle.business.name }) }
    var ownerName by remember(initialBusiness) { mutableStateOf(initialBusiness.ownerName.ifBlank { initialBundle.business.ownerName }) }
    var phone by remember(initialBusiness) { mutableStateOf(initialBusiness.phone.ifBlank { initialBundle.business.phone }) }
    var district by remember(initialBusiness) { mutableStateOf(initialBusiness.district.ifBlank { initialBundle.business.district }) }

    var bighaToKatha by remember(initialBundle) { mutableStateOf(initialBundle.bighaToKatha) }
    var kathaToDhur by remember(initialBundle) { mutableStateOf(initialBundle.kathaToDhur) }
    var kathaToDecimal by remember(initialBundle) { mutableStateOf(initialBundle.kathaToDecimal) }

    var upiId by remember(initialBundle) { mutableStateOf(initialBundle.upiId) }
    var payeeName by remember(initialBundle) { mutableStateOf(initialBundle.upiPayeeName.ifBlank { bizName }) }
    var merchantCode by remember(initialBundle) { mutableStateOf(initialBundle.upiMerchantCode) }
    var includeTr by remember(initialBundle) { mutableStateOf(initialBundle.upiIncludeTr) }

    var curPass by remember { mutableStateOf("") }
    var newPass by remember { mutableStateOf("") }
    var confirmPass by remember { mutableStateOf("") }

    val scope = rememberCoroutineScope()

    LaunchedEffect(Unit) {
        apiClient.fetchSettings().onSuccess { b ->
            onRefreshSettings(b)
            bizName = b.business.name
            ownerName = b.business.ownerName
            phone = b.business.phone
            district = b.business.district
            bighaToKatha = b.bighaToKatha
            kathaToDhur = b.kathaToDhur
            kathaToDecimal = b.kathaToDecimal
            upiId = b.upiId
            payeeName = b.upiPayeeName.ifBlank { b.business.name }
            merchantCode = b.upiMerchantCode
            includeTr = b.upiIncludeTr
        }
    }

    Column(
        modifier = Modifier.fillMaxSize().verticalScroll(rememberScrollState()),
        verticalArrangement = Arrangement.spacedBy(12.dp)
    ) {
        // Sync & Offline Preferences (Zero API URL or Token displayed)
        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Offline & Sync Mode", fontWeight = FontWeight.Bold)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    SyncMode.values().forEach { mode ->
                        FilterChip(
                            selected = syncMode == mode,
                            onClick = { onChangeSyncMode(mode) },
                            label = { Text(if (mode == SyncMode.AUTO) "Auto Sync" else "Offline Queue") }
                        )
                    }
                }
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text("Pending Offline Items: $pendingSyncCount", style = MaterialTheme.typography.bodySmall)
                    OutlinedButton(onClick = onSyncNow) { Text("Sync Now") }
                }
            }
        }

        // Business Profile
        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Business Profile", fontWeight = FontWeight.Bold)
                OutlinedTextField(value = bizName, onValueChange = { bizName = it }, label = { Text("Business Name") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = ownerName, onValueChange = { ownerName = it }, label = { Text("Owner Name") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = phone, onValueChange = { phone = it }, label = { Text("Mobile") }, singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(value = district, onValueChange = { district = it }, label = { Text("District") }, singleLine = true, modifier = Modifier.weight(1f))
                }
                Button(
                    onClick = {
                        scope.launch {
                            apiClient.updateBusinessProfile(bizName, ownerName, phone, district)
                                .onSuccess { onSuccessRefresh("Business profile updated.") }
                                .onFailure {
                                    onAlert(SweetAlertData(SweetAlertType.ERROR, "Update Failed", it.message ?: "Update failed."))
                                }
                        }
                    },
                    modifier = Modifier.fillMaxWidth()
                ) { Text("Save Business Profile") }
            }
        }

        // Saharsa Land Measurement Units
        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Saharsa Land Measurement Units", fontWeight = FontWeight.Bold)
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = bighaToKatha, onValueChange = { bighaToKatha = it }, label = { Text("1 Bigha = Katha") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(value = kathaToDhur, onValueChange = { kathaToDhur = it }, label = { Text("1 Katha = Dhur") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Number), singleLine = true, modifier = Modifier.weight(1f))
                    OutlinedTextField(value = kathaToDecimal, onValueChange = { kathaToDecimal = it }, label = { Text("1 Katha = Dec") }, keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal), singleLine = true, modifier = Modifier.weight(1f))
                }
                OutlinedButton(
                    onClick = {
                        scope.launch {
                            apiClient.updateMeasurementUnits(bighaToKatha, kathaToDhur, kathaToDecimal)
                                .onSuccess { onSuccessRefresh("Measurement units saved.") }
                                .onFailure {
                                    onAlert(SweetAlertData(SweetAlertType.ERROR, "Save Failed", it.message ?: "Save failed."))
                                }
                        }
                    },
                    modifier = Modifier.fillMaxWidth()
                ) { Text("Save Measurement Units") }
            }
        }

        // UPI Payment Link & QR Settings
        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("UPI Payment Link & QR Settings", fontWeight = FontWeight.Bold)
                OutlinedTextField(value = upiId, onValueChange = { upiId = it }, label = { Text("UPI ID (VPA)") }, placeholder = { Text("e.g. 9800000001@ybl") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = payeeName, onValueChange = { payeeName = it }, label = { Text("Payee Display Name") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = merchantCode, onValueChange = { merchantCode = it }, label = { Text("Merchant MCC (Optional)") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Checkbox(checked = includeTr, onCheckedChange = { includeTr = it })
                    Text("Include Transaction Ref (Merchant UPI only)", style = MaterialTheme.typography.bodySmall)
                }
                Button(
                    onClick = {
                        scope.launch {
                            apiClient.updateUpiSettings(upiId, payeeName, merchantCode, includeTr)
                                .onSuccess { onSuccessRefresh("UPI settings saved.") }
                                .onFailure {
                                    onAlert(SweetAlertData(SweetAlertType.ERROR, "Save Failed", it.message ?: "Save failed."))
                                }
                        }
                    },
                    modifier = Modifier.fillMaxWidth()
                ) { Text("Save UPI Settings") }
            }
        }

        // Change Password
        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(14.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Security (Change Password)", fontWeight = FontWeight.Bold)
                OutlinedTextField(value = curPass, onValueChange = { curPass = it }, label = { Text("Current Password") }, singleLine = true, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = newPass, onValueChange = { newPass = it }, label = { Text("New Password (min 6 chars)") }, singleLine = true, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
                OutlinedTextField(value = confirmPass, onValueChange = { confirmPass = it }, label = { Text("Confirm Password") }, singleLine = true, visualTransformation = PasswordVisualTransformation(), modifier = Modifier.fillMaxWidth())
                OutlinedButton(
                    onClick = {
                        if (curPass.isBlank() || newPass.length < 6) {
                            onAlert(SweetAlertData(SweetAlertType.WARNING, "Invalid Password", "Enter current password and a new password (min 6 characters)."))
                            return@OutlinedButton
                        }
                        if (newPass != confirmPass) {
                            onAlert(SweetAlertData(SweetAlertType.WARNING, "Password Mismatch", "New password and confirm password do not match."))
                            return@OutlinedButton
                        }
                        scope.launch {
                            apiClient.changePassword(curPass, newPass, confirmPass)
                                .onSuccess {
                                    curPass = ""
                                    newPass = ""
                                    confirmPass = ""
                                    onSuccessRefresh("Password updated successfully.")
                                }
                                .onFailure {
                                    onAlert(SweetAlertData(SweetAlertType.ERROR, "Password Update Failed", it.message ?: "Password update failed."))
                                }
                        }
                    },
                    modifier = Modifier.fillMaxWidth()
                ) { Text("Update Password") }
            }
        }
        Spacer(modifier = Modifier.height(12.dp))
    }
}
