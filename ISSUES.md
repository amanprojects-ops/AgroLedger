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
