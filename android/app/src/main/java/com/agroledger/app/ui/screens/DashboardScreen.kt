package com.agroledger.app.ui.screens

import android.content.Intent
import android.net.Uri
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Box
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
import androidx.compose.foundation.verticalScroll
import androidx.compose.material3.AlertDialog
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.Checkbox
import androidx.compose.material3.DropdownMenu
import androidx.compose.material3.DropdownMenuItem
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
import androidx.compose.material3.OutlinedButton
import androidx.compose.material3.OutlinedTextField
import androidx.compose.material3.Scaffold
import androidx.compose.material3.Text
import androidx.compose.material3.TextButton
import androidx.compose.material3.TopAppBar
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
import androidx.compose.ui.unit.dp
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.data.OfflineSyncStore
import com.agroledger.app.data.SessionStore
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.DashboardKpis
import com.agroledger.app.model.ExpenseItem
import com.agroledger.app.model.PaymentLinkItem
import com.agroledger.app.model.ReportSummary
import com.agroledger.app.model.SyncMode
import com.agroledger.app.model.WorkCategory
import com.agroledger.app.model.WorkRateItem
import com.agroledger.app.model.WorkRecordItem
import com.agroledger.app.util.SaharsaCalculator
import kotlinx.coroutines.launch
import org.json.JSONObject
import java.text.SimpleDateFormat
import java.util.Date
import java.util.Locale

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DashboardScreen(
    session: AuthSession,
    apiClient: AgroApiClient,
    offlineStore: OfflineSyncStore,
    sessionStore: SessionStore,
    onLogout: () -> Unit
) {
    var selectedTab by remember { mutableStateOf(0) }
    var syncMode by remember { mutableStateOf(sessionStore.getSyncMode()) }
    var kpis by remember { mutableStateOf(DashboardKpis()) }
    var rates by remember { mutableStateOf<List<WorkRateItem>>(emptyList()) }
    var customers by remember { mutableStateOf<List<CustomerItem>>(emptyList()) }
    var works by remember { mutableStateOf<List<WorkRecordItem>>(emptyList()) }
    var expenses by remember { mutableStateOf<List<ExpenseItem>>(emptyList()) }
    var reportSummary by remember { mutableStateOf<ReportSummary?>(null) }
    var upiId by remember { mutableStateOf("") }
    var upiPayeeName by remember { mutableStateOf(session.businessName) }
    var createdPayLink by remember { mutableStateOf<PaymentLinkItem?>(null) }
    var pendingCount by remember { mutableStateOf(offlineStore.pendingOperations().size) }
    var statusBanner by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()
    val context = LocalContext.current

    fun todayStr(): String = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
    fun monthStartStr(): String = SimpleDateFormat("yyyy-MM-01", Locale.US).format(Date())

    fun refreshFromServer() {
        scope.launch {
            val pending = offlineStore.pendingOperations()
            val result = if (pending.isNotEmpty()) {
                apiClient.pushSyncBatch(session, pending).map { (applied, snap) ->
                    offlineStore.clearAll()
                    pendingCount = 0
                    statusBanner = "Synced $applied offline item(s) with server."
                    snap
                }
            } else {
                apiClient.pullSync(session)
            }
            result.onSuccess { snap ->
                kpis = snap.kpis
                rates = snap.rates
                customers = snap.customers
                works = snap.works
                expenses = snap.expenses
                if (snap.upiId.isNotBlank()) upiId = snap.upiId
                if (snap.upiPayeeName.isNotBlank()) upiPayeeName = snap.upiPayeeName
                apiClient.fetchReportSummary(session, monthStartStr(), todayStr())
                    .onSuccess { reportSummary = it }
            }.onFailure {
                statusBanner = "Offline mode: ${it.message}"
            }
        }
    }

    LaunchedEffect(session.accessToken) {
        refreshFromServer()
    }

    Scaffold(
        topBar = {
            TopAppBar(
                title = {
                    Column {
                        Text(session.businessName, style = MaterialTheme.typography.titleMedium, fontWeight = FontWeight.Bold)
                        Text("${session.businessCode} · ${session.userName}", style = MaterialTheme.typography.labelSmall, color = Color.Gray)
                    }
                },
                actions = {
                    TextButton(onClick = { refreshFromServer() }) {
                        Text(if (pendingCount > 0) "Sync ($pendingCount)" else "Sync")
                    }
                    TextButton(onClick = {
                        scope.launch {
                            apiClient.logout(session)
                            sessionStore.clearSession()
                            onLogout()
                        }
                    }) {
                        Text("Logout")
                    }
                }
            )
        },
        bottomBar = {
            NavigationBar {
                NavigationBarItem(selected = selectedTab == 0, onClick = { selectedTab = 0 }, icon = {}, label = { Text("Home") })
                NavigationBarItem(selected = selectedTab == 1, onClick = { selectedTab = 1 }, icon = {}, label = { Text("Work") })
                NavigationBarItem(selected = selectedTab == 2, onClick = { selectedTab = 2 }, icon = {}, label = { Text("Expense") })
                NavigationBarItem(selected = selectedTab == 3, onClick = { selectedTab = 3 }, icon = {}, label = { Text("Due/Pay") })
                NavigationBarItem(selected = selectedTab == 4, onClick = { selectedTab = 4 }, icon = {}, label = { Text("Reports") })
            }
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .padding(padding)
                .padding(16.dp)
        ) {
            if (statusBanner != null) {
                Card(
                    modifier = Modifier.fillMaxWidth().padding(bottom = 12.dp),
                    colors = CardDefaults.cardColors(containerColor = Color(0xFFECFDF3))
                ) {
                    Text(
                        text = statusBanner ?: "",
                        modifier = Modifier.padding(10.dp),
                        style = MaterialTheme.typography.bodySmall
                    )
                }
            }

            when (selectedTab) {
                0 -> OverviewTab(
                    kpis = kpis,
                    works = works,
                    syncMode = syncMode,
                    onChangeSyncMode = { mode ->
                        syncMode = mode
                        sessionStore.saveSyncMode(mode)
                    }
                )
                1 -> AddWorkTab(
                    customers = customers,
                    rates = rates,
                    syncMode = syncMode,
                    onCreateCustomer = { name, phone, village ->
                        scope.launch {
                            if (syncMode == SyncMode.AUTO) {
                                val res = apiClient.createCustomer(session, name, phone, village)
                                res.onSuccess {
                                    statusBanner = "Customer '$name' added online."
                                    refreshFromServer()
                                }.onFailure {
                                    val payload = JSONObject().apply {
                                        put("name", name)
                                        put("phone", phone)
                                        put("village", village)
                                    }
                                    offlineStore.enqueue("customer_create", payload.toString(), todayStr())
                                    pendingCount = offlineStore.pendingOperations().size
                                    statusBanner = "Customer '$name' queued offline."
                                }
                            } else {
                                val payload = JSONObject().apply {
                                    put("name", name)
                                    put("phone", phone)
                                    put("village", village)
                                }
                                offlineStore.enqueue("customer_create", payload.toString(), todayStr())
                                pendingCount = offlineStore.pendingOperations().size
                                statusBanner = "Customer '$name' queued offline."
                            }
                        }
                    },
                    onSaveWork = { payload ->
                        scope.launch {
                            if (syncMode == SyncMode.AUTO) {
                                val res = apiClient.createWork(session, payload)
                                res.onSuccess {
                                    statusBanner = "Daily work saved online (#$it)."
                                    refreshFromServer()
                                }.onFailure {
                                    offlineStore.enqueue("work_create", payload.toString(), todayStr())
                                    pendingCount = offlineStore.pendingOperations().size
                                    statusBanner = "Saved offline ($pendingCount pending)."
                                }
                            } else {
                                offlineStore.enqueue("work_create", payload.toString(), todayStr())
                                pendingCount = offlineStore.pendingOperations().size
                                statusBanner = "Queued offline ($pendingCount pending)."
                            }
                        }
                    }
                )
                2 -> ExpensesTab(
                    expenses = expenses,
                    syncMode = syncMode,
                    onAddExpense = { category, title, amount, note ->
                        scope.launch {
                            val date = todayStr()
                            if (syncMode == SyncMode.AUTO) {
                                val res = apiClient.createExpense(session, date, category, title, amount, note)
                                res.onSuccess {
                                    statusBanner = "Expense saved online."
                                    refreshFromServer()
                                }.onFailure {
                                    val payload = JSONObject().apply {
                                        put("expense_date", date)
                                        put("category", category)
                                        put("title", title)
                                        put("amount", amount)
                                        put("note", note)
                                    }
                                    offlineStore.enqueue("expense_create", payload.toString(), date)
                                    pendingCount = offlineStore.pendingOperations().size
                                    statusBanner = "Expense queued offline."
                                }
                            } else {
                                val payload = JSONObject().apply {
                                    put("expense_date", date)
                                    put("category", category)
                                    put("title", title)
                                    put("amount", amount)
                                    put("note", note)
                                }
                                offlineStore.enqueue("expense_create", payload.toString(), date)
                                pendingCount = offlineStore.pendingOperations().size
                                statusBanner = "Expense queued offline."
                            }
                        }
                    }
                )
                3 -> DueAndPayTab(
                    customers = customers,
                    defaultUpiId = upiId,
                    defaultPayeeName = upiPayeeName,
                    createdLink = createdPayLink,
                    onClearCreatedLink = { createdPayLink = null },
                    onOpenUri = { rawUri ->
                        runCatching {
                            context.startActivity(Intent(Intent.ACTION_VIEW, Uri.parse(rawUri)))
                        }.onFailure {
                            statusBanner = "No UPI/Browser app found to open link."
                        }
                    },
                    onShareText = { shareMsg ->
                        val intent = Intent(Intent.ACTION_SEND).apply {
                            type = "text/plain"
                            putExtra(Intent.EXTRA_TEXT, shareMsg)
                        }
                        context.startActivity(Intent.createChooser(intent, "Share Payment Link"))
                    },
                    onSettleDue = { customerId, mode, useAdv, note ->
                        scope.launch {
                            val date = todayStr()
                            if (syncMode == SyncMode.AUTO) {
                                apiClient.settleCustomerDue(session, customerId, date, mode, useAdv, note)
                                    .onSuccess { amt ->
                                        statusBanner = "Hisab settled ₹${amt.toInt()} online."
                                        refreshFromServer()
                                    }.onFailure {
                                        val payload = JSONObject().apply {
                                            put("customer_id", customerId)
                                            put("payment_date", date)
                                            put("payment_mode", mode)
                                            put("use_advance", useAdv)
                                            put("note", note)
                                        }
                                        offlineStore.enqueue("settle_due", payload.toString(), date)
                                        pendingCount = offlineStore.pendingOperations().size
                                        statusBanner = "Direct Settle queued offline ($pendingCount pending)."
                                    }
                            } else {
                                val payload = JSONObject().apply {
                                    put("customer_id", customerId)
                                    put("payment_date", date)
                                    put("payment_mode", mode)
                                    put("use_advance", useAdv)
                                    put("note", note)
                                }
                                offlineStore.enqueue("settle_due", payload.toString(), date)
                                pendingCount = offlineStore.pendingOperations().size
                                statusBanner = "Direct Settle queued offline ($pendingCount pending)."
                            }
                        }
                    },
                    onCreatePaymentLink = { customerId, amount, inputUpi, inputPayee, note, saveUpi ->
                        scope.launch {
                            apiClient.createPaymentLink(session, customerId, amount, inputUpi, inputPayee, note, saveUpi)
                                .onSuccess { link ->
                                    if (saveUpi) {
                                        upiId = inputUpi
                                        upiPayeeName = inputPayee
                                    }
                                    createdPayLink = link
                                    statusBanner = "Payment Link created for ₹${link.amount.toInt()}."
                                }.onFailure {
                                    statusBanner = "Could not create Payment Link: ${it.message}"
                                }
                        }
                    },
                    onSubmitPayment = { type, customerId, amount, mode, note ->
                        scope.launch {
                            val date = todayStr()
                            if (syncMode == SyncMode.AUTO) {
                                val res = apiClient.recordPaymentOrAdvance(session, type, customerId, date, amount, mode, note)
                                res.onSuccess {
                                    statusBanner = "${if (type == "advance") "Advance" else "Payment"} ₹$amount recorded online."
                                    refreshFromServer()
                                }.onFailure {
                                    val action = if (type == "advance") "advance_record" else "payment_record"
                                    val payload = JSONObject().apply {
                                        put("customer_id", customerId)
                                        put(if (type == "advance") "advance_date" else "payment_date", date)
                                        put("amount", amount)
                                        put("payment_mode", mode)
                                        put("note", note)
                                    }
                                    offlineStore.enqueue(action, payload.toString(), date)
                                    pendingCount = offlineStore.pendingOperations().size
                                    statusBanner = "Saved to offline queue ($pendingCount pending)."
                                }
                            } else {
                                val action = if (type == "advance") "advance_record" else "payment_record"
                                val payload = JSONObject().apply {
                                    put("customer_id", customerId)
                                    put(if (type == "advance") "advance_date" else "payment_date", date)
                                    put("amount", amount)
                                    put("payment_mode", mode)
                                    put("note", note)
                                }
                                offlineStore.enqueue(action, payload.toString(), date)
                                pendingCount = offlineStore.pendingOperations().size
                                statusBanner = "Queued offline ($pendingCount pending)."
                            }
                        }
                    }
                )
                4 -> ReportsTab(
                    session = session,
                    summary = reportSummary,
                    syncMode = syncMode
                )
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun OverviewTab(
    kpis: DashboardKpis,
    works: List<WorkRecordItem>,
    syncMode: SyncMode,
    onChangeSyncMode: (SyncMode) -> Unit
) {
    LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        item {
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                SyncMode.values().forEach { mode ->
                    FilterChip(
                        selected = syncMode == mode,
                        onClick = { onChangeSyncMode(mode) },
                        label = { Text(if (mode == SyncMode.AUTO) "Auto Online" else "Offline Mode") }
                    )
                }
            }
        }
        item {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                KpiCard("Today Work", "₹${kpis.todayWork.toInt()}", Modifier.weight(1f))
                KpiCard("Today Expense", "₹${kpis.todayExpense.toInt()}", Modifier.weight(1f))
            }
        }
        item {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                KpiCard("Total Due", "₹${kpis.totalDue.toInt()}", Modifier.weight(1f))
                KpiCard("Advance", "₹${kpis.advanceBalance.toInt()}", Modifier.weight(1f))
            }
        }
        item {
            Spacer(modifier = Modifier.height(6.dp))
            Text("Recent Work Records", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
        }
        items(works.take(15)) { w ->
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(12.dp),
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    Column {
                        Text(w.customerName, fontWeight = FontWeight.SemiBold)
                        val qtyInfo = if (w.totalKatha > 0.0) "${w.totalKatha} कट्ठा" else if (w.quantity > 0.0) "${w.quantity} ${w.unitLabel}" else "Fixed"
                        Text("${w.workDate} · ${w.workSummary} ($qtyInfo)", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                    }
                    Column {
                        Text("₹${w.expectedAmount.toInt()}", fontWeight = FontWeight.Bold)
                        if (w.dueAmount > 0) {
                            Text("Due ₹${w.dueAmount.toInt()}", color = Color.Red, style = MaterialTheme.typography.labelSmall)
                        }
                    }
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun AddWorkTab(
    customers: List<CustomerItem>,
    rates: List<WorkRateItem>,
    syncMode: SyncMode,
    onCreateCustomer: (String, String, String) -> Unit,
    onSaveWork: (JSONObject) -> Unit
) {
    val landRates = remember(rates) { rates.filter { it.category == "land" }.ifEmpty { rates } }
    var selectedCategory by remember { mutableStateOf(WorkCategory.LAND) }
    var selectedCustomer by remember(customers) { mutableStateOf(customers.firstOrNull()) }
    var selectedRate by remember(landRates) { mutableStateOf(landRates.firstOrNull()) }
    var customerMenuOpen by remember { mutableStateOf(false) }
    var rateMenuOpen by remember { mutableStateOf(false) }
    var showNewCustomerDialog by remember { mutableStateOf(false) }

    var bighaStr by remember { mutableStateOf("0") }
    var kathaStr by remember { mutableStateOf("5") }
    var dhurStr by remember { mutableStateOf("0") }
    var rateStr by remember(selectedRate) { mutableStateOf(selectedRate?.ratePerKatha?.toInt()?.toString() ?: "100") }

    var itemNameStr by remember { mutableStateOf("") }
    var qtyStr by remember { mutableStateOf("1") }
    var unitStr by remember { mutableStateOf("Trip") }
    var unitRateStr by remember { mutableStateOf("600") }
    var customExpectedStr by remember { mutableStateOf("") }

    var paidStr by remember { mutableStateOf("0") }
    var noteStr by remember { mutableStateOf("") }

    val totalKatha = SaharsaCalculator.toKatha(
        bighaStr.toDoubleOrNull() ?: 0.0,
        kathaStr.toDoubleOrNull() ?: 0.0,
        dhurStr.toDoubleOrNull() ?: 0.0
    )
    val totalDecimal = SaharsaCalculator.toDecimal(
        bighaStr.toDoubleOrNull() ?: 0.0,
        kathaStr.toDoubleOrNull() ?: 0.0,
        dhurStr.toDoubleOrNull() ?: 0.0
    )
    val expected = if (selectedCategory == WorkCategory.LAND) {
        SaharsaCalculator.calculateAmount(totalKatha, rateStr.toDoubleOrNull() ?: 0.0)
    } else if (selectedCategory == WorkCategory.CUSTOM && (customExpectedStr.toDoubleOrNull() ?: 0.0) > 0.0) {
        customExpectedStr.toDoubleOrNull() ?: 0.0
    } else {
        (qtyStr.toDoubleOrNull() ?: 0.0) * (unitRateStr.toDoubleOrNull() ?: 0.0)
    }

    val presetList = remember(selectedCategory) {
        when (selectedCategory) {
            WorkCategory.TROLLEY -> listOf(
                Triple("बालू ढुलाई (Sand Trolley)", "Trip", "600"),
                Triple("ईंट ढुलाई (Bricks Trolley)", "Trip", "550"),
                Triple("मिट्टी भराई (Soil Trolley)", "Trip", "500"),
                Triple("अनाज / भूसा ढुलाई", "Trip", "500")
            )
            WorkCategory.PRODUCT -> listOf(
                Triple("बालू सप्लाई (Sand)", "Trolley", "3500"),
                Triple("मिट्टी सप्लाई (Soil)", "Trolley", "1200"),
                Triple("ईंट सप्लाई (Bricks)", "Trolley", "7500"),
                Triple("खाद / बीज (Bag)", "Bag", "350")
            )
            WorkCategory.HOURLY -> listOf(
                Triple("थ्रेसर मशीन (Thresher)", "Hour", "800"),
                Triple("सिंचाई पंप (Water Pump)", "Hour", "250"),
                Triple("हार्वेस्टर (Harvester)", "Hour", "1800")
            )
            WorkCategory.CUSTOM -> listOf(
                Triple("तय ठेका काम (Fixed)", "Fixed", "0")
            )
            WorkCategory.LAND -> emptyList()
        }
    }

    Column(
        modifier = Modifier.verticalScroll(rememberScrollState()),
        verticalArrangement = Arrangement.spacedBy(10.dp)
    ) {
        Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
            Text("Add Daily Work", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
            TextButton(onClick = { showNewCustomerDialog = true }) {
                Text("+ New Customer")
            }
        }

        Row(
            modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
            horizontalArrangement = Arrangement.spacedBy(6.dp)
        ) {
            WorkCategory.values().forEach { cat ->
                FilterChip(
                    selected = selectedCategory == cat,
                    onClick = {
                        selectedCategory = cat
                        unitStr = cat.defaultUnit
                        if (cat != WorkCategory.LAND && itemNameStr.isBlank()) {
                            when (cat) {
                                WorkCategory.TROLLEY -> {
                                    itemNameStr = "बालू ढुलाई (Sand Trolley)"
                                    unitRateStr = "600"
                                }
                                WorkCategory.PRODUCT -> {
                                    itemNameStr = "बालू सप्लाई (Sand)"
                                    unitRateStr = "3500"
                                }
                                WorkCategory.HOURLY -> {
                                    itemNameStr = "थ्रेसर मशीन (Thresher)"
                                    unitRateStr = "800"
                                }
                                WorkCategory.CUSTOM -> {
                                    itemNameStr = "तय काम (Custom)"
                                    unitRateStr = "0"
                                }
                                else -> {}
                            }
                        }
                    },
                    label = { Text(cat.label) }
                )
            }
        }

        Box {
            OutlinedButton(onClick = { customerMenuOpen = true }, modifier = Modifier.fillMaxWidth()) {
                Text("Customer: ${selectedCustomer?.name ?: "Select / Sync Customers"}")
            }
            DropdownMenu(expanded = customerMenuOpen, onDismissRequest = { customerMenuOpen = false }) {
                customers.forEach { cust ->
                    DropdownMenuItem(
                        text = { Text("${cust.name} (${cust.village})") },
                        onClick = {
                            selectedCustomer = cust
                            customerMenuOpen = false
                        }
                    )
                }
            }
        }

        if (selectedCategory == WorkCategory.LAND) {
            Box {
                OutlinedButton(onClick = { rateMenuOpen = true }, modifier = Modifier.fillMaxWidth()) {
                    val label = selectedRate?.let { "${it.machine} - ${it.workType} (₹${it.ratePerKatha.toInt()}/कट्ठा)" } ?: "Select Work Rate"
                    Text(label)
                }
                DropdownMenu(expanded = rateMenuOpen, onDismissRequest = { rateMenuOpen = false }) {
                    landRates.forEach { rt ->
                        DropdownMenuItem(
                            text = { Text("${rt.machine} · ${rt.workType} (₹${rt.ratePerKatha.toInt()})") },
                            onClick = {
                                selectedRate = rt
                                rateStr = rt.ratePerKatha.toInt().toString()
                                rateMenuOpen = false
                            }
                        )
                    }
                }
            }

            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = bighaStr, onValueChange = { bighaStr = it }, label = { Text("Bigha") }, modifier = Modifier.weight(1f))
                OutlinedTextField(value = kathaStr, onValueChange = { kathaStr = it }, label = { Text("Katha") }, modifier = Modifier.weight(1f))
                OutlinedTextField(value = dhurStr, onValueChange = { dhurStr = it }, label = { Text("Dhur") }, modifier = Modifier.weight(1f))
            }

            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = rateStr, onValueChange = { rateStr = it }, label = { Text("Rate ₹/Katha") }, modifier = Modifier.weight(1f))
                OutlinedTextField(value = paidStr, onValueChange = { paidStr = it }, label = { Text("Paid ₹") }, modifier = Modifier.weight(1f))
            }
        } else {
            Row(
                modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                horizontalArrangement = Arrangement.spacedBy(6.dp)
            ) {
                presetList.forEach { (pName, pUnit, pRate) ->
                    FilterChip(
                        selected = itemNameStr == pName,
                        onClick = {
                            itemNameStr = pName
                            unitStr = pUnit
                            unitRateStr = pRate
                        },
                        label = { Text(pName) }
                    )
                }
            }

            OutlinedTextField(
                value = itemNameStr,
                onValueChange = { itemNameStr = it },
                label = { Text("Work / Saman / Product Name *") },
                modifier = Modifier.fillMaxWidth()
            )
            Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                OutlinedTextField(value = qtyStr, onValueChange = { qtyStr = it }, label = { Text("Qty ($unitStr)") }, modifier = Modifier.weight(1f))
                OutlinedTextField(value = unitRateStr, onValueChange = { unitRateStr = it }, label = { Text("Rate ₹/$unitStr") }, modifier = Modifier.weight(1f))
            }
            if (selectedCategory == WorkCategory.CUSTOM) {
                OutlinedTextField(
                    value = customExpectedStr,
                    onValueChange = { customExpectedStr = it },
                    label = { Text("Direct Expected Amount ₹") },
                    modifier = Modifier.fillMaxWidth()
                )
            }
            OutlinedTextField(value = paidStr, onValueChange = { paidStr = it }, label = { Text("Paid ₹") }, modifier = Modifier.fillMaxWidth())
        }

        OutlinedTextField(value = noteStr, onValueChange = { noteStr = it }, label = { Text("Note (Optional)") }, modifier = Modifier.fillMaxWidth())

        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(12.dp)) {
                if (selectedCategory == WorkCategory.LAND) {
                    Text("Area: $totalKatha कट्ठा ($totalDecimal Decimal)")
                } else {
                    Text("Type: ${selectedCategory.label} · $qtyStr $unitStr")
                }
                Text("Expected Amount: ₹$expected", fontWeight = FontWeight.Bold)
            }
        }

        Button(
            onClick = {
                val cust = selectedCustomer ?: return@Button
                val today = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
                val payload = JSONObject().apply {
                    put("customer_id", cust.id)
                    put("work_category", selectedCategory.key)
                    put("work_date", today)
                    if (selectedCategory == WorkCategory.LAND) {
                        selectedRate?.let { put("work_rate_id", it.id) }
                        put("bigha", bighaStr.toDoubleOrNull() ?: 0.0)
                        put("katha", kathaStr.toDoubleOrNull() ?: 0.0)
                        put("dhur", dhurStr.toDoubleOrNull() ?: 0.0)
                        put("rate_per_katha", rateStr.toDoubleOrNull() ?: 0.0)
                    } else {
                        put("item_name", itemNameStr.ifBlank { selectedCategory.label })
                        put("quantity", qtyStr.toDoubleOrNull() ?: 1.0)
                        put("unit_label", unitStr)
                        put("unit_rate", unitRateStr.toDoubleOrNull() ?: 0.0)
                        put("expected_amount", expected)
                    }
                    put("paid_amount", paidStr.toDoubleOrNull() ?: 0.0)
                    put("note", noteStr)
                }
                onSaveWork(payload)
            },
            enabled = selectedCustomer != null && expected > 0.0,
            modifier = Modifier.fillMaxWidth()
        ) {
            Text(if (syncMode == SyncMode.AUTO) "Save Work (Online / Fallback)" else "Queue Work Offline")
        }
    }

    if (showNewCustomerDialog) {
        var cname by remember { mutableStateOf("") }
        var cphone by remember { mutableStateOf("") }
        var cvillage by remember { mutableStateOf("") }
        AlertDialog(
            onDismissRequest = { showNewCustomerDialog = false },
            title = { Text("Add New Customer") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    OutlinedTextField(value = cname, onValueChange = { cname = it }, label = { Text("Name *") })
                    OutlinedTextField(value = cphone, onValueChange = { cphone = it }, label = { Text("Mobile") })
                    OutlinedTextField(value = cvillage, onValueChange = { cvillage = it }, label = { Text("Village") })
                }
            },
            confirmButton = {
                Button(
                    onClick = {
                        if (cname.isNotBlank()) {
                            onCreateCustomer(cname, cphone, cvillage)
                            showNewCustomerDialog = false
                        }
                    }
                ) { Text("Save") }
            },
            dismissButton = {
                TextButton(onClick = { showNewCustomerDialog = false }) { Text("Cancel") }
            }
        )
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun ExpensesTab(
    expenses: List<ExpenseItem>,
    syncMode: SyncMode,
    onAddExpense: (String, String, Double, String) -> Unit
) {
    var category by remember { mutableStateOf("tractor") }
    var title by remember { mutableStateOf("") }
    var amountStr by remember { mutableStateOf("") }
    var note by remember { mutableStateOf("") }

    LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        item {
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text("Add Expense", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
                    Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
                        listOf("tractor" to "Tractor", "driver" to "Driver", "other" to "Other").forEach { (key, label) ->
                            FilterChip(selected = category == key, onClick = { category = key }, label = { Text(label) })
                        }
                    }
                    OutlinedTextField(value = title, onValueChange = { title = it }, label = { Text("Title (e.g. Diesel 10L)") }, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = amountStr, onValueChange = { amountStr = it }, label = { Text("Amount ₹") }, modifier = Modifier.fillMaxWidth())
                    OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text("Note (Optional)") }, modifier = Modifier.fillMaxWidth())
                    Button(
                        onClick = {
                            val amt = amountStr.toDoubleOrNull() ?: 0.0
                            if (title.isNotBlank() && amt > 0.0) {
                                onAddExpense(category, title, amt, note)
                                title = ""
                                amountStr = ""
                                note = ""
                            }
                        },
                        modifier = Modifier.fillMaxWidth()
                    ) {
                        Text(if (syncMode == SyncMode.AUTO) "Save Expense" else "Queue Expense Offline")
                    }
                }
            }
        }

        items(expenses.take(15)) { e ->
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(12.dp),
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    Column {
                        Text(e.title, fontWeight = FontWeight.SemiBold)
                        Text("${e.expenseDate} · ${e.category}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                    }
                    Text("₹${e.amount.toInt()}", fontWeight = FontWeight.Bold)
                }
            }
        }
    }
}

