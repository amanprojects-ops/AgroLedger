package com.agroledger.app.ui.screens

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
import androidx.compose.material3.Button
import androidx.compose.material3.Card
import androidx.compose.material3.CardDefaults
import androidx.compose.material3.ExperimentalMaterial3Api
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
import androidx.compose.runtime.mutableIntStateOf
import androidx.compose.runtime.mutableStateOf
import androidx.compose.runtime.remember
import androidx.compose.runtime.rememberCoroutineScope
import androidx.compose.runtime.setValue
import androidx.compose.ui.Modifier
import androidx.compose.ui.graphics.Color
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.unit.dp
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.data.OfflineSyncStore
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.DashboardKpis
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
    onLogout: () -> Unit
) {
    var selectedTab by remember { mutableIntStateOf(0) }
    var kpis by remember { mutableStateOf(DashboardKpis()) }
    var rates by remember { mutableStateOf<List<WorkRateItem>>(emptyList()) }
    var customers by remember { mutableStateOf<List<CustomerItem>>(emptyList()) }
    var works by remember { mutableStateOf<List<WorkRecordItem>>(emptyList()) }
    var pendingCount by remember { mutableIntStateOf(offlineStore.pendingOperations().size) }
    var statusBanner by remember { mutableStateOf<String?>(null) }
    val scope = rememberCoroutineScope()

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
                    TextButton(onClick = onLogout) {
                        Text("Logout")
                    }
                }
            )
        },
        bottomBar = {
            NavigationBar {
                NavigationBarItem(selected = selectedTab == 0, onClick = { selectedTab = 0 }, icon = {}, label = { Text("Overview") })
                NavigationBarItem(selected = selectedTab == 1, onClick = { selectedTab = 1 }, icon = {}, label = { Text("Add Work") })
                NavigationBarItem(selected = selectedTab == 2, onClick = { selectedTab = 2 }, icon = {}, label = { Text("Due List") })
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
                0 -> OverviewTab(kpis = kpis, works = works)
                1 -> AddWorkOfflineTab(
                    customers = customers,
                    rates = rates,
                    onQueueWork = { payload ->
                        val today = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
                        offlineStore.enqueue("work_create", payload.toString(), today)
                        pendingCount = offlineStore.pendingOperations().size
                        statusBanner = "Saved offline ($pendingCount pending). Tap Sync when online."
                    }
                )
                2 -> DueListTab(customers = customers.filter { it.dueAmount > 0.0 })
            }
        }
    }
}

@Composable
private fun OverviewTab(kpis: DashboardKpis, works: List<WorkRecordItem>) {
    LazyColumn(verticalArrangement = Arrangement.spacedBy(10.dp)) {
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
        items(works.take(10)) { w ->
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(12.dp),
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    Column {
                        Text(w.customerName, fontWeight = FontWeight.SemiBold)
                        Text("${w.workDate} · ${w.workSummary} (${w.totalKatha} कट्ठा)", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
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

@Composable
private fun AddWorkOfflineTab(
    customers: List<CustomerItem>,
    rates: List<WorkRateItem>,
    onQueueWork: (JSONObject) -> Unit
) {
    var bighaStr by remember { mutableStateOf("0") }
    var kathaStr by remember { mutableStateOf("5") }
    var dhurStr by remember { mutableStateOf("0") }
    var rateStr by remember { mutableStateOf(rates.firstOrNull()?.ratePerKatha?.toInt()?.toString() ?: "100") }
    var paidStr by remember { mutableStateOf("0") }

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
    val expected = SaharsaCalculator.calculateAmount(totalKatha, rateStr.toDoubleOrNull() ?: 0.0)
    val firstCustomer = customers.firstOrNull()
    val firstRate = rates.firstOrNull()

    Column(verticalArrangement = Arrangement.spacedBy(10.dp)) {
        Text("Saharsa Land & Work Entry (Offline-Ready)", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
        Text("Customer: ${firstCustomer?.name ?: "Sync customers first"}", style = MaterialTheme.typography.bodySmall)

        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedTextField(value = bighaStr, onValueChange = { bighaStr = it }, label = { Text("Bigha") }, modifier = Modifier.weight(1f))
            OutlinedTextField(value = kathaStr, onValueChange = { kathaStr = it }, label = { Text("Katha") }, modifier = Modifier.weight(1f))
            OutlinedTextField(value = dhurStr, onValueChange = { dhurStr = it }, label = { Text("Dhur") }, modifier = Modifier.weight(1f))
        }

        Row(horizontalArrangement = Arrangement.spacedBy(8.dp)) {
            OutlinedTextField(value = rateStr, onValueChange = { rateStr = it }, label = { Text("Rate ₹/Katha") }, modifier = Modifier.weight(1f))
            OutlinedTextField(value = paidStr, onValueChange = { paidStr = it }, label = { Text("Paid ₹") }, modifier = Modifier.weight(1f))
        }

        Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
            Column(modifier = Modifier.padding(12.dp)) {
                Text("Area: $totalKatha कट्ठा ($totalDecimal Decimal)")
                Text("Expected Amount: ₹$expected", fontWeight = FontWeight.Bold)
            }
        }

        Button(
            onClick = {
                if (firstCustomer != null) {
                    val today = SimpleDateFormat("yyyy-MM-dd", Locale.US).format(Date())
                    val payload = JSONObject().apply {
                        put("customer_id", firstCustomer.id)
                        if (firstRate != null) put("work_rate_id", firstRate.id)
                        put("work_date", today)
                        put("bigha", bighaStr.toDoubleOrNull() ?: 0.0)
                        put("katha", kathaStr.toDoubleOrNull() ?: 0.0)
                        put("dhur", dhurStr.toDoubleOrNull() ?: 0.0)
                        put("rate_per_katha", rateStr.toDoubleOrNull() ?: 0.0)
                        put("paid_amount", paidStr.toDoubleOrNull() ?: 0.0)
                    }
                    onQueueWork(payload)
                }
            },
            enabled = firstCustomer != null,
            modifier = Modifier.fillMaxWidth()
        ) {
            Text("Save Work to Offline Queue")
        }
    }
}

@Composable
private fun DueListTab(customers: List<CustomerItem>) {
    LazyColumn(verticalArrangement = Arrangement.spacedBy(8.dp)) {
        item {
            Text("Customer Due List (${customers.size})", style = MaterialTheme.typography.titleSmall, fontWeight = FontWeight.Bold)
        }
        items(customers.sortedByDescending { it.dueAmount }) { c ->
            Card(colors = CardDefaults.cardColors(containerColor = Color.White), modifier = Modifier.fillMaxWidth()) {
                Row(
                    modifier = Modifier.fillMaxWidth().padding(12.dp),
                    horizontalArrangement = Arrangement.SpaceBetween
                ) {
                    Column {
                        Text(c.name, fontWeight = FontWeight.SemiBold)
                        Text("${c.village} · ${c.phone}", style = MaterialTheme.typography.bodySmall, color = Color.Gray)
                    }
                    Text("Due ₹${c.dueAmount.toInt()}", color = Color.Red, fontWeight = FontWeight.Bold)
                }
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
