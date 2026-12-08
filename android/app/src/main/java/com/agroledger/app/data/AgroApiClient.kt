package com.agroledger.app.data

import com.agroledger.app.model.ApiHealthStatus
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.DashboardKpis
import com.agroledger.app.model.ExpenseItem
import com.agroledger.app.model.OfflineOperation
import com.agroledger.app.model.PaymentLinkItem
import com.agroledger.app.model.ReportSummary
import com.agroledger.app.model.WorkRateItem
import com.agroledger.app.model.WorkRecordItem
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.BufferedReader
import java.io.InputStreamReader
import java.io.OutputStreamWriter
import java.net.HttpURLConnection
import java.net.URL

data class SyncSnapshotResult(
    val kpis: DashboardKpis,
    val rates: List<WorkRateItem>,
    val customers: List<CustomerItem>,
    val works: List<WorkRecordItem>,
    val expenses: List<ExpenseItem>,
    val upiId: String = "",
    val upiPayeeName: String = ""
)

class AgroApiClient {

    suspend fun checkHealth(baseUrl: String): Result<ApiHealthStatus> = withContext(Dispatchers.IO) {
        runCatching {
            val cleanBase = baseUrl.trim().trimEnd('/')
            val json = request("GET", "$cleanBase/health.php", null, null)
            if (json.optString("status") != "ok") {
                error("Server returned invalid health payload")
            }
            val db = json.optJSONObject("database") ?: JSONObject()
            ApiHealthStatus(
                version = json.optString("version", "v0.7.1"),
                dbConnected = db.optBoolean("connected", false),
                databaseName = db.optString("database", "agroledger")
            )
        }
    }

    suspend fun login(
        baseUrl: String,
        businessCode: String,
        phone: String,
        password: String
    ): Result<AuthSession> = withContext(Dispatchers.IO) {
        runCatching {
            val cleanBase = baseUrl.trim().trimEnd('/')
            val body = JSONObject().apply {
                put("business_code", businessCode.trim().uppercase())
                put("phone", phone.trim())
                put("password", password)
                put("device_name", "android-app")
            }
            val json = request("POST", "$cleanBase/auth/login.php", null, body.toString())
            if (json.optString("status") != "ok") {
                error(json.optString("message", "Login failed"))
            }
            val user = json.getJSONObject("user")
            AuthSession(
                accessToken = json.getString("access_token"),
                baseUrl = cleanBase,
                userName = user.optString("name"),
                role = user.optString("role"),
                businessCode = user.optString("business_code"),
                businessName = user.optString("business_name")
            )
        }
    }

    suspend fun logout(session: AuthSession): Result<Unit> = withContext(Dispatchers.IO) {
        runCatching {
            request("POST", "${session.baseUrl}/auth/logout.php", session.accessToken, "{}")
            Unit
        }
    }

    suspend fun pullSync(session: AuthSession): Result<SyncSnapshotResult> = withContext(Dispatchers.IO) {
        runCatching {
            val json = request("GET", "${session.baseUrl}/sync.php", session.accessToken, null)
            parseSnapshot(json.getJSONObject("snapshot"))
        }
    }

    suspend fun pushSyncBatch(
        session: AuthSession,
        operations: List<OfflineOperation>
    ): Result<Pair<Int, SyncSnapshotResult>> = withContext(Dispatchers.IO) {
        runCatching {
            val arr = JSONArray()
            operations.forEach { op ->
                arr.put(JSONObject().apply {
                    put("client_ref", op.clientRef)
                    put("action", op.action)
                    put("payload", JSONObject(op.payloadJson))
                })
            }
            val body = JSONObject().apply { put("operations", arr) }
            val json = request("POST", "${session.baseUrl}/sync.php", session.accessToken, body.toString())
            val applied = json.optInt("applied", 0)
            val snapshot = parseSnapshot(json.getJSONObject("snapshot"))
            applied to snapshot
        }
    }

    suspend fun createCustomer(
        session: AuthSession,
        name: String,
        phone: String,
        village: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        runCatching {
            val body = JSONObject().apply {
                put("name", name.trim())
                put("phone", phone.trim())
                put("village", village.trim())
            }
            val json = request("POST", "${session.baseUrl}/customers.php", session.accessToken, body.toString())
            json.optInt("id", 0)
        }
    }

