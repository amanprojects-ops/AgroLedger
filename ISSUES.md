# AgroLedger — Issue Tracking & Engineering Log

This document tracks all architectural, functional, and UI/UX issues identified in **AgroLedger** (Smart Agriculture & Machinery Business Management — Multi-Business SaaS, Core PHP + MySQL), their root causes, implementation specifications, and resolution status.

---

## [ISSUE-001] Repository Automation, Multi-Business SaaS Core & Phase 1 Light Professional UI
- **Status:** `RESOLVED`
- **Module:** DevOps Automation (`scripts/`), Multi-Tenant Core (`config/`, `includes/`, `database/`), UI Shell (`index.php`, `login.php`, `assets/`)
- **Severity:** High (Foundation Release)
- **Files Created / Modified:**
  - `.gitignore`, `.htaccess`, `VERSION`, `CHANGELOG.md`
  - `.github/workflows/release.yml`
  - `scripts/commit_per_file.bat`, `scripts/auto_version.bat`
  - `config/app.php`, `config/database.php`
  - `includes/helpers.php`, `includes/land_measurement.php`, `includes/layout_header.php`, `includes/sidebar.php`, `includes/layout_footer.php`
  - `database/schema.sql`, `database/seed.sql`
  - `api/v1/health.php`, `index.php`, `login.php`, `assets/css/app.css`, `assets/js/app.js`

### Problem Statement
1. Multi-file updates in a folder were at risk of being bundled into monolithic Git commits instead of isolated per-file commits for clear auditability.
2. No automated semantic versioning workflow existed on Windows to bump versions and tag Git releases (`vMAJOR.MINOR.PATCH`) for bug fixes, new features, or major upgrades.
3. Reference files (`ISSUES.md`, `.github/workflows/release.yml`) were templates from an unrelated C/GTK4 project (`SchoolCMS`) and needed adaptation to AgroLedger's Core PHP + MySQL Multi-Business SaaS stack.
4. Phase 1 required a responsive **Light Professional** UI shell with Saharsa land measurement conversions and Agriculture Work Rate Master support.

### Root Cause
- Repository lacked Windows batch automation for per-file Git commits (`-uall` tracking) and semantic version bumping.
- Application core, multi-tenant schema (`business_id` isolation), and Phase 1 UI assets had not yet been scaffolded.

### Resolution
1. Built `scripts/commit_per_file.bat` using `git status --porcelain=v1 -uall` to commit each modified/untracked file in its own separate Git commit with automatic conventional commit prefixes and optional Issue ID tagging.
2. Built `scripts/auto_version.bat` supporting `fix` (PATCH), `feature` (MINOR), `upgrade` (MAJOR), `init`, and `show` modes, updating `VERSION`, `CHANGELOG.md`, and creating annotated `v*` Git tags.
3. Adapted `ISSUES.md` and `.github/workflows/release.yml` for Core PHP 8.2 linting, release packaging, and conditional future Android APK builds.
4. Designed Multi-Business SaaS MySQL schema (`businesses` + all 10 domain tables scoped by `business_id`), Saharsa measurement helpers (`1 Bigha/Acre = 20 Katha = 100 Decimal`, `1 Katha = 20 Dhur = 5 Decimal`), and Phase 1 Light Professional dashboard/login UI with REST API health endpoint (`api/v1/health.php`).

---

## [ISSUE-002] Phase 2: Database Installer, Security & Multi-Business SaaS Authentication
- **Status:** `RESOLVED`
- **Module:** Auth & Security (`includes/auth.php`, `includes/security.php`), Database (`database/install.php`), REST API (`api/v1/auth/`), UI (`login.php`, `register.php`, `logout.php`)
- **Severity:** High (Core Security & Multi-Tenancy)
- **Files Created / Modified:**
  - `database/schema.sql`, `database/seed.sql`, `database/install.php`, `includes/db_installer.php`
  - `install/index.php`, `install/.htaccess`, `.gitignore`
  - `includes/security.php`, `includes/auth.php`, `includes/helpers.php`, `includes/layout_header.php`
  - `index.php`, `login.php`, `register.php`, `logout.php`
  - `api/v1/auth/login.php`, `api/v1/auth/me.php`
  - `tests/auth_test.php`

