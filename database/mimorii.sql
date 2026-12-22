-- ============================================================
-- DATABASE: MIMORII - Aplikasi Pengelola Biaya Produksi Cemilan
-- Kompatibel dengan MySQL 5.7+ / 8.0+ & MariaDB 10.4+ (XAMPP)
-- ============================================================

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
SET time_zone = "+07:00";


  
 
-- ------------------------------------------------------------
-- 1. Tabel Pengguna (Users)
-- ------------------------------------------------------------
DROP TABLE IF EXISTS `activity_logs`;
DROP TABLE IF EXISTS `approval_histories`;
DROP TABLE IF EXISTS `production_overhead_costs`;
DROP TABLE IF EXISTS `production_labor_costs`;
DROP TABLE IF EXISTS `production_materials`;
DROP TABLE IF EXISTS `production_batches`;
DROP TABLE IF EXISTS `products`;
DROP TABLE IF EXISTS `raw_materials`;
DROP TABLE IF EXISTS `app_settings`;
DROP TABLE IF EXISTS `users`;

CREATE TABLE `users` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `username` VARCHAR(50) NOT NULL,
  `full_name` VARCHAR(100) NOT NULL,
  `email` VARCHAR(120) DEFAULT NULL,
  `password_hash` VARCHAR(255) NOT NULL,
  `role` ENUM('admin', 'staff', 'owner') NOT NULL DEFAULT 'staff',
  `avatar_emoji` VARCHAR(16) NOT NULL DEFAULT '👤',
  `is_active` TINYINT(1) NOT NULL DEFAULT 1,
  `last_login_at` DATETIME DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  `deleted_by` INT UNSIGNED DEFAULT NULL,
  `deleted_by_name` VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_users_username` (`username`),
  KEY `idx_users_role_active` (`role`, `is_active`),
  KEY `idx_users_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 2. Tabel Pengaturan Aplikasi
-- ------------------------------------------------------------
CREATE TABLE `app_settings` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `setting_key` VARCHAR(80) NOT NULL,
  `setting_value` TEXT,
  `setting_label` VARCHAR(120) NOT NULL,
  `updated_by` INT UNSIGNED DEFAULT NULL,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_setting_key` (`setting_key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 3. Tabel Bahan Baku (Raw Materials) - dengan Soft Delete
-- ------------------------------------------------------------
CREATE TABLE `raw_materials` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Bahan Utama',
  `unit` VARCHAR(30) NOT NULL DEFAULT 'gram',
  `unit_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `stock_qty` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `min_stock` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `icon_emoji` VARCHAR(16) NOT NULL DEFAULT '🥣',
  `supplier` VARCHAR(120) DEFAULT NULL,
  `notes` TEXT,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  `deleted_by` INT UNSIGNED DEFAULT NULL,
  `deleted_by_name` VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_raw_materials_code` (`code`),
  KEY `idx_raw_materials_category` (`category`),
  KEY `idx_raw_materials_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 4. Tabel Produk Cemilan MIMORII - dengan Soft Delete
-- ------------------------------------------------------------
CREATE TABLE `products` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `code` VARCHAR(30) NOT NULL,
  `name` VARCHAR(120) NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Cemilan Kering',
  `unit` VARCHAR(30) NOT NULL DEFAULT 'Pouch',
  `selling_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `icon_emoji` VARCHAR(16) NOT NULL DEFAULT '🍪',
  `description` TEXT,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  `deleted_by` INT UNSIGNED DEFAULT NULL,
  `deleted_by_name` VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_products_code` (`code`),
  KEY `idx_products_category` (`category`),
  KEY `idx_products_deleted_at` (`deleted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 5. Tabel Rencana & Laporan Biaya Produksi (Production Batches)