    suspend fun createWork(session: AuthSession, payload: JSONObject): Result<Int> = withContext(Dispatchers.IO) {
        runCatching {
            val json = request("POST", "${session.baseUrl}/works.php", session.accessToken, payload.toString())
            json.optInt("id", 0)
        }
    }

    suspend fun createExpense(
        session: AuthSession,
        date: String,
        category: String,
        title: String,
        amount: Double,
        note: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        runCatching {
            val body = JSONObject().apply {
                put("expense_date", date)
                put("category", category)
                put("title", title.trim())
                put("amount", amount)
                put("note", note.trim())
            }
            val json = request("POST", "${session.baseUrl}/expenses.php", session.accessToken, body.toString())
            json.optInt("id", 0)
        }
    }

    suspend fun recordPaymentOrAdvance(
        session: AuthSession,
        type: String,
        customerId: Int,
        date: String,
        amount: Double,
        mode: String,
        note: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        runCatching {
            val body = JSONObject().apply {
                put("type", type)
                put("customer_id", customerId)
                if (type == "advance") {
                    put("advance_date", date)
                } else {
                    put("payment_date", date)
                    put("payment_mode", mode)
                }
                put("amount", amount)
                put("note", note.trim())
            }
            val json = request("POST", "${session.baseUrl}/payments.php", session.accessToken, body.toString())
            json.optInt("id", 0)
        }
    }

    suspend fun settleCustomerDue(
        session: AuthSession,
        customerId: Int,
        date: String,
        mode: String,
        useAdvance: Boolean,
        note: String
    ): Result<Double> = withContext(Dispatchers.IO) {
        runCatching {
            val body = JSONObject().apply {
                put("type", "settle_due")
                put("customer_id", customerId)
                put("payment_date", date)
                put("payment_mode", mode)
                put("use_advance", useAdvance)
                put("note", note.trim())
            }
            val json = request("POST", "${session.baseUrl}/payments.php", session.accessToken, body.toString())
            json.optDouble("settled_amount", 0.0)
        }
    }

    suspend fun createPaymentLink(
        session: AuthSession,
        customerId: Int,
        amount: Double,
        upiId: String,
        payeeName: String,
        note: String,
        saveUpiToSettings: Boolean
    ): Result<PaymentLinkItem> = withContext(Dispatchers.IO) {
        runCatching {
            val body = JSONObject().apply {
                put("action", "create")
                put("customer_id", customerId)
                put("amount", amount)
                put("upi_id", upiId.trim())
                put("payee_name", payeeName.trim())
                put("note", note.trim())
                put("save_upi_to_settings", saveUpiToSettings)
            }
            val json = request("POST", "${session.baseUrl}/payment_links.php", session.accessToken, body.toString())
            val l = json.getJSONObject("link")
            PaymentLinkItem(
                id = l.optInt("id"),
                customerName = l.optString("customer_name"),
                amount = l.optDouble("amount"),
                upiId = l.optString("upi_id"),
                note = l.optString("note"),
                upiUri = l.optString("upi_uri"),
                payUrl = l.optString("pay_url"),
                whatsappUrl = l.optString("whatsapp_url"),
                status = l.optString("status", "active")
            )
        }
    }

    suspend fun fetchReportSummary(
        session: AuthSession,
        dateFrom: String,
        dateTo: String
    ): Result<ReportSummary> = withContext(Dispatchers.IO) {
        runCatching {
            val url = "${session.baseUrl}/reports.php?date_from=$dateFrom&date_to=$dateTo"
            val json = request("GET", url, session.accessToken, null)
            val s = json.optJSONObject("summary") ?: JSONObject()
            ReportSummary(
                totalWorkAmount = s.optDouble("total_work_amount", 0.0),
                totalKatha = s.optDouble("total_katha", 0.0),
                workCount = s.optInt("work_count", 0),
                totalCollected = s.optDouble("total_collected", 0.0),
                totalExpense = s.optDouble("total_expense", 0.0),
                netProfit = s.optDouble("net_profit", 0.0)
            )
        }
    }

