# Office Inventory & Borrowing Management System (`inventaris-kantor-web`)

A web-based office inventory, asset borrowing, and fine management application built with native PHP, MySQL/MariaDB, Bootstrap 5, and Progressive Web App (PWA) support.

---

## Project Overview

**Office Inventory & Borrowing Management System** centralizes the tracking of company assets and formalizes departmental borrowing workflows. It separates responsibilities between **Inventory Managers** (who oversee stock, approvals, returns, fine verification, and reporting) and **Department Heads / Kepala Departemen** (who manage department staff, submit borrowing requests or formal borrowing letters, request returns, and settle invoices/fines).

---

## Background

Managing office assets such as laptops, projectors, meeting rooms, furniture, and operational vehicles through spreadsheets or paper forms often leads to stock mismatches, unclear accountability, delayed returns, and manual billing errors. This system digitizes the end-to-end lifecycle—from asset cataloging and formal borrowing letters to return inspections and fine verification.

---

## Project Objectives

- Provide a centralized, real-time catalog of office assets with stock and condition tracking.
- Enforce a structured, auditable borrowing and approval workflow across departments.
- Support both direct borrowing requests and formal borrowing letters (*Surat Peminjaman*) with printable views.
- Track rental fees, deposits, late returns, damage charges, and payment verification.
- Provide downloadable borrowing reports (CSV) and a modular RESTful API endpoint (`/api/v1/`) for external integration.

---

## Key Features

### Authentication & Role-Based Access Control (RBAC)
- Session-based authentication (`login.php`, `register.php`, `logout.php`) using `password_hash` / `password_verify` (bcrypt).
- Two distinct roles:
  - **`inventory_manager`** — Full access to the `/admin` management panel.
  - **`kepala_departemen`** — Access to the `/user` departmental panel.
- Account registration approval, editing, blocking, and unblocking by the Inventory Manager (`admin/users/`).

### Inventory & Category Management
- Full CRUD for inventory items (`admin/barang/`) with item codes, categories, quantities (total & available), storage location, condition (`Baik`, `Rusak`, `Maintenance`, `Hilang`), rental rate, and deposit rules.
- Category management (`admin/barang/kategori.php`) and pricing configuration (`admin/barang/set_harga.php`).
- Dual catalog experience for department heads: classic Bootstrap view (`user/barang/index.php`) and a reactive **Vue 3 + Tailwind CSS** catalog (`user/barang/index_vue.php`).

### Borrowing & Formal Borrowing Letter (*Surat Peminjaman*) Workflow
- Departmental staff registry (`user/karyawan/`) so Department Heads can assign borrowed assets to specific employees.
- Multi-stage formal borrowing letter workflow (`draft` → `dikirim` → `disetujui` / `ditolak` → `sedang_digunakan` → `menunggu_konfirmasi_kembali` → `pending_payment` / `paid_waiting_confirm` → `selesai`).
- Printable formal borrowing letter view (`admin/surat_peminjaman/print.php`, `user/surat_peminjaman/print.php`) and approval audit logs.
- Direct borrowing workflow (`user/peminjaman/`, `admin/peminjaman/`).

### Returns, Billing & Fine Verification
- User-initiated return requests (`user/pengembalian/`, `user/peminjaman/ajukan_pengembalian.php`) and admin inspection/processing (`admin/pengembalian/`).
- Automated status updater (`admin/cron/update_status_peminjaman.php`) to transition approved borrowings to ongoing/late and calculate overdue fines.
- Invoice and fine settlement workflow (`user/tagihan/`, `user/peminjaman/bayar_tagihan.php`) supporting payment proof uploads and QRIS reference (`assets/images/qris_payment.png`), verified by the Inventory Manager (`admin/pembayaran_denda/`).

