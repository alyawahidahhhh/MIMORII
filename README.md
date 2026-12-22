# 🍪 MIMORII — Aplikasi Pengelola Biaya Produksi Cemilan

Aplikasi berbasis **PHP Native (tanpa framework)**, **MySQL**, **HTML/CSS/JavaScript**, dan **Bootstrap 5** untuk menghitung biaya bahan baku, tenaga kerja langsung, overhead pabrik, HPP per unit, serta persetujuan Owner untuk toko cemilan **MIMORII**.

---

## Panduan Instalasi Melalui XAMPP / Localhost

### 1. Persiapan Folder Proyek
1. Pastikan **XAMPP** (PHP 7.4+ / PHP 8.x & MySQL/MariaDB) sudah terinstal.
2. Salin atau letakkan folder `MIMORII` ke dalam direktori web server XAMPP:
   - `C:\xampp\htdocs\MIMORII`
   *(Jika Anda menjalankan lewat PHP built-in server langsung dari folder proyek, lihat bagian alternatif di bawah).*

### 2. Menjalankan Apache & MySQL
1. Buka **XAMPP Control Panel**.
2. Klik **Start** pada layanan **Apache** dan **MySQL**.

### 3. Import Database MySQL
1. Buka browser dan akses `http://localhost/phpmyadmin`.
2. Klik menu **Import** (atau tab **SQL**).
3. Pilih file `database/mimorii.sql` dari folder proyek, lalu klik **Go / Import**.
4. Database `mimorii_db` beserta seluruh 10 tabel berelasi dan data awal demo akan otomatis dibuat.

### 4. Konfigurasi Koneksi (Opsional)
File konfigurasi database berada di `config/database.php`:
```php
define('DB_HOST', '127.0.0.1');
define('DB_PORT', '3306');
define('DB_NAME', 'mimorii_db');
define('DB_USER', 'root');
define('DB_PASS', '');
```
Ubah `DB_PASS` jika MySQL lokal Anda menggunakan password.

### 5. Akses Aplikasi di Browser
Buka browser dan kunjungi:
- `http://localhost/MIMORII`

*(Alternatif PHP Built-in Server tanpa htdocs)*:
Jalankan perintah berikut di dalam folder `MIMORII`:
```powershell
php -S localhost:8000
```
Lalu buka `http://localhost:8000`.

---

## Akun Login Demo

| Peran / Role | Username | Password | Hak Akses |
| :--- | :--- | :--- | :--- |
| **Admin** | `admin` | `admin123` | Mengelola seluruh master data, akun pengguna, pengaturan toko, Riwayat Penghapusan (Restore), Activity Log, dan laporan. |
| **Staff** | `staff` | `staff123` | Mengelola bahan baku, bulk input bahan, produk, membuat rencana & laporan biaya produksi. |
| **Owner** | `owner` | `owner123` | Melihat seluruh laporan, memeriksa rincian biaya produksi, memberikan persetujuan (`Disetujui`) atau penolakan (`Ditolak`) beserta catatan. |

---

## Ringkasan Fitur & Struktur Folder

- `database/mimorii.sql` — Skema MySQL lengkap (`users`, `app_settings`, `raw_materials`, `products`, `production_batches`, `production_materials`, `production_labor_costs`, `production_overhead_costs`, `approval_histories`, `activity_logs`) + data seed awal.
- `dashboard.php` — Ringkasan KPI, grafik Chart.js (komposisi biaya, tren per batch, perbandingan HPP vs harga jual), pemantauan stok minimum.
- `materials.php` & `materials_bulk.php` — CRUD bahan baku dengan ikon emoji, **Bulk Input** banyak bahan sekaligus, serta Import & Export Excel (`.xlsx`/`.xls`) & PDF.
- `products.php` — Kartu produk cemilan dengan ikon emoji, kalkulasi rata-rata HPP dan estimasi margin.
- `production_form.php`, `productions.php`, `production_detail.php`, `print_report.php` — Kalkulator biaya produksi otomatis (Bahan Baku + Tenaga Kerja + Overhead), perhitungan HPP/unit, cetak laporan resmi, dan download Excel/PDF.
- `approvals.php` — Alur persetujuan Owner (`Menunggu Persetujuan`, `Disetujui`, `Ditolak`) dengan catatan, nama owner, tanggal & jam persetujuan.
- `trash.php` & `activity_logs.php` — Keamanan data **Soft Delete** (`deleted_at`, `deleted_by`, `deleted_by_name`), pemulihan data (**Restore**), dan audit log seluruh aktivitas.
- `lib/` — Library Pure-PHP untuk membaca & membuat `.xlsx`, `.xls`, dan `.pdf` tanpa memerlukan Composer atau koneksi internet.