### Problem Statement
1. Phase 1 login and dashboard operated purely in demo preview mode without database-backed authentication, CSRF protection, or session regeneration.
2. Multi-Business SaaS onboarding did not exist: new tractor/agriculture businesses could not register an isolated workspace with auto-seeded Saharsa rates and measurement settings.
3. Future Android API clients lacked Bearer token issuance and verification endpoints.

### Root Cause
- Absence of `api_tokens` and `audit_logs` tables, bcrypt-seeded users, CSRF/session helpers, and tenant registration transactions.

### Resolution
1. Extended `database/schema.sql` with `api_tokens` and `audit_logs`, updated `database/seed.sql` with bcrypt-hashed demo owners (`SHS-AGRO-01`, `KOSI-FARM-02`), and added CLI installer `database/install.php`.
2. Implemented `includes/security.php` (CSRF tokens, flash alerts, phone normalization, audit logging) and `includes/auth.php` (tenant-scoped login, transactional SaaS registration auto-seeding Saharsa rates/settings, session hardening, and SHA-256 hashed Bearer API tokens).
3. Wired `login.php`, `register.php`, `logout.php`, and protected `index.php` (preserving graceful Demo Preview fallback when MySQL is offline), plus added `api/v1/auth/login.php` and `api/v1/auth/me.php`.
4. Added automated verification in `tests/auth_test.php` covering CSRF, phone sanitization, tenant isolation, registration rate seeding, and Bearer token authentication.

---

## [ISSUE-003] Phase 3: Core Management — Customers, Daily Work, Land Measurement & Rate Master
- **Status:** `RESOLVED`
- **Module:** Services (`includes/services/`), UI (`customers.php`, `rates.php`, `work.php`, `work_history.php`, `index.php`), REST API (`api/v1/`)
- **Severity:** High (Core Business Workflows)
- **Files Created / Modified:**
  - `includes/services/customer_service.php`, `includes/services/rate_service.php`, `includes/services/work_service.php`
  - `includes/api_bootstrap.php`, `includes/auth.php`, `includes/helpers.php`
  - `customers.php`, `rates.php`, `work.php`, `work_history.php`, `index.php`, `assets/js/app.js`
  - `api/v1/customers.php`, `api/v1/rates.php`, `api/v1/works.php`
  - `tests/phase3_test.php`

### Problem Statement
1. Core agricultural workflows (customer directory with Hisab, editable Work Rate Master, daily work entry with Saharsa land calculations, and edit/delete work history) were not yet backed by MySQL CRUD services or pages.
2. Editing or deleting a daily work record needed to recalculate customer totals and synchronize spot payments without double-counting.
3. Future Android API clients needed tenant-isolated REST endpoints for Customers, Rates, and Daily Work.

### Root Cause
- Phase 1–2 delivered UI shell, database schema, and authentication, but lacked domain CRUD services and pages.

### Resolution
1. Implemented tenant-isolated services (`customer_service.php`, `rate_service.php`, `work_service.php`) using transactional spot-payment syncing (`work_sync_spot_payment()`) so edits and deletions always keep `work_records`, `land_measurements`, `payments`, and Customer Hisab consistent.
2. Built `customers.php` (CRUD + Customer Hisab ledger view), `rates.php` (Machine Types & per-Katha Rate Master CRUD), `work.php` (Daily Work entry/edit with live Saharsa Bigha/Katha/Dhur calculator and inline customer creation), and `work_history.php` (date/customer/due filters + edit/delete).
3. Updated `index.php` to display live MySQL KPIs (`today_work`, `today_expense`, `total_due`, `advance_balance`) and recent work records, and added Bearer-authenticated REST API endpoints (`api/v1/customers.php`, `api/v1/rates.php`, `api/v1/works.php`) via shared `includes/api_bootstrap.php`.
4. Verified all workflows in `tests/phase3_test.php` including cross-tenant isolation and edit/delete accounting integrity.

