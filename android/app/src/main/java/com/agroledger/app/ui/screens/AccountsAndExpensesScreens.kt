package com.agroledger.app.ui.screens

import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.lazy.LazyColumn
import androidx.compose.foundation.lazy.items
import androidx.compose.foundation.lazy.itemsIndexed
import androidx.compose.foundation.rememberScrollState
import androidx.compose.foundation.shape.RoundedCornerShape
import androidx.compose.foundation.text.KeyboardOptions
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
import com.agroledger.app.model.AdvanceItem
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.ExpenseItem
import com.agroledger.app.model.PaymentItem
import com.agroledger.app.model.PaymentLinkItem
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
import kotlin.math.min

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun ExpensesTab(
    expenses: List<ExpenseItem>,
    onCreateExpense: (date: String, category: String, title: String, amount: Double, note: String) -> Unit,
    onUpdateExpense: (id: Int, date: String, category: String, title: String, amount: Double, note: String) -> Unit,
    onDeleteExpense: (Int) -> Unit
) {
    var catFilter by remember { mutableStateOf("") }
    var showForm by remember { mutableStateOf(false) }
    var editing by remember { mutableStateOf<ExpenseItem?>(null) }
    var deleteCandidate by remember { mutableStateOf<ExpenseItem?>(null) }

    val filtered = remember(expenses, catFilter) {
        if (catFilter.isBlank()) expenses
        else expenses.filter { it.category.equals(catFilter, ignoreCase = true) }
    }

    val tractorSum = remember(expenses) { expenses.filter { it.category == "tractor" }.sumOf { it.amount } }
    val driverSum = remember(expenses) { expenses.filter { it.category == "driver" }.sumOf { it.amount } }
    val otherSum = remember(expenses) { expenses.filter { it.category == "other" }.sumOf { it.amount } }
    val totalFiltered = remember(filtered) { filtered.sumOf { it.amount } }

    Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(
            modifier = Modifier.fillMaxWidth(),
            horizontalArrangement = Arrangement.SpaceBetween,
            verticalAlignment = Alignment.CenterVertically
        ) {
            Text("Expenses (${filtered.size})", style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
            Button(onClick = {
                editing = null
                showForm = true
            }) {
                Icon(Icons.Default.Add, contentDescription = null, modifier = Modifier.size(18.dp))
                Text(" Add Expense")
            }
        }

        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            AgroKpiCard("Tractor", formatInr(tractorSum), modifier = Modifier.weight(1f), valueColor = AgroAmber)
            AgroKpiCard("Driver", formatInr(driverSum), modifier = Modifier.weight(1f))
            AgroKpiCard("Other / Total", formatInr(totalFiltered), subtitle = "Other ${formatInr(otherSum)}", modifier = Modifier.weight(1f))
        }

        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
            listOf("" to "All", "tractor" to "Tractor", "driver" to "Driver", "other" to "Other").forEach { (key, label) ->
                FilterChip(
                    selected = catFilter == key,
                    onClick = { catFilter = key },
                    label = { Text(label) }
                )
            }
        }

        LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
            if (filtered.isEmpty()) {
                item { Text("No expense records found.", color = Color.Gray, modifier = Modifier.padding(12.dp)) }
            } else {
                itemsIndexed(filtered, key = { idx, e -> "${e.id}_$idx" }) { _, e ->
                    Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                        Row(
                            modifier = Modifier.fillMaxWidth().padding(12.dp),
                            horizontalArrangement = Arrangement.SpaceBetween,
                            verticalAlignment = Alignment.CenterVertically
                        ) {
                            Column(modifier = Modifier.weight(1f)) {
                                Text(e.title, fontWeight = FontWeight.SemiBold)
                                Text(
                                    "${e.expenseDate} · ${e.category.uppercase()}" + if (e.note.isNotBlank()) " · ${e.note}" else "",
                                    style = MaterialTheme.typography.bodySmall,
                                    color = Color.Gray
                                )
                            }
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Text(formatInr(e.amount), fontWeight = FontWeight.Bold, color = AgroAmber)
                                IconButton(onClick = {
                                    editing = e
                                    showForm = true
                                }) { Icon(Icons.Default.Edit, contentDescription = "Edit") }
                                IconButton(onClick = { deleteCandidate = e }) {
                                    Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                                }
                            }
                        }
                    }
                }
            }
        }
    }

    if (showForm) {
        ExpenseEditorDialog(
            editing = editing,
            onDismiss = { showForm = false },
            onSave = { date, cat, title, amt, note ->
                val ed = editing
                if (ed == null) onCreateExpense(date, cat, title, amt, note)
                else onUpdateExpense(ed.id, date, cat, title, amt, note)
                showForm = false
            }
        )
    }

    deleteCandidate?.let { target ->
        AgroConfirmDialog(
            title = "Delete Expense?",
            message = "Delete '${target.title}' (${formatInr(target.amount)})?",
            onConfirm = {
                onDeleteExpense(target.id)
                deleteCandidate = null
            },
            onDismiss = { deleteCandidate = null }
        )
    }
}

