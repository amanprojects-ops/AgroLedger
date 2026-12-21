package com.agroledger.app.data

import com.agroledger.app.config.ApiConfig
import com.agroledger.app.model.AdvanceItem
import com.agroledger.app.model.AppReleaseInfo
import com.agroledger.app.model.AuthSession
import com.agroledger.app.model.BusinessProfile
import com.agroledger.app.model.Chart7DaySeries
import com.agroledger.app.model.CustomerHisabDetail
import com.agroledger.app.model.CustomerItem
import com.agroledger.app.model.DashboardKpis
import com.agroledger.app.model.ExpenseItem
import com.agroledger.app.model.ExpenseSummary
import com.agroledger.app.model.FeeReferralSettings
import com.agroledger.app.model.FullReportBundle
import com.agroledger.app.model.OfflineOperation
import com.agroledger.app.model.PaymentItem
import com.agroledger.app.model.PaymentLinkItem
import com.agroledger.app.model.ReferralBundle
import com.agroledger.app.model.ReferralCommissionItem
import com.agroledger.app.model.ReferralPartnerItem
import com.agroledger.app.model.ReferralSummary
import com.agroledger.app.model.ReportDailyRow
import com.agroledger.app.model.ReportMonthlyRow
import com.agroledger.app.model.ReportSummary
import com.agroledger.app.model.ReportWorkTypeRow
import com.agroledger.app.model.TenantSettingsBundle
import com.agroledger.app.model.WorkRateItem
import com.agroledger.app.model.WorkRecordItem
import com.agroledger.app.model.WorkTypeItem
import kotlinx.coroutines.Dispatchers
import kotlinx.coroutines.withContext
import org.json.JSONArray
import org.json.JSONObject
import java.io.BufferedReader
import java.io.IOException
import java.io.InputStreamReader
import java.io.OutputStreamWriter
import java.net.HttpURLConnection
import java.net.URL
import java.net.URLEncoder
import java.util.concurrent.CountDownLatch
import java.util.concurrent.Executors
import java.util.concurrent.TimeUnit
import java.util.concurrent.atomic.AtomicReference

data class SyncSnapshotResult(
    val business: BusinessProfile,
    val kpis: DashboardKpis,
    val chart7d: Chart7DaySeries,
    val workTypes: List<WorkTypeItem>,
    val rates: List<WorkRateItem>,
    val customers: List<CustomerItem>,
    val works: List<WorkRecordItem>,
    val expenses: List<ExpenseItem>,
    val payments: List<PaymentItem>,
    val advances: List<AdvanceItem>,
    val dueList: List<CustomerItem>,
    val paymentLinks: List<PaymentLinkItem>,
    val upiId: String,
    val upiPayeeName: String,
    val upiMerchantCode: String,
    val upiIncludeTr: Boolean,
    val bighaToKatha: String,
    val kathaToDhur: String,
    val kathaToDecimal: String,
    val feeReferral: FeeReferralSettings = FeeReferralSettings(),
    val referralPartners: List<ReferralPartnerItem> = emptyList(),
    val referralCommissions: List<ReferralCommissionItem> = emptyList(),
    val appRelease: AppReleaseInfo = AppReleaseInfo()
)

/**
 * Centralized REST API client using the single common ApiConfig and encrypted SessionStore.
 * Never returns API URLs, hosts, IPs, or secret tokens in exceptions or models.
 */
class AgroApiClient(private val sessionStore: SessionStore) {