---

## [ISSUE-004] Phase 4: Accounts — Expenses, Payments, Separate Advance & Due List
- **Status:** `RESOLVED`
- **Module:** Services (`includes/services/expense_service.php`, `payment_service.php`), UI (`expenses.php`, `payments.php`, `due_list.php`, `index.php`), REST API (`api/v1/expenses.php`, `api/v1/payments.php`)
- **Severity:** High (Accounting & Cash-Flow Integrity)
- **Files Created / Modified:**
  - `includes/services/expense_service.php`, `includes/services/payment_service.php`
  - `includes/helpers.php`, `index.php`, `assets/js/app.js`
  - `expenses.php`, `payments.php`, `due_list.php`
  - `api/v1/expenses.php`, `api/v1/payments.php`
  - `tests/phase4_test.php`

### Problem Statement
1. Tractor, Driver, and Other expenses lacked CRUD management, date/category filters, and live Chart.js integration.
2. Normal due recovery payments and customer Advance balances needed to be tracked separately while supporting atomic Advance-to-Due adjustments.
3. Operators needed a dedicated Due List (`बकाया सूची`) sorted by highest outstanding balance with one-click payment collection.

### Root Cause
- Phase 3 implemented work records and customer Hisab views, leaving expense tracking, due recovery, and advance adjustment modules unimplemented.

### Resolution
1. Built `expense_service.php` (Tractor/Driver/Other CRUD, category summary, and 7-day Income vs Expense Chart.js series) and `expenses.php`.
2. Built `payment_service.php` (normal payment collection, spot-payment deletion guard, separate `advances` recording, FIFO transactional `advance_adjust_against_due()`, and `due_list_customers()`) along with `payments.php` and `due_list.php`.
3. Wired live 7-day Income vs Expense data into `index.php` + `assets/js/app.js`, updated sidebar links in `includes/helpers.php`, and exposed Bearer-authenticated `api/v1/expenses.php` & `api/v1/payments.php`.
4. Added automated accounting verification in `tests/phase4_test.php`.

---

## [ISSUE-005] Phase 5: Reports — Daily, Monthly, Income vs Expense, Customer Due, Work Type & Exports
- **Status:** `RESOLVED`
- **Module:** Services (`includes/services/report_service.php`), UI (`reports.php`, `assets/css/app.css`), REST API (`api/v1/reports.php`)
- **Severity:** Medium (Business Reporting & Exports)
- **Files Created / Modified:**
  - `includes/services/report_service.php`
  - `includes/helpers.php`, `assets/css/app.css`
  - `reports.php`, `api/v1/reports.php`
  - `tests/phase5_test.php`

### Problem Statement
1. Business owners lacked Daily, Monthly, Income vs Expense, Customer Due, and Work Type analytical reports.
2. Users needed Excel-compatible downloads and clean printable PDF reports without external library dependencies.

### Root Cause
- Reporting aggregation service, UI tabs, print stylesheet, and REST API report endpoints were not yet implemented.

### Resolution
1. Implemented `report_service.php` with tenant-isolated summary metrics, daily/monthly breakdowns, work type grouping, and UTF-8 BOM CSV builder (`report_build_csv()`).
2. Built `reports.php` with 5 report tabs, date/year filters, 1-click Excel (CSV) export, and `@media print` styling in `assets/css/app.css` for clean Print/Save PDF output.
3. Wired `reports.php` into sidebar navigation (`includes/helpers.php`) and added Bearer-authenticated `api/v1/reports.php`.
4. Added automated verification in `tests/phase5_test.php`.

---