    private fun parseSnapshot(snap: JSONObject): SyncSnapshotResult {
        val kpiObj = snap.optJSONObject("kpis") ?: JSONObject()
        val kpis = DashboardKpis(
            todayWork = kpiObj.optDouble("today_work", 0.0),
            todayKatha = kpiObj.optDouble("today_katha", 0.0),
            todayCount = kpiObj.optInt("today_count", 0),
            todayExpense = kpiObj.optDouble("today_expense", 0.0),
            totalDue = kpiObj.optDouble("total_due", 0.0),
            dueCustomers = kpiObj.optInt("due_customers", 0),
            advanceBalance = kpiObj.optDouble("advance_balance", 0.0)
        )

        val ratesArr = snap.optJSONArray("rates") ?: JSONArray()
        val rates = buildList {
            for (i in 0 until ratesArr.length()) {
                val r = ratesArr.getJSONObject(i)
                add(
                    WorkRateItem(
                        id = r.optInt("id"),
                        machine = r.optString("machine"),
                        workType = r.optString("work_type"),
                        ratePerKatha = r.optDouble("rate_per_katha"),
                        category = r.optString("category", "land"),
                        unitLabel = r.optString("unit_label", "कट्ठा")
                    )
                )
            }
        }

        val custArr = snap.optJSONArray("customers") ?: JSONArray()
        val customers = buildList {
            for (i in 0 until custArr.length()) {
                val c = custArr.getJSONObject(i)
                add(
                    CustomerItem(
                        id = c.optInt("id"),
                        name = c.optString("name"),
                        phone = c.optString("phone"),
                        village = c.optString("village"),
                        totalWork = c.optDouble("total_work"),
                        totalPaid = c.optDouble("total_paid"),
                        dueAmount = c.optDouble("due_amount"),
                        advanceBalance = c.optDouble("advance_balance")
                    )
                )
            }
        }

        val workArr = snap.optJSONArray("works") ?: JSONArray()
        val works = buildList {
            for (i in 0 until workArr.length()) {
                val w = workArr.getJSONObject(i)
                add(
                    WorkRecordItem(
                        id = w.optInt("id"),
                        workDate = w.optString("work_date"),
                        customerName = w.optString("customer_name"),
                        workSummary = w.optString("work_summary"),
                        totalKatha = w.optDouble("total_katha"),
                        expectedAmount = w.optDouble("expected_amount"),
                        paidAmount = w.optDouble("paid_amount"),
                        dueAmount = w.optDouble("due_amount"),
                        workCategory = w.optString("work_category", "land"),
                        quantity = w.optDouble("quantity", 0.0),
                        unitLabel = w.optString("unit_label", "कट्ठा")
                    )
                )
            }
        }

        val expArr = snap.optJSONArray("expenses") ?: JSONArray()
        val expenses = buildList {
            for (i in 0 until expArr.length()) {
                val e = expArr.getJSONObject(i)
                add(
                    ExpenseItem(
                        id = e.optInt("id"),
                        expenseDate = e.optString("expense_date"),
                        category = e.optString("category"),
                        title = e.optString("title"),
                        amount = e.optDouble("amount"),
                        note = e.optString("note")
                    )
                )
            }
        }

        val settingsObj = snap.optJSONObject("settings") ?: JSONObject()

        return SyncSnapshotResult(
            kpis = kpis,
            rates = rates,
            customers = customers,
            works = works,
            expenses = expenses,
            upiId = settingsObj.optString("upi_id", ""),
            upiPayeeName = settingsObj.optString("upi_payee_name", "")
        )
    }

    private fun request(method: String, urlStr: String, bearerToken: String?, body: String?): JSONObject {
        val conn = (URL(urlStr).openConnection() as HttpURLConnection).apply {
            requestMethod = method
            connectTimeout = 8000
            readTimeout = 12000
            setRequestProperty("Accept", "application/json")
            if (!bearerToken.isNullOrBlank()) {
                setRequestProperty("Authorization", "Bearer $bearerToken")
            }
            if (body != null) {
                doOutput = true
                setRequestProperty("Content-Type", "application/json; charset=UTF-8")
            }
        }

        if (body != null) {
            OutputStreamWriter(conn.outputStream, Charsets.UTF_8).use { it.write(body) }
        }

        val code = conn.responseCode
        val stream = if (code in 200..299) conn.inputStream else conn.errorStream
        val text = stream?.use { BufferedReader(InputStreamReader(it, Charsets.UTF_8)).readText() } ?: "{}"
        val json = JSONObject(text)
        if (code !in 200..299) {
            error(json.optString("message", "HTTP $code"))
        }
        return json
    }
}