@OptIn(ExperimentalMaterial3Api::class)
@Composable
private fun DueAndPayTab(
    customers: List<CustomerItem>,
    defaultUpiId: String,
    defaultPayeeName: String,
    createdLink: PaymentLinkItem?,
    onClearCreatedLink: () -> Unit,
    onOpenUri: (String) -> Unit,
    onShareText: (String) -> Unit,
    onSettleDue: (Int, String, Boolean, String) -> Unit,
    onCreatePaymentLink: (Int, Double, String, String, String, Boolean) -> Unit,
    onSubmitPayment: (String, Int, Double, String, String) -> Unit
) {
    var activeCustomer by remember { mutableStateOf<CustomerItem?>(null) }
    var dialogType by remember { mutableStateOf("payment") }

    val dueCustomers = customers.filter { it.dueAmount > 0.0 }.sortedByDescending { it.dueAmount }

    LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        item {
            Text("Due List & Recovery (${dueCustomers.size})", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
        }
        items(dueCustomers) { c ->
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                Column(modifier = Modifier.padding(12.dp)) {
                    Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.SpaceBetween) {
                        Column {
                            Text(c.name, fontWeight = FontWeight.SemiBold)
                            Text("${c.village} · Adv ₹${c.advanceBalance.toInt()}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                        }
                        Text("Due ₹${c.dueAmount.toInt()}", color = Color.Red, fontWeight = FontWeight.Bold)
                    }
                    Spacer(modifier = Modifier.height(6.dp))
                    Row(
                        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(8.dp)
                    ) {
                        Button(onClick = { dialogType = "settle"; activeCustomer = c }) {
                            Text("Direct Settle")
                        }
                        OutlinedButton(onClick = { dialogType = "qr"; activeCustomer = c }) {
                            Text("Pay Link / UPI")
                        }
                        OutlinedButton(onClick = { dialogType = "payment"; activeCustomer = c }) {
                            Text("Collect")
                        }
                        OutlinedButton(onClick = { dialogType = "advance"; activeCustomer = c }) {
                            Text("Advance")
                        }
                    }
                }
            }
        }
    }

    val target = activeCustomer
    if (target != null) {
        var amtStr by remember { mutableStateOf(if (dialogType == "advance") "" else target.dueAmount.toInt().toString()) }
        var mode by remember { mutableStateOf("cash") }
        var useAdv by remember { mutableStateOf(target.advanceBalance > 0.0) }
        var inputUpi by remember { mutableStateOf(defaultUpiId) }
        var inputPayee by remember { mutableStateOf(defaultPayeeName) }
        var saveUpi by remember { mutableStateOf(defaultUpiId.isBlank()) }
        var note by remember { mutableStateOf(if (dialogType == "settle") "Direct Full Settlement" else "") }

        val dialogTitle = when (dialogType) {
            "advance" -> "Record Advance · ${target.name}"
            "settle" -> "Direct Settle · ${target.name}"
            "qr" -> "Payment Link / UPI · ${target.name}"
            else -> "Collect Payment · ${target.name}"
        }

        AlertDialog(
            onDismissRequest = { activeCustomer = null },
            title = { Text(dialogTitle) },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    if (dialogType == "settle") {
                        Text("Total Due: ₹${target.dueAmount.toInt()} · Advance: ₹${target.advanceBalance.toInt()}", style = MaterialTheme.typography.bodySmall)
                        if (target.advanceBalance > 0.0) {
                            Row(verticalAlignment = Alignment.CenterVertically) {
                                Checkbox(checked = useAdv, onCheckedChange = { useAdv = it })
                                Text("Adjust Advance ₹${target.advanceBalance.toInt()} first", style = MaterialTheme.typography.bodySmall)
                            }
                        }
                        Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                            listOf("cash", "upi", "bank").forEach { m ->
                                FilterChip(selected = mode == m, onClick = { mode = m }, label = { Text(m.uppercase()) })
                            }
                        }
                    } else if (dialogType == "qr") {
                        OutlinedTextField(value = amtStr, onValueChange = { amtStr = it }, label = { Text("Amount ₹") })
                        OutlinedTextField(value = inputUpi, onValueChange = { inputUpi = it }, label = { Text("Business UPI ID *") })
                        OutlinedTextField(value = inputPayee, onValueChange = { inputPayee = it }, label = { Text("Payee Name") })
                        Row(verticalAlignment = Alignment.CenterVertically) {
                            Checkbox(checked = saveUpi, onCheckedChange = { saveUpi = it })
                            Text("Save UPI ID to Settings", style = MaterialTheme.typography.bodySmall)
                        }
                    } else {
                        OutlinedTextField(value = amtStr, onValueChange = { amtStr = it }, label = { Text("Amount ₹") })
                        if (dialogType == "payment") {
                            Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                                listOf("cash", "upi", "bank").forEach { m ->
                                    FilterChip(selected = mode == m, onClick = { mode = m }, label = { Text(m.uppercase()) })
                                }
                            }
                        }
                    }
                    OutlinedTextField(value = note, onValueChange = { note = it }, label = { Text("Note") })
                }
            },
            confirmButton = {
                Button(onClick = {
                    if (dialogType == "settle") {
                        onSettleDue(target.id, mode, useAdv, note)
                        activeCustomer = null
                    } else if (dialogType == "qr") {
                        val amt = amtStr.toDoubleOrNull() ?: 0.0
                        if (amt > 0.0 && inputUpi.contains("@")) {
                            onCreatePaymentLink(target.id, amt, inputUpi, inputPayee, note, saveUpi)
                            activeCustomer = null
                        }
                    } else {
                        val amt = amtStr.toDoubleOrNull() ?: 0.0
                        if (amt > 0.0) {
                            onSubmitPayment(dialogType, target.id, amt, mode, note)
                            activeCustomer = null
                        }
                    }
                }) { Text(if (dialogType == "qr") "Generate Link" else if (dialogType == "settle") "Settle Now" else "Save") }
            },
            dismissButton = {
                TextButton(onClick = { activeCustomer = null }) { Text("Cancel") }
            }
        )
    }

    if (createdLink != null) {
        AlertDialog(
            onDismissRequest = onClearCreatedLink,
            title = { Text("Payment Link Ready · ₹${createdLink.amount.toInt()}") },
            text = {
                Column(verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Text("Customer: ${createdLink.customerName}", fontWeight = FontWeight.SemiBold)
                    Text("UPI: ${createdLink.upiId}", style = MaterialTheme.typography.bodySmall)
                    Text("Share Link: ${createdLink.payUrl}", style = MaterialTheme.typography.bodySmall, color = Color(0xFF15803D))
                }
            },
            confirmButton = {
                Button(onClick = { onOpenUri(createdLink.upiUri) }) {
                    Text("Open UPI App")
                }
            },
            dismissButton = {
                Row(horizontalArrangement = Arrangement.spacedBy(6.dp)) {
                    TextButton(onClick = { onShareText("Payment Link for ${createdLink.customerName} (₹${createdLink.amount.toInt()}): ${createdLink.payUrl}") }) {
                        Text("Share")
                    }
                    TextButton(onClick = onClearCreatedLink) {
                        Text("Close")
                    }
                }
            }
        )
    }
}

