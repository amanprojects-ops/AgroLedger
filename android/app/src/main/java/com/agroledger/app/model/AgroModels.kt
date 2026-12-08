package com.agroledger.app.model

enum class ServerPreset(val label: String, val defaultUrl: String) {
    EMULATOR("Emulator", "http://10.0.2.2/AgroLedger/api/v1"),
    USB_LOCAL("USB / Local", "http://127.0.0.1/AgroLedger/api/v1"),
    LAN_WIFI("Wi-Fi LAN", "http://192.168.1.100/AgroLedger/api/v1"),
    CUSTOM("Live / Custom", "https://")
}

enum class SyncMode(val label: String) {
    AUTO("Auto (Online + Offline Fallback)"),
    OFFLINE_QUEUE("Offline Queue Only")
}

enum class WorkCategory(val key: String, val label: String, val defaultUnit: String) {
    LAND("land", "Field/Land", "कट्ठा"),
    TROLLEY("trolley", "Trolley/Saman", "Trip"),
    PRODUCT("product", "Products", "Trolley"),
    HOURLY("hourly", "Hourly", "Hour"),
    CUSTOM("custom", "Custom", "Fixed")
}

data class ApiHealthStatus(
    val version: String,
    val dbConnected: Boolean,
    val databaseName: String
)

data class AuthSession(
    val accessToken: String,
    val baseUrl: String,
    val userName: String,
    val role: String,
    val businessCode: String,
    val businessName: String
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

data class WorkRateItem(
    val id: Int,
    val machine: String,
    val workType: String,
    val ratePerKatha: Double,
    val category: String = "land",
    val unitLabel: String = "कट्ठा"
)

data class CustomerItem(
    val id: Int,
    val name: String,
    val phone: String,
    val village: String,
    val totalWork: Double,
    val totalPaid: Double,
    val dueAmount: Double,
    val advanceBalance: Double
)

data class WorkRecordItem(
    val id: Int,
    val workDate: String,
    val customerName: String,
    val workSummary: String,
    val totalKatha: Double,
    val expectedAmount: Double,
    val paidAmount: Double,
    val dueAmount: Double,
    val workCategory: String = "land",
    val quantity: Double = 0.0,
    val unitLabel: String = "कट्ठा"
)

data class PaymentLinkItem(
    val id: Int,
    val customerName: String,
    val amount: Double,
    val upiId: String,
    val note: String,
    val upiUri: String,
    val payUrl: String,
    val whatsappUrl: String,
    val status: String
)

data class ExpenseItem(
    val id: Int,
    val expenseDate: String,
    val category: String,
    val title: String,
    val amount: Double,
    val note: String
)

data class ReportSummary(
    val totalWorkAmount: Double = 0.0,
    val totalKatha: Double = 0.0,
    val workCount: Int = 0,
    val totalCollected: Double = 0.0,
    val totalExpense: Double = 0.0,
    val netProfit: Double = 0.0
)

data class OfflineOperation(
    val id: Long,
    val clientRef: String,
    val action: String,
    val payloadJson: String,
    val createdAt: String
)
