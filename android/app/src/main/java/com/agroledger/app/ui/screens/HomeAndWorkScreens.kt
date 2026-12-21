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
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
import androidx.compose.foundation.verticalScroll
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.Add
import androidx.compose.material.icons.filled.Delete
import androidx.compose.material.icons.filled.Edit
import androidx.compose.material.icons.filled.QrCode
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
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.runtime.Composable
import androidx.compose.runtime.getValue
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.setValue
import androidx.compose.ui.Alignment
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.input.KeyboardType
import androidx.compose.ui.unit.dp
import com.agroledger.app.model.Chart7DaySeries
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.DashboardKpis
import com.agroledger.app.model.WorkCategory
import com.agroledger.app.model.WorkRateItem
import com.agroledger.app.model.WorkRecordItem
import com.agroledger.app.ui.components.AgroConfirmDialog
import com.agroledger.app.ui.components.AgroKpiCard
import com.agroledger.app.ui.components.AgroSelectorField
import com.agroledger.app.ui.components.AgroSweetAlertDialog
import com.agroledger.app.ui.components.SweetAlertData
import com.agroledger.app.ui.components.SweetAlertType
import com.agroledger.app.ui.components.formatInr
import com.agroledger.app.ui.components.todayIsoDate
import com.agroledger.app.ui.theme.AgroAmber
import com.agroledger.app.ui.theme.AgroEmerald
import com.agroledger.app.util.SaharsaCalculator
import org.json.JSONObject

private data class WorkPreset(val name: String, val unit: String, val rate: Double)

private val BUILTIN_PRESETS: Map<WorkCategory, List<WorkPreset>> = mapOf(
    WorkCategory.TROLLEY to listOf(
        WorkPreset("बालू ढुलाई (Sand Trolley)", "Trip", 600.0),
        WorkPreset("ईंट ढुलाई (Bricks Trolley)", "Trip", 550.0),
        WorkPreset("मिट्टी भराई (Soil Trolley)", "Trip", 500.0),
        WorkPreset("गिट्टी / सीमेंट ढुलाई", "Trip", 650.0),
        WorkPreset("धान / गेहूँ ढुलाई (Crop)", "Trip", 500.0),
        WorkPreset("भूसा / चारा ढुलाई", "Trip", 450.0)
    ),
    WorkCategory.PRODUCT to listOf(
        WorkPreset("बालू सप्लाई (Sand)", "Trolley", 3500.0),
        WorkPreset("मिट्टी सप्लाई (Soil)", "Trolley", 1200.0),
        WorkPreset("ईंट सप्लाई (Bricks)", "Trolley", 7500.0),
        WorkPreset("गिट्टी सप्लाई (Chips)", "Trolley", 4500.0),
        WorkPreset("खाद / बीज (Bag)", "Bag", 350.0),
        WorkPreset("भूसा / पशु चारा", "Quintal", 600.0)
    ),
    WorkCategory.HOURLY to listOf(
        WorkPreset("थ्रेसर मशीन (Thresher)", "Hour", 800.0),
        WorkPreset("सिंचाई पंप (Water Pump)", "Hour", 250.0),
        WorkPreset("हार्वेस्टर (Harvester)", "Hour", 1800.0),
        WorkPreset("ट्रैक्टर किराया (Rent)", "Hour", 600.0)
    ),
    WorkCategory.CUSTOM to listOf(
        WorkPreset("तय ठेका काम (Fixed Contract)", "Fixed", 0.0),
        WorkPreset("खेत समतलीकरण / मेड़बंदी", "Fixed", 500.0)
    )
)

