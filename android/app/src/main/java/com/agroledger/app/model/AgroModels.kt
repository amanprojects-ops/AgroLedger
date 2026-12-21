package com.agroledger.app.model

enum class SyncMode(val label: String) {
    AUTO("Auto (Online + Offline Fallback)"),
    OFFLINE_QUEUE("Offline Queue Only")
}

enum class WorkCategory(val key: String, val label: String, val defaultUnit: String) {
    LAND("land", "Field / Land", "कट्ठा"),
    TROLLEY("trolley", "Trolley / Saman", "Trip"),
    PRODUCT("product", "Products", "Trolley"),
    HOURLY("hourly", "Hourly", "Hour"),
    CUSTOM("custom", "Custom", "Fixed");

    companion object {
        fun fromKey(key: String): WorkCategory {
            return values().firstOrNull { it.key.equals(key, ignoreCase = true) } ?: LAND
        }
    }
}

/**
 * Public UI representation of the authenticated workspace session.
 * Intentionally omits API base URLs and secret/Bearer tokens.
 */
data class AuthSession(
    val userName: String,
    val role: String,
    val businessCode: String,
    val businessName: String
)

data class BusinessProfile(
    val id: Int = 0,
    val businessCode: String = "",
    val name: String = "",
    val ownerName: String = "",
    val phone: String = "",
    val district: String = "Saharsa, Bihar",
    val planTier: String = "starter"
)

data class DashboardKpis(
    val todayWork: Double = 0.0,
    val todayKatha: Double = 0.0,
    val todayCount: Int = 0,
    val todayExpense: Double = 0.0,
    val totalDue: Double = 0.0,
    val dueCustomers: Int = 0,
    val advanceBalance: Double = 0.0
)

data class Chart7DaySeries(
    val labels: List<String> = emptyList(),
    val income: List<Double> = emptyList(),
    val expense: List<Double> = emptyList()
)

data class WorkTypeItem(
    val id: Int,
    val machineName: String,
    val category: String = "land",
    val description: String = "",
    val isActive: Int = 1
)

data class WorkRateItem(
    val id: Int,
    val workTypeId: Int = 0,
    val machine: String,
    val workType: String,
    val category: String = "land",
    val unitLabel: String = "कट्ठा",
    val ratePerKatha: Double,
    val isActive: Int = 1
)

data class CustomerItem(
    val id: Int,
    val name: String,
    val phone: String,
    val village: String,
    val notes: String = "",
    val totalWork: Double,
    val totalPaid: Double,
    val dueAmount: Double,
    val advanceBalance: Double,
    val workCount: Int = 0
)

data class WorkRecordItem(
    val id: Int,
    val customerId: Int = 0,
    val workRateId: Int? = null,
    val workDate: String,
    val customerName: String,
    val customerPhone: String = "",
    val workCategory: String = "land",
    val workSummary: String,
    val totalKatha: Double,
    val ratePerKatha: Double = 0.0,
    val quantity: Double = 0.0,
    val unitLabel: String = "कट्ठा",
    val unitRate: Double = 0.0,
    val expectedAmount: Double,
    val paidAmount: Double,
    val dueAmount: Double,
    val bigha: Double = 0.0,
    val katha: Double = 0.0,
    val dhur: Double = 0.0,
    val plotLabel: String = "",
    val note: String = ""
)

data class ExpenseItem(
    val id: Int,
    val expenseDate: String,
    val category: String,
    val title: String,
    val amount: Double,
    val note: String
)

data class ExpenseSummary(
    val tractor: Double = 0.0,
    val driver: Double = 0.0,
    val other: Double = 0.0,
    val total: Double = 0.0
)

data class PaymentItem(
    val id: Int,
    val customerId: Int,
    val customerName: String,
    val workRecordId: Int?,
    val paymentDate: String,
    val amount: Double,
    val paymentMode: String,
    val note: String
)

data class AdvanceItem(
    val id: Int,
    val customerId: Int,
    val customerName: String,
    val advanceDate: String,
    val amount: Double,
    val adjustedAmount: Double,
    val remaining: Double,
    val note: String
)

data class PaymentLinkItem(
    val id: Int,
    val customerId: Int = 0,
    val customerName: String,
    val customerPhone: String = "",
    val amount: Double,
    val upiId: String,
    val payeeName: String = "",
    val note: String,
    val upiUri: String,
    val payUrl: String,
    val whatsappUrl: String,
    val status: String,
    val createdAt: String = ""
)

data class CustomerHisabDetail(
    val customer: CustomerItem,
    val works: List<WorkRecordItem>,
    val payments: List<PaymentItem>,
    val advances: List<AdvanceItem>
)

data class ReportSummary(
    val totalWorkAmount: Double = 0.0,
    val totalKatha: Double = 0.0,
    val workCount: Int = 0,
    val totalCollected: Double = 0.0,
    val totalExpense: Double = 0.0,
    val netProfit: Double = 0.0,
    val netCashFlow: Double = 0.0
)

data class ReportDailyRow(
    val date: String,
    val jobs: Int,
    val katha: Double,
    val workAmount: Double,
    val collected: Double,
    val expense: Double,
    val netProfit: Double
)

data class ReportMonthlyRow(
    val month: String,
    val label: String,
    val jobs: Int,
    val katha: Double,
    val workAmount: Double,
    val collected: Double,
    val expense: Double,
    val netProfit: Double
)

data class ReportWorkTypeRow(
    val workSummary: String,
    val jobs: Int,
    val totalKatha: Double,
    val expectedAmount: Double,
    val spotPaid: Double,
    val workDue: Double
)

data class FullReportBundle(
    val summary: ReportSummary = ReportSummary(),
    val expenseCategories: ExpenseSummary = ExpenseSummary(),
    val daily: List<ReportDailyRow> = emptyList(),
    val monthly: List<ReportMonthlyRow> = emptyList(),
    val workTypes: List<ReportWorkTypeRow> = emptyList(),
    val customerDue: List<CustomerItem> = emptyList()
)

data class TenantSettingsBundle(
    val business: BusinessProfile = BusinessProfile(),
    val upiId: String = "",
    val upiPayeeName: String = "",
    val upiMerchantCode: String = "",
    val upiIncludeTr: Boolean = false,
    val bighaToKatha: String = "20",
    val kathaToDhur: String = "20",
    val kathaToDecimal: String = "5"
)

data class OfflineOperation(
    val id: Long,
    val businessCode: String,
    val clientRef: String,
    val action: String,
    val payloadJson: String,
    val createdAt: String
)