## [ISSUE-006] Phase 6: Settings, Security, Backup Snapshot Inventory & Point-and-Click Restore
- **Status:** `RESOLVED`
- **Module:** Services (`includes/services/settings_service.php`), UI (`settings.php`), REST API (`api/v1/settings.php`)
- **Severity:** High (Data Safety, Security & Configuration)
- **Files Created / Modified:**
  - `includes/services/settings_service.php`, `includes/land_measurement.php`
  - `includes/helpers.php`
  - `settings.php`, `api/v1/settings.php`
  - `tests/phase6_test.php`

### Problem Statement
1. Business tenants could not update Business Profile details, measurement settings, or account passwords from the UI.
2. There was no tenant-isolated Backup Snapshot Inventory or point-and-click Restore/Delete capability to protect against accidental deletions.

### Root Cause
- Settings module lacked profile/password update services, directory-traversal-safe backup file handling, and atomic snapshot restore logic.

### Resolution
1. Implemented `settings_service.php` with business profile updates, portable settings upsert, bcrypt password change (`settings_change_password()`), and tenant-isolated JSON snapshot Backup/Restore with SHA-256 checksum validation and `realpath` traversal protection.
2. Built `settings.php` with Business Details, Land Measurement configuration, Change Password, and Backup Snapshot Inventory (Create, Download, Restore, Delete).
3. Wired `settings.php` into sidebar navigation (`includes/helpers.php`) and added Bearer-authenticated `api/v1/settings.php`.
4. Added comprehensive validation, security, and backup/restore tests in `tests/phase6_test.php`, and fixed per-unit non-negative clamping in `land_to_katha()`.

---

## [ISSUE-007] Phase 7: Android Integration — Offline Sync REST APIs & Native Kotlin Compose App
- **Status:** `RESOLVED`
- **Module:** Sync Backend (`includes/services/sync_service.php`, `api/v1/dashboard.php`, `api/v1/sync.php`, `api/v1/auth/logout.php`), Android App (`android/`)
- **Severity:** High (Cross-Platform Mobile Companion)
- **Files Created / Modified:**
  - `includes/services/sync_service.php`, `includes/auth.php`
  - `api/v1/dashboard.php`, `api/v1/sync.php`, `api/v1/auth/logout.php`
  - `.htaccess`, `.gitignore`, `.github/workflows/release.yml`
  - `android/**` (Gradle build scripts, `AndroidManifest.xml`, `SaharsaCalculator`, `AgroApiClient`, `OfflineSyncStore`, Material 3 Compose `LoginScreen` & `DashboardScreen`, `SaharsaCalculatorTest`)
  - `tests/phase7_test.php`

### Problem Statement
1. The Android companion app needed unified mobile endpoints for dashboard bundles, offline-first batch push/pull synchronization, and Bearer token revocation.
2. Field operators needed an Android app sharing the exact Saharsa measurement logic and capable of queuing work entries offline without internet.

### Root Cause
- Backend lacked consolidated mobile sync endpoints and Kotlin/Compose Android project structure.

### Resolution
1. Implemented `sync_service.php` (`sync_pull_snapshot()`, `sync_push_batch()`), `api/v1/dashboard.php`, `api/v1/sync.php`, and `api/v1/auth/logout.php` with `api_revoke_token()`.
2. Scaffolded Native Android (Kotlin + Material 3 Jetpack Compose) app in `android/` featuring `AgroApiClient`, SQLite-backed `OfflineSyncStore`, `SaharsaCalculator` (with JUnit tests), and Light Professional `LoginScreen` + `DashboardScreen`.
3. Updated `.htaccess` to block direct HTTP access to `android/`, updated `.gitignore`, guarded CI APK build on `gradle-wrapper.jar` presence, and verified sync + token revocation in `tests/phase7_test.php`.

---

## [ISSUE-008] Android Gradle Wrapper & Java 11 / SDK 34 Build Compatibility
- **Status:** `RESOLVED`
- **Module:** Android Build (`android/`, `.github/workflows/release.yml`, `.gitignore`)
- **Severity:** High (Build Failure)
- **Files Created / Modified:**
  - `android/gradlew`, `android/gradlew.bat`, `android/gradle/wrapper/gradle-wrapper.jar`, `android/gradle/wrapper/gradle-wrapper.properties`
  - `android/build.gradle.kts`, `android/app/build.gradle.kts`, `android/gradle.properties`, `android/app/proguard-rules.pro`
  - `android/app/src/main/java/com/agroledger/app/ui/screens/DashboardScreen.kt`
  - `.github/workflows/release.yml`, `.gitignore`