-- ------------------------------------------------------------
CREATE TABLE `production_batches` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_code` VARCHAR(40) NOT NULL,
  `product_id` INT UNSIGNED NOT NULL,
  `production_period` VARCHAR(100) NOT NULL,
  `production_date` DATE NOT NULL,
  `quantity_produced` DECIMAL(15,2) NOT NULL DEFAULT 1.00,
  `total_material_cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_labor_cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_overhead_cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `total_production_cost` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `hpp_per_unit` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `notes` TEXT,
  `approval_status` ENUM('Draft', 'Menunggu Persetujuan', 'Disetujui', 'Ditolak') NOT NULL DEFAULT 'Menunggu Persetujuan',
  `submitted_at` DATETIME DEFAULT NULL,
  `approved_by` INT UNSIGNED DEFAULT NULL,
  `approved_by_name` VARCHAR(100) DEFAULT NULL,
  `approved_at` DATETIME DEFAULT NULL,
  `approval_notes` TEXT,
  `created_by` INT UNSIGNED DEFAULT NULL,
  `created_by_name` VARCHAR(100) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  `updated_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  `deleted_at` DATETIME DEFAULT NULL,
  `deleted_by` INT UNSIGNED DEFAULT NULL,
  `deleted_by_name` VARCHAR(100) DEFAULT NULL,
  PRIMARY KEY (`id`),
  UNIQUE KEY `uq_batch_code` (`batch_code`),
  KEY `idx_batch_product` (`product_id`),
  KEY `idx_batch_status` (`approval_status`),
  KEY `idx_batch_date` (`production_date`),
  KEY `idx_batch_deleted_at` (`deleted_at`),
  CONSTRAINT `fk_batch_product` FOREIGN KEY (`product_id`) REFERENCES `products` (`id`) ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 6. Tabel Rincian Penggunaan Bahan Baku per Produksi
-- ------------------------------------------------------------
CREATE TABLE `production_materials` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT UNSIGNED NOT NULL,
  `raw_material_id` INT UNSIGNED DEFAULT NULL,
  `material_code` VARCHAR(30) NOT NULL,
  `material_name` VARCHAR(120) NOT NULL,
  `material_emoji` VARCHAR(16) NOT NULL DEFAULT '🥣',
  `unit` VARCHAR(30) NOT NULL DEFAULT 'gram',
  `qty_used` DECIMAL(15,3) NOT NULL DEFAULT 0.000,
  `unit_price` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  PRIMARY KEY (`id`),
  KEY `idx_pm_batch` (`batch_id`),
  KEY `idx_pm_material` (`raw_material_id`),
  CONSTRAINT `fk_pm_batch` FOREIGN KEY (`batch_id`) REFERENCES `production_batches` (`id`) ON DELETE CASCADE ON UPDATE CASCADE,
  CONSTRAINT `fk_pm_material` FOREIGN KEY (`raw_material_id`) REFERENCES `raw_materials` (`id`) ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 7. Tabel Biaya Tenaga Kerja Langsung per Produksi
-- ------------------------------------------------------------
CREATE TABLE `production_labor_costs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT UNSIGNED NOT NULL,
  `role_name` VARCHAR(120) NOT NULL,
  `worker_count` INT UNSIGNED NOT NULL DEFAULT 1,
  `work_duration` DECIMAL(10,2) NOT NULL DEFAULT 1.00,
  `duration_unit` VARCHAR(30) NOT NULL DEFAULT 'Hari',
  `rate` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `subtotal` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `notes` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_pl_batch` (`batch_id`),
  CONSTRAINT `fk_pl_batch` FOREIGN KEY (`batch_id`) REFERENCES `production_batches` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 8. Tabel Biaya Overhead Pabrik per Produksi
-- ------------------------------------------------------------
CREATE TABLE `production_overhead_costs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT UNSIGNED NOT NULL,
  `overhead_name` VARCHAR(120) NOT NULL,
  `category` VARCHAR(60) NOT NULL DEFAULT 'Operasional',
  `amount` DECIMAL(15,2) NOT NULL DEFAULT 0.00,
  `notes` VARCHAR(255) DEFAULT NULL,
  PRIMARY KEY (`id`),
  KEY `idx_po_batch` (`batch_id`),
  CONSTRAINT `fk_po_batch` FOREIGN KEY (`batch_id`) REFERENCES `production_batches` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 9. Tabel Riwayat Persetujuan Owner