### Reporting & Optional Modules
- Summary dashboard and borrowing reports (`admin/laporan/`) with UTF-8 BOM **CSV export** (`admin/laporan/export_peminjaman.php`).
- **PWA Support**: Web app manifest (`manifest.json`) and service worker (`service-worker.js`).
- **RESTful API v1** (`api/v1/index.php`): JSON endpoints with HMAC-SHA256 Bearer token authentication.
- **Optional Helper Libraries** (`lib/`): SMTP email notifications via PHPMailer (`lib/email_notification.php`), QR code generation via Endroid QR Code (`lib/qrcode.php`), and optional Redis caching (`lib/cache.php`).

---

## Application Screenshots

> **Note:** Visual screenshots are currently pending capture. To add screenshots, place `.png` captures from your local instance into `docs/screenshots/` (for example: `login.png`, `admin-dashboard.png`, `admin-barang.png`, `user-katalog-vue.png`, `admin-surat-peminjaman.png`) and link them here before final release.

---

## Technology Stack

| Layer | Technology |
|---|---|
| **Backend** | Native PHP (`>= 7.4`, tested on PHP `8.3.30`) |
| **Database** | MySQL 5.7+ / MariaDB 10.3+ (`mysqli` & `PDO`) |
| **Frontend UI** | Bootstrap 5 (`5.1.3` / `5.3.0`), Font Awesome 6, Bootstrap Icons, Custom CSS/JS |
| **Interactive Catalog** | Vue 3 & Tailwind CSS (CDN, on `user/barang/index_vue.php`) |
| **PWA** | Web App Manifest (`manifest.json`) & Service Worker (`service-worker.js`) |
| **Optional PHP Packages** | `phpmailer/phpmailer` (`^6.8`), `endroid/qr-code` (`^5.0`), `ext-redis` |

---

## System Architecture

```text
inventaris-kantor-web/
├── admin/                  # Inventory Manager panel (dashboard, barang, peminjaman, surat, pengembalian, denda, laporan, users, cron)
├── api/v1/                 # RESTful API v1 controller (HMAC-SHA256 Bearer token auth)
├── assets/                 # Custom CSS, JS, PWA icons, and static payment QRIS asset
├── config/                 # Environment loader and MySQLi/PDO database connection
├── database/               # Sanitized SQL schema and sample seed data (schema.sql)
├── docs/screenshots/       # Directory for application screenshots
├── lib/                    # Core auth, helper functions, email, QR code, and Redis cache helpers
├── logs/                   # Local runtime logs (ignored by Git)
├── uploads/                # Local user uploads (ignored by Git)
├── user/                   # Department Head panel (dashboard, catalog, employees, borrowing, returns, invoices, profile)
├── views/default/          # Shared layout partials (header, footer, navbar, sidebars, alerts)
├── .env.example            # Environment variable template
├── .htaccess               # Apache headers, caching, and compression rules
├── composer.json           # Composer package manifest
├── index.php               # Entry point & role-based redirect
├── login.php               # User login page
├── logout.php              # Session termination
├── manifest.json           # PWA manifest
├── register.php            # New Department Head registration
└── service-worker.js       # PWA offline/cache worker
```

---

## Database Structure

The database schema in [`database/schema.sql`](database/schema.sql) defines **15 relational tables**:

| Table | Purpose |
|---|---|
| `users` | User accounts (`inventory_manager`, `kepala_departemen`) and account status |
| `karyawan` | Employees registered under each Department Head |
| `kategori` | Asset categories and default paid/free flags |
| `barang` | Office assets, stock totals, availability, condition, rental fee, and deposit |
| `peminjaman` | Direct borrowing transaction headers and payment status |
| `peminjaman_detail` | Line items and return conditions for direct borrowings |
| `permintaan_pengembalian` | User-submitted return requests for direct borrowings |
| `pengembalian` | Verified return records and deposit deductions/refunds |
| `tagihan_denda` | Late/damage/loss fine invoices |
| `pembayaran_denda` | Fine payment submissions and admin verification status |
| `surat_peminjaman` | Formal departmental borrowing letters and full lifecycle tracking |
| `surat_peminjaman_detail` | Line items attached to formal borrowing letters |
| `surat_peminjaman_approval_log` | Approval audit trail for formal borrowing letters |
| `settings` | System configuration key-value pairs (deposit toggle, daily fine rate, company info) |
| `log_aktivitas` | User activity and authentication audit log |

