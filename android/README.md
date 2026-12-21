# AgroLedger Android Companion App

Native Android (Kotlin + Jetpack Compose + Material 3 Light Professional) companion app sharing the exact MySQL database, business logic, Saharsa measurement system, and Bearer-authenticated REST API (`api/v1/`) with the AgroLedger Web Application.

## Security & Hidden Common API Config
- **Single Common Endpoint:** All REST API calls route through `internal object ApiConfig` (`ApiConfig.kt`), injected at build time from gitignored `android/secrets.properties` (never hardcoded in Kotlin source or UI).
- **Hidden from Normal Users & Public:**
  - The Sign In, Register, and Settings screens **never** display or allow editing of the API URL or client secret token.
  - Network error messages are sanitized to hide hostnames, IPs, ports, and headers.
  - `AGRO_API_BASE_URL` and `AGRO_API_SECRET` are XOR-encoded at build time in `app/build.gradle.kts` (`secrets.properties` -> `BuildConfig`) and verified on the server via `X-Agro-Client-Token` against gitignored `config/secrets.php`.
  - Bearer user tokens are encrypted at rest with **Android Keystore (`AES/GCM/NoPadding`)** inside `SessionStore` and `android:allowBackup="false"` prevents ADB backup extraction.

## Implemented Modules (Full CRUD)
1. **Multi-Business SaaS Auth:** Sign In and Register Business (`POST /api/v1/auth/login.php`, `register.php`, `logout.php`).
2. **Overview & Saharsa Calculator:** Today's Work/Expense, Total Due, Advance Balance, 7-day Income vs Expense summary, and live Saharsa Land Calculator (`1 Bigha = 20 Katha = 100 Decimal`, `1 Katha = 20 Dhur = 5 Decimal`).
3. **Daily Work & History (`land`, `trolley`, `product`, `hourly`, `custom`):** Create, filter, edit (including category switching), delete, inline quick-create customer, built-in Trolley/Product/Hourly presets, and SQLite offline queue fallback (`OfflineSyncStore`).
4. **Customers & Hisab:** Create, search, view full customer Hisab (works, payments, advances), edit, delete/archive, Direct Settle, and UPI Payment Link/QR.
5. **Products, Services & Rate Master:** Load Trolley/Product/Hourly/Custom presets, plus full CRUD for both Machine/Service Groups (`work_types`) and Multi-Unit Rates (`work_rates`).
6. **Expenses:** Full CRUD + category summaries and filters (`tractor`, `driver`, `other`).
7. **Accounts (Due List, Payments, Advances & UPI Payment Links/QR):** Direct Settle due (with FIFO Advance adjustment), Payment & Advance CRUD, Adjust Advance to Due, and NPCI UPI QR code generation / WhatsApp sharing / Mark Paid / Cancel.
8. **Reports & Settings:** Income vs Expense, Daily, Monthly, Customer Due, and Work Type reports; Business Profile, Saharsa Measurement Units, UPI Settings, Change Password, and Offline Sync controls.

## Local Setup & Build
1. Copy `android/secrets.properties.example` to `android/secrets.properties` (gitignored) and set `AGRO_API_BASE_URL` and `AGRO_API_SECRET` (matching `config/secrets.php`).
2. Open `android/` in Android Studio (JDK 11, Android SDK 34), or run:
   ```bat
   gradlew.bat testDebugUnitTest assembleDebug
   ```
