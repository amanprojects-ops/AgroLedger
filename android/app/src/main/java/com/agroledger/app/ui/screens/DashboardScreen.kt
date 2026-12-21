package com.agroledger.app.ui.screens

import androidx.compose.foundation.background
import androidx.compose.foundation.horizontalScroll
import androidx.compose.foundation.layout.Arrangement
import androidx.compose.foundation.layout.Column
import androidx.compose.foundation.layout.Row
import androidx.compose.foundation.layout.Spacer
import androidx.compose.foundation.layout.fillMaxSize
import androidx.compose.foundation.layout.fillMaxWidth
import androidx.compose.foundation.layout.padding
import androidx.compose.foundation.layout.size
import androidx.compose.foundation.rememberScrollState
import androidx.compose.material.icons.Icons
import androidx.compose.material.icons.filled.AccountBalanceWallet
import androidx.compose.material.icons.filled.Build
import androidx.compose.material.icons.filled.Dashboard
import androidx.compose.material.icons.filled.MoreHoriz
import androidx.compose.material.icons.filled.People
import androidx.compose.material3.ExperimentalMaterial3Api
import androidx.compose.material3.FilterChip
import androidx.compose.material3.Icon
import androidx.compose.material3.LinearProgressIndicator
import androidx.compose.material3.MaterialTheme
import androidx.compose.material3.NavigationBar
import androidx.compose.material3.NavigationBarItem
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
import androidx.compose.ui.text.font.FontWeight
import androidx.compose.ui.text.style.TextOverflow
import androidx.compose.ui.unit.dp
import com.agroledger.app.data.AgroApiClient
import com.agroledger.app.data.OfflineSyncStore
import com.agroledger.app.data.SessionStore
import com.agroledger.app.model.AdvanceItem
import com.agroledger.app.model.AppReleaseInfo
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.BusinessProfile
import com.agroledger.app.model.Chart7DaySeries
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.DashboardKpis
import com.agroledger.app.model.ExpenseItem
import com.agroledger.app.model.FeeReferralSettings
import com.agroledger.app.model.PaymentItem
import com.agroledger.app.model.PaymentLinkItem
import com.agroledger.app.model.ReferralCommissionItem
import com.agroledger.app.model.ReferralPartnerItem
import com.agroledger.app.model.SyncMode
import com.agroledger.app.model.TenantSettingsBundle
import com.agroledger.app.model.WorkRateItem
import com.agroledger.app.model.WorkRecordItem
import com.agroledger.app.model.WorkTypeItem
import com.agroledger.app.ui.components.AgroBrandLogo
import com.agroledger.app.ui.components.AgroLoaderDialog
import com.agroledger.app.ui.components.AgroSweetAlertDialog
import com.agroledger.app.ui.components.PaymentLinkQrDialog
import com.agroledger.app.ui.components.SweetAlertData
import com.agroledger.app.ui.components.SweetAlertType
import com.agroledger.app.ui.components.formatInr
import com.agroledger.app.ui.components.todayIsoDate
import com.agroledger.app.ui.theme.AgroCanvas
import kotlinx.coroutines.launch
import org.json.JSONObject