### Problem Statement
1. Building `android/` failed with `Minimum supported Gradle version is 8.7. Current version is 7.4` because no Gradle Wrapper existed and Android Studio fell back to bundled Gradle 7.4.
2. Local Android Studio JDK is Java 11 (`jbr`) and installed SDK is `android-34`, whereas AGP `8.5.2` required Java 17 and `compileSdk = 35`.

### Root Cause
- Missing `android/gradle/wrapper/` distribution files and AGP/Kotlin/Compose versions misaligned with the installed Java 11 / SDK 34 environment.

### Resolution
1. Generated official Gradle Wrapper (`gradle-7.5-bin.zip`) in `android/` (`gradlew`, `gradlew.bat`, `gradle-wrapper.jar`, `gradle-wrapper.properties`).
2. Aligned `android/build.gradle.kts` (`AGP 7.4.2`, `Kotlin 1.8.22`), `android/app/build.gradle.kts` (`compileSdk 34`, `JavaVersion.VERSION_11`, `compose-bom:2023.06.01`), `android/gradle.properties` (`android.suppressUnsupportedCompileSdk=34`), and `.github/workflows/release.yml` (JDK 11).
3. Replaced Compose 1.5 `mutableIntStateOf` with `mutableStateOf` in `DashboardScreen.kt` and added `android/app/proguard-rules.pro` and `android/.idea/` ignore rule.
4. Verified full local build with `gradlew.bat testDebugUnitTest assembleDebug` (`BUILD SUCCESSFUL`).

---

## [ISSUE-009] Full Android REST API Integration, Server Presets & Sync Mode Options
- **Status:** `RESOLVED`
- **Module:** Android App (`android/app/src/main/java/com/agroledger/app/`)
- **Severity:** High (API Integration & User Configuration)
- **Files Created / Modified:**
  - `android/app/src/main/java/com/agroledger/app/data/SessionStore.kt`
  - `android/app/src/main/java/com/agroledger/app/data/AgroApiClient.kt`
  - `android/app/src/main/java/com/agroledger/app/model/AgroModels.kt`
  - `android/app/src/main/java/com/agroledger/app/ui/screens/LoginScreen.kt`
  - `android/app/src/main/java/com/agroledger/app/ui/screens/DashboardScreen.kt`
  - `android/app/src/main/java/com/agroledger/app/MainActivity.kt`
  - `android/app/build.gradle.kts`

### Problem Statement
1. The initial Android scaffold hardcoded a single Emulator API URL and only connected to `sync.php`, without offering user-selectable server options (`Emulator`, `USB/Local`, `Wi-Fi LAN`, `Live/Custom`), pre-login API health testing, or direct online CRUD integration across Customers, Works, Expenses, Payments/Advances, and Reports.

### Root Cause
- `LoginScreen` lacked server presets and `health.php` verification, `AgroApiClient` lacked direct CRUD/report/logout methods, and `DashboardScreen` lacked Customer/Rate dropdowns, Expenses, Payments/Advance dialogs, and Reports.

### Resolution
1. Added `SessionStore.kt` for persisting chosen server preset/URL, Bearer session, and `SyncMode` (`Auto` online + offline fallback vs `Offline Queue Only`).
2. Integrated all backend endpoints in `AgroApiClient.kt` (`health.php`, `auth/login.php`, `auth/logout.php`, `customers.php`, `works.php`, `expenses.php`, `payments.php`, `reports.php`, `sync.php`).
3. Updated `LoginScreen.kt` with 4 server connection preset chips and live `Test API Connection` (`health.php`), and expanded `DashboardScreen.kt` into 5 full tabs (`Home`, `Work`, `Expense`, `Due/Pay`, `Reports`) with Customer/Rate pickers, inline `+ New Customer`, Expense entry, and Payment/Advance collection dialogs.