@Composable
private fun ReportsTab(
    session: AuthSession,
    summary: ReportSummary?,
    syncMode: SyncMode
) {
    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Text("This Month Report Summary", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
        if (summary != null) {
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                KpiCard("Work Billed", "₹${summary.totalWorkAmount.toInt()}", Modifier.weight(1f))
                KpiCard("Collected", "₹${summary.totalCollected.toInt()}", Modifier.weight(1f))
            }
            Row(modifier = Modifier.fillMaxWidth(), horizontalArrangement = Arrangement.spacedBy(10.dp)) {
                KpiCard("Expenses", "₹${summary.totalExpense.toInt()}", Modifier.weight(1f))
                KpiCard("Net Profit", "₹${summary.netProfit.toInt()}", Modifier.weight(1f))
            }
        } else {
            Text("Tap Sync in top bar to load live report summary.", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
        }

        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(12.dp), verticalArrangement = Arrangement.spacedBy(4.dp)) {
                Text("Connected API Server", fontWeight = FontWeight.SemiBold)
                Text(session.baseUrl, style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                Text("Sync Mode: ${syncMode.label}", style = MaterialTheme.typography.bodySmall)
                Text("Tenant: ${session.businessName} (${session.businessCode})", style = MaterialTheme.typography.bodySmall)
            }
        }
    }
}

@Composable
private fun KpiCard(title: String, value: String, modifier: Modifier = Modifier) {
    Card(modifier = modifier, colors = CardDefaults.cardColors(containerColor = Color.White)) {
        Column(modifier = Modifier.padding(14.dp)) {
            Text(title, style = MaterialTheme.typography.bodySmall, color = Color.Gray)
            Spacer(modifier = Modifier.height(4.dp))
            Text(value, style = MaterialTheme.typography.titleLarge, fontWeight = FontWeight.Bold)
        }
    }
}