@OptIn(ExperimentalMaterial3Api::class)
@Composable
fun DashboardScreen(
    session: AuthSession,
    apiClient: AgroApiClient,
    sessionStore: SessionStore,
    offlineStore: OfflineSyncStore,
    onLogout: () -> Unit
) {
    var selectedTab by remember { mutableStateOf(0) } // 0=Home, 1=Work, 2=Customers, 3=Accounts, 4=More
    var moreSubTab by remember { mutableStateOf(0) } // 0=Expenses, 1=Rates & Products, 2=Reports, 3=Settings

    var syncMode by remember { mutableStateOf(sessionStore.getSyncMode()) }
    var businessProfile by remember {
        mutableStateOf(
            BusinessProfile(
                businessCode = session.businessCode,
                name = session.businessName,
                ownerName = session.userName
            )
        )
    }
    var kpis by remember { mutableStateOf(DashboardKpis()) }
    var chart7d by remember { mutableStateOf(Chart7DaySeries()) }
    var workTypes by remember { mutableStateOf<List<WorkTypeItem>>(emptyList()) }
    var rates by remember { mutableStateOf<List<WorkRateItem>>(emptyList()) }
    var customers by remember { mutableStateOf<List<CustomerItem>>(emptyList()) }
    var works by remember { mutableStateOf<List<WorkRecordItem>>(emptyList()) }
    var expenses by remember { mutableStateOf<List<ExpenseItem>>(emptyList()) }
    var payments by remember { mutableStateOf<List<PaymentItem>>(emptyList()) }
    var advances by remember { mutableStateOf<List<AdvanceItem>>(emptyList()) }
    var paymentLinks by remember { mutableStateOf<List<PaymentLinkItem>>(emptyList()) }
    var feeReferral by remember { mutableStateOf(FeeReferralSettings()) }
    var referralPartners by remember { mutableStateOf<List<ReferralPartnerItem>>(emptyList()) }
    var referralCommissions by remember { mutableStateOf<List<ReferralCommissionItem>>(emptyList()) }
    var appRelease by remember { mutableStateOf(AppReleaseInfo()) }
    var settingsBundle by remember { mutableStateOf(TenantSettingsBundle()) }

    var pendingCount by remember { mutableStateOf(offlineStore.pendingOperations(session.businessCode).size) }
    var isSyncing by remember { mutableStateOf(false) }
    var loaderMessage by remember { mutableStateOf<String?>(null) }
    var sweetAlert by remember { mutableStateOf<SweetAlertData?>(null) }

    var settleTarget by remember { mutableStateOf<CustomerItem?>(null) }
    var createQrTarget by remember { mutableStateOf<Triple<CustomerItem, Double, Int?>?>(null) }
    var viewingLink by remember { mutableStateOf<PaymentLinkItem?>(null) }

    val scope = rememberCoroutineScope()

    fun showSuccess(title: String, msg: String) {
        sweetAlert = SweetAlertData(SweetAlertType.SUCCESS, title, msg)
    }

    fun showError(title: String, msg: String) {
        sweetAlert = SweetAlertData(SweetAlertType.ERROR, title, msg)
    }

    fun showInfo(title: String, msg: String) {
        sweetAlert = SweetAlertData(SweetAlertType.INFO, title, msg)
    }

    fun refreshFromServer(showSyncSuccess: Boolean = false, showFailureAlert: Boolean = true) {
        scope.launch {
            isSyncing = true
            val isInitialEmpty = customers.isEmpty() && works.isEmpty() && rates.isEmpty()
            if (showSyncSuccess || isInitialEmpty) {
                loaderMessage = if (pendingCount > 0) "Syncing $pendingCount offline item(s)..." else "Syncing workspace..."
            }
            try {
                val pending = offlineStore.pendingOperations(session.businessCode)
                val result = if (pending.isNotEmpty()) {
                    apiClient.pushSyncBatch(pending).map { (applied, snap) ->
                        offlineStore.clearForBusiness(session.businessCode)
                        pendingCount = 0
                        showSuccess("Synced!", "Synced $applied offline item(s) with server.")
                        snap
                    }
                } else {
                    apiClient.pullSync().also { res ->
                        if (showSyncSuccess && res.isSuccess) {
                            showSuccess("Up to Date", "All records synced with server.")
                        }
                    }
                }
                result.onSuccess { snap ->
                    businessProfile = snap.business
                    kpis = snap.kpis
                    chart7d = snap.chart7d
                    workTypes = snap.workTypes
                    rates = snap.rates
                    customers = snap.customers
                    works = snap.works
                    expenses = snap.expenses
                    payments = snap.payments
                    advances = snap.advances
                    paymentLinks = snap.paymentLinks
                    feeReferral = snap.feeReferral
                    referralPartners = snap.referralPartners
                    referralCommissions = snap.referralCommissions
                    appRelease = snap.appRelease
                    settingsBundle = TenantSettingsBundle(
                        business = snap.business,
                        upiId = snap.upiId,
                        upiPayeeName = snap.upiPayeeName,
                        upiMerchantCode = snap.upiMerchantCode,
                        upiIncludeTr = snap.upiIncludeTr,
                        bighaToKatha = snap.bighaToKatha,
                        kathaToDhur = snap.kathaToDhur,
                        kathaToDecimal = snap.kathaToDecimal,
                        feeReferral = snap.feeReferral,
                        appRelease = snap.appRelease
                    )
                }.onFailure { err ->
                    if (showFailureAlert) {
                        showError("Connection Error", err.message ?: "Unable to connect. Offline mode active.")
                    }
                }
            } finally {
                isSyncing = false
                loaderMessage = null
            }
        }
    }

    fun enqueueOffline(action: String, payload: JSONObject) {
        offlineStore.enqueue(session.businessCode, action, payload.toString(), todayIsoDate())
        pendingCount = offlineStore.pendingOperations(session.businessCode).size
        showInfo("Saved Offline", "Saved to offline queue ($pendingCount pending). Tap Sync when online.")
    }

    LaunchedEffect(session.businessCode) {
        refreshFromServer(showSyncSuccess = false, showFailureAlert = true)
    }

    Scaffold(
        containerColor = AgroCanvas,
        topBar = {
            TopAppBar(
                title = {
                    Row(
                        verticalAlignment = Alignment.CenterVertically,
                        horizontalArrangement = Arrangement.spacedBy(10.dp)
                    ) {
                        AgroBrandLogo(size = 34.dp)
                        Column {
                            Text(
                                businessProfile.name.ifBlank { session.businessName },
                                style = MaterialTheme.typography.titleMedium,
                                fontWeight = FontWeight.Bold,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                            Text(
                                "${session.businessCode} · ${session.userName}",
                                style = MaterialTheme.typography.labelSmall,
                                color = Color.Gray,
                                maxLines = 1,
                                overflow = TextOverflow.Ellipsis
                            )
                        }
                    }
                },
                actions = {
                    TextButton(onClick = { refreshFromServer(showSyncSuccess = true, showFailureAlert = true) }) {
                        Text(if (pendingCount > 0) "Sync ($pendingCount)" else "Sync")
                    }
                    TextButton(onClick = {
                        sweetAlert = SweetAlertData(
                            type = SweetAlertType.QUESTION,
                            title = "Sign Out?",
                            message = "Are you sure you want to logout from ${session.businessCode}?",
                            confirmText = "Yes, Logout",
                            cancelText = "Cancel",
                            confirmColor = Color(0xFFDC2626),
                            onConfirm = {
                                scope.launch {
                                    apiClient.logout()
                                    onLogout()
                                }
                            }
                        )
                    }) {
                        Text("Logout")
                    }
                }
            )
        },
        bottomBar = {
            NavigationBar {
                NavigationBarItem(
                    selected = selectedTab == 0,
                    onClick = { selectedTab = 0 },
                    icon = { Icon(Icons.Default.Dashboard, contentDescription = "Home") },
                    label = { Text("Home") }
                )
                NavigationBarItem(
                    selected = selectedTab == 1,
                    onClick = { selectedTab = 1 },
                    icon = { Icon(Icons.Default.Build, contentDescription = "Work") },
                    label = { Text("Work") }
                )
                NavigationBarItem(
                    selected = selectedTab == 2,
                    onClick = { selectedTab = 2 },
                    icon = { Icon(Icons.Default.People, contentDescription = "Customers") },
                    label = { Text("Customers") }
                )
                NavigationBarItem(
                    selected = selectedTab == 3,
                    onClick = { selectedTab = 3 },
                    icon = { Icon(Icons.Default.AccountBalanceWallet, contentDescription = "Accounts") },
                    label = { Text("Accounts") }
                )
                NavigationBarItem(
                    selected = selectedTab == 4,
                    onClick = { selectedTab = 4 },
                    icon = { Icon(Icons.Default.MoreHoriz, contentDescription = "More") },
                    label = { Text("More") }
                )
            }
        }
    ) { padding ->
        Column(
            modifier = Modifier
                .fillMaxSize()
                .background(AgroCanvas)
                .padding(padding)
                .padding(horizontal = 14.dp, vertical = 10.dp)
        ) {
            if (isSyncing) {
                LinearProgressIndicator(
                    modifier = Modifier.fillMaxWidth().padding(bottom = 6.dp)
                )
            }
            when (selectedTab) {
                0 -> HomeOverviewTab(
                    kpis = kpis,
                    chart7d = chart7d,
                    rates = rates,
                    works = works,
                    onQuickNavigate = { selectedTab = it }
                )

                1 -> WorkAndHistoryTab(
                    customers = customers,
                    rates = rates,
                    works = works,
                    minServiceFee = feeReferral.minServiceFee,
                    referralPartners = referralPartners,
                    onSaveWork = { editId, payload, inlineCust ->
                        scope.launch {
                            if (editId == null && syncMode == SyncMode.OFFLINE_QUEUE) {
                                if (inlineCust != null) {
                                    sweetAlert = SweetAlertData(
                                        SweetAlertType.WARNING,
                                        "Offline Queue Mode",
                                        "Select an existing customer when in Offline Queue mode."
                                    )
                                    return@launch
                                }
                                enqueueOffline("work_create", payload)
                                return@launch
                            }

                            loaderMessage = "Saving work record..."
                            try {
                                var resolvedPayload = payload
                                if (editId == null && inlineCust != null) {
                                    val cRes = apiClient.createCustomer(inlineCust.first, inlineCust.second, inlineCust.third)
                                    val newId = cRes.getOrElse {
                                        showError("Customer Failed", it.message ?: "Could not create inline customer.")
                                        return@launch
                                    }
                                    resolvedPayload = JSONObject(payload.toString()).apply { put("customer_id", newId) }
                                }

                                val res = if (editId == null) {
                                    apiClient.createWork(resolvedPayload).map { "New daily work record saved." }
                                } else {
                                    apiClient.updateWork(editId, resolvedPayload).map { "Work record updated cleanly." }
                                }
                                res.onSuccess { msg ->
                                    showSuccess("Saved!", msg)
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }.onFailure { err ->
                                    if (editId == null && inlineCust == null) {
                                        enqueueOffline("work_create", resolvedPayload)
                                    } else {
                                        showError("Save Failed", err.message ?: "Could not save work record.")
                                    }
                                }
                            } finally {
                                loaderMessage = null
                            }
                        }
                    },
                    onDeleteWork = { workId ->
                        scope.launch {
                            loaderMessage = "Deleting work record..."
                            try {
                                apiClient.deleteWork(workId)
                                    .onSuccess {
                                        showSuccess("Deleted!", "Work record deleted and customer Hisab updated.")
                                        refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                    }
                                    .onFailure { showError("Delete Failed", it.message ?: "Delete failed.") }
                            } finally {
                                loaderMessage = null
                            }
                        }
                    },
                    onRequestQrForWork = { work ->
                        val cust = customers.firstOrNull { it.id == work.customerId }
                            ?: CustomerItem(work.customerId, work.customerName, work.customerPhone, "", "", 0.0, 0.0, work.dueAmount, 0.0)
                        createQrTarget = Triple(cust, work.dueAmount, work.id)
                    }
                )

                2 -> CustomersTab(
                    customers = customers,
                    apiClient = apiClient,
                    onCreateCustomer = { name, phone, village, notes ->
                        scope.launch {
                            val payload = JSONObject().apply {
                                put("name", name)
                                put("phone", phone)
                                put("village", village)
                                put("notes", notes)
                            }
                            if (syncMode == SyncMode.OFFLINE_QUEUE) {
                                enqueueOffline("customer_create", payload)
                                return@launch
                            }
                            apiClient.createCustomer(name, phone, village, notes)
                                .onSuccess {
                                    showSuccess("Customer Added", "$name added to workspace.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { enqueueOffline("customer_create", payload) }
                        }
                    },
                    onUpdateCustomer = { id, name, phone, village, notes ->
                        scope.launch {
                            apiClient.updateCustomer(id, name, phone, village, notes)
                                .onSuccess {
                                    showSuccess("Updated!", "Customer details updated.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Update Failed", it.message ?: "Update failed.") }
                        }
                    },
                    onDeleteCustomer = { id ->
                        scope.launch {
                            apiClient.deleteCustomer(id)
                                .onSuccess { archived ->
                                    showSuccess(
                                        if (archived) "Archived!" else "Deleted!",
                                        if (archived) "Customer archived safely (work records exist)." else "Customer deleted."
                                    )
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Delete Failed", it.message ?: "Delete failed.") }
                        }
                    },
                    onSettleDue = { settleTarget = it },
                    onCreateQr = { createQrTarget = Triple(it, it.dueAmount, null) }
                )

                3 -> AccountsTab(
                    customers = customers,
                    payments = payments,
                    advances = advances,
                    paymentLinks = paymentLinks,
                    onRecordPayment = { cid, date, amt, mode, note ->
                        scope.launch {
                            val payload = JSONObject().apply {
                                put("customer_id", cid)
                                put("payment_date", date)
                                put("amount", amt)
                                put("payment_mode", mode)
                                put("note", note)
                            }
                            if (syncMode == SyncMode.OFFLINE_QUEUE) {
                                enqueueOffline("payment_record", payload)
                                return@launch
                            }
                            apiClient.recordPayment(cid, date, amt, mode, note)
                                .onSuccess {
                                    showSuccess("Payment Recorded", "${formatInr(amt)} payment saved.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { enqueueOffline("payment_record", payload) }
                        }
                    },
                    onUpdatePayment = { id, cid, date, amt, mode, note ->
                        scope.launch {
                            apiClient.updatePayment(id, cid, date, amt, mode, note)
                                .onSuccess {
                                    showSuccess("Updated!", "Payment record updated.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Update Failed", it.message ?: "Update failed.") }
                        }
                    },
                    onDeletePayment = { id ->
                        scope.launch {
                            apiClient.deletePayment(id)
                                .onSuccess {
                                    showSuccess("Deleted!", "Payment record deleted.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Delete Failed", it.message ?: "Delete failed.") }
                        }
                    },
                    onRecordAdvance = { cid, date, amt, note ->
                        scope.launch {
                            val payload = JSONObject().apply {
                                put("customer_id", cid)
                                put("advance_date", date)
                                put("amount", amt)
                                put("note", note)
                            }
                            if (syncMode == SyncMode.OFFLINE_QUEUE) {
                                enqueueOffline("advance_record", payload)
                                return@launch
                            }
                            apiClient.recordAdvance(cid, date, amt, note)
                                .onSuccess {
                                    showSuccess("Advance Recorded", "${formatInr(amt)} recorded in separate advance ledger.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { enqueueOffline("advance_record", payload) }
                        }
                    },
                    onUpdateAdvance = { id, cid, date, amt, note ->
                        scope.launch {
                            apiClient.updateAdvance(id, cid, date, amt, note)
                                .onSuccess {
                                    showSuccess("Updated!", "Advance record updated.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Update Failed", it.message ?: "Update failed.") }
                        }
                    },
                    onDeleteAdvance = { id ->
                        scope.launch {
                            apiClient.deleteAdvance(id)
                                .onSuccess {
                                    showSuccess("Deleted!", "Advance record deleted.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Delete Failed", it.message ?: "Delete failed.") }
                        }
                    },
                    onAdjustAdvance = { cid, amt, date ->
                        scope.launch {
                            apiClient.adjustAdvance(cid, amt, date)
                                .onSuccess { adj ->
                                    showSuccess("Advance Adjusted", "Adjusted ${formatInr(adj)} from Advance into Due.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Adjust Failed", it.message ?: "Adjust failed.") }
                        }
                    },
                    onOpenDirectSettle = { settleTarget = it },
                    onOpenCreateQr = { c ->
                        val amt = if (c.dueAmount > 0.0) c.dueAmount else 500.0
                        createQrTarget = Triple(c, amt, null)
                    },
                    onViewPaymentLink = { viewingLink = it },
                    onMarkLinkPaid = { linkId ->
                        sweetAlert = SweetAlertData(
                            type = SweetAlertType.QUESTION,
                            title = "Mark UPI Payment Paid?",
                            message = "Confirm that payment has been received for this UPI link?",
                            confirmText = "Yes, Mark Paid",
                            cancelText = "Cancel",
                            onConfirm = {
                                scope.launch {
                                    apiClient.markPaymentLinkPaid(linkId, todayIsoDate())
                                        .onSuccess {
                                            showSuccess("Payment Recorded!", "UPI payment marked paid and customer Hisab updated.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Action Failed", it.message ?: "Failed.") }
                                }
                            }
                        )
                    },
                    onCancelLink = { linkId ->
                        sweetAlert = SweetAlertData(
                            type = SweetAlertType.WARNING,
                            title = "Cancel Payment Link?",
                            message = "This payment link will be marked cancelled.",
                            confirmText = "Yes, Cancel Link",
                            cancelText = "Keep Active",
                            confirmColor = Color(0xFFDC2626),
                            onConfirm = {
                                scope.launch {
                                    apiClient.cancelPaymentLink(linkId)
                                        .onSuccess {
                                            showSuccess("Cancelled!", "Payment link cancelled.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Cancel Failed", it.message ?: "Failed.") }
                                }
                            }
                        )
                    }
                )

                4 -> Column(modifier = Modifier.fillMaxSize(), verticalArrangement = Arrangement.spacedBy(8.dp)) {
                    Row(
                        modifier = Modifier.fillMaxWidth().horizontalScroll(rememberScrollState()),
                        horizontalArrangement = Arrangement.spacedBy(6.dp)
                    ) {
                        listOf("Expenses", "Rates & Products", "Referrals & Fees", "Reports", "Settings").forEachIndexed { idx, label ->
                            FilterChip(
                                selected = moreSubTab == idx,
                                onClick = { moreSubTab = idx },
                                label = { Text(label) }
                            )
                        }
                    }
                    when (moreSubTab) {
                        0 -> ExpensesTab(
                            expenses = expenses,
                            onCreateExpense = { date, cat, title, amt, note ->
                                scope.launch {
                                    val payload = JSONObject().apply {
                                        put("expense_date", date)
                                        put("category", cat)
                                        put("title", title)
                                        put("amount", amt)
                                        put("note", note)
                                    }
                                    if (syncMode == SyncMode.OFFLINE_QUEUE) {
                                        enqueueOffline("expense_create", payload)
                                        return@launch
                                    }
                                    apiClient.createExpense(date, cat, title, amt, note)
                                        .onSuccess {
                                            showSuccess("Expense Saved", "$title (${formatInr(amt)}) saved.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { enqueueOffline("expense_create", payload) }
                                }
                            },
                            onUpdateExpense = { id, date, cat, title, amt, note ->
                                scope.launch {
                                    apiClient.updateExpense(id, date, cat, title, amt, note)
                                        .onSuccess {
                                            showSuccess("Updated!", "Expense record updated.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Update Failed", it.message ?: "Update failed.") }
                                }
                            },
                            onDeleteExpense = { id ->
                                scope.launch {
                                    apiClient.deleteExpense(id)
                                        .onSuccess {
                                            showSuccess("Deleted!", "Expense record deleted.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Delete Failed", it.message ?: "Delete failed.") }
                                }
                            }
                        )

                        1 -> RatesAndServicesTab(
                            workTypes = workTypes,
                            rates = rates,
                            onSeedPresets = {
                                scope.launch {
                                    apiClient.seedRatePresets()
                                        .onSuccess { added ->
                                            showSuccess(
                                                "Presets Ready",
                                                if (added > 0) "Loaded $added Trolley, Product, Hourly & Custom presets." else "All presets already exist."
                                            )
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Preset Load Failed", it.message ?: "Failed to load presets.") }
                                }
                            },
                            onCreateWorkType = { name, cat, desc ->
                                scope.launch {
                                    apiClient.createWorkType(name, cat, desc)
                                        .onSuccess {
                                            showSuccess("Group Added", "$name added.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Add Group Failed", it.message ?: "Add group failed.") }
                                }
                            },
                            onUpdateWorkType = { id, name, cat, desc, active ->
                                scope.launch {
                                    apiClient.updateWorkType(id, name, cat, desc, active)
                                        .onSuccess {
                                            showSuccess("Updated!", "Service group updated.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Update Failed", it.message ?: "Update group failed.") }
                                }
                            },
                            onDeleteWorkType = { id ->
                                scope.launch {
                                    apiClient.deleteWorkType(id)
                                        .onSuccess { archived ->
                                            showSuccess(
                                                if (archived) "Archived!" else "Deleted!",
                                                if (archived) "Service group archived." else "Service group deleted."
                                            )
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Delete Failed", it.message ?: "Delete group failed.") }
                                }
                            },
                            onCreateRate = { wtId, op, unit, rate ->
                                scope.launch {
                                    apiClient.createWorkRate(wtId, op, unit, rate)
                                        .onSuccess {
                                            showSuccess("Rate Saved", "$op (${formatInr(rate)}/$unit) added.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Save Failed", it.message ?: "Add rate failed.") }
                                }
                            },
                            onUpdateRate = { id, op, unit, rate, active ->
                                scope.launch {
                                    apiClient.updateWorkRate(id, op, unit, rate, active)
                                        .onSuccess {
                                            showSuccess("Updated!", "Rate updated cleanly.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Update Failed", it.message ?: "Update rate failed.") }
                                }
                            },
                            onDeleteRate = { id ->
                                scope.launch {
                                    apiClient.deleteWorkRate(id)
                                        .onSuccess {
                                            showSuccess("Deleted!", "Rate deleted.")
                                            refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                        }
                                        .onFailure { showError("Delete Failed", it.message ?: "Delete rate failed.") }
                                }
                            }
                        )

                        2 -> ReferralsTab(
                            partners = referralPartners,
                            commissions = referralCommissions,
                            feeSettings = feeReferral,
                            appRelease = appRelease,
                            customers = customers,
                            apiClient = apiClient,
                            onAlert = { sweetAlert = it },
                            onSuccessRefresh = { msg ->
                                showSuccess("Saved!", msg)
                                refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                            }
                        )

                        3 -> ReportsTab(
                            apiClient = apiClient,
                            onAlert = { sweetAlert = it }
                        )

                        4 -> SettingsTab(
                            initialBundle = settingsBundle,
                            initialBusiness = businessProfile,
                            syncMode = syncMode,
                            pendingSyncCount = pendingCount,
                            apiClient = apiClient,
                            onChangeSyncMode = { mode ->
                                syncMode = mode
                                sessionStore.saveSyncMode(mode)
                                showInfo("Sync Mode Updated", mode.label)
                            },
                            onSyncNow = { refreshFromServer(showSyncSuccess = true, showFailureAlert = true) },
                            onRefreshSettings = { settingsBundle = it },
                            onAlert = { sweetAlert = it },
                            onSuccessRefresh = { msg ->
                                showSuccess("Saved!", msg)
                                refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                            }
                        )
                    }
                }
            }
        }
    }

    settleTarget?.let { customer ->
        DirectSettleDialog(
            customer = customer,
            onDismiss = { settleTarget = null },
            onSettle = { date, mode, useAdv, amt, note ->
                scope.launch {
                    val payload = JSONObject().apply {
                        put("customer_id", customer.id)
                        put("payment_date", date)
                        put("payment_mode", mode)
                        put("use_advance", useAdv)
                        if (amt != null) put("settle_amount", amt)
                        put("note", note)
                    }
                    if (syncMode == SyncMode.OFFLINE_QUEUE) {
                        enqueueOffline("settle_due", payload)
                        settleTarget = null
                        return@launch
                    }
                    loaderMessage = "Settling account..."
                    try {
                        apiClient.settleCustomerDue(customer.id, date, mode, useAdv, amt, note)
                            .onSuccess { settled ->
                                settleTarget = null
                                showSuccess("Hisab Settled!", "Settled ${formatInr(settled)} for ${customer.name}.")
                                refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                            }
                            .onFailure {
                                settleTarget = null
                                enqueueOffline("settle_due", payload)
                            }
                    } finally {
                        loaderMessage = null
                    }
                }
            }
        )
    }

    createQrTarget?.let { (customer, amt, workId) ->
        CreatePaymentLinkDialog(
            customer = customer,
            defaultUpiId = settingsBundle.upiId,
            defaultPayeeName = settingsBundle.upiPayeeName.ifBlank { businessProfile.name },
            initialAmount = amt,
            workRecordId = workId,
            onDismiss = { createQrTarget = null },
            onCreate = { cid, wid, linkAmt, upi, payee, note, saveUpi ->
                scope.launch {
                    loaderMessage = "Generating Payment Link & QR..."
                    try {
                        apiClient.createPaymentLink(cid, wid, linkAmt, upi, payee, note, saveUpi)
                            .onSuccess { created ->
                                createQrTarget = null
                                viewingLink = created
                                refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                            }
                            .onFailure { showError("QR Link Failed", it.message ?: "Could not create payment link.") }
                    } finally {
                        loaderMessage = null
                    }
                }
            }
        )
    }

    viewingLink?.let { link ->
        PaymentLinkQrDialog(
            link = link,
            onAlert = { sweetAlert = it },
            onDismiss = { viewingLink = null },
            onMarkPaid = { linkId ->
                sweetAlert = SweetAlertData(
                    type = SweetAlertType.QUESTION,
                    title = "Mark UPI Payment Paid?",
                    message = "Confirm ${formatInr(link.amount)} received via UPI?",
                    confirmText = "Yes, Mark Paid",
                    cancelText = "Cancel",
                    onConfirm = {
                        scope.launch {
                            apiClient.markPaymentLinkPaid(linkId, todayIsoDate())
                                .onSuccess {
                                    viewingLink = null
                                    showSuccess("Payment Recorded!", "UPI payment marked as Paid.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Failed", it.message ?: "Could not mark paid.") }
                        }
                    }
                )
            },
            onCancelLink = { linkId ->
                sweetAlert = SweetAlertData(
                    type = SweetAlertType.WARNING,
                    title = "Cancel Payment Link?",
                    message = "Cancel this UPI payment request?",
                    confirmText = "Yes, Cancel",
                    cancelText = "Keep Active",
                    confirmColor = Color(0xFFDC2626),
                    onConfirm = {
                        scope.launch {
                            apiClient.cancelPaymentLink(linkId)
                                .onSuccess {
                                    viewingLink = null
                                    showSuccess("Cancelled!", "Payment link cancelled.")
                                    refreshFromServer(showSyncSuccess = false, showFailureAlert = false)
                                }
                                .onFailure { showError("Failed", it.message ?: "Cancel failed.") }
                        }
                    }
                )
            }
        )
    }

    sweetAlert?.let { alert ->
        AgroSweetAlertDialog(data = alert, onDismiss = { sweetAlert = null })
    }

    AgroLoaderDialog(
        visible = loaderMessage != null,
        message = loaderMessage ?: "Loading..."
    )
}
