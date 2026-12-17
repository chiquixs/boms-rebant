# REBANT Business Operation Management System (BOMS)

Aplikasi web manajemen operasional terpadu untuk bisnis *home living* dan *wall decoration* **REBANT**, yang mengintegrasikan pencatatan pesanan *e-commerce* (Shopee & TikTok Shop), alokasi stok *Make-to-Stock* (MTS), pemicuan produksi *Make-to-Order* (MTO), antrean produksi & pelacakan sisa bahan lembaran (*remnant* `SHEET`), pengadaan bahan baku (*Purchase Order* via email Brevo API v3), serta dasbor dan laporan penjualan bagi *Business Owner*.

---

## Identitas Tim

- **Kelompok**: Kelompok 1 — Kelas `SIB 3G` (Semester 5, Tahun Akademik `2026/2027`)
- **Program Studi**: D-IV Sistem Informasi Bisnis, Jurusan Teknologi Informasi, Politeknik Negeri Malang
- **Anggota Tim**:
  - Alyfa Zahra Qurrota Aini (`244107060057`)
  - Ganang Andika Kurnia P. (`244107060008`)
  - M. Miftahul Akmal (`244107060048`)
  - Nafisa Chiquita Finandra Putri (`244107060020`)

---

## Fitur Utama Berdasarkan Peran

| Peran (`roles.name`) | Cakupan Fitur Utama |
|---|---|
| **Admin** (`admin`) | Dashboard Admin (4 KPI, peringatan stok, tautan PO aktif, log terbaru), Order Management (input pesanan Shopee/TikTok Shop, alokasi MTS otomatis, selesaikan order), Master Kategori, Produk Induk & Variasi SKU (+ foto), Bahan Mentah (`SHEET`/`NON_SHEET`), Kalkulator BOM Otomatis (`AREA`/`FIXED`), Inventory & Riwayat Mutasi Stok, Procurement (Rekomendasi Restock & pelacakan PO berjalan, Material Shortage, CRUD Supplier, Buat PO & Kirim Email Brevo, Terima PO parsial/penuh), dan Log Aktivitas Admin. |
| **Production** (`produksi`) | Dashboard Produksi, Production Queue berprioritas (`ORDER` sebelum `RESTOCK`), eksekusi produksi bertahap multi-sesi per hari dengan perhitungan *remnant* bahan lembaran (`SheetStockAllocator`), pelaporan Material Shortage, Stock & Production Planning (restock MTS), dan Riwayat Produksi. |
| **Business Owner** (`bisnis owner`) | Dashboard Owner (KPI, pertumbuhan periode, progres produksi, grafik SVG penjualan per platform), Laporan Penjualan (`Total Omzet` vs `GMV`, ekspor PDF/Excel/CSV), Master Data (*read-only* 5 tab), User & Access Management (CRUD akun dengan proteksi Owner aktif terakhir), dan Log Aktivitas sistem. |

---

## Teknologi yang Digunakan

- **Backend**: PHP `^8.3`, Laravel Framework `^13.17`
- **Frontend**: Laravel Blade SSR, Vanilla JavaScript, Tailwind CSS `^4.0`, Vite `^8.0`, Flatpickr `^4.6`
- **Basis Data**: PostgreSQL (Supabase) untuk produksi; SQLite untuk pengembangan lokal / pengujian otomatis
- **Layanan Eksternal**: Brevo SMTP API v3 (pengiriman email Purchase Order HTML ke supplier)
- **Pengujian & Kualitas Kode**: PHPUnit `^12.5`, Playwright `^1.65` (Chromium E2E), Laravel Pint `^1.27`

---

## Prasyarat

Pastikan perangkat Anda telah memasang:

- **PHP** `>= 8.3` (dengan ekstensi `pdo_pgsql` atau `pdo_sqlite`, `mbstring`, `openssl`, `fileinfo`, `gd`)
- **Composer** `>= 2.x`
- **Node.js** `>= 20.x` dan **npm**
- **PostgreSQL** atau **SQLite** (bawaan PHP)

---

## Cara Menjalankan Aplikasi Secara Lokal

### 1. Kloning Repositori & Pasang Dependensi

```bash
git clone https://github.com/chiquixs/boms-rebant.git
cd boms-rebant

composer install
npm install
```

### 2. Konfigurasi Berkas Lingkungan (`.env`)

Salin `.env.example` menjadi `.env`, lalu bangkitkan `APP_KEY`:

```bash
cp .env.example .env
php artisan key:generate
```

Buka berkas `.env` dan sesuaikan konfigurasi berikut (tanpa mengunggah `.env` ke repositori):

```env
APP_NAME="REBANT BOMS"
APP_LOCALE=id
APP_FALLBACK_LOCALE=id

# Opsi A: SQLite lokal (paling cepat untuk uji coba)
DB_CONNECTION=sqlite
# Pastikan berkas database/database.sqlite telah dibuat

# Opsi B: PostgreSQL (Supabase / lokal)
# DB_CONNECTION=pgsql
# DB_HOST=<host-postgres>
# DB_PORT=5432
# DB_DATABASE=<nama-database>
# DB_USERNAME=<username-database>
# DB_PASSWORD=<password-database>

# Penyimpanan foto varian produk (default lokal: public)
PRODUCT_IMAGE_DISK=public

# Kata sandi untuk akun uji yang dibuat oleh DemoUserSeeder (isi sesuai pilihan Anda)
SEED_USER_PASSWORD=<isi-password-akun-uji-lokal>

# Opsional: Brevo SMTP API v3 untuk pengiriman email PO sungguhan ke supplier
# BREVO_API_KEY=<api-key-brevo-anda>
# BREVO_SENDER_EMAIL=<email-pengirim-terverifikasi>
# BREVO_SENDER_NAME="REBANT BOMS"
```