@Composable
private fun ExpenseEditorDialog(
    editing: ExpenseItem?,
    onDismiss: () -> Unit,
    onSave: (date: String, category: String, title: String, amount: Double, note: String) -> Unit
) {
    var date by remember { mutableStateOf(editing?.expenseDate ?: todayIsoDate()) }
    var category by remember { mutableStateOf(editing?.category ?: "tractor") }
    var title by remember { mutableStateOf(editing?.title ?: "") }
    var amountStr by remember { mutableStateOf(editing?.amount?.toString() ?: "") }
    var note by remember { mutableStateOf(editing?.note ?: "") }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Expense" else "Add Expense", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(
                    value = date,
                    onValueChange = { date = it },
                    label = { Text("Date (YYYY-MM-DD)") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                AgroSelectorField(
                    label = "Category *",
                    selectedText = category.replaceFirstChar { it.uppercase() },
                    items = listOf("tractor", "driver", "other"),
                    itemLabel = {
                        when (it) {
                            "tractor" -> "Tractor (Diesel / Repair)"
                            "driver" -> "Driver (Bhatta / Salary)"
                            else -> "Other Expense"
                        }
                    },
                    onSelected = { category = it },
                    modifier = Modifier.fillMaxWidth(),
                    searchable = false
                )
                OutlinedTextField(
                    value = title,
                    onValueChange = { title = it },
                    label = { Text("Expense Title *") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = amountStr,
                    onValueChange = { amountStr = it },
                    label = { Text("Amount ₹ *") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = note,
                    onValueChange = { note = it },
                    label = { Text("Note") },
                    modifier = Modifier.fillMaxWidth()
                )
            }
        },
        confirmButton = {
            Button(onClick = {
                val amt = amountStr.toDoubleOrNull()
                if (title.isBlank() || amt == null || amt <= 0.0) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid Expense", "Enter a valid expense title and amount greater than ₹0.")
                    return@Button
                }
                onSave(date.trim(), category, title.trim(), amt, note.trim())
            }) { Text(if (editing != null) "Update" else "Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun AccountsTab(
    customers: List<CustomerItem>,
    payments: List<PaymentItem>,
    advances: List<AdvanceItem>,
    paymentLinks: List<PaymentLinkItem>,
    onRecordPayment: (customerId: Int, date: String, amount: Double, mode: String, note: String) -> Unit,
    onUpdatePayment: (id: Int, customerId: Int, date: String, amount: Double, mode: String, note: String) -> Unit,
    onDeletePayment: (Int) -> Unit,
    onRecordAdvance: (customerId: Int, date: String, amount: Double, note: String) -> Unit,
    onUpdateAdvance: (id: Int, customerId: Int, date: String, amount: Double, note: String) -> Unit,
    onDeleteAdvance: (Int) -> Unit,
    onAdjustAdvance: (customerId: Int, amount: Double, date: String) -> Unit,
    onOpenDirectSettle: (CustomerItem) -> Unit,
    onOpenCreateQr: (CustomerItem) -> Unit,
    onViewPaymentLink: (PaymentLinkItem) -> Unit,
    onMarkLinkPaid: (Int) -> Unit,
    onCancelLink: (Int) -> Unit
) {
    var subTab by remember { mutableStateOf(0) } // 0=Due List, 1=Payments, 2=Advances, 3=UPI Links

    var showPayDialog by remember { mutableStateOf(false) }
    var editingPayment by remember { mutableStateOf<PaymentItem?>(null) }
    var prefillPayCustomer by remember { mutableStateOf<CustomerItem?>(null) }
    var deletePayTarget by remember { mutableStateOf<PaymentItem?>(null) }

    var showAdvDialog by remember { mutableStateOf(false) }
    var editingAdvance by remember { mutableStateOf<AdvanceItem?>(null) }
    var deleteAdvTarget by remember { mutableStateOf<AdvanceItem?>(null) }

    var showAdjustDialog by remember { mutableStateOf(false) }

    val dueList = remember(customers) {
        customers.filter { it.dueAmount > 0.0 }.sortedByDescending { it.dueAmount }
    }
    val totalDue = remember(dueList) { dueList.sumOf { it.dueAmount } }
    val adjustEligible = remember(customers) {
        customers.filter { it.advanceBalance > 0.0 && it.dueAmount > 0.0 }
    }

    Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(6.dp)
        ) {
            FilterChip(selected = subTab == 0, onClick = { subTab = 0 }, label = { Text("Due List (${dueList.size})") })
            FilterChip(selected = subTab == 1, onClick = { subTab = 1 }, label = { Text("Payments (${payments.size})") })
            FilterChip(selected = subTab == 2, onClick = { subTab = 2 }, label = { Text("Advances (${advances.size})") })
            FilterChip(selected = subTab == 3, onClick = { subTab = 3 }, label = { Text("UPI Links (${paymentLinks.size})") })
        }

        when (subTab) {
            0 -> {
                Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                    Row(
                        modifier = Modifier.fillMaxWidth().padding(12.dp),
                        horizontalArrangement = Arrangement.SpaceBetween,
                        verticalAlignment = Alignment.CenterVertically
                    ) {
                        Column {
                            Text("Total Outstanding Due", style = MaterialTheme.typography.labelSmall, color = Color.Gray)
                            Text(formatInr(totalDue), style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold, color = Color(0xFFDC2626))
                        }
                        Button(onClick = {
                            editingPayment = null
                            prefillPayCustomer = dueList.firstOrNull()
                            showPayDialog = true
                        }, enabled = customers.isNotEmpty()) {
                            Text("+ Collect")
                        }
                    }
                }
                LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (dueList.isEmpty()) {
                        item { Text("No pending customer dues!", color = AgroEmerald, modifier = Modifier.padding(12.dp)) }
                    } else {
                        itemsIndexed(dueList, key = { idx, c -> "${c.id}_$idx" }) { _, c ->
                            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                                Column(modifier = Modifier.padding(12.dp)) {
                                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                        Column(modifier = Modifier.weight(1f)) {
                                            Text(c.name, fontWeight = FontWeight.SemiBold)
                                            Text("${c.village} · ${c.phone}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                        }
                                        Column(horizontalAlignment = Alignment.End) {
                                            Text("Due ${formatInr(c.dueAmount)}", color = Color(0xFFDC2626), fontWeight = FontWeight.Bold)
                                            if (c.advanceBalance > 0.0) {
                                                Text("Adv ${formatInr(c.advanceBalance)}", style = MaterialTheme.typography.labelSmall, color = Color(0xFF2563EB))
                                            }
                                        }
                                    }
                                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                        Button(onClick = { onOpenDirectSettle(c) }, modifier = Modifier.weight(1f)) {
                                            Text("Direct Settle")
                                        }
                                        OutlinedButton(onClick = { onOpenCreateQr(c) }) {
                                            Icon(Icons.Default.QrCode, contentDescription = null, modifier = Modifier.size(16.dp))
                                            Text(" QR")
                                        }
                                        OutlinedButton(onClick = {
                                            editingPayment = null
                                            prefillPayCustomer = c
                                            showPayDialog = true
                                        }) {
                                            Text("Pay")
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
                        editingPayment = null
                        prefillPayCustomer = customers.firstOrNull()
                        showPayDialog = true
                    },
                    enabled = customers.isNotEmpty(),
                    modifier = Modifier.fillMaxWidth()
                ) { Text("+ Record Normal Payment") }

                LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    itemsIndexed(payments, key = { idx, p -> "${p.id}_$idx" }) { _, p ->
                        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                            Row(
                                modifier = Modifier.fillMaxWidth().padding(12.dp),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(p.customerName, fontWeight = FontWeight.SemiBold)
                                    val spotTag = if (p.workRecordId != null) "Spot" else "Recovery"
                                    Text("${p.paymentDate} · ${p.paymentMode.uppercase()} · $spotTag", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                    if (p.note.isNotBlank()) Text(p.note, style = MaterialTheme.typography.labelSmall, color = Color.Gray)
                                }
                                Row(verticalAlignment = Alignment.CenterVertically) {
                                    Text(formatInr(p.amount), fontWeight = FontWeight.Bold, color = AgroEmerald)
                                    if (p.workRecordId == null) {
                                        IconButton(onClick = {
                                            editingPayment = p
                                            showPayDialog = true
                                        }) { Icon(Icons.Default.Edit, contentDescription = "Edit") }
                                        IconButton(onClick = { deletePayTarget = p }) {
                                            Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                                        }
                                    }
                                }
                            }
                        }
                    }
                }
            }

            2 -> {
                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    Button(
                        onClick = {
                            editingAdvance = null
                            showAdvDialog = true
                        },
                        enabled = customers.isNotEmpty(),
                        modifier = Modifier.weight(1f)
                    ) { Text("+ Add Advance") }
                    OutlinedButton(
                        onClick = { showAdjustDialog = true },
                        enabled = adjustEligible.isNotEmpty(),
                        modifier = Modifier.weight(1f)
                    ) { Text("Adjust to Due") }
                }

                LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    itemsIndexed(advances, key = { idx, a -> "${a.id}_$idx" }) { _, a ->
                        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                            Row(
                                modifier = Modifier.fillMaxWidth().padding(12.dp),
                                horizontalArrangement = Arrangement.SpaceBetween,
                                verticalAlignment = Alignment.CenterVertically
                            ) {
                                Column(modifier = Modifier.weight(1f)) {
                                    Text(a.customerName, fontWeight = FontWeight.SemiBold)
                                    Text("${a.advanceDate} · Recv ${formatInr(a.amount)} · Rem ${formatInr(a.remaining)}", style = MaterialTheme.typography.bodySmall, color = Color(0xFF2563EB))
                                    if (a.note.isNotBlank()) Text(a.note, style = MaterialTheme.typography.labelSmall, color = Color.Gray)
                                }
                                if (a.adjustedAmount <= 0.0) {
                                    Row {
                                        IconButton(onClick = {
                                            editingAdvance = a
                                            showAdvDialog = true
                                        }) { Icon(Icons.Default.Edit, contentDescription = "Edit") }
                                        IconButton(onClick = { deleteAdvTarget = a }) {
                                            Icon(Icons.Default.Delete, contentDescription = "Delete", tint = Color(0xFFDC2626))
                                        }
                                    }
                                } else {
                                    Text("Adjusted", style = MaterialTheme.typography.labelSmall, color = Color.Gray)
                                }
                            }
                        }
                    }
                }
            }

            3 -> {
                Button(
                    onClick = {
                        val target = dueList.firstOrNull() ?: customers.firstOrNull()
                        if (target != null) onOpenCreateQr(target)
                    },
                    enabled = customers.isNotEmpty(),
                    modifier = Modifier.fillMaxWidth()
                ) { Text("+ Create UPI Payment Link / QR") }

                LazyColumn(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    itemsIndexed(paymentLinks, key = { idx, pl -> "${pl.id}_$idx" }) { _, pl ->
                        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                            Column(modifier = Modifier.padding(12.dp)) {
                                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                                    Column(modifier = Modifier.weight(1f)) {
                                        Text(pl.customerName, fontWeight = FontWeight.SemiBold)
                                        Text("${pl.upiId} · ${pl.status.uppercase()}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                                    }
                                    Text(formatInr(pl.amount), fontWeight = FontWeight.Bold, color = AgroEmerald)
                                }
                                Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                                    OutlinedButton(onClick = { onViewPaymentLink(pl) }, modifier = Modifier.weight(1f)) {
                                        Text("QR / Share")
                                    }
                                    if (pl.status == "active") {
                                        Button(onClick = { onMarkLinkPaid(pl.id) }, modifier = Modifier.weight(1f)) {
                                            Text("Mark Paid")
                                        }
                                        TextButton(onClick = { onCancelLink(pl.id) }) {
                                            Text("Cancel", color = Color(0xFFDC2626))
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

    if (showPayDialog) {
        PaymentEditorDialog(
            editing = editingPayment,
            prefillCustomer = prefillPayCustomer,
            customers = customers,
            onDismiss = { showPayDialog = false },
            onSave = { cid, date, amt, mode, note ->
                val ed = editingPayment
                if (ed == null) onRecordPayment(cid, date, amt, mode, note)
                else onUpdatePayment(ed.id, cid, date, amt, mode, note)
                showPayDialog = false
            }
        )
    }

    if (showAdvDialog) {
        AdvanceEditorDialog(
            editing = editingAdvance,
            customers = customers,
            onDismiss = { showAdvDialog = false },
            onSave = { cid, date, amt, note ->
                val ed = editingAdvance
                if (ed == null) onRecordAdvance(cid, date, amt, note)
                else onUpdateAdvance(ed.id, cid, date, amt, note)
                showAdvDialog = false
            }
        )
    }

    if (showAdjustDialog) {
        AdjustAdvanceDialog(
            eligible = adjustEligible,
            onDismiss = { showAdjustDialog = false },
            onConfirm = { cid, amt, date ->
                onAdjustAdvance(cid, amt, date)
                showAdjustDialog = false
            }
        )
    }

    deletePayTarget?.let { target ->
        AgroConfirmDialog(
            title = "Delete Payment?",
            message = "Delete ${formatInr(target.amount)} payment for ${target.customerName}?",
            onConfirm = {
                onDeletePayment(target.id)
                deletePayTarget = null
            },
            onDismiss = { deletePayTarget = null }
        )
    }

    deleteAdvTarget?.let { target ->
        AgroConfirmDialog(
            title = "Delete Advance?",
            message = "Delete ${formatInr(target.amount)} advance for ${target.customerName}?",
            onConfirm = {
                onDeleteAdvance(target.id)
                deleteAdvTarget = null
            },
            onDismiss = { deleteAdvTarget = null }
        )
    }
}

@Composable
private fun PaymentEditorDialog(
    editing: PaymentItem?,
    prefillCustomer: CustomerItem?,
    customers: List<CustomerItem>,
    onDismiss: () -> Unit,
    onSave: (cid: Int, date: String, amount: Double, mode: String, note: String) -> Unit
) {
    var selectedCust by remember {
        mutableStateOf(
            customers.firstOrNull { it.id == (editing?.customerId ?: prefillCustomer?.id) } ?: customers.firstOrNull()
        )
    }
    var date by remember { mutableStateOf(editing?.paymentDate ?: todayIsoDate()) }
    var mode by remember { mutableStateOf(editing?.paymentMode ?: "cash") }
    var amountStr by remember {
        mutableStateOf(
            editing?.amount?.toString()
                ?: prefillCustomer?.dueAmount?.takeIf { it > 0 }?.toString()
                ?: ""
        )
    }
    var note by remember { mutableStateOf(editing?.note ?: "") }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Payment" else "Record Payment", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                AgroSelectorField(
                    label = "Customer *",
                    selectedText = selectedCust?.let { "${it.name} (Due ${formatInr(it.dueAmount)})" } ?: "Select",
                    items = customers,
                    itemLabel = { it.name },
                    itemSubLabel = { "Due ${formatInr(it.dueAmount)}" },
                    onSelected = {
                        selectedCust = it
                        if (editing == null && it.dueAmount > 0 && amountStr.isBlank()) {
                            amountStr = it.dueAmount.toString()
                        }
                    },
                    modifier = Modifier.fillMaxWidth()
                )
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = date, onValueChange = { date = it }, label = { Text("Date") }, singleLine = true, modifier = Modifier.weight(1f))
                    AgroSelectorField(
                        label = "Mode",
                        selectedText = mode.uppercase(),
                        items = listOf("cash", "upi", "bank", "other"),
                        itemLabel = { it.uppercase() },
                        onSelected = { mode = it },
                        modifier = Modifier.weight(1f),
                        searchable = false
                    )
                }
                OutlinedTextField(
                    value = amountStr,
                    onValueChange = { amountStr = it },
                    label = { Text("Amount ₹ *") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text("Note") }, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            Button(onClick = {
                val c = selectedCust
                val amt = amountStr.toDoubleOrNull()
                if (c == null || amt == null || amt <= 0.0) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid Payment", "Select a customer and enter amount greater than ₹0.")
                    return@Button
                }
                onSave(c.id, date.trim(), amt, mode, note.trim())
            }) { Text(if (editing != null) "Update" else "Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}

@Composable
private fun AdvanceEditorDialog(
    editing: AdvanceItem?,
    customers: List<CustomerItem>,
    onDismiss: () -> Unit,
    onSave: (cid: Int, date: String, amount: Double, note: String) -> Unit
) {
    var selectedCust by remember {
        mutableStateOf(customers.firstOrNull { it.id == editing?.customerId } ?: customers.firstOrNull())
    }
    var date by remember { mutableStateOf(editing?.advanceDate ?: todayIsoDate()) }
    var amountStr by remember { mutableStateOf(editing?.amount?.toString() ?: "") }
    var note by remember { mutableStateOf(editing?.note ?: "") }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text(if (editing != null) "Edit Advance" else "Record Advance", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                AgroSelectorField(
                    label = "Customer *",
                    selectedText = selectedCust?.let { "${it.name} (Adv ${formatInr(it.advanceBalance)})" } ?: "Select",
                    items = customers,
                    itemLabel = { it.name },
                    itemSubLabel = { "Advance ${formatInr(it.advanceBalance)}" },
                    onSelected = { selectedCust = it },
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(value = date, onValueChange = { date = it }, label = { Text("Date") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(
                    value = amountStr,
                    onValueChange = { amountStr = it },
                    label = { Text("Advance Amount ₹ *") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text("Note") }, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            Button(onClick = {
                val c = selectedCust
                val amt = amountStr.toDoubleOrNull()
                if (c == null || amt == null || amt <= 0.0) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid Advance", "Select a customer and enter amount greater than ₹0.")
                    return@Button
                }
                onSave(c.id, date.trim(), amt, note.trim())
            }) { Text(if (editing != null) "Update" else "Save") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}

@Composable
private fun AdjustAdvanceDialog(
    eligible: List<CustomerItem>,
    onDismiss: () -> Unit,
    onConfirm: (cid: Int, amount: Double, date: String) -> Unit
) {
    var selected by remember { mutableStateOf(eligible.firstOrNull()) }
    val maxAdj = selected?.let { min(it.advanceBalance, it.dueAmount) } ?: 0.0
    var amtStr by remember(selected) { mutableStateOf(if (maxAdj > 0) maxAdj.toString() else "") }
    var date by remember { mutableStateOf(todayIsoDate()) }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Adjust Advance to Due", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                AgroSelectorField(
                    label = "Customer *",
                    selectedText = selected?.let { "${it.name} (Adv ${formatInr(it.advanceBalance)} / Due ${formatInr(it.dueAmount)})" } ?: "Select",
                    items = eligible,
                    itemLabel = { it.name },
                    itemSubLabel = { "Adv ${formatInr(it.advanceBalance)} · Due ${formatInr(it.dueAmount)}" },
                    onSelected = { selected = it },
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(value = date, onValueChange = { date = it }, label = { Text("Date") }, singleLine = true, modifier = Modifier.fillMaxWidth())
                OutlinedTextField(
                    value = amtStr,
                    onValueChange = { amtStr = it },
                    label = { Text("Adjust Amount ₹ (Max ${formatInr(maxAdj)})") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
            }
        },
        confirmButton = {
            Button(onClick = {
                val c = selected
                val amt = amtStr.toDoubleOrNull()
                if (c == null || amt == null || amt <= 0.0 || amt > maxAdj) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid Amount", "Enter an amount between ₹1 and ${formatInr(maxAdj)}.")
                    return@Button
                }
                onConfirm(c.id, amt, date.trim())
            }) { Text("Adjust") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}

@Composable
fun DirectSettleDialog(
    customer: CustomerItem,
    onDismiss: () -> Unit,
    onSettle: (date: String, mode: String, useAdvance: Boolean, settleAmount: Double?, note: String) -> Unit
) {
    var date by remember { mutableStateOf(todayIsoDate()) }
    var mode by remember { mutableStateOf("cash") }
    var useAdvance by remember { mutableStateOf(customer.advanceBalance > 0.0) }
    var amountStr by remember { mutableStateOf(customer.dueAmount.toString()) }
    var note by remember { mutableStateOf("Direct Full Settlement") }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    val targetAmt = amountStr.toDoubleOrNull() ?: 0.0
    val advUsed = if (useAdvance) min(customer.advanceBalance, targetAmt) else 0.0
    val cashNeeded = (targetAmt - advUsed).coerceAtLeast(0.0)

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("Direct Settle — ${customer.name}", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Outstanding Due: ${formatInr(customer.dueAmount)} · Advance: ${formatInr(customer.advanceBalance)}", style = MaterialTheme.typography.bodySmall)
                if (customer.advanceBalance > 0.0) {
                    Row(verticalAlignment = Alignment.CenterVertically) {
                        Checkbox(checked = useAdvance, onCheckedChange = { useAdvance = it })
                        Text("Use Advance (${formatInr(customer.advanceBalance)}) first", style = MaterialTheme.typography.bodySmall)
                    }
                }
                Text("Cash/UPI to collect: ${formatInr(cashNeeded)}", fontWeight = FontWeight.Bold, color = AgroEmerald)
                OutlinedTextField(
                    value = amountStr,
                    onValueChange = { amountStr = it },
                    label = { Text("Settle Amount ₹") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = date, onValueChange = { date = it }, label = { Text("Date") }, singleLine = true, modifier = Modifier.weight(1f))
                    AgroSelectorField(
                        label = "Mode",
                        selectedText = mode.uppercase(),
                        items = listOf("cash", "upi", "bank", "other"),
                        itemLabel = { it.uppercase() },
                        onSelected = { mode = it },
                        modifier = Modifier.weight(1f),
                        searchable = false
                    )
                }
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text("Note") }, modifier = Modifier.fillMaxWidth())
            }
        },
        confirmButton = {
            Button(onClick = {
                val amt = amountStr.toDoubleOrNull()
                if (amt == null || amt <= 0.0 || amt > customer.dueAmount) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid Settlement", "Enter amount up to ${formatInr(customer.dueAmount)}.")
                    return@Button
                }
                onSettle(date.trim(), mode, useAdvance, amt, note.trim())
            }) { Text("Settle Due") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}

@Composable
fun CreatePaymentLinkDialog(
    customer: CustomerItem,
    defaultUpiId: String,
    defaultPayeeName: String,
    initialAmount: Double,
    workRecordId: Int?,
    onDismiss: () -> Unit,
    onCreate: (customerId: Int, workId: Int?, amount: Double, upiId: String, payeeName: String, note: String, saveUpi: Boolean) -> Unit
) {
    var upiId by remember { mutableStateOf(defaultUpiId) }
    var payeeName by remember { mutableStateOf(defaultPayeeName) }
    var amountStr by remember { mutableStateOf(initialAmount.toString()) }
    var note by remember { mutableStateOf("Hisab Payment - ${customer.name}") }
    var saveUpi by remember { mutableStateOf(true) }
    var validationAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    AlertDialog(
        onDismissRequest = onDismiss,
        title = { Text("UPI Payment Link & QR", fontWeight = FontWeight.Bold) },
        text = {
            Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                Text("Customer: ${customer.name}", fontWeight = FontWeight.Medium)
                OutlinedTextField(
                    value = amountStr,
                    onValueChange = { amountStr = it },
                    label = { Text("Amount ₹ *") },
                    keyboardOptions = KeyboardOptions(keyboardType = KeyboardType.Decimal),
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = upiId,
                    onValueChange = { upiId = it },
                    label = { Text("UPI ID (VPA) *") },
                    placeholder = { Text("e.g. 9800000001@ybl") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(
                    value = payeeName,
                    onValueChange = { payeeName = it },
                    label = { Text("Payee Name") },
                    singleLine = true,
                    modifier = Modifier.fillMaxWidth()
                )
                OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text("Note") }, modifier = Modifier.fillMaxWidth())
                Row(verticalAlignment = Alignment.CenterVertically) {
                    Checkbox(checked = saveUpi, onCheckedChange = { saveUpi = it })
                    Text("Save UPI ID to Settings", style = MaterialTheme.typography.bodySmall)
                }
            }
        },
        confirmButton = {
            Button(onClick = {
                val amt = amountStr.toDoubleOrNull()
                if (amt == null || amt <= 0.0 || !upiId.contains("@")) {
                    validationAlert = SweetAlertData(SweetAlertType.WARNING, "Invalid UPI Details", "Enter a valid amount > ₹0 and UPI ID with @handle.")
                    return@Button
                }
                onCreate(customer.id, workRecordId, amt, upiId.trim(), payeeName.trim(), note.trim(), saveUpi)
            }) { Text("Generate QR & Link") }
        },
        dismissButton = { TextButton(onClick = onDismiss) { Text("Cancel") } }
    )

    validationAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { validationAlert = null })
    }
}