---

## [ISSUE-010] Direct Settle, SweetAlert2 Project-Wide Alerts, Non-Land Work Types & UPI Payment Link/QR
- **Status:** `RESOLVED`
- **Module:** Services (`payment_service.php`, `payment_link_service.php`, `work_service.php`, `rate_service.php`), UI (`customers.php`, `due_list.php`, `payments.php`, `work.php`, `work_history.php`, `rates.php`, `settings.php`, `pay.php`), Assets (`assets/js/app.js`, `assets/js/lib/`), REST API (`api/v1/payment_links.php`, `payments.php`, `rates.php`, `settings.php`)
- **Severity:** High (Core Billing, UX & Payment Collection)

### Problem Statement
1. **Customer & Hisab** and **Due List** lacked a one-click **Direct Settle** workflow to clear a customer's due (including optional Advance adjustment).
2. Confirmation and notification alerts used native browser `confirm()` dialogs and Bootstrap alert banners instead of **SweetAlert2** across the entire project.
3. **Daily Work Management** only supported agriculture land work (Bigha/Katha/Dhur) without selectable Work Types for **Trolley / Saman ढुलाई** (sand, bricks, soil, grain), **Products / Materials**, **Hourly** machinery, or **Custom** fixed work.
4. No **NPCI UPI Payment Link & QR Code** generator existed for collecting customer dues or sharing via WhatsApp.

### Resolution
1. **Direct Settle:** Added `payment_settle_customer_due()` (reusing shared `_advance_allocate_fifo()` helper) with SweetAlert2 settlement modal on `customers.php` and `due_list.php`, Payment/Settlement ledger in Customer Hisab (`customers.php?view=ID`), REST API `settle_due`, and offline sync support.
2. **SweetAlert2 Everywhere:** Bundled local offline-ready `assets/js/lib/sweetalert2.all.min.js`, routed all PHP flash/page alerts via `#agroFlashData` / `#agroPageAlert`, and replaced every native `confirm()` across `customers.php`, `work_history.php`, `expenses.php`, `payments.php`, `rates.php`, and `settings.php` with `data-swal-confirm`.
3. **Work Type Options:** Added `work_category` (`land`, `trolley`, `product`, `hourly`, `custom`), `quantity`, `unit_label`, `unit_rate` across schema (`agro_ensure_schema_upgrades()`), `rate_service.php`, `work_service.php`, `work.php` (preset chips + dynamic calculator), `rates.php`, and `work_history.php`.
4. **NPCI UPI Payment Link & QR:** Researched NPCI `upi://pay` RFC 3986 `%20` URI rules, created `payment_links` schema & `payment_link_service.php`, bundled local `qrcode.min.js`, built `api/v1/payment_links.php`, public checkout page `pay.php`, UPI Settings in `settings.php`, WhatsApp sharing, QR PNG download, and `tests/phase8_test.php`.

---

## [ISSUE-011] Separate Android Build — Removal of `android/` Directory from Web Repo
- **Status:** `RESOLVED`
- **Module:** Repository Structure & CI (`.github/workflows/release.yml`, `.gitignore`, `.htaccess`, `README.md`, `ISSUES.md`)
- **Severity:** Low (Repository Hygiene)

### Resolution
- Removed the `android/` subproject from the web repository so the Android companion app can be built and maintained in a separate repository/project.
- Cleaned up Android APK build steps and ignore/rewrite rules in `.github/workflows/release.yml`, `.gitignore`, `.htaccess`, and `README.md`, while preserving all Bearer-authenticated REST APIs under `api/v1/` and `includes/services/sync_service.php` for the standalone Android build.

---