---

## Installation Guide

### Prerequisites
- PHP `7.4` or higher (`mysqli`, `pdo_mysql`, `json`, `mbstring`, `gd` extensions enabled)
- MySQL `5.7+` or MariaDB `10.3+`
- Apache / Laragon / XAMPP (or PHP built-in development server)
- Composer *(optional — required only if using PHPMailer or Endroid QR Code)*

### Setup Steps

1. **Clone the repository** into your web server root (for example, `C:\laragon\www\inventaris` or `/var/www/html/inventaris`):
   ```bash
   git clone https://github.com/guasyifa9-del/inventaris-kantor-web.git inventaris
   cd inventaris
   ```

2. **Install optional PHP dependencies** *(if using email notifications or QR code generation)*:
   ```bash
   composer install
   ```

3. **Create the environment file**:
   ```bash
   cp .env.example .env
   ```

4. **Create and import the database**:
   ```sql
   CREATE DATABASE inventaris_kantor CHARACTER SET utf8mb4 COLLATE utf8mb4_general_ci;
   ```
   Import [`database/schema.sql`](database/schema.sql):
   ```bash
   mysql -u root -p inventaris_kantor < database/schema.sql
   ```

5. **Ensure writable directories** (on Linux/macOS):
   ```bash
   chmod -R 775 uploads/ logs/
   ```

---

## Environment Configuration

Edit `.env` according to your local environment:

```env
# Database Configuration
DB_HOST=localhost
DB_PORT=3306
DB_NAME=inventaris_kantor
DB_USER=root
DB_PASSWORD=

# Application Path & Theme
BASE_PATH=/inventaris
THEME=default

# Security Keys (set strong random values outside local demo)
JWT_SECRET=change-this-to-random-string-for-jwt-security
QR_SECRET=change-this-to-random-string-for-qr-signature

# Optional SMTP & Redis Settings
SMTP_HOST=smtp.gmail.com
SMTP_PORT=587
SMTP_USER=your-email@gmail.com
SMTP_PASS=your-app-password
REDIS_HOST=127.0.0.1
REDIS_PORT=6379
```

---

## How to Run

### Option 1 — Using Laragon / XAMPP / Apache
1. Place the project folder at `<webroot>/inventaris` (so `BASE_PATH=/inventaris` resolves correctly).
2. Start Apache and MySQL.
3. Open `http://localhost/inventaris/` in your browser.

### Option 2 — Using PHP Built-in Server
Run from the parent directory of the `inventaris` folder so `/inventaris/...` URLs map cleanly:
```bash
cd ..
php -S 127.0.0.1:8080
```
Then open `http://127.0.0.1:8080/inventaris/`.

### Demo Accounts (from `database/schema.sql`)
- **Inventory Manager (Admin):** username `inventory_manager` | password `password`
- **Department Head (HR):** username `kepala_hr` | password `password`
- **Department Head (Finance):** username `kepala_finance` | password `password`

> **Security Notice:** Change all default demo passwords and set strong random `JWT_SECRET` / `QR_SECRET` values before deploying beyond a local environment.

---

## Project Status

- Local application tested and syntax-checked across all `80` PHP files (`0` syntax errors).
- Core inventory, borrowing, formal letter (*Surat Peminjaman*), return, fine verification, and CSV report modules implemented.
- Screenshots pending addition to `docs/screenshots/`.

---

## Developer Information

- **Developer:** Lutfii (`@guasyifa9-del`)
- **GitHub:** https://github.com/guasyifa9-del
- **License:** MIT (as declared in [`composer.json`](composer.json))