> **Catatan SQLite**: Jika menggunakan opsi SQLite, buat terlebih dahulu berkas kosong `database/database.sqlite` (di PowerShell: `New-Item -Path database/database.sqlite -ItemType File -Force`; di Linux/macOS: `touch database/database.sqlite`).

### 3. Migrasi Basis Data, Storage Link, dan Seeding Data Awal

Jalankan perintah berikut **secara berurutan** agar peran, akun uji, dan katalog awal REBANT (7 kategori, 7 bahan baku, 10 grup produk, 47 varian SKU, 17 resep BOM) terpasang dengan benar:

```bash
php artisan storage:link
php artisan migrate

# 1) Isi peran (admin, produksi, bisnis owner) & platform (Shopee, TikTok Shop)
php artisan db:seed --class=BaseDataSeeder

# 2) Buat 3 akun uji menggunakan SEED_USER_PASSWORD dari .env
php artisan db:seed --class=DemoUserSeeder

# 3) Isi data katalog produk, bahan baku, dan BOM awal REBANT
php artisan db:seed --class=RebantCatalogSeeder
```

### 4. Kompilasi Aset Frontend & Jalankan Server

Untuk mode produksi/uji lokal stabil:

```bash
npm run build
php artisan serve
```

Atau jika ingin menjalankan *hot-reload* Vite bersamaan (di terminal terpisah):

```bash
npm run dev
php artisan serve
```

Buka peramban dan akses **`http://127.0.0.1:8000`** (otomatis diarahkan ke `/login`).

---

## Akun Uji (Test Accounts)

Setelah menjalankan `DemoUserSeeder`, sistem menyediakan tiga akun uji aktif sesuai tiga peran aplikasi. Demi keamanan repositori (sesuai ketentuan PBL tanpa kata sandi rahasia di kode sumber), **kata sandi akun uji ditentukan melalui variabel `SEED_USER_PASSWORD` pada berkas `.env` lokal Anda**.

| Peran | Role DB | Email Akun Uji | Kata Sandi | Halaman Awal Setelah Login |
|---|---|---|---|---|
| **Business Owner** | `bisnis owner` | `owner@rebant.test` | Sesuai `SEED_USER_PASSWORD` di `.env` | `/owner/dashboard` |
| **Admin** | `admin` | `admin@rebant.test` | Sesuai `SEED_USER_PASSWORD` di `.env` | `/admin/orders` |
| **Production** | `produksi` | `production@rebant.test` | Sesuai `SEED_USER_PASSWORD` di `.env` | `/produksi/queue` |

> Untuk pengujian pada **aplikasi live/hosting**, akun uji khusus dosen dapat dilihat pada dokumen/catatan penyerahan internal (tidak dipublikasikan pada repositori publik).

---

## Menjalankan Pengujian Otomatis

Aplikasi dilengkapi pengujian otomatis **Dual-Layer** (PHPUnit & Playwright Chromium):

### 1. Layer 1 — PHPUnit Full Suite (`62` tests, `869` assertions)

Menjalankan pengujian fungsional, alur bisnis penuh (`J1`–`J7`), optimasi kueri (`BomsCache`), eksekusi produksi & *remnant* `SHEET`, BOM, procurement, dan manajemen pengguna pada SQLite `:memory:`:

```bash
php vendor/phpunit/phpunit/phpunit
```

### 2. Layer 2 — Playwright Chromium UI E2E (`8` journeys)

Pastikan peramban Chromium Playwright terpasang (`npx playwright install chromium`), lalu jalankan:

```bash
npm run test:e2e
```

### 3. Pemeriksaan Gaya Kode PHP (Laravel Pint)

```bash
php vendor/bin/pint --test
```

---

## Struktur Direktori Utama

```text
app/
├── Http/Controllers/
│   ├── Auth/           # LoginController
│   ├── Admin/          # Dashboard, Order, Product, Bom, Category, Material, Inventory, Procurement, Shortage, Supplier, ActivityLog
│   ├── Produksi/       # ProductionDashboard, ProductionQueue, StockPlanning, ProductionHistory
│   └── Owner/          # OwnerDashboard, SalesReport, MasterData, UserManagement, ActivityLog
├── Models/             # 23 model domain Eloquent (termasuk RawMaterialRemnant & ActivityLog)
├── Services/           # OrderStockService, SheetStockAllocator, PurchaseOrderNotifier, BrevoMailer
└── Support/            # BomsCache & CachedEloquentUserProvider
database/
├── migrations/         # 31 berkas migrasi (23 tabel domain aktif)
└── seeders/            # BaseDataSeeder, DemoUserSeeder, RebantCatalogSeeder + data CSV katalog
resources/
├── css/                # 27 berkas CSS modular berbasis variabel palet REBANT
├── js/                 # ui-effects.js (dialog & loader kustom) dan skrip interaktif modul
└── views/              # Template Blade per peran (auth, admin, produksi, owner)
tests/
├── Feature/            # Suite PHPUnit (FullBusinessFlowTest, QueryOptimizationTest, ProductionExecutionTest, dll.)
└── e2e/                # Suite Playwright Chromium (E2E-UI-01 s.d. E2E-UI-08)
```

---

## Keamanan Repositori

- Berkas `.env`, kata sandi produksi, kunci API (`BREVO_API_KEY`, `SUPABASE_S3_SECRET`), dan basis data lokal dikecualikan melalui `.gitignore`.
- Jangan pernah melakukan `git add -f .env` sebelum mengunggah perubahan ke GitHub.