@Composable
fun HomeOverviewTab(
    kpis: DashboardKpis,
    chart7d: Chart7DaySeries,
    rates: List<WorkRateItem>,
    works: List<WorkRecordItem>,
    onQuickNavigate: (Int) -> Unit
) {
    var calcBigha by remember { mutableStateOf("0") }
    var calcKatha by remember { mutableStateOf("5") }
    var calcDhur by remember { mutableStateOf("0") }
    val landRates = remember(rates) { rates.filter { it.category == "land" }.ifEmpty { rates } }
    var selectedRate by remember(landRates) { mutableStateOf(landRates.firstOrNull()) }
    var customRate by remember(selectedRate) {
        mutableStateOf(selectedRate?.ratePerKatha?.toInt()?.toString() ?: "100")
    }

    val totalKatha = SaharsaCalculator.toKatha(
        calcBigha.toDoubleOrNull() ?: 0.0,
        calcKatha.toDoubleOrNull() ?: 0.0,
        calcDhur.toDoubleOrNull() ?: 0.0
    )
    val totalDecimal = SaharsaCalculator.toDecimal(
        calcBigha.toDoubleOrNull() ?: 0.0,
        calcKatha.toDoubleOrNull() ?: 0.0,
        calcDhur.toDoubleOrNull() ?: 0.0
    )
    val calcExpected = SaharsaCalculator.calculateAmount(totalKatha, customRate.toDoubleOrNull() ?: 0.0)

    LazyColumn(
        modifier = Modifier.fillMaxSize(),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        item {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                AgroKpiCard(
                    title = "Today Work",
                    value = formatInr(kpis.todayWork),
                    subtitle = "${kpis.todayCount} jobs · ${kpis.todayKatha} कट्ठा",
                    valueColor = AgroEmerald,
                    modifier = Modifier.weight(1f)
                )
                AgroKpiCard(
                    title = "Today Expense",
                    value = formatInr(kpis.todayExpense),
                    subtitle = "Tractor / Driver / Other",
                    valueColor = AgroAmber,
                    modifier = Modifier.weight(1f)
                )
            }
        }
        item {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                AgroKpiCard(
                    title = "Total Due",
                    value = formatInr(kpis.totalDue),
                    subtitle = "${kpis.dueCustomers} customers",
                    valueColor = Color(0xFFDC2626),
                    modifier = Modifier.weight(1f)
                )
                AgroKpiCard(
                    title = "Advance Balance",
                    value = formatInr(kpis.advanceBalance),
                    subtitle = "Separate advance ledger",
                    valueColor = Color(0xFF2563EB),
                    modifier = Modifier.weight(1f)
                )
            }
        }

        item {
            Row(
                modifier = Modifier
                    .fillMaxWidth()
                    .horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Button(onClick = { onQuickNavigate(1) }) { Text("+ Add Work") }
                OutlinedButton(onClick = { onQuickNavigate(2) }) { Text("Customers") }
                OutlinedButton(onClick = { onQuickNavigate(3) }) { Text("Due / Pay") }
                OutlinedButton(onClick = { onQuickNavigate(4) }) { Text("More Tools") }
            }
        }

        if (chart7d.labels.isNotEmpty()) {
            item {
                val weekInc = chart7d.income.sum()
                val weekExp = chart7d.expense.sum()
                Card(
                    colors = CardDefaults.cardColors(containerColor = Color.White),
                    shape = RoundedCornerShape(12.dp),
                    modifier = Modifier.fillMaxWidth()
                ) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(12.dp),
                        horizontalArrangement = Arrangement.SpaceBetween
                    ) {
                        Column {
                            Text("7-Day Work Income", style = MaterialTheme.typography.labelSmall, color = Color.Gray)
                            Text(formatInr(weekInc), fontWeight = FontWeight.Bold, color = AgroEmerald)
                        }
                        Column(horizontalAlignment = Alignment.End) {
                            Text("7-Day Expense", style = MaterialTheme.typography.labelSmall, color = Color.Gray)
                            Text(formatInr(weekExp), fontWeight = FontWeight.Bold, color = AgroAmber)
                        }
                    }
                }
            }
        }

        item {
            Card(
                colors = CardDefaults.cardColors(containerColor = Color.White),
                shape = RoundedCornerShape(12.dp),
                modifier = Modifier.fillMaxWidth()
            ) {
                Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text("Saharsa Land & Rate Calculator", fontWeight = FontWeight.Bold)
                    Text(
                        "1 Bigha = 20 Katha = 100 Decimal · 1 Katha = 20 Dhur",
                        style = MaterialTheme.typography.labelSmall,
                        color = Color.Gray
                    )
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        OutlinedTextField(
                            value = calcBigha,
                            onValueChange = { calcBigha = it },
                            label = { Text("Bigha") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = calcKatha,
                            onValueChange = { calcKatha = it },
                            label = { Text("Katha") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = calcDhur,
                            onValueChange = { calcDhur = it },
                            label = { Text("Dhur") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        AgroSelectorField(
                            label = "Machine / Rate",
                            selectedText = selectedRate?.let { "${it.machine} · ${it.workType}" } ?: "Custom",
                            items = landRates,
                            itemLabel = { "${it.machine} · ${it.workType}" },
                            itemSubLabel = { "${formatInr(it.ratePerKatha)} / ${it.unitLabel}" },
                            onSelected = {
                                selectedRate = it
                                customRate = it.ratePerKatha.toInt().toString()
                            },
                            modifier = Modifier.weight(1.4f),
                            searchable = false
                        )
                        OutlinedTextField(
                            value = customRate,
                            onValueChange = { customRate = it },
                            label = { Text("Rate ₹") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                    }
                    Row(
                        modifier = Modifier.fillMaxWidth(),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Text("$totalKatha कट्ठा ($totalDecimal Decimal)", style = MaterialTheme.typography.bodySmall)
                        Text(formatInr(calcExpected), style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold, color = AgroEmerald)
                    }
                }
            }
        }

        item {
            Text("Recent Daily Work (${works.size})", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
        }
        if (works.isEmpty()) {
            item {
                Text("No work records yet. Tap + Add Work to record field, trolley, or product entries.", color = Color.Gray)
            }
        } else {
            itemsIndexed(works.take(10), key = { idx, w -> "${w.id}_home_$idx" }) { _, w ->
                WorkSummaryCard(work = w, onEdit = null, onDelete = null, onQr = null)
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun WorkAndHistoryTab(
    customers: List<CustomerItem>,
    rates: List<WorkRateItem>,
    works: List<WorkRecordItem>,
    minServiceFee: Double = 0.0,
    referralPartners: List<com.agroledger.app.model.ReferralPartnerItem> = emptyList(),
    onSaveWork: (editId: Int?, payload: JSONObject, newCustomer: Triple<String, String, String>?) -> Unit,
    onDeleteWork: (Int) -> Unit,
    onRequestQrForWork: (WorkRecordItem) -> Unit
) {
    var categoryFilter by remember { mutableStateOf("") }
    var statusFilter by remember { mutableStateOf("") }
    var searchQuery by remember { mutableStateOf("") }

    var showFormDialog by remember { mutableStateOf(false) }
    var editingWork by remember { mutableStateOf<WorkRecordItem?>(null) }
    var deleteCandidate by remember { mutableStateOf<WorkRecordItem?>(null) }

    val filteredWorks = remember(works, categoryFilter, statusFilter, searchQuery) {
        works.filter { w ->
            val catOk = categoryFilter.isBlank() || w.workCategory.equals(categoryFilter, ignoreCase = true)
            val statusOk = when (statusFilter) {
                "due" -> w.dueAmount > 0.0
                "settled" -> w.dueAmount <= 0.0
                else -> true
            }
            val q = searchQuery.trim().lowercase()
            val qOk = q.isBlank() ||
                w.customerName.lowercase().contains(q) ||
                w.workSummary.lowercase().contains(q) ||
                w.workDate.contains(q)
            catOk && statusOk && qOk
        }
    }

    Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text("Work & History (${filteredWorks.size})", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            Button(onClick = {
                editingWork = null
                showFormDialog = true
            }) {
                Icon(Icons.Default.Add, contentDescription = null, modifier = Modifier.size(18.dp))
                Text(" Add Work")
            }
        }

        OutlinedTextField(
            value = searchQuery,
            onValueChange = { searchQuery = it },
            label = { Text("Search customer / work / date") },
            singleLine = true,
            modifier = Modifier.fillMaxWidth()
        )

        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(6.dp)
        ) {
            FilterChip(selected = categoryFilter == "", onClick = { categoryFilter = "" }, label = { Text("All Types") })
            WorkCategory.values().forEach { cat ->
                FilterChip(
                    selected = categoryFilter == cat.key,
                    onClick = { categoryFilter = if (categoryFilter == cat.key) "" else cat.key },
                    label = { Text(cat.label) }
                )
            }
        }

        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            FilterChip(selected = statusFilter == "", onClick = { statusFilter = "" }, label = { Text("All Status") })
            FilterChip(selected = statusFilter == "due", onClick = { statusFilter = "due" }, label = { Text("Due Only") })
            FilterChip(selected = statusFilter == "settled", onClick = { statusFilter = "settled" }, label = { Text("Settled") })
        }

        LazyColumn(
            modifier = Modifier.fillMaxSize(),
            verticalArrangement = Arrangement.spacedBy(8.dp)
        ) {
            if (filteredWorks.isEmpty()) {
                item {
                    Text("No matching work records.", color = Color.Gray, modifier = Modifier.padding(12.dp))
                }
            } else {
                itemsIndexed(filteredWorks, key = { idx, w -> "${w.id}_$idx" }) { _, w ->
                    WorkSummaryCard(
                        work = w,
                        onEdit = {
                            editingWork = w
                            showFormDialog = true
                        },
                        onDelete = { deleteCandidate = w },
                        onQr = if (w.dueAmount > 0.0) { { onRequestQrForWork(w) } } else null
                    )
                }
            }
        }
    }

    if (showFormDialog) {
        WorkEditorDialog(
            editing = editingWork,
            customers = customers,
            rates = rates,
            minServiceFee = minServiceFee,
            referralPartners = referralPartners,
            onDismiss = { showFormDialog = false },
            onSubmit = { editId, payload, inlineCust ->
                onSaveWork(editId, payload, inlineCust)
                showFormDialog = false
            }
        )
    }

    deleteCandidate?.let { target ->
        AgroConfirmDialog(
            title = "Delete Work Record?",
            message = "Delete '${target.workSummary}' for ${target.customerName}? Customer Hisab will be recalculated.",
            onConfirm = {
                onDeleteWork(target.id)
                deleteCandidate = null
            },
            onDismiss = { deleteCandidate = null }
        )
    }
}

@Composable
private fun WorkSummaryCard(
    work: WorkRecordItem,
    onEdit: (() -> Unit)?,
    onDelete: (() -> Unit)?,
    onQr: (() -> Unit)?
) {
    Card(
        colors = CardDefaults.cardColors(containerColor = Color.White),
        shape = RoundedCornerShape(12.dp),
        modifier = Modifier.fillMaxWidth()
    ) {
        Column(modifier = Modifier.padding(12.dp)) {
            Row(
                modifier = Modifier.fillMaxWidth(),
                horizontalArrangement = Arrangement.SpaceBetween,
                verticalAlignment = Alignment.Top
            ) {
                Column(modifier = Modifier.weight(1f)) {
                    Text(work.customerName, fontWeight = FontWeight.SemiBold)
                    val qtyDesc = when {
                        work.totalKatha > 0.0 -> "${work.totalKatha} कट्ठा"
                        work.quantity > 0.0 -> "${work.quantity} ${work.unitLabel}"
                        else -> "Fixed"
                    }
                    Text(
                        "${work.workDate} · [${work.workCategory.uppercase()}] ${work.workSummary} ($qtyDesc)",
                        style = MaterialTheme.typography.bodySmall,
                        color = Color(0xFF475569)
                    )
                    if (work.plotLabel.isNotBlank() || work.note.isNotBlank()) {
                        Text(
                            listOf(work.plotLabel, work.note).filter { it.isNotBlank() }.joinToString(" · "),
                            style = MaterialTheme.typography.labelSmall,
                            color = Color.Gray
                        )
                    }
                }
                Column(horizontalAlignment = Alignment.End) {
                    Text(formatInr(work.expectedAmount), fontWeight = FontWeight.Bold)
                    Text("Paid ${formatInr(work.paidAmount)}", style = MaterialTheme.typography.labelSmall, color = AgroEmerald)
                    if (work.dueAmount > 0.0) {
                        Text("Due ${formatInr(work.dueAmount)}", style = MaterialTheme.typography.labelSmall, color = Color(0xFFDC2626), fontWeight = FontWeight.Bold)
                    }
                }
            }
            if (onEdit != null || onDelete != null || onQr != null) {
                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.End
                ) {
                    if (onQr != null) {
                        IconButton(onClick = onQr) {
                            Icon(Icons.Default.QrCode, contentDescription = "UPI QR", tint = AgroEmerald)
                        }
                    }
                    if (onEdit != null) {
                        IconButton(onClick = onEdit) {
                            Icon(Icons.Default.Edit, contentDescription = "Edit")
                        }
                    }
                    if (onDelete != null) {
                        IconButton(onClick = onDelete) {
                            Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                        }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun WorkEditorDialog(
    editing: WorkRecordItem?,
    customers: List<CustomerItem>,
    rates: List<WorkRateItem>,
    minServiceFee: Double = 0.0,
    referralPartners: List<com.agroledger.app.model.ReferralPartnerItem> = emptyList(),
    onDismiss: () -> Unit,
    onSubmit: (editId: Int?, payload: JSONObject, newCustomer: Triple<String, String, String>?) -> Unit
) {
    var category by remember { mutableStateOf(WorkCategory.fromKey(editing?.workCategory ?: "land")) }
    var workDate by remember { mutableStateOf(editing?.workDate ?: todayIsoDate()) }
    var selectedCustomer by remember {
        mutableStateOf(customers.firstOrNull { it.id == editing?.customerId } ?: customers.firstOrNull())
    }
    var createInlineCustomer by remember { mutableStateOf(customers.isEmpty()) }
    var newCustName by remember { mutableStateOf("") }
    var newCustPhone by remember { mutableStateOf("") }
    var newCustVillage by remember { mutableStateOf("") }
    var plotLabel by remember { mutableStateOf(editing?.plotLabel ?: "") }

    // Land fields
    val catRates = remember(rates, category) {
        rates.filter { it.category.equals(category.key, ignoreCase = true) && it.isActive == 1 }
    }
    var selectedRate by remember(editing, category) {
        mutableStateOf(
            rates.firstOrNull { it.id == editing?.workRateId }
                ?: catRates.firstOrNull()
        )
    }
    var bighaStr by remember { mutableStateOf(if (editing != null && editing.bigha > 0) editing.bigha.toString() else "0") }
    var kathaStr by remember { mutableStateOf(if (editing != null && editing.katha > 0) editing.katha.toString() else if (editing == null) "5" else "0") }
    var dhurStr by remember { mutableStateOf(if (editing != null && editing.dhur > 0) editing.dhur.toString() else "0") }
    var landRateStr by remember {
        mutableStateOf(
            editing?.ratePerKatha?.takeIf { it > 0 }?.toString()
                ?: selectedRate?.ratePerKatha?.toString()
                ?: "100"
        )
    }

    // Non-land fields
    var itemName by remember {
        mutableStateOf(if (editing != null && editing.workCategory != "land") editing.workSummary else "")
    }
    var qtyStr by remember {
        mutableStateOf(if (editing != null && editing.quantity > 0) editing.quantity.toString() else "1")
    }
    var unitLabel by remember {
        mutableStateOf(if (editing != null && editing.workCategory != "land") editing.unitLabel else category.defaultUnit)
    }
    var unitRateStr by remember {
        mutableStateOf(if (editing != null && editing.workCategory != "land") editing.unitRate.toString() else "600")
    }

    var expectedOverride by remember {
        mutableStateOf(editing?.expectedAmount?.toString() ?: "")
    }
    var paidStr by remember { mutableStateOf(editing?.paidAmount?.toString() ?: "0") }
    var selectedPartner by remember { mutableStateOf<com.agroledger.app.model.ReferralPartnerItem?>(null) }
    var note by remember { mutableStateOf(editing?.note ?: "") }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    val rawExpected = if (category == WorkCategory.LAND) {
        val tk = SaharsaCalculator.toKatha(
            bighaStr.toDoubleOrNull() ?: 0.0,
            kathaStr.toDoubleOrNull() ?: 0.0,
            dhurStr.toDoubleOrNull() ?: 0.0
        )
        SaharsaCalculator.calculateAmount(tk, landRateStr.toDoubleOrNull() ?: 0.0)
    } else {
        val q = qtyStr.toDoubleOrNull() ?: 0.0
        val r = unitRateStr.toDoubleOrNull() ?: 0.0
        kotlin.math.round(q * r * 100.0) / 100.0
    }
    val safeRaw = if (rawExpected.isNaN() || rawExpected.isInfinite()) 0.0 else rawExpected
    val computedExpected = if (minServiceFee > 0.0 && safeRaw > 0.0 && safeRaw < minServiceFee) minServiceFee else safeRaw
    val finalExpected = (expectedOverride.toDoubleOrNull() ?: computedExpected).let {
        if (it.isNaN() || it.isInfinite()) 0.0 else it
    }
    val paidVal = (paidStr.toDoubleOrNull() ?: 0.0).let { if (it.isNaN() || it.isInfinite()) 0.0 else it }
    val duePreview = kotlin.math.max(0.0, finalExpected - paidVal)

    AlertDialog(
        onDismissRequest = onDismiss,
        title = {
            Text(
                if (editing != null) "Edit Work #${editing.id}" else "Add Daily Work",
                fontWeight = FontWeight.Bold
            )
        },
        text = {
            Column(
                modifier = Modifier
                    .fillMaxWidth()
                    .verticalScroll(rememberScrollState()),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Row(
                    modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                    horizontalArrangement = Arrangement.spacedBy(6.dp)
                ) {
                    WorkCategory.values().forEach { cat ->
                        FilterChip(
                            selected = category == cat,
                            onClick = {
                                category = cat
                                unitLabel = cat.defaultUnit
                                expectedOverride = ""
                                val firstForCat = rates.firstOrNull { it.category.equals(cat.key, true) && it.isActive == 1 }
                                selectedRate = firstForCat
                                if (cat == WorkCategory.LAND && firstForCat != null) {
                                    landRateStr = firstForCat.ratePerKatha.toString()
                                } else if (firstForCat != null) {
                                    itemName = "${firstForCat.machine} · ${firstForCat.workType}"
                                    unitLabel = firstForCat.unitLabel
                                    unitRateStr = firstForCat.ratePerKatha.toString()
                                } else if (cat != WorkCategory.LAND) {
                                    val firstPreset = BUILTIN_PRESETS[cat]?.firstOrNull()
                                    if (firstPreset != null) {
                                        itemName = firstPreset.name
                                        unitLabel = firstPreset.unit
                                        unitRateStr = firstPreset.rate.toString()
                                    }
                                }
                            },
                            label = { Text(cat.label) }
                        )
                    }
                }

                OutlinedTextField(
                    value = workDate,
                    onValueChange = { workDate = it },
                    label = { Text("Work Date (YYYY-MM-DD)") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )

                Row(
                    modifier = Modifier.fillMaxWidth(),
                    horizontalArrangement = Arrangement.SpaceBetween,
                    verticalAlignment = Alignment.CenterVertically
                ) {
                    Text(
                        if (createInlineCustomer) "New Customer Details" else "Customer",
                        style = MaterialTheme.typography.labelMedium,
                        fontWeight = FontWeight.SemiBold
                    )
                    if (editing == null) {
                        TextButton(onClick = { createInlineCustomer = !createInlineCustomer }) {
                            Text(if (createInlineCustomer) "Pick Existing" else "+ New Customer")
                        }
                    }
                }

                if (createInlineCustomer && editing == null) {
                    OutlinedTextField(
                        value = newCustName,
                        onValueChange = { newCustName = it },
                        label = { Text("New Customer Name *") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        OutlinedTextField(
                            value = newCustPhone,
                            onValueChange = { newCustPhone = it },
                            label = { Text("Phone") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = newCustVillage,
                            onValueChange = { newCustVillage = it },
                            label = { Text("Village") },
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                    }
                } else {
                    AgroSelectorField(
                        label = "Select Customer *",
                        selectedText = selectedCustomer?.let { "${it.name} (Due ${formatInr(it.dueAmount)})" } ?: "Tap to choose",
                        items = customers,
                        itemLabel = { it.name },
                        itemSubLabel = { "${it.village} · Due ${formatInr(it.dueAmount)}" },
                        onSelected = { selectedCustomer = it },
                        modifier = Modifier.fillMaxWidth()
                    )
                }

                OutlinedTextField(
                    value = plotLabel,
                    onValueChange = { plotLabel = it },
                    label = { Text("Plot / Route / Location") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )

                if (category == WorkCategory.LAND) {
                    if (catRates.isNotEmpty()) {
                        AgroSelectorField(
                            label = "Machine & Operation",
                            selectedText = selectedRate?.let { "${it.machine} · ${it.workType} (₹${it.ratePerKatha})" } ?: "Custom",
                            items = catRates,
                            itemLabel = { "${it.machine} · ${it.workType}" },
                            itemSubLabel = { "${formatInr(it.ratePerKatha)} / ${it.unitLabel}" },
                            onSelected = {
                                selectedRate = it
                                landRateStr = it.ratePerKatha.toString()
                                expectedOverride = ""
                            },
                            modifier = Modifier.fillMaxWidth()
                        )
                    }
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        OutlinedTextField(
                            value = bighaStr,
                            onValueChange = { bighaStr = it; expectedOverride = "" },
                            label = { Text("Bigha") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = kathaStr,
                            onValueChange = { kathaStr = it; expectedOverride = "" },
                            label = { Text("Katha") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                        OutlinedTextField(
                            value = dhurStr,
                            onValueChange = { dhurStr = it; expectedOverride = "" },
                            label = { Text("Dhur") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                    }
                    OutlinedTextField(
                        value = landRateStr,
                        onValueChange = { landRateStr = it; expectedOverride = "" },
                        label = { Text("Rate (₹/कट्ठा)") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                } else {
                    val presets = BUILTIN_PRESETS[category].orEmpty()
                    if (presets.isNotEmpty()) {
                        Row(
                            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                            horizontalArrangement = Arrangement.spacedBy(6.dp)
                        ) {
                            presets.forEach { p ->
                                FilterChip(
                                    selected = itemName == p.name,
                                    onClick = {
                                        itemName = p.name
                                        unitLabel = p.unit
                                        unitRateStr = p.rate.toString()
                                        expectedOverride = ""
                                    },
                                    label = { Text(p.name) }
                                )
                            }
                        }
                    }
                    if (catRates.isNotEmpty()) {
                        AgroSelectorField(
                            label = "Rate Master Item (Optional)",
                            selectedText = selectedRate?.let { "${it.machine} · ${it.workType}" } ?: "Choose from Rate Master",
                            items = catRates,
                            itemLabel = { "${it.machine} · ${it.workType}" },
                            itemSubLabel = { "${formatInr(it.ratePerKatha)} / ${it.unitLabel}" },
                            onSelected = {
                                selectedRate = it
                                itemName = "${it.machine} · ${it.workType}"
                                unitLabel = it.unitLabel
                                unitRateStr = it.ratePerKatha.toString()
                                expectedOverride = ""
                            },
                            modifier = Modifier.fillMaxWidth()
                        )
                    }
                    OutlinedTextField(
                        value = itemName,
                        onValueChange = { itemName = it },
                        label = { Text("Work / Saman / Product Name *") },
                        singleLine = true,
                        modifier = Modifier.fillMaxWidth()
                    )
                    Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                        OutlinedTextField(
                            value = qtyStr,
                            onValueChange = { qtyStr = it; expectedOverride = "" },
                            label = { Text("Qty") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                        AgroSelectorField(
                            label = "Unit",
                            selectedText = unitLabel,
                            items = listOf("Trip", "Trolley", "Bag", "Quintal", "Kg", "Hour", "Piece", "Litre", "Fixed"),
                            itemLabel = { it },
                            onSelected = { unitLabel = it },
                            modifier = Modifier.weight(1f),
                            searchable = false
                        )
                        OutlinedTextField(
                            value = unitRateStr,
                            onValueChange = { unitRateStr = it; expectedOverride = "" },
                            label = { Text("Rate ₹") },
                            keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                            singleLine = true,
                            modifier = Modifier.weight(1f)
                        )
                    }
                }

                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    OutlinedTextField(
                        value = expectedOverride.ifBlank { computedExpected.toString() },
                        onValueChange = { expectedOverride = it },
                        label = { Text("Expected ₹") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                        singleLine = true,
                        modifier = Modifier.weight(1f)
                    )
                    OutlinedTextField(
                        value = paidStr,
                        onValueChange = { paidStr = it },
                        label = { Text("Paid ₹") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                        singleLine = true,
                        modifier = Modifier.weight(1f)
                    )
                }

                Text("Due Balance: ${formatInr(duePreview)}", color = if (duePreview > 0) Color(0xFFDC2626) else AgroEmerald, fontWeight = FontWeight.SemiBold)
                if (minServiceFee > 0.0 && computedExpected > safeRaw) {
                    Text(
                        "Minimum Service Fee (${formatInr(minServiceFee)}) applied.",
                        style = MaterialTheme.typography.labelSmall,
                        color = AgroEmerald
                    )
                }

                if (editing == null && referralPartners.any { it.isActive == 1 }) {
                    AgroSelectorField(
                        label = "Referral Partner (Optional Commission)",
                        selectedText = selectedPartner?.let { "${it.name} (${it.commissionRate}${if (it.commissionType == "percent") "%" else "₹"})" } ?: "Direct Work (None)",
                        items = referralPartners.filter { it.isActive == 1 },
                        itemLabel = { it.name },
                        itemSubLabel = { "${it.referralCode} · ${it.commissionRate}${if (it.commissionType == "percent") "%" else " ₹"}" },
                        onSelected = { selectedPartner = it },
                        modifier = Modifier.fillMaxWidth()
                    )
                }

                OutlinedTextField(
                    value = note,
                    onValueChange = { note = it },
                    label = { Text("Note (Optional)") },
                    modifier = Modifier.fillMaxWidth()
                )
            }
        },
        confirmButton = {
            Button(onClick = {
                val cust = selectedCustomer
                val inlineTriple = if (createInlineCustomer && editing == null) {
                    if (newCustName.isBlank()) {
                        validationAlert = SweetAlertData(SweetAlertType.WARNING, "Customer Required", "Enter new customer name or pick an existing customer.")
                        return@Button
                    }
                    Triple(newCustName.trim(), newCustPhone.trim(), newCustVillage.trim())
                } else {
                    if (cust == null) {
                        validationAlert = SweetAlertData(SweetAlertType.WARNING, "Customer Required", "Please select a customer.")
                        return@Button
                    }
                    null
                }

                if (category != WorkCategory.LAND && itemName.isBlank()) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Work Name Required", "Please enter the work, trolley item, or product name.")
                    return@Button
                }
                if (finalExpected <= 0.0) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid Amount", "Expected amount must be greater than ₹0.")
                    return@Button
                }

                val rateItem = selectedRate
                val payload = JSONObject().apply {
                    if (cust != null && inlineTriple == null) put("customer_id", cust.id)
                    put("work_category", category.key)
                    if (rateItem != null && rateItem.category.equals(category.key, true)) {
                        put("work_rate_id", rateItem.id)
                    }
                    put("work_date", workDate.trim())
                    put("plot_label", plotLabel.trim())
                    put("paid_amount", paidVal)
                    put("expected_amount", finalExpected)
                    if (minServiceFee > 0.0) {
                        put("apply_min_fee", true)
                    }
                    selectedPartner?.let { put("referral_partner_id", it.id) }
                    put("note", note.trim())
                    if (category == WorkCategory.LAND) {
                        put("bigha", bighaStr.toDoubleOrNull() ?: 0.0)
                        put("katha", kathaStr.toDoubleOrNull() ?: 0.0)
                        put("dhur", dhurStr.toDoubleOrNull() ?: 0.0)
                        put("rate_per_katha", landRateStr.toDoubleOrNull() ?: 0.0)
                        rateItem?.let { put("work_summary", "${it.machine} · ${it.workType}") }
                    } else {
                        put("item_name", itemName.trim())
                        put("quantity", qtyStr.toDoubleOrNull() ?: 1.0)
                        put("unit_label", unitLabel)
                        put("unit_rate", unitRateStr.toDoubleOrNull() ?: 0.0)
                    }
                }
                onSubmit(editing?.id, payload, inlineTriple)
            }) {
                Text(if (editing != null) "Update Work" else "Save Work")
            }
        },
        dismissButton = {
            TextButton(onClick = onDismiss) { Text("Cancel") }
        }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}