## [ISSUE-012] Custom Vector Brand Logo & Multi-Size Favicon Integration
- **Status:** `RESOLVED`
- **Module:** Brand Assets (`assets/img/`, `favicon.ico`), Helpers (`includes/helpers.php`), Templates (`includes/layout_header.php`, `includes/sidebar.php`, `login.php`, `register.php`, `pay.php`, `install/index.php`, `assets/css/app.css`, `README.md`)
- **Severity:** Medium (UI Branding & Browser Icons)

### Root Cause
- Bootstrap Icons v1.11.3 did not ship a `bi-leaf-fill` glyph, leaving `.agro-brand-icon` badges as solid green squares on sidebar and login screens, and no `<link rel="icon">` / `favicon.ico` / `apple-touch-icon.png` assets existed.

### Resolution
- Designed a custom AgroLedger vector emblem (`assets/img/logo.svg`, `assets/img/favicon.svg`, `assets/img/logo-wordmark.svg`) featuring a two-tone sprouting agro leaf above golden-amber and mint ploughed field furrows, plus rendered anti-aliased `assets/img/favicon-32.png`, `assets/img/logo-256.png`, `assets/img/apple-touch-icon.png`, and multi-size root `favicon.ico`.
- Added shared helpers `agro_favicon_tags()` and `agro_logo_img()` in `includes/helpers.php` and integrated them across all `<head>` templates, sidebar/offcanvas headers, auth pages, installer, public payment checkout (`pay.php`), and `README.md`.

---

## [ISSUE-013] Dynamic Database Installation in Setup Wizard & CLI Installer
- **Status:** `RESOLVED`
- **Module:** Installer (`install/index.php`, `includes/db_installer.php`, `database/install.php`)
- **Severity:** High (Installation & Deployment)

### Root Cause
1. `database/schema.sql` and `database/seed.sql` contained hardcoded `CREATE DATABASE IF NOT EXISTS agroledger;` and `USE agroledger;` statements. When a user entered a custom database name in `install/index.php` (Step 3), `agro_execute_sql_file()` switched back to the static `agroledger` database, leaving the user's chosen database empty and breaking shared-hosting installs without `CREATE DATABASE` privilege.
2. Step 4 (`Saharsa Units`) had `readonly` inputs and did not persist custom measurement settings into the newly created business in Step 5.

### Resolution
1. Updated `agro_execute_sql_file()` in `includes/db_installer.php` with `$targetDb` support to skip hardcoded `CREATE DATABASE` and `USE` statements during PHP-driven installation and enforce `USE $targetDb`.
2. Updated `agro_install_database()` to try connecting directly to the target `dbname` first (for shared hosting without global `CREATE DATABASE` permissions) and fall back to creating the custom database automatically when absent, using `agro_sanitize_db_name()`.
3. Updated `install/index.php` to preserve DB inputs on error, verify schema presence before Step 5 registration, allow editing & persisting Step 4 measurement units, and updated `database/install.php` to accept `--db=<name>`.
4. Added `tests/installer_test.php` and verified dynamic installation into multiple custom MySQL databases.

---

## [ISSUE-014] Full Backup Export, JSON Backup Upload/Import & Customer CSV Import
- **Status:** `RESOLVED`
- **Module:** Services (`includes/services/settings_service.php`, `includes/services/customer_service.php`), UI (`settings.php`), REST API (`api/v1/settings.php`)
- **Severity:** High (Data Portability, Recovery & Bulk Onboarding)

### Problem Statement
1. Users could only create, download, restore, or delete existing snapshots on disk (`storage/backups/biz_X/`) — there was no way to upload/import an external `.json` backup file, no 1-click immediate **Export & Download**, and no schema-column filtering on restore.
2. Restoring a backup exported from one AgroLedger workspace (`business_id`) into a freshly installed workspace failed due to `business_id` mismatch and primary/foreign key collisions.
3. No bulk Customer CSV Import/Sample template existed for onboarding client lists quickly.

