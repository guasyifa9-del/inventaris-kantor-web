-- Sanitized Database Schema & Sample Seed Data
-- Sistem Inventaris Barang Kantor
-- Compatible with MySQL 5.7+ / MariaDB 10.3+

SET SQL_MODE = "NO_AUTO_VALUE_ON_ZERO";
START TRANSACTION;
SET time_zone = "+00:00";

/*!40101 SET @OLD_CHARACTER_SET_CLIENT=@@CHARACTER_SET_CLIENT */;
/*!40101 SET @OLD_CHARACTER_SET_RESULTS=@@CHARACTER_SET_RESULTS */;
/*!40101 SET @OLD_COLLATION_CONNECTION=@@COLLATION_CONNECTION */;
/*!40101 SET NAMES utf8mb4 */;

-- --------------------------------------------------------
-- Table structure for table `barang`
-- --------------------------------------------------------

CREATE TABLE `barang` (
  `barang_id` int(11) NOT NULL,
  `kode_barang` varchar(50) NOT NULL,
  `kategori_id` int(11) NOT NULL,
  `nama_barang` varchar(100) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `gambar` varchar(255) DEFAULT NULL,
  `jumlah_total` int(11) NOT NULL DEFAULT 0,
  `jumlah_tersedia` int(11) NOT NULL DEFAULT 0,
  `lokasi` varchar(100) DEFAULT NULL,
  `kondisi` enum('Baik','Rusak','Maintenance','Hilang') NOT NULL DEFAULT 'Baik',
  `is_berbayar` tinyint(1) DEFAULT 0,
  `harga_sewa_per_hari` decimal(10,2) DEFAULT 0.00,
  `deposit` decimal(10,2) DEFAULT 0.00,
  `catatan_deposit` text DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `barang` (`barang_id`, `kode_barang`, `kategori_id`, `nama_barang`, `deskripsi`, `gambar`, `jumlah_total`, `jumlah_tersedia`, `lokasi`, `kondisi`, `is_berbayar`, `harga_sewa_per_hari`, `deposit`, `catatan_deposit`, `status`) VALUES
(1, 'MJ-001', 1, 'Meja Kerja Standard 120x60cm', 'Meja kerja kayu dengan laci, ukuran 120x60cm', NULL, 20, 20, 'Gudang Lt.1', 'Baik', 0, 0.00, 0.00, NULL, 'active'),
(2, 'MJ-002', 1, 'Meja Meeting Besar 200x100cm', 'Meja meeting kayu besar untuk 8-10 orang', NULL, 5, 5, 'Gudang Lt.1', 'Baik', 0, 0.00, 0.00, NULL, 'active'),
(3, 'KR-001', 2, 'Kursi Kantor Putar Ergonomis', 'Kursi kantor dengan roda dan sandaran tinggi', NULL, 30, 30, 'Gudang Lt.1', 'Baik', 0, 0.00, 0.00, NULL, 'active'),
(4, 'KR-002', 2, 'Kursi Meeting Stackable', 'Kursi meeting yang bisa ditumpuk', NULL, 40, 40, 'Gudang Lt.1', 'Baik', 0, 0.00, 0.00, NULL, 'active'),
(5, 'PC-001', 3, 'PC Desktop Core i5 16GB', 'Komputer desktop Core i5, RAM 16GB, SSD 512GB', NULL, 15, 15, 'IT Room', 'Baik', 0, 0.00, 100000.00, NULL, 'active'),
(6, 'PC-002', 3, 'Laptop Dell Latitude 5420', 'Laptop Dell Core i7, RAM 16GB, SSD 512GB', NULL, 10, 10, 'IT Room', 'Baik', 0, 0.00, 200000.00, NULL, 'active'),
(7, 'PC-003', 3, 'Monitor LED 24 inch', 'Monitor LED 24 inch Full HD', NULL, 25, 25, 'IT Room', 'Baik', 0, 0.00, 50000.00, NULL, 'active'),
(8, 'PR-001', 4, 'Printer Laser HP M404dn', 'Printer laser hitam putih kecepatan tinggi', NULL, 8, 8, 'IT Room', 'Baik', 0, 0.00, 150000.00, NULL, 'active'),
(9, 'PR-002', 4, 'Printer Inkjet Epson L3210', 'Printer inkjet warna dengan scanner', NULL, 5, 5, 'IT Room', 'Baik', 0, 0.00, 100000.00, NULL, 'active'),
(10, 'EL-001', 5, 'AC Split 1 PK', 'AC Split 1 PK Low Watt', NULL, 12, 12, 'Gudang Lt.2', 'Baik', 0, 0.00, 0.00, NULL, 'active'),
(11, 'EL-002', 5, 'Proyektor Infocus IN119HDx', 'Proyektor Full HD 3600 lumens', NULL, 6, 6, 'IT Room', 'Baik', 0, 0.00, 300000.00, NULL, 'active'),
(12, 'RM-001', 6, 'Ruang Meeting A (Cap. 10 orang)', 'Ruang meeting dengan AC, proyektor, whiteboard', NULL, 1, 1, 'Lantai 2', 'Baik', 1, 150000.00, 100000.00, 'Deposit untuk jaminan kebersihan dan peralatan', 'active'),
(13, 'RM-002', 6, 'Ruang Meeting B (Cap. 20 orang)', 'Ruang meeting besar dengan AC, proyektor, sound system', NULL, 1, 1, 'Lantai 3', 'Baik', 1, 250000.00, 200000.00, 'Deposit untuk jaminan kebersihan dan peralatan', 'active'),
(14, 'RM-003', 6, 'Ruang Meeting C (Cap. 6 orang)', 'Ruang meeting kecil untuk diskusi tim', NULL, 2, 2, 'Lantai 2', 'Baik', 1, 100000.00, 50000.00, 'Deposit untuk jaminan kebersihan', 'active'),
(15, 'KD-001', 7, 'Mobil Dinas Avanza', 'Toyota Avanza 2020 Silver', NULL, 2, 2, 'Basement', 'Baik', 1, 300000.00, 500000.00, 'Deposit untuk jaminan BBM dan asuransi', 'active'),
(16, 'KD-002', 7, 'Motor Dinas Vario 125', 'Honda Vario 125 2021', NULL, 3, 3, 'Basement', 'Baik', 1, 100000.00, 200000.00, 'Deposit untuk jaminan BBM', 'active');

-- --------------------------------------------------------
-- Table structure for table `karyawan`
-- --------------------------------------------------------

CREATE TABLE `karyawan` (
  `karyawan_id` int(11) NOT NULL,
  `kepala_departemen_id` int(11) NOT NULL,
  `nama_karyawan` varchar(100) NOT NULL,
  `nik` varchar(30) DEFAULT NULL,
  `jabatan` varchar(100) DEFAULT NULL,
  `email` varchar(100) DEFAULT NULL,
  `no_telepon` varchar(20) DEFAULT NULL,
  `status` enum('active','inactive') NOT NULL DEFAULT 'active',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `karyawan` (`karyawan_id`, `kepala_departemen_id`, `nama_karyawan`, `nik`, `jabatan`, `email`, `no_telepon`, `status`) VALUES
(1, 2, 'Budi Santoso', 'EMP001', 'Staff Rekrutmen', 'budi.santoso@example.com', '081111111111', 'active'),
(2, 2, 'Siti Rahayu', 'EMP002', 'Staff Payroll', 'siti.rahayu@example.com', '081222222222', 'active'),
(3, 2, 'Agus Prasetyo', 'EMP003', 'Staff Training', 'agus.prasetyo@example.com', '081333333333', 'active'),
(4, 3, 'Dewi Lestari', 'EMP004', 'Staff Accounting', 'dewi.lestari@example.com', '081444444444', 'active'),
(5, 3, 'Rudi Hermawan', 'EMP005', 'Staff Tax', 'rudi.hermawan@example.com', '081555555555', 'active'),
(6, 4, 'Rina Wati', 'EMP006', 'Staff Digital Marketing', 'rina.wati@example.com', '081666666666', 'active'),
(7, 4, 'Hendra Gunawan', 'EMP007', 'Staff Brand', 'hendra.gunawan@example.com', '081777777777', 'active');

-- --------------------------------------------------------
-- Table structure for table `kategori`
-- --------------------------------------------------------

CREATE TABLE `kategori` (
  `kategori_id` int(11) NOT NULL,
  `nama_kategori` varchar(50) NOT NULL,
  `deskripsi` text DEFAULT NULL,
  `icon` varchar(50) DEFAULT NULL,
  `is_berbayar_default` tinyint(1) DEFAULT 0,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `kategori` (`kategori_id`, `nama_kategori`, `deskripsi`, `icon`, `is_berbayar_default`) VALUES
(1, 'Meja', 'Meja kerja dan furniture', 'table', 0),
(2, 'Kursi', 'Kursi kantor dan meeting', 'chair', 0),
(3, 'Komputer', 'Komputer, laptop, monitor', 'desktop', 0),
(4, 'Printer & Scanner', 'Peralatan cetak dan scan', 'print', 0),
(5, 'Elektronik', 'AC, proyektor, TV', 'plug', 0),
(6, 'Ruang Meeting', 'Ruang rapat dan pertemuan', 'door-closed', 1),
(7, 'Kendaraan', 'Mobil & motor dinas', 'car', 1),
(8, 'Alat Tulis', 'ATK dan perlengkapan kantor', 'pencil', 0),
(9, 'Peralatan Lain', 'Peralatan kantor lainnya', 'box', 0);

-- --------------------------------------------------------
-- Table structure for table `log_aktivitas`
-- --------------------------------------------------------

CREATE TABLE `log_aktivitas` (
  `log_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `aktivitas` varchar(100) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `ip_address` varchar(45) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `pembayaran_denda`
-- --------------------------------------------------------

CREATE TABLE `pembayaran_denda` (
  `pembayaran_id` int(11) NOT NULL,
  `peminjaman_id` int(11) NOT NULL,
  `tagihan_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `jumlah_denda` decimal(10,2) NOT NULL,
  `metode_bayar` varchar(50) DEFAULT 'transfer',
  `bukti_bayar` varchar(255) DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `status` enum('pending','verified','rejected') NOT NULL DEFAULT 'pending',
  `verified_by` int(11) DEFAULT NULL,
  `verified_at` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `peminjaman`
-- --------------------------------------------------------

CREATE TABLE `peminjaman` (
  `peminjaman_id` int(11) NOT NULL,
  `kode_peminjaman` varchar(50) NOT NULL,
  `user_id` int(11) NOT NULL,
  `karyawan_id` int(11) DEFAULT NULL,
  `tanggal_pinjam` date NOT NULL,
  `jam_pinjam` time NOT NULL,
  `tanggal_kembali_rencana` date NOT NULL,
  `jam_kembali_rencana` time NOT NULL,
  `tanggal_kembali_actual` date DEFAULT NULL,
  `jam_kembali_actual` time DEFAULT NULL,
  `keperluan` text DEFAULT NULL,
  `durasi_hari` int(11) DEFAULT 1,
  `biaya_sewa` decimal(10,2) DEFAULT 0.00,
  `biaya_deposit` decimal(10,2) DEFAULT 0.00,
  `total_bayar` decimal(10,2) DEFAULT 0.00,
  `status_pembayaran` enum('gratis','belum_bayar','dp','lunas','deposit_dikembalikan','deposit_dipotong') DEFAULT 'gratis',
  `jumlah_dibayar` decimal(10,2) DEFAULT 0.00,
  `bukti_pembayaran` varchar(255) DEFAULT NULL,
  `status` enum('pending','approved','rejected','ongoing','returned','late','cancelled','pending_payment') NOT NULL DEFAULT 'pending',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `catatan_admin` text DEFAULT NULL,
  `hari_terlambat` int(11) DEFAULT 0,
  `denda_keterlambatan` decimal(10,2) DEFAULT 0.00,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `peminjaman_detail`
-- --------------------------------------------------------

CREATE TABLE `peminjaman_detail` (
  `detail_id` int(11) NOT NULL,
  `peminjaman_id` int(11) NOT NULL,
  `barang_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `harga_sewa_per_hari` decimal(10,2) DEFAULT 0.00,
  `deposit_per_item` decimal(10,2) DEFAULT 0.00,
  `durasi_hari` int(11) DEFAULT 1,
  `subtotal_sewa` decimal(10,2) DEFAULT 0.00,
  `subtotal_deposit` decimal(10,2) DEFAULT 0.00,
  `kondisi_pinjam` enum('Baik','Rusak') DEFAULT 'Baik',
  `kondisi_kembali` enum('Baik','Rusak','Hilang') DEFAULT NULL,
  `catatan` text DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `pengembalian`
-- --------------------------------------------------------

CREATE TABLE `pengembalian` (
  `pengembalian_id` int(11) NOT NULL,
  `peminjaman_id` int(11) NOT NULL,
  `tanggal_pengembalian` datetime NOT NULL,
  `diterima_oleh` int(11) DEFAULT NULL,
  `kondisi_umum` enum('Baik','Rusak','Hilang') DEFAULT 'Baik',
  `catatan_kerusakan` text DEFAULT NULL,
  `biaya_perbaikan` decimal(10,2) DEFAULT 0.00,
  `deposit_awal` decimal(10,2) DEFAULT 0.00,
  `deposit_dipotong` decimal(10,2) DEFAULT 0.00,
  `deposit_dikembalikan` decimal(10,2) DEFAULT 0.00,
  `bukti_pengembalian_deposit` varchar(255) DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `permintaan_pengembalian`
-- --------------------------------------------------------

CREATE TABLE `permintaan_pengembalian` (
  `permintaan_id` int(11) NOT NULL,
  `peminjaman_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `tanggal_pengembalian_request` date NOT NULL,
  `jam_pengembalian_request` time NOT NULL,
  `kondisi_barang_laporan` text DEFAULT NULL,
  `catatan_user` text DEFAULT NULL,
  `status` enum('pending','approved','rejected','completed') NOT NULL DEFAULT 'pending',
  `approved_by` int(11) DEFAULT NULL,
  `approved_at` timestamp NULL DEFAULT NULL,
  `catatan_admin` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `settings`
-- --------------------------------------------------------

CREATE TABLE `settings` (
  `setting_id` int(11) NOT NULL,
  `setting_key` varchar(50) NOT NULL,
  `setting_value` text DEFAULT NULL,
  `description` varchar(255) DEFAULT NULL,
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

INSERT INTO `settings` (`setting_id`, `setting_key`, `setting_value`, `description`) VALUES
(1, 'sistem_deposit', '1', 'Aktifkan sistem deposit (1=Ya, 0=Tidak)'),
(2, 'max_durasi_pinjam', '30', 'Maksimal durasi peminjaman (hari)'),
(3, 'auto_approve_gratis', '0', 'Auto approve peminjaman gratis (1=Ya, 0=Tidak)'),
(4, 'allow_weekend_pickup', '0', 'Izinkan pengambilan di weekend (1=Ya, 0=Tidak)'),
(5, 'denda_per_hari', '10000', 'Denda keterlambatan per hari (Rupiah)'),
(6, 'nama_perusahaan', 'PT. Inventaris Kantor', 'Nama perusahaan untuk keperluan surat'),
(7, 'alamat_perusahaan', 'Jl. Contoh No. 123, Jakarta', 'Alamat perusahaan'),
(8, 'telepon_perusahaan', '021-12345678', 'Nomor telepon perusahaan'),
(9, 'email_perusahaan', 'info@example.com', 'Email perusahaan');

-- --------------------------------------------------------
-- Table structure for table `surat_peminjaman`
-- --------------------------------------------------------

CREATE TABLE `surat_peminjaman` (
  `surat_id` int(11) NOT NULL,
  `nomor_surat` varchar(50) NOT NULL,
  `kepala_departemen_id` int(11) NOT NULL,
  `karyawan_id` int(11) DEFAULT NULL,
  `departemen` varchar(50) NOT NULL,
  `tanggal_surat` date NOT NULL,
  `tanggal_mulai_pinjam` date NOT NULL,
  `jam_mulai_pinjam` time DEFAULT '08:00:00',
  `tanggal_selesai_pinjam` date NOT NULL,
  `jam_selesai_pinjam` time DEFAULT '17:00:00',
  `durasi_hari` int(11) DEFAULT 1,
  `keperluan` text NOT NULL,
  `keterangan_peminjaman` text DEFAULT NULL,
  `file_surat` varchar(255) DEFAULT NULL,
  `total_biaya` decimal(12,2) DEFAULT 0.00,
  `status` enum('draft','dikirim','disetujui','ditolak','sedang_digunakan','menunggu_konfirmasi_kembali','pending_payment','paid_waiting_confirm','selesai','cancelled') NOT NULL DEFAULT 'draft',
  `dikirim_oleh` int(11) DEFAULT NULL,
  `tanggal_pengiriman` datetime DEFAULT NULL,
  `disetujui_oleh` int(11) DEFAULT NULL,
  `tanggal_persetujuan` datetime DEFAULT NULL,
  `catatan_approval` text DEFAULT NULL,
  `tanggal_penolakan` datetime DEFAULT NULL,
  `alasan_penolakan` text DEFAULT NULL,
  `catatan_pengembalian` text DEFAULT NULL,
  `tanggal_kembali_aktual` date DEFAULT NULL,
  `kondisi_pengembalian` enum('baik','rusak_ringan','rusak_berat') DEFAULT 'baik',
  `denda_keterlambatan` decimal(12,2) DEFAULT 0.00,
  `biaya_kerusakan` decimal(12,2) DEFAULT 0.00,
  `total_denda` decimal(12,2) DEFAULT 0.00,
  `bukti_bayar` varchar(255) DEFAULT NULL,
  `metode_bayar` varchar(50) DEFAULT NULL,
  `tanggal_bayar` datetime DEFAULT NULL,
  `dikonfirmasi_oleh` int(11) DEFAULT NULL,
  `tanggal_konfirmasi` datetime DEFAULT NULL,
  `tanggal_pengajuan_kembali` datetime DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `surat_peminjaman_approval_log`
-- --------------------------------------------------------

CREATE TABLE `surat_peminjaman_approval_log` (
  `log_id` int(11) NOT NULL,
  `surat_id` int(11) NOT NULL,
  `user_id` int(11) DEFAULT NULL,
  `action` varchar(50) NOT NULL,
  `keterangan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `surat_peminjaman_detail`
-- --------------------------------------------------------

CREATE TABLE `surat_peminjaman_detail` (
  `detail_id` int(11) NOT NULL,
  `surat_id` int(11) NOT NULL,
  `barang_id` int(11) NOT NULL,
  `jumlah` int(11) NOT NULL DEFAULT 1,
  `harga_sewa_per_hari` decimal(10,2) DEFAULT 0.00,
  `deposit_per_item` decimal(10,2) DEFAULT 0.00,
  `durasi_hari` int(11) DEFAULT 1,
  `subtotal_sewa` decimal(10,2) DEFAULT 0.00,
  `subtotal_deposit` decimal(10,2) DEFAULT 0.00,
  `kondisi_pinjam` enum('Baik','Rusak') DEFAULT 'Baik',
  `kondisi_kembali` enum('Baik','Rusak','Hilang') DEFAULT NULL,
  `catatan` text DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `tagihan_denda`
-- --------------------------------------------------------

CREATE TABLE `tagihan_denda` (
  `tagihan_id` int(11) NOT NULL,
  `peminjaman_id` int(11) NOT NULL,
  `user_id` int(11) NOT NULL,
  `denda_keterlambatan` decimal(10,2) DEFAULT 0.00,
  `biaya_kerusakan` decimal(10,2) DEFAULT 0.00,
  `biaya_kehilangan` decimal(10,2) DEFAULT 0.00,
  `total_tagihan` decimal(10,2) DEFAULT 0.00,
  `kondisi_barang` text DEFAULT NULL,
  `catatan_admin` text DEFAULT NULL,
  `status` enum('unpaid','pending_verification','paid','cancelled') NOT NULL DEFAULT 'unpaid',
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- --------------------------------------------------------
-- Table structure for table `users`
-- --------------------------------------------------------

CREATE TABLE `users` (
  `user_id` int(11) NOT NULL,
  `username` varchar(50) NOT NULL,
  `password` varchar(255) NOT NULL,
  `nama_lengkap` varchar(100) NOT NULL,
  `email` varchar(100) DEFAULT NULL,
  `no_telepon` varchar(20) DEFAULT NULL,
  `departemen` varchar(50) DEFAULT NULL,
  `jabatan` varchar(100) DEFAULT NULL,
  `role` enum('inventory_manager','kepala_departemen') NOT NULL DEFAULT 'kepala_departemen',
  `jenis_pengguna` enum('inventory_manager','kepala_departemen') NOT NULL DEFAULT 'kepala_departemen',
  `foto_profil` varchar(255) DEFAULT NULL,
  `status` enum('active','blocked','pending') NOT NULL DEFAULT 'active',
  `last_login` timestamp NULL DEFAULT NULL,
  `created_at` timestamp NOT NULL DEFAULT current_timestamp(),
  `updated_at` timestamp NOT NULL DEFAULT current_timestamp() ON UPDATE current_timestamp()
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci;

-- Default demo accounts (password for all demo accounts: "password")
INSERT INTO `users` (`user_id`, `username`, `password`, `nama_lengkap`, `email`, `no_telepon`, `departemen`, `jabatan`, `role`, `jenis_pengguna`, `foto_profil`, `status`) VALUES
(1, 'inventory_manager', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Inventory Manager', 'inventory.manager@example.com', '081234567890', 'Inventaris', 'Kepala Bagian Inventaris', 'inventory_manager', 'inventory_manager', NULL, 'active'),
(2, 'kepala_hr', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Kepala HR', 'kepala.hr@example.com', '081234567892', 'HR', 'Kepala Departemen HR', 'kepala_departemen', 'kepala_departemen', NULL, 'active'),
(3, 'kepala_finance', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Kepala Finance', 'kepala.finance@example.com', '081234567893', 'Finance', 'Kepala Departemen Finance', 'kepala_departemen', 'kepala_departemen', NULL, 'active'),
(4, 'kepala_marketing', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Kepala Marketing', 'kepala.marketing@example.com', '081234567894', 'Marketing', 'Kepala Departemen Marketing', 'kepala_departemen', 'kepala_departemen', NULL, 'active'),
(5, 'kepala_it', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Kepala IT', 'kepala.it@example.com', '081234567895', 'IT', 'Kepala Departemen IT', 'kepala_departemen', 'kepala_departemen', NULL, 'active'),
(6, 'kepala_operasional', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'Kepala Operasional', 'kepala.ops@example.com', '081234567896', 'Operasional', 'Kepala Departemen Operasional', 'kepala_departemen', 'kepala_departemen', NULL, 'active');

-- --------------------------------------------------------
-- Indexes
-- --------------------------------------------------------

ALTER TABLE `barang`
  ADD PRIMARY KEY (`barang_id`),
  ADD UNIQUE KEY `kode_barang` (`kode_barang`),
  ADD KEY `idx_kategori` (`kategori_id`),
  ADD KEY `idx_kode` (`kode_barang`),
  ADD KEY `idx_kondisi` (`kondisi`),
  ADD KEY `idx_berbayar` (`is_berbayar`),
  ADD KEY `idx_tersedia` (`jumlah_tersedia`);

ALTER TABLE `karyawan`
  ADD PRIMARY KEY (`karyawan_id`),
  ADD KEY `idx_kepala` (`kepala_departemen_id`),
  ADD KEY `idx_status` (`status`);

ALTER TABLE `kategori`
  ADD PRIMARY KEY (`kategori_id`);

ALTER TABLE `log_aktivitas`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_created` (`created_at`);

ALTER TABLE `pembayaran_denda`
  ADD PRIMARY KEY (`pembayaran_id`),
  ADD KEY `idx_peminjaman` (`peminjaman_id`),
  ADD KEY `idx_tagihan` (`tagihan_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_verified` (`verified_by`);

ALTER TABLE `peminjaman`
  ADD PRIMARY KEY (`peminjaman_id`),
  ADD UNIQUE KEY `kode_peminjaman` (`kode_peminjaman`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_karyawan` (`karyawan_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_kode` (`kode_peminjaman`),
  ADD KEY `idx_status_bayar` (`status_pembayaran`),
  ADD KEY `idx_tanggal` (`tanggal_pinjam`,`tanggal_kembali_rencana`),
  ADD KEY `approved_by` (`approved_by`);

ALTER TABLE `peminjaman_detail`
  ADD PRIMARY KEY (`detail_id`),
  ADD KEY `idx_peminjaman` (`peminjaman_id`),
  ADD KEY `idx_barang` (`barang_id`);

ALTER TABLE `pengembalian`
  ADD PRIMARY KEY (`pengembalian_id`),
  ADD KEY `idx_peminjaman` (`peminjaman_id`),
  ADD KEY `idx_diterima` (`diterima_oleh`),
  ADD KEY `idx_tanggal_kembali` (`tanggal_pengembalian`);

ALTER TABLE `permintaan_pengembalian`
  ADD PRIMARY KEY (`permintaan_id`),
  ADD KEY `idx_peminjaman` (`peminjaman_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_approved` (`approved_by`);

ALTER TABLE `settings`
  ADD PRIMARY KEY (`setting_id`),
  ADD UNIQUE KEY `setting_key` (`setting_key`);

ALTER TABLE `surat_peminjaman`
  ADD PRIMARY KEY (`surat_id`),
  ADD UNIQUE KEY `nomor_surat` (`nomor_surat`),
  ADD KEY `idx_nomor` (`nomor_surat`),
  ADD KEY `idx_kepala` (`kepala_departemen_id`),
  ADD KEY `idx_karyawan` (`karyawan_id`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_tanggal` (`tanggal_mulai_pinjam`,`tanggal_selesai_pinjam`),
  ADD KEY `dikirim_oleh` (`dikirim_oleh`),
  ADD KEY `disetujui_oleh` (`disetujui_oleh`);

ALTER TABLE `surat_peminjaman_approval_log`
  ADD PRIMARY KEY (`log_id`),
  ADD KEY `idx_surat` (`surat_id`),
  ADD KEY `idx_user` (`user_id`);

ALTER TABLE `surat_peminjaman_detail`
  ADD PRIMARY KEY (`detail_id`),
  ADD KEY `idx_surat` (`surat_id`),
  ADD KEY `idx_barang` (`barang_id`);

ALTER TABLE `tagihan_denda`
  ADD PRIMARY KEY (`tagihan_id`),
  ADD KEY `idx_peminjaman` (`peminjaman_id`),
  ADD KEY `idx_user` (`user_id`),
  ADD KEY `idx_status` (`status`);

ALTER TABLE `users`
  ADD PRIMARY KEY (`user_id`),
  ADD UNIQUE KEY `username` (`username`),
  ADD KEY `idx_username` (`username`),
  ADD KEY `idx_role` (`role`),
  ADD KEY `idx_jenis_pengguna` (`jenis_pengguna`),
  ADD KEY `idx_status` (`status`),
  ADD KEY `idx_last_login` (`last_login`);

-- --------------------------------------------------------
-- AUTO_INCREMENT
-- --------------------------------------------------------

ALTER TABLE `barang` MODIFY `barang_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=17;
ALTER TABLE `karyawan` MODIFY `karyawan_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=8;
ALTER TABLE `kategori` MODIFY `kategori_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;
ALTER TABLE `log_aktivitas` MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `pembayaran_denda` MODIFY `pembayaran_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `peminjaman` MODIFY `peminjaman_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `peminjaman_detail` MODIFY `detail_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `pengembalian` MODIFY `pengembalian_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `permintaan_pengembalian` MODIFY `permintaan_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `settings` MODIFY `setting_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=10;
ALTER TABLE `surat_peminjaman` MODIFY `surat_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `surat_peminjaman_approval_log` MODIFY `log_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `surat_peminjaman_detail` MODIFY `detail_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `tagihan_denda` MODIFY `tagihan_id` int(11) NOT NULL AUTO_INCREMENT;
ALTER TABLE `users` MODIFY `user_id` int(11) NOT NULL AUTO_INCREMENT, AUTO_INCREMENT=7;

-- --------------------------------------------------------
-- Constraints
-- --------------------------------------------------------

ALTER TABLE `barang`
  ADD CONSTRAINT `barang_ibfk_1` FOREIGN KEY (`kategori_id`) REFERENCES `kategori` (`kategori_id`) ON DELETE CASCADE;

ALTER TABLE `karyawan`
  ADD CONSTRAINT `karyawan_ibfk_1` FOREIGN KEY (`kepala_departemen_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

ALTER TABLE `log_aktivitas`
  ADD CONSTRAINT `log_aktivitas_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

ALTER TABLE `pembayaran_denda`
  ADD CONSTRAINT `pembayaran_denda_ibfk_1` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman` (`peminjaman_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pembayaran_denda_ibfk_2` FOREIGN KEY (`tagihan_id`) REFERENCES `tagihan_denda` (`tagihan_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pembayaran_denda_ibfk_3` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pembayaran_denda_ibfk_4` FOREIGN KEY (`verified_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

ALTER TABLE `peminjaman`
  ADD CONSTRAINT `peminjaman_ibfk_1` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `peminjaman_ibfk_2` FOREIGN KEY (`karyawan_id`) REFERENCES `karyawan` (`karyawan_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `peminjaman_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

ALTER TABLE `peminjaman_detail`
  ADD CONSTRAINT `peminjaman_detail_ibfk_1` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman` (`peminjaman_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `peminjaman_detail_ibfk_2` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`barang_id`) ON DELETE CASCADE;

ALTER TABLE `pengembalian`
  ADD CONSTRAINT `pengembalian_ibfk_1` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman` (`peminjaman_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `pengembalian_ibfk_2` FOREIGN KEY (`diterima_oleh`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

ALTER TABLE `permintaan_pengembalian`
  ADD CONSTRAINT `permintaan_pengembalian_ibfk_1` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman` (`peminjaman_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `permintaan_pengembalian_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `permintaan_pengembalian_ibfk_3` FOREIGN KEY (`approved_by`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

ALTER TABLE `surat_peminjaman`
  ADD CONSTRAINT `surat_peminjaman_ibfk_1` FOREIGN KEY (`kepala_departemen_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `surat_peminjaman_ibfk_2` FOREIGN KEY (`karyawan_id`) REFERENCES `karyawan` (`karyawan_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `surat_peminjaman_ibfk_3` FOREIGN KEY (`dikirim_oleh`) REFERENCES `users` (`user_id`) ON DELETE SET NULL,
  ADD CONSTRAINT `surat_peminjaman_ibfk_4` FOREIGN KEY (`disetujui_oleh`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

ALTER TABLE `surat_peminjaman_approval_log`
  ADD CONSTRAINT `surat_peminjaman_approval_log_ibfk_1` FOREIGN KEY (`surat_id`) REFERENCES `surat_peminjaman` (`surat_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `surat_peminjaman_approval_log_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE SET NULL;

ALTER TABLE `surat_peminjaman_detail`
  ADD CONSTRAINT `surat_peminjaman_detail_ibfk_1` FOREIGN KEY (`surat_id`) REFERENCES `surat_peminjaman` (`surat_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `surat_peminjaman_detail_ibfk_2` FOREIGN KEY (`barang_id`) REFERENCES `barang` (`barang_id`) ON DELETE CASCADE;

ALTER TABLE `tagihan_denda`
  ADD CONSTRAINT `tagihan_denda_ibfk_1` FOREIGN KEY (`peminjaman_id`) REFERENCES `peminjaman` (`peminjaman_id`) ON DELETE CASCADE,
  ADD CONSTRAINT `tagihan_denda_ibfk_2` FOREIGN KEY (`user_id`) REFERENCES `users` (`user_id`) ON DELETE CASCADE;

COMMIT;

/*!40101 SET CHARACTER_SET_CLIENT=@OLD_CHARACTER_SET_CLIENT */;
/*!40101 SET CHARACTER_SET_RESULTS=@OLD_CHARACTER_SET_RESULTS */;
/*!40101 SET COLLATION_CONNECTION=@OLD_COLLATION_CONNECTION */;