-- ------------------------------------------------------------
CREATE TABLE `approval_histories` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `batch_id` INT UNSIGNED NOT NULL,
  `status` ENUM('Menunggu Persetujuan', 'Disetujui', 'Ditolak') NOT NULL,
  `acted_by` INT UNSIGNED DEFAULT NULL,
  `acted_by_name` VARCHAR(100) NOT NULL,
  `acted_by_role` VARCHAR(30) NOT NULL,
  `notes` TEXT,
  `acted_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_ah_batch` (`batch_id`),
  CONSTRAINT `fk_ah_batch` FOREIGN KEY (`batch_id`) REFERENCES `production_batches` (`id`) ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ------------------------------------------------------------
-- 10. Tabel Log Aktivitas (Activity Log)
-- ------------------------------------------------------------
CREATE TABLE `activity_logs` (
  `id` INT UNSIGNED NOT NULL AUTO_INCREMENT,
  `user_id` INT UNSIGNED DEFAULT NULL,
  `user_name` VARCHAR(100) NOT NULL,
  `user_role` VARCHAR(30) NOT NULL,
  `action_type` VARCHAR(40) NOT NULL,
  `module` VARCHAR(50) NOT NULL,
  `record_id` INT UNSIGNED DEFAULT NULL,
  `description` TEXT NOT NULL,
  `ip_address` VARCHAR(45) DEFAULT NULL,
  `created_at` DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (`id`),
  KEY `idx_al_action` (`action_type`),
  KEY `idx_al_module` (`module`),
  KEY `idx_al_created_at` (`created_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ============================================================
-- DATA AWAL (SEED DATA)
-- Password akun demo:
--   admin : admin123
--   staff : staff123
--   owner : owner123
-- ============================================================

INSERT INTO `users` (`id`, `username`, `full_name`, `email`, `password_hash`, `role`, `avatar_emoji`, `is_active`, `created_at`) VALUES
(1, 'admin', 'Budi Santoso (Admin)', 'admin@mimorii.id', '$2y$10$41ei8QBDnO8D5fhqFkYw2.IBRFrAxuWRk0z8vCYxFPTAJHLzs/JWq', 'admin', '🛡️', 1, '2026-12-01 08:00:00'),
(2, 'staff', 'Sari Rahmawati (Staff Produksi)', 'staff@mimorii.id', '$2y$10$E/JIKlwiSnQR26RMNo7KPe5lpvhx3xNLc/sJVeT/3bRkpT6EnKhrW', 'staff', '👩‍🍳', 1, '2026-12-01 08:05:00'),
(3, 'owner', 'Ibu Rini Wijaya (Owner MIMORII)', 'owner@mimorii.id', '$2y$10$HeajW37QR064o0JTSTIQr.p7p7m2ipv210obFrjRpxLu0901vJOKu', 'owner', '👑', 1, '2026-12-01 08:10:00');

INSERT INTO `app_settings` (`setting_key`, `setting_value`, `setting_label`) VALUES
('store_name', 'MIMORII Snack & Cemilan', 'Nama Usaha / Toko'),
('store_tagline', 'Cemilan Renyah, Gurih & Berkualitas', 'Tagline Usaha'),
('store_address', 'Jl. Melati Indah No. 48, Bandung, Jawa Barat', 'Alamat Usaha'),
('store_phone', '0812-3456-7890', 'Nomor Telepon / WhatsApp'),
('owner_title', 'Owner MIMORII Snack', 'Jabatan Penyetuju Laporan'),
('batch_prefix', 'PRD-MMR', 'Prefix Kode Produksi'),
('material_prefix', 'BHN', 'Prefix Kode Bahan Baku'),
('product_prefix', 'SNK', 'Prefix Kode Produk'),
('report_footer_note', 'Dokumen ini dihasilkan secara otomatis oleh Sistem Biaya Produksi MIMORII.', 'Catatan Kaki Laporan');

INSERT INTO `raw_materials` (`id`, `code`, `name`, `category`, `unit`, `unit_price`, `stock_qty`, `min_stock`, `icon_emoji`, `supplier`, `notes`, `created_by`) VALUES
(1, 'BHN-001', 'Tepung Terigu Protein Sedang', 'Tepung & Adonan', 'kg', 13500.00, 45.00, 10.00, '🌾', 'Toko Bahan Kue Jaya', 'Untuk adonan cookies dan stik renyah', 1),
(2, 'BHN-002', 'Tepung Tapioka Halus', 'Tepung & Adonan', 'kg', 12000.00, 60.00, 15.00, '🥣', 'CV Sumber Pangan', 'Bahan utama keripik kaca & basreng', 1),
(3, 'BHN-003', 'Baso Ikan Segar Olahan', 'Bahan Utama', 'kg', 38000.00, 30.00, 10.00, '🍢', 'UD Laut Segar', 'Bahan baku basreng daun jeruk', 1),
(4, 'BHN-004', 'Keju Cheddar Parut', 'Perasa & Topping', 'kg', 68000.00, 12.00, 3.00, '🧀', 'Distributor Dairy Nusantara', 'Keju parut premium untuk cookies dan makaroni', 1),
(5, 'BHN-005', 'Cokelat Bubuk & Couverture', 'Perasa & Topping', 'kg', 78000.00, 14.00, 4.00, '🍫', 'Cokelat Kita Bandung', 'Untuk brownies crispy dan cookies', 1),
(6, 'BHN-006', 'Gula Halus Murni', 'Pemanis', 'kg', 17500.00, 25.00, 5.00, '🍬', 'Toko Bahan Kue Jaya', 'Gula halus ayak untuk kue kering', 1),
(7, 'BHN-007', 'Mentega & Margarin Blend', 'Lemak & Minyak', 'kg', 34000.00, 20.00, 5.00, '🧈', 'Toko Bahan Kue Jaya', 'Memberi aroma gurih dan tekstur renyah', 1),
(8, 'BHN-008', 'Minyak Goreng Sawit Kemasan', 'Lemak & Minyak', 'liter', 18000.00, 50.00, 12.00, '🛢️', 'Agen Sembako Makmur', 'Minyak goreng jernih untuk menggoreng snack', 1),
(9, 'BHN-009', 'Cabai Bubuk Pedas Level 5', 'Bumbu & Rempah', 'kg', 56000.00, 10.00, 2.50, '🌶️', 'Rempah Nusantara', 'Bumbu pedas khas MIMORII', 1),
(10, 'BHN-010', 'Daun Jeruk Kering Iris', 'Bumbu & Rempah', 'kg', 48000.00, 5.00, 1.00, '🍃', 'Rempah Nusantara', 'Aroma segar untuk basreng dan keripik', 1),
(11, 'BHN-011', 'Bawang Putih & Kaldu Jamur', 'Bumbu & Rempah', 'kg', 42000.00, 8.00, 2.00, '🧄', 'CV Bumbu Dapur', 'Penyedap gurih non-MSG berlebih', 1),
(12, 'BHN-012', 'Telur Ayam Segar', 'Bahan Utama', 'kg', 29000.00, 16.00, 4.00, '🥚', 'Peternakan Sejahtera', 'Bahan pengikat adonan cookies & brownies', 1),
(13, 'BHN-013', 'Standing Pouch Aluminium 150g', 'Kemasan', 'pcs', 950.00, 1200.00, 250.00, '📦', 'Packindo Kemasan', 'Kemasan kedap udara anti melempem', 1),
(14, 'BHN-014', 'Stiker Label Brand MIMORII', 'Kemasan', 'pcs', 350.00, 1500.00, 300.00, '🏷️', 'Percetakan Warna Ceria', 'Stiker glossy tahan minyak', 1);

INSERT INTO `products` (`id`, `code`, `name`, `category`, `unit`, `selling_price`, `icon_emoji`, `description`, `created_by`) VALUES
(1, 'SNK-001', 'Basreng Daun Jeruk Pedas', 'Cemilan Gurih & Pedas', 'Pouch 150g', 15000.00, '🌶️', 'Baso goreng renyah berbumbu cabai dan irisan daun jeruk wangi.', 1),
(2, 'SNK-002', 'Cookies Cokelat Keju Lumer', 'Kue Kering', 'Toples 250g', 28000.00, '🍪', 'Cookies panggang renyah perpaduan cokelat premium dan keju cheddar.', 1),
(3, 'SNK-003', 'Keripik Kaca Renyah Pedas', 'Keripik', 'Pouch 150g', 13000.00, '🍘', 'Keripik tipis transparan berbahan tapioka dengan bumbu pedas gurih.', 1),
(4, 'SNK-004', 'Brownies Crispy Almond', 'Cemilan Manis', 'Pouch 150g', 22000.00, '🍫', 'Keripik brownies panggang tipis dengan rasa cokelat pekat.', 1),
(5, 'SNK-005', 'Makaroni Bantet Keju Pedas', 'Cemilan Gurih & Pedas', 'Pouch 150g', 14000.00, '🧀', 'Makaroni renyah gurih rasa keju pedas favorit anak muda.', 1);

-- Batch 1: Disetujui
INSERT INTO `production_batches` (`id`, `batch_code`, `product_id`, `production_period`, `production_date`, `quantity_produced`, `total_material_cost`, `total_labor_cost`, `total_overhead_cost`, `total_production_cost`, `hpp_per_unit`, `notes`, `approval_status`, `submitted_at`, `approved_by`, `approved_by_name`, `approved_at`, `approval_notes`, `created_by`, `created_by_name`, `created_at`) VALUES
(1, 'PRD-MMR-202612-001', 1, 'Minggu 1 Desember 2026', '2026-12-03', 200.00, 1086000.00, 270000.00, 185000.00, 1541000.00, 7705.00, 'Produksi rutin awal bulan untuk stok toko dan reseller.', 'Disetujui', '2026-12-03 15:30:00', 3, 'Ibu Rini Wijaya (Owner MIMORII)', '2026-12-03 17:15:00', 'Perhitungan sudah efisien, lanjutkan standar takaran bumbu ini.', 2, 'Sari Rahmawati (Staff Produksi)', '2026-12-03 14:20:00'),
(2, 'PRD-MMR-202612-002', 2, 'Minggu 1 Desember 2026', '2026-12-05', 120.00, 1302000.00, 320000.00, 210000.00, 1832000.00, 15266.67, 'Batch khusus pesanan paket hampers akhir tahun.', 'Disetujui', '2026-12-05 16:00:00', 3, 'Ibu Rini Wijaya (Owner MIMORII)', '2026-12-05 19:10:00', 'Margin bagus dengan harga jual Rp 28.000/toples. Disetujui.', 2, 'Sari Rahmawati (Staff Produksi)', '2026-12-05 15:00:00'),
(3, 'PRD-MMR-202612-003', 4, 'Minggu 2 Desember 2026', '2026-12-09', 150.00, 1142500.00, 260000.00, 195000.00, 1597500.00, 10650.00, 'Rencana produksi brownies crispy varian cokelat pekat.', 'Menunggu Persetujuan', '2026-12-09 11:20:00', NULL, NULL, NULL, NULL, 2, 'Sari Rahmawati (Staff Produksi)', '2026-12-09 10:45:00'),
(4, 'PRD-MMR-202612-004', 3, 'Minggu 2 Desember 2026', '2026-12-10', 180.00, 830000.00, 280000.00, 240000.00, 1350000.00, 7500.00, 'Produksi keripik kaca pedas batch kedua.', 'Ditolak', '2026-12-10 13:00:00', 3, 'Ibu Rini Wijaya (Owner MIMORII)', '2026-12-10 14:40:00', 'Biaya overhead listrik/gas terlalu tinggi dibanding minggu lalu, mohon cek ulang tarif gas & kemasan.', 2, 'Sari Rahmawati (Staff Produksi)', '2026-12-10 12:15:00');

-- Rincian Bahan Baku Batch 1 (Basreng 200 pouch)
INSERT INTO `production_materials` (`batch_id`, `raw_material_id`, `material_code`, `material_name`, `material_emoji`, `unit`, `qty_used`, `unit_price`, `subtotal`) VALUES
(1, 3, 'BHN-003', 'Baso Ikan Segar Olahan', '🍢', 'kg', 14.000, 38000.00, 532000.00),
(1, 8, 'BHN-008', 'Minyak Goreng Sawit Kemasan', '🛢️', 'liter', 8.000, 18000.00, 144000.00),
(1, 9, 'BHN-009', 'Cabai Bubuk Pedas Level 5', '🌶️', 'kg', 1.500, 56000.00, 84000.00),
(1, 10, 'BHN-010', 'Daun Jeruk Kering Iris', '🍃', 'kg', 0.500, 48000.00, 24000.00),
(1, 11, 'BHN-011', 'Bawang Putih & Kaldu Jamur', '🧄', 'kg', 1.000, 42000.00, 42000.00),
(1, 13, 'BHN-013', 'Standing Pouch Aluminium 150g', '📦', 'pcs', 200.000, 950.00, 190000.00),
(1, 14, 'BHN-014', 'Stiker Label Brand MIMORII', '🏷️', 'pcs', 200.000, 350.00, 70000.00),

-- Batch 2 (Cookies 120 toples)
(2, 1, 'BHN-001', 'Tepung Terigu Protein Sedang', '🌾', 'kg', 12.000, 13500.00, 162000.00),
(2, 4, 'BHN-004', 'Keju Cheddar Parut', '🧀', 'kg', 4.000, 68000.00, 272000.00),
(2, 5, 'BHN-005', 'Cokelat Bubuk & Couverture', '🍫', 'kg', 3.500, 78000.00, 273000.00),
(2, 6, 'BHN-006', 'Gula Halus Murni', '🍬', 'kg', 5.000, 17500.00, 87500.00),
(2, 7, 'BHN-007', 'Mentega & Margarin Blend', '🧈', 'kg', 6.500, 34000.00, 221000.00),
(2, 12, 'BHN-012', 'Telur Ayam Segar', '🥚', 'kg', 4.500, 29000.00, 130500.00),
(2, 13, 'BHN-013', 'Standing Pouch Aluminium 150g', '📦', 'pcs', 120.000, 950.00, 114000.00),
(2, 14, 'BHN-014', 'Stiker Label Brand MIMORII', '🏷️', 'pcs', 120.000, 350.00, 42000.00),

-- Batch 3 (Brownies Crispy 150 pouch)
(3, 1, 'BHN-001', 'Tepung Terigu Protein Sedang', '🌾', 'kg', 8.000, 13500.00, 108000.00),
(3, 5, 'BHN-005', 'Cokelat Bubuk & Couverture', '🍫', 'kg', 6.000, 78000.00, 468000.00),
(3, 6, 'BHN-006', 'Gula Halus Murni', '🍬', 'kg', 6.000, 17500.00, 105000.00),
(3, 7, 'BHN-007', 'Mentega & Margarin Blend', '🧈', 'kg', 4.000, 34000.00, 136000.00),
(3, 12, 'BHN-012', 'Telur Ayam Segar', '🥚', 'kg', 4.500, 29000.00, 130500.00),
(3, 13, 'BHN-013', 'Standing Pouch Aluminium 150g', '📦', 'pcs', 150.000, 950.00, 142500.00),
(3, 14, 'BHN-014', 'Stiker Label Brand MIMORII', '🏷️', 'pcs', 150.000, 350.00, 52500.00),

-- Batch 4 (Keripik Kaca 180 pouch)
(4, 2, 'BHN-002', 'Tepung Tapioka Halus', '🥣', 'kg', 18.000, 12000.00, 216000.00),
(4, 8, 'BHN-008', 'Minyak Goreng Sawit Kemasan', '🛢️', 'liter', 6.000, 18000.00, 108000.00),
(4, 9, 'BHN-009', 'Cabai Bubuk Pedas Level 5', '🌶️', 'kg', 2.500, 56000.00, 140000.00),
(4, 10, 'BHN-010', 'Daun Jeruk Kering Iris', '🍃', 'kg', 1.000, 48000.00, 48000.00),
(4, 11, 'BHN-011', 'Bawang Putih & Kaldu Jamur', '🧄', 'kg', 2.000, 42000.00, 84000.00),
(4, 13, 'BHN-013', 'Standing Pouch Aluminium 150g', '📦', 'pcs', 180.000, 950.00, 171000.00),
(4, 14, 'BHN-014', 'Stiker Label Brand MIMORII', '🏷️', 'pcs', 180.000, 350.00, 63000.00);

-- Data batch 1..4 sudah disinkronkan antara rincian dan total biaya

-- Tenaga Kerja Langsung
INSERT INTO `production_labor_costs` (`batch_id`, `role_name`, `worker_count`, `work_duration`, `duration_unit`, `rate`, `subtotal`, `notes`) VALUES
(1, 'Juru Iris & Goreng Basreng', 2, 1.00, 'Hari', 85000.00, 170000.00, '2 pekerja x 1 hari kerja'),
(1, 'Tim Pengemasan & Sealing', 1, 1.00, 'Hari', 100000.00, 100000.00, 'Penimbangan 150g dan press pouch'),
(2, 'Baker & Mixer Adonan Cookies', 2, 1.00, 'Hari', 110000.00, 220000.00, 'Pembuatan adonan dan pemanggangan'),
(2, 'Finishing & Packing Toples', 1, 1.00, 'Hari', 100000.00, 100000.00, 'Susun toples dan pasang segel'),
(3, 'Operator Oven & Adonan Brownies', 2, 1.00, 'Hari', 90000.00, 180000.00, 'Pemanggangan tipis brownies crispy'),
(3, 'Tim Kemasan', 1, 1.00, 'Hari', 80000.00, 80000.00, 'Packing 150 pouch'),
(4, 'Penggilingan & Penjemuran Adonan', 2, 1.00, 'Hari', 90000.00, 180000.00, 'Cetak tipis keripik kaca'),
(4, 'Bumbu & Pengemasan', 1, 1.00, 'Hari', 100000.00, 100000.00, 'Pencampuran bumbu dan sealing');

-- Biaya Overhead Pabrik
INSERT INTO `production_overhead_costs` (`batch_id`, `overhead_name`, `category`, `amount`, `notes`) VALUES
(1, 'Gas LPG 12 Kg (Proportional Batch)', 'Energi & Bahan Bakar', 85000.00, 'Pemakaian penggorengan 1 hari'),
(1, 'Listrik Mesin Spinner & Sealer', 'Listrik & Air', 45000.00, 'Peniris minyak & continuous sealer'),
(1, 'Penyusutan Alat & Kebersihan Dapur', 'Pemeliharaan', 55000.00, 'Sanitasi area goreng dan wajan'),
(2, 'Listrik Oven Dek & Mixer', 'Listrik & Air', 115000.00, 'Operasional oven 6 jam'),
(2, 'Kertas Baking & Gas Cadangan', 'Perlengkapan', 50000.00, 'Alas loyang anti lengket'),
(2, 'Penyusutan Loyang & Mixer', 'Pemeliharaan', 45000.00, 'Alokasi depresiasi per batch'),
(3, 'Listrik Oven Pemanggang', 'Listrik & Air', 105000.00, 'Pemanggangan suhu rendah'),
(3, 'Baking Paper & Silica Gel Food Grade', 'Perlengkapan', 50000.00, 'Menjaga kerenyahan brownies'),
(3, 'Kebersihan & Penyusutan Alat', 'Pemeliharaan', 40000.00, 'Alokasi perawatan oven'),
(4, 'Gas LPG & Listrik Pengering', 'Energi & Bahan Bakar', 165000.00, 'Perlu dicek ulang efisiensinya'),
(4, 'Penyusutan Alat & Sanitasi', 'Pemeliharaan', 75000.00, 'Alokasi kebersihan alat');

-- Riwayat Persetujuan
INSERT INTO `approval_histories` (`batch_id`, `status`, `acted_by`, `acted_by_name`, `acted_by_role`, `notes`, `acted_at`) VALUES
(1, 'Menunggu Persetujuan', 2, 'Sari Rahmawati (Staff Produksi)', 'staff', 'Mengajukan laporan produksi Basreng batch awal Desember.', '2026-12-03 15:30:00'),
(1, 'Disetujui', 3, 'Ibu Rini Wijaya (Owner MIMORII)', 'owner', 'Perhitungan sudah efisien, lanjutkan standar takaran bumbu ini.', '2026-12-03 17:15:00'),
(2, 'Menunggu Persetujuan', 2, 'Sari Rahmawati (Staff Produksi)', 'staff', 'Mengajukan rencana produksi Cookies Cokelat Keju.', '2026-12-05 16:00:00'),
(2, 'Disetujui', 3, 'Ibu Rini Wijaya (Owner MIMORII)', 'owner', 'Margin bagus dengan harga jual Rp 28.000/toples. Disetujui.', '2026-12-05 19:10:00'),
(3, 'Menunggu Persetujuan', 2, 'Sari Rahmawati (Staff Produksi)', 'staff', 'Mohon tinjauan owner untuk batch Brownies Crispy Almond.', '2026-12-09 11:20:00'),
(4, 'Menunggu Persetujuan', 2, 'Sari Rahmawati (Staff Produksi)', 'staff', 'Pengajuan laporan Keripik Kaca Renyah.', '2026-12-10 13:00:00'),
(4, 'Ditolak', 3, 'Ibu Rini Wijaya (Owner MIMORII)', 'owner', 'Biaya overhead listrik/gas terlalu tinggi dibanding minggu lalu, mohon cek ulang tarif gas & kemasan.', '2026-12-10 14:40:00');

-- Log Aktivitas Awal
INSERT INTO `activity_logs` (`user_id`, `user_name`, `user_role`, `action_type`, `module`, `record_id`, `description`, `ip_address`, `created_at`) VALUES
(1, 'Budi Santoso (Admin)', 'admin', 'tambah', 'bahan_baku', 1, 'Menambahkan master 14 bahan baku awal MIMORII.', '127.0.0.1', '2026-12-01 09:00:00'),
(2, 'Sari Rahmawati (Staff Produksi)', 'staff', 'tambah', 'produksi', 1, 'Membuat laporan biaya produksi PRD-MMR-202612-001 (Basreng Daun Jeruk Pedas).', '127.0.0.1', '2026-12-03 14:20:00'),
(3, 'Ibu Rini Wijaya (Owner MIMORII)', 'owner', 'persetujuan', 'produksi', 1, 'Menyetujui laporan produksi PRD-MMR-202612-001.', '127.0.0.1', '2026-12-03 17:15:00'),
(3, 'Ibu Rini Wijaya (Owner MIMORII)', 'owner', 'persetujuan', 'produksi', 2, 'Menyetujui laporan produksi PRD-MMR-202612-002.', '127.0.0.1', '2026-12-05 19:10:00'),
(2, 'Sari Rahmawati (Staff Produksi)', 'staff', 'tambah', 'produksi', 3, 'Mengajukan laporan produksi PRD-MMR-202612-003 (Menunggu Persetujuan).', '127.0.0.1', '2026-12-09 11:20:00'),
(3, 'Ibu Rini Wijaya (Owner MIMORII)', 'owner', 'persetujuan', 'produksi', 4, 'Menolak laporan produksi PRD-MMR-202612-004 dengan catatan revisi overhead.', '127.0.0.1', '2026-12-10 14:40:00');