### Resolution
1. Refactored `includes/services/settings_service.php` with `settings_inspect_backup_payload()`, `settings_export_backup_json()`, `settings_table_columns()` (schema-safe restore filtering), `_settings_execute_restore_payload()`, `_settings_insert_remapped_tables()` (full DAG FK remapping when importing across workspaces), and `settings_import_backup_json()` (`save_only` & `restore` modes).
2. Added `customer_build_csv()` and `customer_import_csv()` (UTF-8 BOM, English/Hindi CSV headers, phone deduplication, optional `update_existing`) in `includes/services/customer_service.php`.
3. Enhanced `settings.php` (`Backup, Restore & JSON Import` + `Customer List Export & CSV Import` with client-side JSON file preview and SweetAlert2 confirmations) and extended `api/v1/settings.php` with `restore_backup`, `delete_backup`, `import_backup`, `import_customers_csv`, `?download=`, `?export=backup`, and `?export=customers_csv`.
4. Added `tests/backup_import_test.php` verifying export, SHA-256 tamper protection, cross-version columns, cross-tenant remap, and CSV import/export.

---

## [ISSUE-015] Payments Adjust-Advance Customer List, SweetAlert2 Import Guards, Proxy HTTPS & Dashboard Rate Filters
- **Status:** `RESOLVED`
- **Module:** UI (`payments.php`, `index.php`, `work.php`, `settings.php`), JS (`assets/js/app.js`), Services (`includes/services/payment_service.php`, `includes/services/payment_link_service.php`, `includes/helpers.php`, `config/database.php`, `includes/db_installer.php`), API (`api/v1/payments.php`)
- **Severity:** High (Payments Usability, Production Proxy Compatibility & UI Bug Fixes)

### Root Cause
1. On `payments.php`, **Adjust Advance to Due → Customer (with Advance & Due)** only output options when `advance_balance > 0 && due_amount > 0`, leaving an empty dropdown without explanation when customers had Advance only or Due only, and lacked auto-fill of `min(Advance, Due)`, prefill support, and Advance Ledger deletion.
2. `settings.php` called `AgroSwal.error()` (missing in `assets/js/app.js`) and `AgroSwal.confirm(msg, opts)` (signature mismatch against `AgroSwal.confirm(opts)` returning `{ isConfirmed }`), which would trigger form submission even on Cancel.
3. `payment_link_resolve_base_url()` in `includes/services/payment_link_service.php` did not inspect TLS reverse-proxy headers (`HTTP_X_FORWARDED_PROTO`, `HTTP_CF_VISITOR`), causing hosted HTTPS sites to generate `http://` payment links.
4. `index.php` mixed non-land rates (Trolley/Product/Hourly) into **Saharsa Land & Rate Calculator** with hardcoded `id === 2` and `/कट्ठा` labels; `work.php` dropped custom non-land units during edit; `assets/js/app.js` used UTC date instead of local date in `Direct Settle`; and `config/database.php` could fail the whole PDO connection if `agro_ensure_schema_upgrades()` threw on restricted shared-hosting privileges.

### Resolution
1. Partitioned `payments.php` **Adjust Advance to Due** dropdown into `Ready to Adjust (Advance & Due > ₹0)`, `Advance Available Only`, and `Due Pending Only` optgroups with status badge, explanation hint, `min(Advance, Due)` auto-fill, SweetAlert2 validation, plus `advance_delete()` across `payment_service.php`, `payments.php`, and `api/v1/payments.php`.
2. Added `AgroSwal.error()` and local-timezone `localIsoDate()` in `assets/js/app.js`, and fixed `settings.php` SweetAlert2 confirmation checks (`res && res.isConfirmed`).
3. Added `agro_is_https()` in `includes/helpers.php` and proxy-safe HTTPS detection in `payment_link_service.php`.
4. Fixed `index.php` Land Calculator (`$landRates` filter + dynamic default rate + `unit_label`), `work.php` custom edit unit preservation, `config/database.php` try/catch upgrade guard, and `includes/db_installer.php` per-connection cache guard.
5. Extended `tests/phase4_test.php` and `tests/phase8_test.php` and verified all 10 suites + live MySQL/HTTP checks.
