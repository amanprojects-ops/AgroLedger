# AgroLedger

**Smart Agriculture & Machinery Business Management** — Multi-Business SaaS Web Application (Core PHP + MySQL) with Saharsa Land Measurement System, Offline-Ready REST APIs, and Native Android Companion App.

---

## Key Features

- **Multi-Business SaaS Architecture:** Tenant-isolated MySQL database (`businesses` + `business_id` scoping across all operational tables), workspace registration (`register.php`), and workspace-code login (`login.php`).
- **Light Professional UI:** Responsive Bootstrap 5 + Bootstrap Icons + Chart.js dashboard (`index.php`), mobile-friendly sidebar navigation, and print stylesheet.
- **Saharsa Land Measurement & Rate Master:**
  - `1 Bigha / Acre = 20 Katha = 100 Decimal`
  - `1 Katha = 20 Dhur = 5 Decimal`
  - `1 Dhur = 0.25 Decimal`
  - Configurable machine & operation rates (`rates.php`: Rotavator Chas/Samar, Cultivator Chas/Samar + Chowki, etc.).
- **Daily Work & Customer Hisab:**
  - Add/Edit/Delete daily work (`work.php`, `work_history.php`) with automatic area & expected amount calculation.
  - Automatic spot-payment synchronization so editing or deleting work records keeps Customer Hisab (`customers.php`) accurate without double-counting.
- **Accounts (Expenses, Payments, Advance & Due List):**
  - Tractor, Driver, and Other expense tracking (`expenses.php`) with live 7-day Income vs Expense chart.
  - Separate tracking for Normal Payments and Customer Advances (`payments.php`), plus FIFO Advance-to-Due adjustment and sorted Due List (`due_list.php`).
- **Reports & Exports (`reports.php`):**
  - Daily Report, Monthly Report, Income vs Expense, Customer Due Report, and Work Type Report.
  - One-click **Export Excel (UTF-8 CSV)** and **Print / Save PDF**.
- **Settings, Security & Backup/Restore (`settings.php`):**
  - Business profile, measurement preferences, bcrypt password change, CSRF protection, and tenant-isolated JSON backup snapshots with SHA-256 checksums and point-and-click restore.
- **Android Companion & Offline Sync (`android/`, `api/v1/`):**
  - Bearer-authenticated REST APIs (`api/v1/auth/*`, `dashboard.php`, `customers.php`, `rates.php`, `works.php`, `expenses.php`, `payments.php`, `reports.php`, `settings.php`, `sync.php`).
  - Native Kotlin + Material 3 Jetpack Compose app with local SQLite offline queue (`OfflineSyncStore`) and `SaharsaCalculator`.

---

## Project Structure

```text
AgroLedger/
├── api/v1/                 # Bearer-authenticated JSON REST APIs (Android & Web)
├── android/                # Native Kotlin + Jetpack Compose companion app
├── assets/                 # Light Professional CSS & interactive JS
├── config/                 # App version/theme config & MySQL PDO setup
├── database/               # schema.sql, seed.sql, and CLI installer (install.php)
├── includes/               # Auth, security/CSRF, Saharsa helpers, layout & services/
├── install/                # 6-step Web Installation Wizard
├── scripts/                # Windows Git automation (.bat) tools
├── storage/                # Logs, uploads, and tenant backup snapshots
├── tests/                  # Automated PHP test suites
├── index.php               # Dashboard overview
├── customers.php           # Customer directory & Hisab
├── work.php                # Add / Edit daily work
├── work_history.php        # Filterable work history
├── rates.php               # Machine & per-Katha rate master
├── expenses.php            # Tractor / Driver / Other expenses
├── payments.php            # Recovery payments & separate Advance ledger
├── due_list.php            # Outstanding due list
├── reports.php             # Reports & Excel/PDF export
└── settings.php            # Profile, security & Backup/Restore inventory
```

---

## Quick Start (XAMPP / Windows)

1. Place the project in `c:\xampp\htdocs\AgroLedger`.
2. Start **Apache** and **MySQL** in the XAMPP Control Panel.
3. Run the **6-Step Web Installer** at `http://localhost/AgroLedger/install/`  
   *Or* run the CLI installer:
   ```bat
   php database/install.php
   ```
4. Open `http://localhost/AgroLedger/` and sign in with the seeded demo workspace (or register a new business at `register.php`):
   - **Workspace Code:** `SHS-AGRO-01`
   - **Mobile:** `9800000001`
   - **Password:** `demo1234`

### Android Companion Setup
See [`android/README.md`](android/README.md) for opening the `android/` module in Android Studio and connecting to `http://10.0.2.2/AgroLedger/api/v1` (emulator) or your PC's LAN IP.

---

## Running Automated Tests

```bat
php tests\smoke_test.php
php tests\auth_test.php
php tests\phase3_test.php
php tests\phase4_test.php
php tests\phase5_test.php
php tests\phase6_test.php
php tests\phase7_test.php
```

---

## Git Automation Scripts (`scripts/`)

- **Per-File Separate Commits:**
  ```bat
  scripts\commit_per_file.bat
  scripts\commit_per_file.bat --auto
  ```
  Commits every modified/untracked file individually (e.g., 5 changed files = 5 separate Git commits).
- **Auto Version & Tag Generator:**
  ```bat
  scripts\auto_version.bat show
  scripts\auto_version.bat fix "Fix summary"
  scripts\auto_version.bat feature "Feature summary"
  scripts\auto_version.bat upgrade "Upgrade summary"
  ```
  Updates `VERSION` and `CHANGELOG.md`, commits them, and creates an annotated `v*` Git tag (which triggers `.github/workflows/release.yml` on push).
