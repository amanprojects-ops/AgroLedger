package com.agroledger.app.ui.screens

import androidx.compose.foundation.clickable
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
import androidx.compose.material3.Checkbox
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
import androidx.compose.runtime.LaunchedEffect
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
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.model.CustomerHisabDetail
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.WorkCategory
import com.agroledger.app.model.WorkRateItem
import com.agroledger.app.model.WorkTypeItem
import com.agroledger.app.ui.components.AgroConfirmDialog
import com.agroledger.app.ui.components.AgroInlineLoader
import com.agroledger.app.ui.components.AgroSelectorField
import com.agroledger.app.ui.components.AgroSweetAlertDialog
import com.agroledger.app.ui.components.SweetAlertData
import com.agroledger.app.ui.components.SweetAlertType
import com.agroledger.app.ui.components.formatInr
import com.agroledger.app.ui.theme.AgroEmerald

@Composable
fun CustomersTab(
    customers: List<CustomerItem>,
    apiClient: AgroApiClient,
    onCreateCustomer: (name: String, phone: String, village: String, notes: String) -> Unit,
    onUpdateCustomer: (id: Int, name: String, phone: String, village: String, notes: String) -> Unit,
    onDeleteCustomer: (id: Int) -> Unit,
    onSettleDue: (CustomerItem) -> Unit,
    onCreateQr: (CustomerItem) -> Unit
) {
    var search by remember { mutableStateOf("") }
    var showForm by remember { mutableStateOf(false) }
    var editingCustomer by remember { mutableStateOf<CustomerItem?>(null) }
    var deleteCandidate by remember { mutableStateOf<CustomerItem?>(null) }
    var viewingCustomer by remember { mutableStateOf<CustomerItem?>(null) }

    val filtered = remember(customers, search) {
        val q = search.trim().lowercase()
        if (q.isBlank()) customers
        else customers.filter {
            it.name.lowercase().contains(q) ||
                it.phone.lowercase().contains(q) ||
                it.village.lowercase().contains(q)
        }
    }

    Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text("Customers & Hisab (${filtered.size})", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            Button(onClick = {
                editingCustomer = null
                showForm = true
            }) {
                Icon(Icons.Default.Add, contentDescription = null, modifier = Modifier.size(18.dp))
                Text(" Add")
            }
        }

        OutlinedTextField(
            value = search,
            onValueChange = { search = it },
            label = { Text("Search name / mobile / village") },
            singleLine = true,
            modifier = Modifier.fillMaxWidth()
        )

        LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (filtered.isEmpty()) {
                item {
                    Text("No customers found.", color = Color.Gray, modifier = Modifier.padding(12.dp))
                }
            } else {
                itemsIndexed(filtered, key = { idx, c -> "${c.id}_$idx" }) { _, c ->
                    Card(
                        colors = CardDefaults.cardColors(containerColor = Color.White),
                        shape = RoundedCornerShape(12.dp),
                        modifier = Modifier
                            .fillMaxWidth()
                            .clickable { viewingCustomer = c }
                    ) {
                        Column(modifier = Modifier.padding(12.dp)) {
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween
                            ) {
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(c.name, fontWeight = FontWeight.SemiBold)
                                    Text(
                                        listOf(c.village, c.phone).filter { it.isNotBlank() }.joinToString(" · ").ifBlank { "No phone / village" },
                                        style = MaterialTheme.typography.bodySmall,
                                        color = Color.Gray
                                    )
                                }
                                Column(horizontalAlignment = Alignment.End) {
                                    if (c.dueAmount > 0.0) {
                                        Text("Due ${formatInr(c.dueAmount)}", color = Color(0xFFDC2626), fontWeight = FontWeight.Bold)
                                    } else {
                                        Text("Clear", color = AgroEmerald, fontWeight = FontWeight.SemiBold)
                                    }
                                    if (c.advanceBalance > 0.0) {
                                        Text("Adv ${formatInr(c.advanceBalance)}", style = MaterialTheme.typography.labelSmall, color = Color(0xFF2563EB))
                                    }
                                }
                            }
                            Spacer(modifier = Modifier.height(6.dp))
                            Row(
                                modifier = Modifier.fillMaxWidth(),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Text("Work ${formatInr(c.totalWork)} · Paid ${formatInr(c.totalPaid)}", style = MaterialTheme.typography.labelSmall, color = Color(0xFF475569))
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    if (c.dueAmount > 0.0) {
                                        TextButton(onClick = { onSettleDue(c) }) { Text("Settle") }
                                        IconButton(onClick = { onCreateQr(c) }) {
                                            Icon(Icons.Default.QrCode, contentDescription = "QR", tint = AgroEmerald)
                                        }
                                    }
                                    IconButton(onClick = {
                                        editingCustomer = c
                                        showForm = true
                                    }) {
                                        Icon(Icons.Default.Edit, contentDescription = "Edit")
                                    }
                                    IconButton(onClick = { deleteCandidate = c }) {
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

    if (showForm) {
        CustomerEditorDialog(
            editing = editingCustomer,
            onDismiss = { showForm = false },
            onSave = { name, phone, village, notes ->
                val edit = editingCustomer
                if (edit == null) {
                    onCreateCustomer(name, phone, village, notes)
                } else {
                    onUpdateCustomer(edit.id, name, phone, village, notes)
                }
                showForm = false
            }
        )
    }

    viewingCustomer?.let { target ->
        CustomerHisabDialog(
            customer = target,
            apiClient = apiClient,
            onDismiss = { viewingCustomer = null },
            onSettleDue = {
                viewingCustomer = null
                onSettleDue(target)
            },
            onCreateQr = {
                viewingCustomer = null
                onCreateQr(target)
            }
        )
    }

    deleteCandidate?.let { target ->
        AgroConfirmDialog(
            title = "Delete Customer?",
            message = "Delete or archive ${target.name}? Customers with existing work records will be archived safely.",
            onConfirm = {
                onDeleteCustomer(target.id)
                deleteCandidate = null
            },
            onDismiss = { deleteCandidate = null }
        )
    }
}

@Composable
private fun CustomerEditorDialog(
    editing: CustomerItem?,
    onDismiss: () -> Unit,
    onSave: (name: String, phone: String, village: String, notes: String) -> Unit
) {
    var name by remember { mutableStateOf(editing?.name ?: "") }
    var phone by remember { mutableStateOf(editing?.phone ?: "") }
    var village by remember { mutableStateOf(editing?.village ?: "") }
    var notes by remember { mutableStateOf(editing?.notes ?: "") }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Customer" else "Add Customer", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(
                    value = name,
                    onValueChange = { name = it },
                    label = { Text("Customer Name *") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = phone,
                    onValueChange = { phone = it },
                    label = { Text("Mobile Number") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Phone),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = village,
                    onValueChange = { village = it },
                    label = { Text("Village / Area") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = notes,
                    onValueChange = { notes = it },
                    label = { Text("Notes") },
                    modifier = Modifier.fillMaxWidth()
                )
            }
        },
        confirmButton = {
            Button(onClick = {
                if (name.isBlank()) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Name Required", "Customer name is required.")
                    return@Button
                }
                onSave(name.trim(), phone.trim(), village.trim(), notes.trim())
            }) {
                Text(if (editing != null) "Update" else "Save")
            }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}

@Composable
private fun CustomerHisabDialog(
    customer: CustomerItem,
    apiClient: AgroApiClient,
    onDismiss: () -> Unit,
    onSettleDue: () -> Unit,
    onCreateQr: () -> Unit
) {
    var detail by remember { mutableStateOf<CustomerHisabDetail?>(null) }
    var loadError by remember { mutableStateOf<String?>(null) }

    LaunchedEffect(customer.id) {
        apiClient.getCustomerHisab(customer.id)
            .onSuccess { detail = it }
            .onFailure { loadError = it.message }
    }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("${customer.name} — Hisab", fontWeight = FontWeight.Bold) },
        text = {
            Column(
                modifier = Modifier.fillMaxWidth().verticalScroll(rememberScrollState()),
                verticalArrangement = Arrangement.spacedBy(8.dp)
            ) {
                Text("Work: ${formatInr(customer.totalWork)} · Paid: ${formatInr(customer.totalPaid)}", fontWeight = FontWeight.Medium)
                Text("Due: ${formatInr(customer.dueAmount)} · Advance: ${formatInr(customer.advanceBalance)}", color = if (customer.dueAmount > 0) Color(0xFFDC2626) else AgroEmerald, fontWeight = FontWeight.Bold)
                if (customer.dueAmount > 0.0) {
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        Button(onClick = onSettleDue, modifier = Modifier.weight(1f)) { Text("Direct Settle") }
                        OutlinedButton(onClick = onCreateQr, modifier = Modifier.weight(1f)) { Text("UPI QR") }
                    }
                }
                val d = detail
                if (d == null && loadError == null) {
                    AgroInlineLoader("Loading full ledger...")
                } else if (loadError != null) {
                    Text("Offline summary shown (${loadError})", color = Color.Gray, style = MaterialTheme.typography.labelSmall)
                } else if (d != null) {
                    Text("Work Records (${d.works.size})", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleSmall)
                    d.works.take(12).forEach { w ->
                        Text("• ${w.workDate} · ${w.workSummary} · ${formatInr(w.expectedAmount)} (Due ${formatInr(w.dueAmount)})", style = MaterialTheme.typography.bodySmall)
                    }
                    Text("Payments (${d.payments.size})", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleSmall)
                    d.payments.take(12).forEach { p ->
                        Text("• ${p.paymentDate} · ${p.paymentMode.uppercase()} · ${formatInr(p.amount)}", style = MaterialTheme.typography.bodySmall, color = AgroEmerald)
                    }
                    if (d.advances.isNotEmpty()) {
                        Text("Advances (${d.advances.size})", fontWeight = FontWeight.Bold, style = MaterialTheme.typography.titleSmall)
                        d.advances.forEach { a ->
                            Text("• ${a.advanceDate} · ${formatInr(a.amount)} (Rem ${formatInr(a.remaining)})", style = MaterialTheme.typography.bodySmall, color = Color(0xFF2563EB))
                        }
                    }
                }
            }
        },
        confirmButton = { TextButton(onClick = onDismiss) { Text("Close") } }
    )
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun RatesAndServicesTab(
    workTypes: List<WorkTypeItem>,
    rates: List<WorkRateItem>,
    onSeedPresets: () -> Unit,
    onCreateWorkType: (machineName: String, category: String, desc: String) -> Unit,
    onUpdateWorkType: (id: Int, machineName: String, category: String, desc: String, isActive: Int) -> Unit,
    onDeleteWorkType: (id: Int) -> Unit,
    onCreateRate: (workTypeId: Int, operationName: String, unitLabel: String, rate: Double) -> Unit,
    onUpdateRate: (id: Int, operationName: String, unitLabel: String, rate: Double, isActive: Int) -> Unit,
    onDeleteRate: (id: Int) -> Unit
) {
    var subTab by remember { mutableStateOf(0) } // 0 = Rates & Products, 1 = Groups
    var catFilter by remember { mutableStateOf("") }

    var showRateDialog by remember { mutableStateOf(false) }
    var editingRate by remember { mutableStateOf<WorkRateItem?>(null) }
    var deleteRateTarget by remember { mutableStateOf<WorkRateItem?>(null) }

    var showTypeDialog by remember { mutableStateOf(false) }
    var editingType by remember { mutableStateOf<WorkTypeItem?>(null) }
    var deleteTypeTarget by remember { mutableStateOf<WorkTypeItem?>(null) }

    val filteredRates = remember(rates, catFilter) {
        if (catFilter.isBlank()) rates else rates.filter { it.category.equals(catFilter, ignoreCase = true) }
    }

    Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text("Products, Services & Rates", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            OutlinedButton(onClick = onSeedPresets) { Text("Load Presets") }
        }

        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            FilterChip(selected = subTab == 0, onClick = { subTab = 0 }, label = { Text("Rates & Items (${rates.size})") })
            FilterChip(selected = subTab == 1, onClick = { subTab = 1 }, label = { Text("Service Groups (${workTypes.size})") })
        }

        if (subTab == 0) {
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp)
            ) {
                FilterChip(selected = catFilter == "", onClick = { catFilter = "" }, label = { Text("All") })
                WorkCategory.values().forEach { cat ->
                    FilterChip(
                        selected = catFilter == cat.key,
                        onClick = { catFilter = if (catFilter == cat.key) "" else cat.key },
                        label = { Text(cat.label) }
                    )
                }
            }

            Button(
                onClick = {
                    editingRate = null
                    showRateDialog = true
                },
                enabled = workTypes.isNotEmpty(),
                modifier = Modifier.fillMaxWidth()
            ) {
                Text("+ Add Rate / Product / Service")
            }

            LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                itemsIndexed(filteredRates, key = { idx, r -> "${r.id}_$idx" }) { _, r ->
                    Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                        Row(
                            modifier = Modifier.fillMaxWidth().padding(12.dp),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Column(modifier = Modifier.weight(1f)) {
                                Text("${r.machine} · ${r.workType}", fontWeight = FontWeight.SemiBold)
                                Text(
                                    "[${r.category.uppercase()}] ${formatInr(r.ratePerKatha)} / ${r.unitLabel}" +
                                        if (r.isActive == 1) "" else " · Inactive",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = if (r.isActive == 1) AgroEmerald else Color.Gray
                                )
                            }
                            Row {
                                IconButton(onClick = {
                                    editingRate = r
                                    showRateDialog = true
                                }) { Icon(Icons.Default.Edit, contentDescription = "Edit") }
                                IconButton(onClick = { deleteRateTarget = r }) {
                                    Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                                }
                            }
                        }
                    }
                }
            }
        } else {
            Button(
                onClick = {
                    editingType = null
                    showTypeDialog = true
                },
                modifier = Modifier.fillMaxWidth()
            ) {
                Text("+ Add Machine / Service Group")
            }

            LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                itemsIndexed(workTypes, key = { idx, wt -> "${wt.id}_$idx" }) { _, wt ->
                    Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                        Row(
                            modifier = Modifier.fillMaxWidth().padding(12.dp),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Column(modifier = Modifier.weight(1f)) {
                                Text(wt.machineName, fontWeight = FontWeight.SemiBold)
                                Text(
                                    "[${wt.category.uppercase()}] ${wt.description.ifBlank { "Service group" }}" +
                                        if (wt.isActive == 1) "" else " · Inactive",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = Color.Gray
                                )
                            }
                            Row {
                                IconButton(onClick = {
                                    editingType = wt
                                    showTypeDialog = true
                                }) { Icon(Icons.Default.Edit, contentDescription = "Edit") }
                                IconButton(onClick = { deleteTypeTarget = wt }) {
                                    Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    if (showRateDialog) {
        RateEditorDialog(
            editing = editingRate,
            workTypes = workTypes,
            onDismiss = { showRateDialog = false },
            onSave = { wtId, opName, unit, rateVal, active ->
                val ed = editingRate
                if (ed == null) {
                    onCreateRate(wtId, opName, unit, rateVal)
                } else {
                    onUpdateRate(ed.id, opName, unit, rateVal, active)
                }
                showRateDialog = false
            }
        )
    }

    if (showTypeDialog) {
        WorkTypeEditorDialog(
            editing = editingType,
            onDismiss = { showTypeDialog = false },
            onSave = { name, cat, desc, active ->
                val ed = editingType
                if (ed == null) {
                    onCreateWorkType(name, cat, desc)
                } else {
                    onUpdateWorkType(ed.id, name, cat, desc, active)
                }
                showTypeDialog = false
            }
        )
    }

    deleteRateTarget?.let { target ->
        AgroConfirmDialog(
            title = "Delete Rate?",
            message = "Delete '${target.machine} · ${target.workType}'?",
            onConfirm = {
                onDeleteRate(target.id)
                deleteRateTarget = null
            },
            onDismiss = { deleteRateTarget = null }
        )
    }

    deleteTypeTarget?.let { target ->
        AgroConfirmDialog(
            title = "Delete Service Group?",
            message = "Delete or archive '${target.machineName}'?",
            onConfirm = {
                onDeleteWorkType(target.id)
                deleteTypeTarget = null
            },
            onDismiss = { deleteTypeTarget = null }
        )
    }
}

@Composable
private fun RateEditorDialog(
    editing: WorkRateItem?,
    workTypes: List<WorkTypeItem>,
    onDismiss: () -> Unit,
    onSave: (workTypeId: Int, operationName: String, unitLabel: String, rate: Double, isActive: Int) -> Unit
) {
    var selectedType by remember {
        mutableStateOf(workTypes.firstOrNull { it.id == editing?.workTypeId } ?: workTypes.firstOrNull())
    }
    var opName by remember { mutableStateOf(editing?.workType ?: "") }
    var unitLabel by remember { mutableStateOf(editing?.unitLabel ?: "कट्ठा") }
    var rateStr by remember { mutableStateOf(editing?.ratePerKatha?.toString() ?: "") }
    var active by remember { mutableStateOf(editing?.isActive != 0) }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Rate / Product" else "Add Rate / Product", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                if (editing == null) {
                    AgroSelectorField(
                        label = "Machine / Group *",
                        selectedText = selectedType?.let { "${it.machineName} (${it.category})" } ?: "Select Group",
                        items = workTypes,
                        itemLabel = { it.machineName },
                        itemSubLabel = { it.category.uppercase() },
                        onSelected = { selectedType = it },
                        modifier = Modifier.fillMaxWidth()
                    )
                }
                OutlinedTextField(
                    value = opName,
                    onValueChange = { opName = it },
                    label = { Text("Item / Operation Name *") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    AgroSelectorField(
                        label = "Unit",
                        selectedText = unitLabel,
                        items = listOf("कट्ठा", "Trip", "Trolley", "Bag", "Quintal", "Kg", "Hour", "Piece", "Litre", "Fixed"),
                        itemLabel = { it },
                        onSelected = { unitLabel = it },
                        modifier = Modifier.weight(1f),
                        searchable = false
                    )
                    OutlinedTextField(
                        value = rateStr,
                        onValueChange = { rateStr = it },
                        label = { Text("Rate ₹ *") },
                        keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                        singleLine = true,
                        modifier = Modifier.weight(1f)
                    )
                }
                if (editing != null) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Checkbox(checked = active, onCheckedChange = { active = it })
                        Text("Active")
                    }
                }
            }
        },
        confirmButton = {
            Button(onClick = {
                val r = rateStr.toDoubleOrNull()
                if (opName.isBlank() || r == null || r < 0.0 || (editing == null && selectedType == null)) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid Rate Details", "Select group and enter valid item name and rate.")
                    return@Button
                }
                onSave(selectedType?.id ?: 0, opName.trim(), unitLabel, r, if (active) 1 else 0)
            }) { Text(if (editing != null) "Update" else "Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}

@Composable
private fun WorkTypeEditorDialog(
    editing: WorkTypeItem?,
    onDismiss: () -> Unit,
    onSave: (name: String, category: String, desc: String, isActive: Int) -> Unit
) {
    var name by remember { mutableStateOf(editing?.machineName ?: "") }
    var category by remember { mutableStateOf(WorkCategory.fromKey(editing?.category ?: "land")) }
    var desc by remember { mutableStateOf(editing?.description ?: "") }
    var active by remember { mutableStateOf(editing?.isActive != 0) }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Service Group" else "Add Service Group", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                AgroSelectorField(
                    label = "Category *",
                    selectedText = category.label,
                    items = WorkCategory.values().toList(),
                    itemLabel = { it.label },
                    onSelected = { category = it },
                    modifier = Modifier.fillMaxWidth(),
                    searchable = false
                )
                OutlinedTextField(
                    value = name,
                    onValueChange = { name = it },
                    label = { Text("Machine / Group Name *") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = desc,
                    onValueChange = { desc = it },
                    label = { Text("Description") },
                    modifier = Modifier.fillMaxWidth()
                )
                if (editing != null) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Checkbox(checked = active, onCheckedChange = { active = it })
                        Text("Active")
                    }
                }
            }
        },
        confirmButton = {
            Button(onClick = {
                if (name.isBlank()) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Group Name Required", "Machine / Service group name is required.")
                    return@Button
                }
                onSave(name.trim(), category.key, desc.trim(), if (active) 1 else 0)
            }) { Text(if (editing != null) "Update" else "Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}
