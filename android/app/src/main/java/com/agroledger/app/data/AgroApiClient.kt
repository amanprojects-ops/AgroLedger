package com.agroledger.app.data

import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.DashboardKpis
import com.agroledger.app.model.OfflineOperation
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
    val works: List<WorkRecordItem>
)

class AgroApiClient {

    suspend fun login(
        baseUrl: String,
        businessCode: String,
        phone: String,
        password: String
    ): Result<AuthSession> = withContext(Dispatchers.IO) {
        runCatching {
            val cleanBase = baseUrl.trimEnd('/')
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
                        ratePerKatha = r.optDouble("rate_per_katha")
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
                        dueAmount = w.optDouble("due_amount")
                    )
                )
            }
        }

        return SyncSnapshotResult(kpis = kpis, rates = rates, customers = customers, works = works)
    }

    private fun request(method: String, urlStr: String, bearerToken: String?, body: String?): JSONObject {
        val conn = (URL(urlStr).openConnection() as HttpURLConnection).apply {
            requestMethod = method
            connectTimeout = 10000
            readTimeout = 15000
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
