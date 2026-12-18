<p align="left">
  <img src="assets/img/logo-wordmark.svg" alt="AgroLedger Logo" height="58">
</p>

# AgroLedger

**Smart Agriculture & Machinery Business Management** — Multi-Business SaaS Web Application (Core PHP + MySQL) with Saharsa Land Measurement System, Trolley/Product/Hourly Work Types, Direct Settle, NPCI UPI Payment Links & QR Codes, and Offline-Ready REST APIs for the separate Android companion app.

---

## Preview Screenshots

### Production Mode (MySQL Online)
| Login Screen | Business Dashboard |
| :---: | :---: |
| ![Production Mode Login Screen](Demo_Previews/Production_Mode_login_screen.jpg) | ![Production Mode Dashboard](Demo_Previews/Production_Mode_Dashboard.jpg) |

### Demo Preview Mode (MySQL Offline Fallback)
| Demo Login Screen | Demo Preview Dashboard |
| :---: | :---: |
| ![Demo Login Screen](Demo_Previews/demo_login_screen.jpg) | ![Demo Preview Dashboard](Demo_Previews/Demo%20Preview%20Dashboard.jpg) |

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
- **Settings, Security, Backup/Restore & Data Import (`settings.php`):**
  - Business profile, measurement preferences, UPI Link/QR config, bcrypt password change, CSRF protection, one-click JSON Backup Export & Download, Upload/Import `.json` backups (with SHA-256 checksum & optional cross-workspace ID remapping), snapshot inventory with record summary & point-and-click restore, plus bulk Customer CSV Export/Sample/Import.
- **REST APIs for Separate Android Companion (`api/v1/`):**
  - Bearer-authenticated REST APIs (`api/v1/auth/*`, `dashboard.php`, `customers.php`, `rates.php`, `works.php`, `expenses.php`, `payments.php`, `payment_links.php`, `reports.php`, `settings.php`, `sync.php`) ready for the standalone Android app build.

---

## Project Structure

```text
AgroLedger/
├── api/v1/                 # Bearer-authenticated JSON REST APIs (Web & separate Android app)
├── assets/                 # Light Professional CSS, SweetAlert2, QRCode.js & interactive JS
├── config/                 # App version/theme config & MySQL PDO setup
├── database/               # schema.sql, seed.sql, and CLI installer (install.php)
├── includes/               # Auth, security/CSRF, Saharsa helpers, layout & services/
├── install/                # 6-step Web Installation Wizard
├── scripts/                # Windows Git automation (.bat) tools
├── storage/                # Logs, uploads, and tenant backup snapshots
├── tests/                  # Automated PHP test suites
├── index.php               # Dashboard overview
├── customers.php           # Customer directory, Hisab & Direct Settle
├── work.php                # Add / Edit daily work (Field, Trolley, Products, Hourly, Custom)
├── work_history.php        # Filterable work history & QR triggers
├── rates.php               # Machine, Trolley & Product multi-unit rate master
├── expenses.php            # Tractor / Driver / Other expenses
├── payments.php            # Recovery payments, separate Advance ledger & Payment Links
├── due_list.php            # Outstanding due list & Direct Settle
├── pay.php                 # Public UPI Payment Link & QR checkout page
├── reports.php             # Reports & Excel/PDF export
└── settings.php            # Profile, UPI settings, security & Backup/Restore inventory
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

### Separate Android Companion API
The standalone Android project is maintained separately and connects to the REST endpoints under `http://<host>/AgroLedger/api/v1/` (`auth/login.php`, `sync.php`, `works.php`, `payments.php`, `payment_links.php`, etc.).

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
php tests\phase8_test.php
php tests\installer_test.php
php tests\backup_import_test.php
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