    suspend fun login(
        businessCode: String,
        phone: String,
        password: String
    ): Result<AuthSession> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("business_code", businessCode.trim().uppercase())
                put("phone", phone.trim())
                put("password", password)
                put("device_name", "android-app")
            }
            val json = request("POST", "auth/login.php", body.toString(), requireAuth = false)
            if (json.optString("status") != "ok") {
                throw ApiMessageException(json.optString("message", "Login failed"))
            }
            val user = json.optJSONObject("user") ?: throw ApiMessageException("Invalid server login response.")
            val token = json.optString("access_token", "")
            if (token.isBlank()) {
                throw ApiMessageException("Session token missing from server response.")
            }
            val session = AuthSession(
                userName = user.optString("name"),
                role = user.optString("role"),
                businessCode = user.optString("business_code"),
                businessName = user.optString("business_name")
            )
            sessionStore.saveSession(token, session)
            session
        }
    }

    suspend fun register(
        businessName: String,
        ownerName: String,
        phone: String,
        district: String,
        password: String,
        businessCode: String = "",
        referralCode: String = ""
    ): Result<AuthSession> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("business_name", businessName.trim())
                put("owner_name", ownerName.trim())
                put("phone", phone.trim())
                put("district", district.trim())
                put("password", password)
                if (businessCode.isNotBlank()) {
                    put("business_code", businessCode.trim().uppercase())
                }
                if (referralCode.isNotBlank()) {
                    put("referral_code", referralCode.trim().uppercase())
                }
                put("device_name", "android-app")
            }
            val json = request("POST", "auth/register.php", body.toString(), requireAuth = false)
            if (json.optString("status") != "ok") {
                throw ApiMessageException(json.optString("message", "Registration failed"))
            }
            val user = json.optJSONObject("user") ?: throw ApiMessageException("Invalid registration response.")
            val token = json.optString("access_token", "")
            if (token.isBlank()) {
                throw ApiMessageException("Session token missing from registration response.")
            }
            val session = AuthSession(
                userName = user.optString("name"),
                role = user.optString("role"),
                businessCode = user.optString("business_code"),
                businessName = user.optString("business_name")
            )
            sessionStore.saveSession(token, session)
            session
        }
    }

    suspend fun logout(): Result<Unit> = withContext(Dispatchers.IO) {
        val res = safeRun {
            request("POST", "auth/logout.php", "{}")
            Unit
        }
        sessionStore.clearSession()
        res
    }

    // ---- Sync ----

    suspend fun pullSync(): Result<SyncSnapshotResult> = withContext(Dispatchers.IO) {
        safeRun {
            val json = request("GET", "sync.php")
            val snap = json.optJSONObject("snapshot") ?: throw ApiMessageException("Sync payload unavailable.")
            parseSnapshot(snap)
        }
    }

    suspend fun pushSyncBatch(
        operations: List<OfflineOperation>
    ): Result<Pair<Int, SyncSnapshotResult>> = withContext(Dispatchers.IO) {
        safeRun {
            val arr = JSONArray()
            operations.forEach { op ->
                val payloadObj = runCatching { JSONObject(op.payloadJson) }.getOrElse { JSONObject() }
                arr.put(JSONObject().apply {
                    put("client_ref", op.clientRef)
                    put("action", op.action)
                    put("payload", payloadObj)
                })
            }
            val body = JSONObject().apply { put("operations", arr) }
            val json = request("POST", "sync.php", body.toString())
            val applied = json.optInt("applied", 0)
            val snap = json.optJSONObject("snapshot") ?: throw ApiMessageException("Sync snapshot missing.")
            val snapshot = parseSnapshot(snap)
            applied to snapshot
        }
    }

    // ---- Customers & Hisab CRUD ----

    suspend fun listCustomers(search: String = ""): Result<List<CustomerItem>> = withContext(Dispatchers.IO) {
        safeRun {
            val path = if (search.isNotBlank()) "customers.php?q=${enc(search)}" else "customers.php"
            val json = request("GET", path)
            parseCustomers(json.optJSONArray("customers"))
        }
    }

    suspend fun getCustomerHisab(customerId: Int): Result<CustomerHisabDetail> = withContext(Dispatchers.IO) {
        safeRun {
            val json = request("GET", "customers.php?id=$customerId&include_ledger=1")
            val custObj = json.optJSONObject("customer") ?: throw ApiMessageException("Customer not found.")
            CustomerHisabDetail(
                customer = parseCustomer(custObj),
                works = parseWorks(json.optJSONArray("works")),
                payments = parsePayments(json.optJSONArray("payments")),
                advances = parseAdvances(json.optJSONArray("advances"))
            )
        }
    }

    suspend fun createCustomer(name: String, phone: String, village: String, notes: String = ""): Result<Int> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("name", name.trim())
                    put("phone", phone.trim())
                    put("village", village.trim())
                    put("notes", notes.trim())
                }
                request("POST", "customers.php", body.toString()).optInt("id", 0)
            }
        }

    suspend fun updateCustomer(id: Int, name: String, phone: String, village: String, notes: String = ""): Result<Unit> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("id", id)
                    put("name", name.trim())
                    put("phone", phone.trim())
                    put("village", village.trim())
                    put("notes", notes.trim())
                }
                request("PUT", "customers.php", body.toString())
                Unit
            }
        }

    suspend fun deleteCustomer(id: Int): Result<Boolean> = withContext(Dispatchers.IO) {
        safeRun {
            request("DELETE", "customers.php?id=$id").optBoolean("archived", false)
        }
    }

    // ---- Work Types, Products & Rates CRUD ----

    suspend fun listRates(): Result<Pair<List<WorkTypeItem>, List<WorkRateItem>>> = withContext(Dispatchers.IO) {
        safeRun {
            val json = request("GET", "rates.php")
            parseWorkTypes(json.optJSONArray("work_types")) to parseRates(json.optJSONArray("rates"))
        }
    }

    suspend fun seedRatePresets(): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply { put("action", "seed_presets") }
            request("POST", "rates.php", body.toString()).optInt("added", 0)
        }
    }

    suspend fun createWorkType(machineName: String, category: String, description: String): Result<Int> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("type", "work_type")
                    put("machine_name", machineName.trim())
                    put("category", category)
                    put("description", description.trim())
                }
                request("POST", "rates.php", body.toString()).optInt("id", 0)
            }
        }

    suspend fun updateWorkType(
        id: Int,
        machineName: String,
        category: String,
        description: String,
        isActive: Int = 1
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("type", "work_type")
                put("id", id)
                put("machine_name", machineName.trim())
                put("category", category)
                put("description", description.trim())
                put("is_active", isActive)
            }
            request("PUT", "rates.php", body.toString())
            Unit
        }
    }

    suspend fun deleteWorkType(id: Int): Result<Boolean> = withContext(Dispatchers.IO) {
        safeRun {
            request("DELETE", "rates.php?type=work_type&id=$id").optBoolean("archived", false)
        }
    }

    suspend fun createWorkRate(
        workTypeId: Int,
        operationName: String,
        unitLabel: String,
        ratePerKatha: Double
    ): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("work_type_id", workTypeId)
                put("operation_name", operationName.trim())
                put("unit_label", unitLabel.trim())
                put("rate_per_katha", ratePerKatha)
            }
            request("POST", "rates.php", body.toString()).optInt("id", 0)
        }
    }

    suspend fun updateWorkRate(
        id: Int,
        operationName: String,
        unitLabel: String,
        ratePerKatha: Double,
        isActive: Int = 1
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("id", id)
                put("operation_name", operationName.trim())
                put("unit_label", unitLabel.trim())
                put("rate_per_katha", ratePerKatha)
                put("is_active", isActive)
            }
            request("PUT", "rates.php", body.toString())
            Unit
        }
    }

    suspend fun deleteWorkRate(id: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            request("DELETE", "rates.php?id=$id")
            Unit
        }
    }

    // ---- Daily Work CRUD ----

    suspend fun listWorks(
        customerId: Int = 0,
        category: String = "",
        status: String = "",
        dateFrom: String = "",
        dateTo: String = ""
    ): Result<List<WorkRecordItem>> = withContext(Dispatchers.IO) {
        safeRun {
            val q = buildString {
                append("works.php?")
                if (customerId > 0) append("customer_id=$customerId&")
                if (category.isNotBlank()) append("category=${enc(category)}&")
                if (status.isNotBlank()) append("status=${enc(status)}&")
                if (dateFrom.isNotBlank()) append("date_from=${enc(dateFrom)}&")
                if (dateTo.isNotBlank()) append("date_to=${enc(dateTo)}&")
            }.trimEnd('&', '?')
            val json = request("GET", q)
            parseWorks(json.optJSONArray("works"))
        }
    }

    suspend fun createWork(payload: JSONObject): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            request("POST", "works.php", payload.toString()).optInt("id", 0)
        }
    }

    suspend fun updateWork(id: Int, payload: JSONObject): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject(payload.toString()).apply { put("id", id) }
            request("PUT", "works.php", body.toString())
            Unit
        }
    }

    suspend fun deleteWork(id: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            request("DELETE", "works.php?id=$id")
            Unit
        }
    }

    // ---- Expenses CRUD ----

    suspend fun listExpenses(
        category: String = "",
        dateFrom: String = "",
        dateTo: String = ""
    ): Result<Pair<ExpenseSummary, List<ExpenseItem>>> = withContext(Dispatchers.IO) {
        safeRun {
            val q = buildString {
                append("expenses.php?")
                if (category.isNotBlank()) append("category=${enc(category)}&")
                if (dateFrom.isNotBlank()) append("date_from=${enc(dateFrom)}&")
                if (dateTo.isNotBlank()) append("date_to=${enc(dateTo)}&")
            }.trimEnd('&', '?')
            val json = request("GET", q)
            parseExpenseSummary(json.optJSONObject("summary")) to parseExpenses(json.optJSONArray("expenses"))
        }
    }

    suspend fun createExpense(
        date: String,
        category: String,
        title: String,
        amount: Double,
        note: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("expense_date", date)
                put("category", category)
                put("title", title.trim())
                put("amount", amount)
                put("note", note.trim())
            }
            request("POST", "expenses.php", body.toString()).optInt("id", 0)
        }
    }

    suspend fun updateExpense(
        id: Int,
        date: String,
        category: String,
        title: String,
        amount: Double,
        note: String
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("id", id)
                put("expense_date", date)
                put("category", category)
                put("title", title.trim())
                put("amount", amount)
                put("note", note.trim())
            }
            request("PUT", "expenses.php", body.toString())
            Unit
        }
    }

    suspend fun deleteExpense(id: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            request("DELETE", "expenses.php?id=$id")
            Unit
        }
    }

    // ---- Payments, Advances, Due List & Direct Settle CRUD ----

    suspend fun recordPayment(
        customerId: Int,
        date: String,
        amount: Double,
        mode: String,
        note: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("type", "payment")
                put("customer_id", customerId)
                put("payment_date", date)
                put("amount", amount)
                put("payment_mode", mode)
                put("note", note.trim())
            }
            request("POST", "payments.php", body.toString()).optInt("id", 0)
        }
    }

    suspend fun updatePayment(
        id: Int,
        customerId: Int,
        date: String,
        amount: Double,
        mode: String,
        note: String
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("type", "payment")
                put("id", id)
                put("customer_id", customerId)
                put("payment_date", date)
                put("amount", amount)
                put("payment_mode", mode)
                put("note", note.trim())
            }
            request("PUT", "payments.php", body.toString())
            Unit
        }
    }

    suspend fun deletePayment(id: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            request("DELETE", "payments.php?type=payment&id=$id")
            Unit
        }
    }

    suspend fun recordAdvance(
        customerId: Int,
        date: String,
        amount: Double,
        note: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("type", "advance")
                put("customer_id", customerId)
                put("advance_date", date)
                put("amount", amount)
                put("note", note.trim())
            }
            request("POST", "payments.php", body.toString()).optInt("id", 0)
        }
    }

    suspend fun updateAdvance(
        id: Int,
        customerId: Int,
        date: String,
        amount: Double,
        note: String
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("type", "advance")
                put("id", id)
                put("customer_id", customerId)
                put("advance_date", date)
                put("amount", amount)
                put("note", note.trim())
            }
            request("PUT", "payments.php", body.toString())
            Unit
        }
    }

    suspend fun deleteAdvance(id: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            request("DELETE", "payments.php?type=advance&id=$id")
            Unit
        }
    }

    suspend fun adjustAdvance(customerId: Int, amount: Double, date: String): Result<Double> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("type", "adjust_advance")
                    put("customer_id", customerId)
                    put("amount", amount)
                    put("date", date)
                }
                request("POST", "payments.php", body.toString()).optDouble("adjusted", 0.0)
            }
        }

    suspend fun settleCustomerDue(
        customerId: Int,
        date: String,
        mode: String,
        useAdvance: Boolean,
        settleAmount: Double? = null,
        note: String = ""
    ): Result<Double> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("type", "settle_due")
                put("customer_id", customerId)
                put("payment_date", date)
                put("payment_mode", mode)
                put("use_advance", useAdvance)
                if (settleAmount != null && settleAmount > 0) {
                    put("settle_amount", settleAmount)
                }
                put("note", note.trim())
            }
            request("POST", "payments.php", body.toString()).optDouble("settled_amount", 0.0)
        }
    }

    // ---- UPI Payment Links & QR CRUD ----

    suspend fun createPaymentLink(
        customerId: Int,
        workRecordId: Int? = null,
        amount: Double,
        upiId: String,
        payeeName: String,
        note: String,
        saveUpiToSettings: Boolean
    ): Result<PaymentLinkItem> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "create")
                put("customer_id", customerId)
                if (workRecordId != null && workRecordId > 0) {
                    put("work_record_id", workRecordId)
                }
                put("amount", amount)
                put("upi_id", upiId.trim())
                put("payee_name", payeeName.trim())
                put("note", note.trim())
                put("save_upi_to_settings", saveUpiToSettings)
            }
            val json = request("POST", "payment_links.php", body.toString())
            val linkObj = json.optJSONObject("link") ?: throw ApiMessageException("Payment link could not be generated.")
            parsePaymentLink(linkObj)
        }
    }

    suspend fun markPaymentLinkPaid(linkId: Int, date: String, note: String = ""): Result<Int> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("action", "mark_paid")
                    put("id", linkId)
                    put("payment_date", date)
                    put("note", note.trim())
                }
                request("POST", "payment_links.php", body.toString()).optInt("payment_id", 0)
            }
        }

    suspend fun cancelPaymentLink(linkId: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "cancel")
                put("id", linkId)
            }
            request("POST", "payment_links.php", body.toString())
            Unit
        }
    }

    // ---- Reports ----

    suspend fun fetchReports(dateFrom: String, dateTo: String, year: Int): Result<FullReportBundle> =
        withContext(Dispatchers.IO) {
            safeRun {
                val json = request("GET", "reports.php?date_from=${enc(dateFrom)}&date_to=${enc(dateTo)}&year=$year")
                val s = json.optJSONObject("summary") ?: JSONObject()
                val summary = ReportSummary(
                    totalWorkAmount = s.optDouble("total_work_amount", 0.0),
                    totalKatha = s.optDouble("total_katha", 0.0),
                    workCount = s.optInt("work_count", 0),
                    totalCollected = s.optDouble("total_collected", 0.0),
                    totalExpense = s.optDouble("total_expense", 0.0),
                    netProfit = s.optDouble("net_profit", 0.0),
                    netCashFlow = s.optDouble("net_cash_flow", 0.0)
                )
                val dailyArr = json.optJSONArray("daily") ?: JSONArray()
                val daily = buildList {
                    for (i in 0 until dailyArr.length()) {
                        val d = dailyArr.optJSONObject(i) ?: continue
                        add(
                            ReportDailyRow(
                                date = d.optString("date"),
                                jobs = d.optInt("jobs"),
                                katha = d.optDouble("katha"),
                                workAmount = d.optDouble("work_amount"),
                                collected = d.optDouble("collected"),
                                expense = d.optDouble("expense"),
                                netProfit = d.optDouble("net_profit")
                            )
                        )
                    }
                }
                val monArr = json.optJSONArray("monthly") ?: JSONArray()
                val monthly = buildList {
                    for (i in 0 until monArr.length()) {
                        val m = monArr.optJSONObject(i) ?: continue
                        add(
                            ReportMonthlyRow(
                                month = m.optString("month"),
                                label = m.optString("label"),
                                jobs = m.optInt("jobs"),
                                katha = m.optDouble("katha"),
                                workAmount = m.optDouble("work_amount"),
                                collected = m.optDouble("collected"),
                                expense = m.optDouble("expense"),
                                netProfit = m.optDouble("net_profit")
                            )
                        )
                    }
                }
                val wtArr = json.optJSONArray("work_types") ?: JSONArray()
                val workTypes = buildList {
                    for (i in 0 until wtArr.length()) {
                        val w = wtArr.optJSONObject(i) ?: continue
                        add(
                            ReportWorkTypeRow(
                                workSummary = w.optString("work_summary"),
                                jobs = w.optInt("jobs"),
                                totalKatha = w.optDouble("total_katha"),
                                expectedAmount = w.optDouble("expected_amount"),
                                spotPaid = w.optDouble("spot_paid"),
                                workDue = w.optDouble("work_due")
                            )
                        )
                    }
                }
                FullReportBundle(
                    summary = summary,
                    expenseCategories = parseExpenseSummary(json.optJSONObject("expense_categories")),
                    daily = daily,
                    monthly = monthly,
                    workTypes = workTypes,
                    customerDue = parseCustomers(json.optJSONArray("customer_due"))
                )
            }
        }

    // ---- Settings ----

    suspend fun fetchSettings(): Result<TenantSettingsBundle> = withContext(Dispatchers.IO) {
        safeRun {
            val json = request("GET", "settings.php")
            val b = json.optJSONObject("business") ?: JSONObject()
            val s = json.optJSONObject("settings") ?: JSONObject()
            val feeCfg = parseFeeSettings(s)
            TenantSettingsBundle(
                business = parseBusiness(b),
                upiId = s.optString("upi_id", ""),
                upiPayeeName = s.optString("upi_payee_name", ""),
                upiMerchantCode = s.optString("upi_merchant_code", ""),
                upiIncludeTr = s.optString("upi_include_tr", "0") == "1",
                bighaToKatha = s.optString("land_bigha_to_katha", "20"),
                kathaToDhur = s.optString("land_katha_to_dhur", "20"),
                kathaToDecimal = s.optString("land_katha_to_decimal", "5"),
                feeReferral = feeCfg
            )
        }
    }

    suspend fun fetchAppRelease(): Result<AppReleaseInfo> = withContext(Dispatchers.IO) {
        safeRun {
            val json = request("GET", "app_release.php")
            parseAppRelease(json.optJSONObject("release"), json.optJSONObject("local_candidate"))
        }
    }

    suspend fun publishLocalApk(versionName: String, versionCode: Int, releaseNotes: String): Result<AppReleaseInfo> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("action", "publish_local")
                    put("version_name", versionName.trim())
                    put("version_code", versionCode)
                    put("release_notes", releaseNotes.trim())
                }
                val json = request("POST", "app_release.php", body.toString())
                parseAppRelease(json.optJSONObject("release"), null)
            }
        }

    suspend fun updateFeeReferralSettings(
        minServiceFee: Double,
        minReferralPayout: Double,
        defaultCommissionType: String,
        defaultCommissionValue: Double
    ): Result<FeeReferralSettings> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "update_fees_referral")
                put("min_service_fee", minServiceFee)
                put("min_referral_payout", minReferralPayout)
                put("default_referral_commission_type", defaultCommissionType)
                put("default_referral_commission_value", defaultCommissionValue)
            }
            val json = request("POST", "settings.php", body.toString())
            parseFeeSettings(json.optJSONObject("fee_referral"))
        }
    }

    // ---- Referral Partners & Commissions CRUD ----

    suspend fun fetchReferrals(statusFilter: String = ""): Result<ReferralBundle> = withContext(Dispatchers.IO) {
        safeRun {
            val query = if (statusFilter.isNotBlank()) "referrals.php?status=${enc(statusFilter)}" else "referrals.php"
            val json = request("GET", query)
            val sObj = json.optJSONObject("summary") ?: JSONObject()
            ReferralBundle(
                summary = ReferralSummary(
                    activePartners = sObj.optInt("active_partners", 0),
                    totalPartners = sObj.optInt("total_partners", 0),
                    totalEarned = sObj.optDouble("total_earned", 0.0),
                    totalPaid = sObj.optDouble("total_paid", 0.0),
                    totalPending = sObj.optDouble("total_pending", 0.0),
                    minServiceFee = sObj.optDouble("min_service_fee", 0.0),
                    minReferralPayout = sObj.optDouble("min_referral_payout", 0.0)
                ),
                feeSettings = parseFeeSettings(json.optJSONObject("fee_settings")),
                partners = parseReferralPartners(json.optJSONArray("partners")),
                commissions = parseReferralCommissions(json.optJSONArray("commissions"))
            )
        }
    }

    suspend fun createReferralPartner(
        name: String,
        phone: String,
        code: String,
        type: String,
        rate: Double,
        notes: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "create_partner")
                put("name", name.trim())
                put("phone", phone.trim())
                put("referral_code", code.trim().uppercase())
                put("commission_type", type)
                put("commission_rate", rate)
                put("notes", notes.trim())
            }
            request("POST", "referrals.php", body.toString()).optInt("id", 0)
        }
    }

    suspend fun updateReferralPartner(
        id: Int,
        name: String,
        phone: String,
        code: String,
        type: String,
        rate: Double,
        notes: String,
        isActive: Boolean
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "update_partner")
                put("id", id)
                put("name", name.trim())
                put("phone", phone.trim())
                put("referral_code", code.trim().uppercase())
                put("commission_type", type)
                put("commission_rate", rate)
                put("notes", notes.trim())
                put("is_active", if (isActive) 1 else 0)
            }
            request("POST", "referrals.php", body.toString())
            Unit
        }
    }

    suspend fun deleteReferralPartner(id: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "delete_partner")
                put("id", id)
            }
            request("POST", "referrals.php", body.toString())
            Unit
        }
    }

    suspend fun createReferralCommission(
        partnerId: Int,
        customerId: Int?,
        date: String,
        baseAmount: Double,
        rate: Double,
        amountOverride: Double?,
        note: String
    ): Result<Int> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "create_commission")
                put("partner_id", partnerId)
                if (customerId != null && customerId > 0) put("customer_id", customerId)
                put("commission_date", date)
                put("base_amount", baseAmount)
                put("commission_rate", rate)
                if (amountOverride != null && amountOverride > 0.0) put("commission_amount", amountOverride)
                put("note", note.trim())
            }
            request("POST", "referrals.php", body.toString()).optInt("id", 0)
        }
    }

    suspend fun updateReferralCommission(
        id: Int,
        partnerId: Int,
        date: String,
        baseAmount: Double,
        rate: Double,
        amountOverride: Double?,
        note: String
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "update_commission")
                put("id", id)
                put("partner_id", partnerId)
                put("commission_date", date)
                put("base_amount", baseAmount)
                put("commission_rate", rate)
                if (amountOverride != null && amountOverride > 0.0) put("commission_amount", amountOverride)
                put("note", note.trim())
            }
            request("POST", "referrals.php", body.toString())
            Unit
        }
    }

    suspend fun markReferralCommissionPaid(id: Int, paidDate: String, mode: String, note: String = ""): Result<Unit> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("action", "mark_paid")
                    put("id", id)
                    put("paid_date", paidDate)
                    put("payment_mode", mode)
                    put("note", note.trim())
                }
                request("POST", "referrals.php", body.toString())
                Unit
            }
        }

    suspend fun settleReferralPartner(partnerId: Int, paidDate: String, mode: String, note: String = ""): Result<Unit> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("action", "settle_partner")
                    put("partner_id", partnerId)
                    put("paid_date", paidDate)
                    put("payment_mode", mode)
                    put("note", note.trim())
                }
                request("POST", "referrals.php", body.toString())
                Unit
            }
        }

    suspend fun deleteReferralCommission(id: Int): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "delete_commission")
                put("id", id)
            }
            request("POST", "referrals.php", body.toString())
            Unit
        }
    }

    suspend fun updateBusinessProfile(name: String, ownerName: String, phone: String, district: String): Result<Unit> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("action", "update_profile")
                    put("name", name.trim())
                    put("owner_name", ownerName.trim())
                    put("phone", phone.trim())
                    put("district", district.trim())
                }
                request("POST", "settings.php", body.toString())
                sessionStore.updateBusinessName(name)
                Unit
            }
        }

    suspend fun updateMeasurementUnits(bighaToKatha: String, kathaToDhur: String, kathaToDecimal: String): Result<Unit> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("action", "update_units")
                    put("land_bigha_to_katha", bighaToKatha.toIntOrNull() ?: 20)
                    put("land_katha_to_dhur", kathaToDhur.toIntOrNull() ?: 20)
                    put("land_katha_to_decimal", kathaToDecimal.toDoubleOrNull() ?: 5.0)
                }
                request("POST", "settings.php", body.toString())
                Unit
            }
        }

    suspend fun updateUpiSettings(
        upiId: String,
        payeeName: String,
        merchantCode: String,
        includeTr: Boolean
    ): Result<Unit> = withContext(Dispatchers.IO) {
        safeRun {
            val body = JSONObject().apply {
                put("action", "update_upi")
                put("upi_id", upiId.trim())
                put("upi_payee_name", payeeName.trim())
                put("upi_merchant_code", merchantCode.trim())
                put("upi_include_tr", includeTr)
            }
            request("POST", "settings.php", body.toString())
            Unit
        }
    }

    suspend fun changePassword(currentPassword: String, newPassword: String, confirmPassword: String): Result<Unit> =
        withContext(Dispatchers.IO) {
            safeRun {
                val body = JSONObject().apply {
                    put("action", "change_password")
                    put("current_password", currentPassword)
                    put("new_password", newPassword)
                    put("confirm_password", confirmPassword)
                }
                request("POST", "settings.php", body.toString())
                Unit
            }
        }

    // ---- Snapshot & JSON Parsers ----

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

        val chObj = snap.optJSONObject("chart_7d") ?: JSONObject()
        val lblArr = chObj.optJSONArray("labels") ?: JSONArray()
        val incArr = chObj.optJSONArray("income") ?: JSONArray()
        val expArr = chObj.optJSONArray("expense") ?: JSONArray()
        val chart = Chart7DaySeries(
            labels = List(lblArr.length()) { lblArr.optString(it) },
            income = List(incArr.length()) { incArr.optDouble(it, 0.0) },
            expense = List(expArr.length()) { expArr.optDouble(it, 0.0) }
        )

        val settingsObj = snap.optJSONObject("settings") ?: JSONObject()

        return SyncSnapshotResult(
            business = parseBusiness(snap.optJSONObject("business")),
            kpis = kpis,
            chart7d = chart,
            workTypes = parseWorkTypes(snap.optJSONArray("work_types")),
            rates = parseRates(snap.optJSONArray("rates")),
            customers = parseCustomers(snap.optJSONArray("customers")),
            works = parseWorks(snap.optJSONArray("works")),
            expenses = parseExpenses(snap.optJSONArray("expenses")),
            payments = parsePayments(snap.optJSONArray("payments")),
            advances = parseAdvances(snap.optJSONArray("advances")),
            dueList = parseCustomers(snap.optJSONArray("due_list")),
            paymentLinks = parsePaymentLinks(snap.optJSONArray("payment_links")),
            upiId = settingsObj.optString("upi_id", ""),
            upiPayeeName = settingsObj.optString("upi_payee_name", ""),
            upiMerchantCode = settingsObj.optString("upi_merchant_code", ""),
            upiIncludeTr = settingsObj.optString("upi_include_tr", "0") == "1",
            bighaToKatha = settingsObj.optString("land_bigha_to_katha", "20"),
            kathaToDhur = settingsObj.optString("land_katha_to_dhur", "20"),
            kathaToDecimal = settingsObj.optString("land_katha_to_decimal", "5"),
            feeReferral = parseFeeSettings(snap.optJSONObject("fee_referral") ?: settingsObj),
            referralPartners = parseReferralPartners(snap.optJSONArray("referral_partners")),
            referralCommissions = parseReferralCommissions(snap.optJSONArray("referral_commissions")),
            appRelease = parseAppRelease(snap.optJSONObject("app_release"), null)
        )
    }

    private fun parseFeeSettings(obj: JSONObject?): FeeReferralSettings {
        if (obj == null) return FeeReferralSettings()
        val commType = obj.optString(
            "default_commission_type",
            obj.optString("default_referral_commission_type", "percent")
        )
        val commVal = if (obj.has("default_commission_value")) {
            obj.optDouble("default_commission_value", 5.0)
        } else {
            obj.optString("default_referral_commission_value", "5").toDoubleOrNull() ?: 5.0
        }
        val minFee = if (obj.has("min_service_fee")) {
            obj.optString("min_service_fee", "0").toDoubleOrNull() ?: obj.optDouble("min_service_fee", 0.0)
        } else 0.0
        val minPay = if (obj.has("min_referral_payout")) {
            obj.optString("min_referral_payout", "0").toDoubleOrNull() ?: obj.optDouble("min_referral_payout", 0.0)
        } else 0.0
        return FeeReferralSettings(
            minServiceFee = minFee,
            minReferralPayout = minPay,
            defaultCommissionType = commType,
            defaultCommissionValue = commVal,
            referredByCode = obj.optString("referred_by_code", "")
        )
    }

    private fun parseAppRelease(obj: JSONObject?, localObj: JSONObject?): AppReleaseInfo {
        val rel = obj ?: JSONObject()
        val loc = localObj ?: JSONObject()
        return AppReleaseInfo(
            available = rel.optBoolean("available", false),
            versionName = rel.optString("version_name", ""),
            versionCode = rel.optInt("version_code", 10),
            sizeHuman = rel.optString("size_human", ""),
            sha256 = rel.optString("sha256", ""),
            releaseNotes = rel.optString("release_notes", ""),
            uploadedAt = rel.optString("uploaded_at", ""),
            downloadCount = rel.optInt("download_count", 0),
            publicUrl = rel.optString("public_url", ""),
            downloadUrl = rel.optString("download_url", ""),
            whatsappUrl = rel.optString("whatsapp_url", ""),
            localCandidateAvailable = loc.optBoolean("available", false),
            localCandidateVariant = loc.optString("variant", ""),
            localCandidateSizeHuman = loc.optString("size_human", "")
        )
    }

    private fun parseReferralPartners(arr: JSONArray?): List<ReferralPartnerItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val p = list.optJSONObject(i) ?: continue
                add(
                    ReferralPartnerItem(
                        id = p.optInt("id"),
                        name = p.optString("name"),
                        phone = p.optString("phone"),
                        referralCode = p.optString("referral_code"),
                        commissionType = p.optString("commission_type", "percent"),
                        commissionRate = p.optDouble("commission_rate", 5.0),
                        notes = p.optString("notes"),
                        isActive = p.optInt("is_active", 1),
                        referralCount = p.optInt("referral_count", 0),
                        totalEarned = p.optDouble("total_earned", 0.0),
                        paidAmount = p.optDouble("paid_amount", 0.0),
                        pendingAmount = p.optDouble("pending_amount", 0.0)
                    )
                )
            }
        }
    }

    private fun parseReferralCommissions(arr: JSONArray?): List<ReferralCommissionItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val c = list.optJSONObject(i) ?: continue
                add(
                    ReferralCommissionItem(
                        id = c.optInt("id"),
                        partnerId = c.optInt("partner_id"),
                        partnerName = c.optString("partner_name"),
                        referralCode = c.optString("referral_code"),
                        commissionType = c.optString("commission_type", "percent"),
                        customerId = if (c.isNull("customer_id")) null else c.optInt("customer_id"),
                        customerName = c.optString("customer_name"),
                        commissionDate = c.optString("commission_date"),
                        baseAmount = c.optDouble("base_amount", 0.0),
                        minFeeApplied = c.optDouble("min_fee_applied", 0.0),
                        commissionRate = c.optDouble("commission_rate", 0.0),
                        commissionAmount = c.optDouble("commission_amount", 0.0),
                        status = c.optString("status", "pending"),
                        paidDate = c.optString("paid_date"),
                        paymentMode = c.optString("payment_mode"),
                        note = c.optString("note")
                    )
                )
            }
        }
    }

    private fun parseBusiness(b: JSONObject?): BusinessProfile {
        if (b == null) return BusinessProfile()
        return BusinessProfile(
            id = b.optInt("id"),
            businessCode = b.optString("business_code"),
            name = b.optString("name"),
            ownerName = b.optString("owner_name"),
            phone = b.optString("phone"),
            district = b.optString("district", "Saharsa, Bihar"),
            planTier = b.optString("plan_tier", "starter")
        )
    }

    private fun parseWorkTypes(arr: JSONArray?): List<WorkTypeItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val wt = list.optJSONObject(i) ?: continue
                add(
                    WorkTypeItem(
                        id = wt.optInt("id"),
                        machineName = wt.optString("machine_name"),
                        category = wt.optString("category", "land"),
                        description = wt.optString("description"),
                        isActive = wt.optInt("is_active", 1)
                    )
                )
            }
        }
    }

    private fun parseRates(arr: JSONArray?): List<WorkRateItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val r = list.optJSONObject(i) ?: continue
                add(
                    WorkRateItem(
                        id = r.optInt("id"),
                        workTypeId = r.optInt("work_type_id"),
                        machine = r.optString("machine"),
                        workType = r.optString("work_type"),
                        category = r.optString("category", "land"),
                        unitLabel = r.optString("unit_label", "कट्ठा"),
                        ratePerKatha = r.optDouble("rate_per_katha"),
                        isActive = r.optInt("is_active", 1)
                    )
                )
            }
        }
    }

    private fun parseCustomer(c: JSONObject): CustomerItem = CustomerItem(
        id = c.optInt("id"),
        name = c.optString("name"),
        phone = c.optString("phone"),
        village = c.optString("village"),
        notes = c.optString("notes"),
        totalWork = c.optDouble("total_work"),
        totalPaid = c.optDouble("total_paid"),
        dueAmount = c.optDouble("due_amount"),
        advanceBalance = c.optDouble("advance_balance"),
        workCount = c.optInt("work_count", 0)
    )

    private fun parseCustomers(arr: JSONArray?): List<CustomerItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val item = list.optJSONObject(i) ?: continue
                add(parseCustomer(item))
            }
        }
    }

    private fun parseWorks(arr: JSONArray?): List<WorkRecordItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val w = list.optJSONObject(i) ?: continue
                add(
                    WorkRecordItem(
                        id = w.optInt("id"),
                        customerId = w.optInt("customer_id"),
                        workRateId = if (w.isNull("work_rate_id")) null else w.optInt("work_rate_id"),
                        workDate = w.optString("work_date"),
                        customerName = w.optString("customer_name"),
                        customerPhone = w.optString("customer_phone"),
                        workCategory = w.optString("work_category", "land"),
                        workSummary = w.optString("work_summary"),
                        totalKatha = w.optDouble("total_katha"),
                        ratePerKatha = w.optDouble("rate_per_katha"),
                        quantity = w.optDouble("quantity", 0.0),
                        unitLabel = w.optString("unit_label", "कट्ठा"),
                        unitRate = w.optDouble("unit_rate", 0.0),
                        expectedAmount = w.optDouble("expected_amount"),
                        paidAmount = w.optDouble("paid_amount"),
                        dueAmount = w.optDouble("due_amount"),
                        bigha = w.optDouble("bigha", 0.0),
                        katha = w.optDouble("katha", 0.0),
                        dhur = w.optDouble("dhur", 0.0),
                        plotLabel = w.optString("plot_label"),
                        note = w.optString("note")
                    )
                )
            }
        }
    }

    private fun parseExpenses(arr: JSONArray?): List<ExpenseItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val e = list.optJSONObject(i) ?: continue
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
    }

    private fun parseExpenseSummary(s: JSONObject?): ExpenseSummary {
        if (s == null) return ExpenseSummary()
        return ExpenseSummary(
            tractor = s.optDouble("tractor", 0.0),
            driver = s.optDouble("driver", 0.0),
            other = s.optDouble("other", 0.0),
            total = s.optDouble("total", 0.0)
        )
    }

    private fun parsePayments(arr: JSONArray?): List<PaymentItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val p = list.optJSONObject(i) ?: continue
                add(
                    PaymentItem(
                        id = p.optInt("id"),
                        customerId = p.optInt("customer_id"),
                        customerName = p.optString("customer_name"),
                        workRecordId = if (p.isNull("work_record_id")) null else p.optInt("work_record_id"),
                        paymentDate = p.optString("payment_date"),
                        amount = p.optDouble("amount"),
                        paymentMode = p.optString("payment_mode", "cash"),
                        note = p.optString("note")
                    )
                )
            }
        }
    }

    private fun parseAdvances(arr: JSONArray?): List<AdvanceItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val a = list.optJSONObject(i) ?: continue
                add(
                    AdvanceItem(
                        id = a.optInt("id"),
                        customerId = a.optInt("customer_id"),
                        customerName = a.optString("customer_name"),
                        advanceDate = a.optString("advance_date"),
                        amount = a.optDouble("amount"),
                        adjustedAmount = a.optDouble("adjusted_amount"),
                        remaining = a.optDouble("remaining"),
                        note = a.optString("note")
                    )
                )
            }
        }
    }

    private fun parsePaymentLink(l: JSONObject): PaymentLinkItem = PaymentLinkItem(
        id = l.optInt("id"),
        customerId = l.optInt("customer_id"),
        customerName = l.optString("customer_name"),
        customerPhone = l.optString("customer_phone"),
        amount = l.optDouble("amount"),
        upiId = l.optString("upi_id"),
        payeeName = l.optString("payee_name"),
        note = l.optString("note"),
        upiUri = l.optString("upi_uri"),
        payUrl = l.optString("pay_url"),
        whatsappUrl = l.optString("whatsapp_url"),
        status = l.optString("status", "active"),
        createdAt = l.optString("created_at")
    )

    private fun parsePaymentLinks(arr: JSONArray?): List<PaymentLinkItem> {
        val list = arr ?: return emptyList()
        return buildList {
            for (i in 0 until list.length()) {
                val item = list.optJSONObject(i) ?: continue
                add(parsePaymentLink(item))
            }
        }
    }

    // ---- Low-level HTTP + Error Sanitization ----

    private fun request(
        method: String,
        relativePath: String,
        body: String? = null,
        requireAuth: Boolean = true
    ): JSONObject {
        val bearerToken = if (requireAuth) sessionStore.readAccessToken() else null
        if (requireAuth && bearerToken.isNullOrBlank()) {
            throw ApiMessageException("Session expired. Please sign in again.")
        }

        val resolvedBase = resolveReachableBaseUrl(forceRefresh = false)
        return try {
            executeHttp(resolvedBase, method, relativePath, body, bearerToken, requireAuth)
        } catch (ioe: IOException) {
            val freshBase = resolveReachableBaseUrl(forceRefresh = true)
            if (freshBase != resolvedBase) {
                executeHttp(freshBase, method, relativePath, body, bearerToken, requireAuth)
            } else {
                throw ioe
            }
        }
    }

    private fun executeHttp(
        baseUrl: String,
        method: String,
        relativePath: String,
        body: String?,
        bearerToken: String?,
        requireAuth: Boolean
    ): JSONObject {
        val fullUrl = ApiConfig.endpoint(baseUrl, relativePath)
        val conn = (URL(fullUrl).openConnection() as HttpURLConnection).apply {
            requestMethod = method
            connectTimeout = 5000
            readTimeout = 12000
            setRequestProperty("Accept", "application/json")
            val secret = ApiConfig.clientSecret()
            if (secret.isNotBlank()) {
                setRequestProperty(ApiConfig.HEADER_CLIENT_TOKEN, secret)
            }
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
        val json = runCatching { JSONObject(text) }.getOrElse { JSONObject() }

        if (code == 401 && requireAuth) {
            sessionStore.clearSession()
            throw ApiMessageException("Session expired. Please sign in again.")
        }
        if (code !in 200..299) {
            val serverMsg = json.optString("message", "").trim()
            val safeMsg = if (serverMsg.isNotBlank() && !containsSensitiveLeak(serverMsg)) {
                serverMsg
            } else {
                "Server request failed ($code). Please try again."
            }
            throw ApiMessageException(safeMsg)
        }
        return json
    }

    private fun resolveReachableBaseUrl(forceRefresh: Boolean): String {
        val cached = ApiConfig.activeBaseUrl
        if (!forceRefresh && !cached.isNullOrBlank()) {
            return cached
        }

        val candidates = ApiConfig.candidateBaseUrls
        if (candidates.isEmpty()) {
            throw ApiMessageException("Service configuration unavailable.")
        }
        if (candidates.size == 1) {
            return candidates.first().also { ApiConfig.activeBaseUrl = it }
        }

        val winner = AtomicReference<String?>(null)
        val latch = CountDownLatch(candidates.size)
        val pool = Executors.newFixedThreadPool(candidates.size.coerceAtLeast(1))

        try {
            candidates.forEach { candidate ->
                pool.submit {
                    try {
                        if (winner.get() == null && probeHealth(candidate)) {
                            if (winner.compareAndSet(null, candidate)) {
                                // Unblock waiters immediately on first reachable server
                                repeat(candidates.size) { latch.countDown() }
                                return@submit
                            }
                        }
                    } catch (_: Throwable) {
                        // Ignore unreachable candidate
                    } finally {
                        latch.countDown()
                    }
                }
            }
            latch.await(2800, TimeUnit.MILLISECONDS)
        } finally {
            pool.shutdownNow()
        }

        val chosen = winner.get() ?: candidates.first()
        ApiConfig.activeBaseUrl = chosen
        return chosen
    }

    private fun probeHealth(baseUrl: String): Boolean {
        val conn = (URL(ApiConfig.endpoint(baseUrl, "health.php")).openConnection() as HttpURLConnection).apply {
            requestMethod = "GET"
            connectTimeout = 2200
            readTimeout = 2500
            setRequestProperty("Accept", "application/json")
        }
        return try {
            val code = conn.responseCode
            if (code !in 200..299) return false
            val text = conn.inputStream?.use {
                BufferedReader(InputStreamReader(it, Charsets.UTF_8)).readText()
            } ?: return false
            JSONObject(text).optString("status") == "ok"
        } finally {
            conn.disconnect()
        }
    }

    private inline fun <T> safeRun(block: () -> T): Result<T> {
        return try {
            Result.success(block())
        } catch (e: ApiMessageException) {
            Result.failure(Exception(e.message ?: "Request failed"))
        } catch (_: java.net.SocketTimeoutException) {
            ApiConfig.activeBaseUrl = null
            Result.failure(Exception("Server timeout. Please check your connection and retry."))
        } catch (_: IOException) {
            ApiConfig.activeBaseUrl = null
            Result.failure(Exception("Unable to reach server. Please check your connection and retry."))
        } catch (_: Throwable) {
            Result.failure(Exception("Unexpected error occurred. Please try again."))
        }
    }

    private fun containsSensitiveLeak(msg: String): Boolean {
        val lower = msg.lowercase()
        return lower.contains("http://") ||
            lower.contains("https://") ||
            lower.contains("10.0.2.2") ||
            lower.contains("127.0.0.1") ||
            lower.contains("192.168.") ||
            lower.contains("bearer ") ||
            lower.contains("x-agro")
    }

    private fun enc(value: String): String = URLEncoder.encode(value.trim(), "UTF-8")

    private class ApiMessageException(message: String) : Exception(message)
}
