# AgroLedger Android Companion App (Phase 7)

Native Android (Kotlin + Jetpack Compose + Material 3 Light Professional) companion app sharing the exact database, business logic, Saharsa measurement system, and Bearer-authenticated REST API (`api/v1/`) with the AgroLedger Web Application.

## Key Capabilities
- **Multi-Business SaaS Login:** Authenticates against `POST /api/v1/auth/login.php` with `business_code`, `phone`, and `password`, receiving a 30-day Bearer token.
- **Offline-First SQLite Queue (`OfflineSyncStore`):** Field operators can log Daily Work even without internet; queued items sync in batch via `POST /api/v1/sync.php` when connectivity returns.
- **Saharsa Land Calculator (`SaharsaCalculator`):** Exact parity with PHP backend (`1 Bigha = 20 Katha = 100 Decimal`, `1 Katha = 20 Dhur = 5 Decimal`).

## Running in Android Studio
1. Open the `android/` folder in **Android Studio** (JDK 17).
2. Let Android Studio sync Gradle and generate the Gradle wrapper if needed.
3. Ensure XAMPP Apache & MySQL are running and `database/install.php` has been executed.
4. For Android Emulator connecting to local XAMPP, keep the default Server URL: `http://10.0.2.2/AgroLedger/api/v1`. For a physical phone on the same Wi-Fi, use `http://<YOUR-PC-LAN-IP>/AgroLedger/api/v1`.
