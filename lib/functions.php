<?php
// lib/functions.php - Helper Functions
// UPDATED VERSION dengan fitur Denda & Status Ongoing/Late

/**
 * Format currency to Rupiah
 */
function formatRupiah($angka) {
    $angka = (float)($angka ?? 0);
    return 'Rp ' . number_format($angka, 0, ',', '.');
}

/**
 * Calculate peminjaman costs (sewa + deposit)
 */
function calculatePeminjaman($barang_items, $tanggal_pinjam, $tanggal_kembali) {
    $result = [
        'biaya_sewa' => 0,
        'biaya_deposit' => 0,
        'total_bayar' => 0,
        'durasi_hari' => 0,
        'is_berbayar' => false,
        'details' => []
    ];
    
    // Calculate duration
    $datetime1 = new DateTime($tanggal_pinjam);
    $datetime2 = new DateTime($tanggal_kembali);
    $interval = $datetime1->diff($datetime2);
    $durasi = $interval->days;
    
    // Minimum 1 hari
    if ($durasi < 1) $durasi = 1;
    
    $result['durasi_hari'] = $durasi;
    
    // Calculate per item
    foreach ($barang_items as $item) {
        $barang_id = $item['barang_id'];
        $jumlah = $item['jumlah'];
        $harga_sewa = $item['harga_sewa_per_hari'];
        $deposit = $item['deposit'];
        
        $subtotal_sewa = $harga_sewa * $durasi * $jumlah;
        $subtotal_deposit = $deposit * $jumlah;
        
        $result['biaya_sewa'] += $subtotal_sewa;
        $result['biaya_deposit'] += $subtotal_deposit;
        
        if ($harga_sewa > 0 || $deposit > 0) {
            $result['is_berbayar'] = true;
        }
        
        $result['details'][] = [
            'barang_id' => $barang_id,
            'jumlah' => $jumlah,
            'harga_sewa' => $harga_sewa,
            'deposit' => $deposit,
            'durasi' => $durasi,
            'subtotal_sewa' => $subtotal_sewa,
            'subtotal_deposit' => $subtotal_deposit
        ];
    }
    
    $result['total_bayar'] = $result['biaya_sewa'] + $result['biaya_deposit'];
    
    return $result;
}

/**
 * Calculate pengembalian deposit
 */
function calculatePengembalianDeposit($deposit_awal, $biaya_perbaikan) {
    $deposit_dipotong = min($biaya_perbaikan, $deposit_awal);
    $deposit_dikembalikan = $deposit_awal - $deposit_dipotong;
    
    return [
        'deposit_awal' => $deposit_awal,
        'biaya_perbaikan' => $biaya_perbaikan,
        'deposit_dipotong' => $deposit_dipotong,
        'deposit_dikembalikan' => $deposit_dikembalikan
    ];
}

/**
 * Generate unique code for peminjaman
 */
function generateKodePeminjaman() {
    $prefix = 'PMJ';
    $date = date('Ymd');
    $random = str_pad(rand(0, 9999), 4, '0', STR_PAD_LEFT);
    return $prefix . '-' . $date . '-' . $random;
}

/**
 * Get status badge color
 */
function getStatusColor($status) {
    $colors = [
        'pending' => 'warning',
        'approved' => 'info',
        'rejected' => 'danger',
        'ongoing' => 'success',
        'returned' => 'secondary',
        'late' => 'danger',
        'cancelled' => 'dark'
    ];
    return $colors[$status] ?? 'secondary';
}

/**
 * Get status payment badge color
 */
function getStatusBayarColor($status) {
    $colors = [
        'gratis' => 'success',
        'belum_bayar' => 'danger',
        'dp' => 'warning',
        'lunas' => 'success',
        'deposit_dikembalikan' => 'info',
        'deposit_dipotong' => 'warning'
    ];
    return $colors[$status] ?? 'secondary';
}

/**
 * Get kondisi badge color
 */
function getKondisiColor($kondisi) {
    $colors = [
        'Baik' => 'success',
        'Rusak' => 'danger',
        'Maintenance' => 'warning',
        'Hilang' => 'dark'
    ];
    return $colors[$kondisi] ?? 'secondary';
}

/**
 * Check if peminjaman is late
 */
function isLate($tanggal_kembali_rencana, $tanggal_kembali_actual = null) {
    $rencana = new DateTime($tanggal_kembali_rencana);
    $actual = $tanggal_kembali_actual ? new DateTime($tanggal_kembali_actual) : new DateTime();
    
    return $actual > $rencana;
}

/**
 * Calculate denda
 */
function calculateDenda($tanggal_kembali_rencana, $tanggal_kembali_actual, $denda_per_hari = 10000) {
    if (!isLate($tanggal_kembali_rencana, $tanggal_kembali_actual)) {
        return 0;
    }
    
    $rencana = new DateTime($tanggal_kembali_rencana);
    $actual = new DateTime($tanggal_kembali_actual);
    $interval = $rencana->diff($actual);
    $hari_terlambat = $interval->days;
    
    return $hari_terlambat * $denda_per_hari;
}

/**
 * Update jumlah tersedia barang
 */
function updateStokBarang($connection, $barang_id, $jumlah, $operasi = 'kurangi') {
    if ($operasi == 'kurangi') {
        $query = "UPDATE barang SET jumlah_tersedia = jumlah_tersedia - ? WHERE barang_id = ?";
    } else {
        $query = "UPDATE barang SET jumlah_tersedia = jumlah_tersedia + ? WHERE barang_id = ?";
    }
    
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, "ii", $jumlah, $barang_id);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

/**
 * Check barang availability
 */
function checkBarangAvailability($connection, $barang_id, $jumlah_diminta) {
    $stmt = mysqli_prepare($connection, "SELECT jumlah_tersedia FROM barang WHERE barang_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $barang_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $barang = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    if (!$barang) return false;
    
    return $barang['jumlah_tersedia'] >= $jumlah_diminta;
}

/**
 * Upload file helper
 */
function uploadFile($file, $target_dir, $allowed_types = ['jpg', 'jpeg', 'png', 'pdf']) {
    if (!isset($file['tmp_name']) || empty($file['tmp_name'])) {
        return ['success' => false, 'message' => 'No file uploaded'];
    }
    
    $file_extension = strtolower(pathinfo($file['name'], PATHINFO_EXTENSION));
    
    if (!in_array($file_extension, $allowed_types)) {
        return ['success' => false, 'message' => 'File type not allowed'];
    }
    
    $new_filename = uniqid() . '_' . time() . '.' . $file_extension;
    $target_file = $target_dir . $new_filename;
    
    if (!is_dir($target_dir)) {
        mkdir($target_dir, 0777, true);
    }
    
    if (move_uploaded_file($file['tmp_name'], $target_file)) {
        return ['success' => true, 'filename' => $new_filename, 'path' => $target_file];
    }
    
    return ['success' => false, 'message' => 'Failed to upload file'];
}

/**
 * Delete file helper
 */
function deleteFile($filepath) {
    if (file_exists($filepath)) {
        return unlink($filepath);
    }
    return false;
}

/**
 * Get setting value
 */
function getSetting($connection, $key, $default = null) {
    $stmt = mysqli_prepare($connection, "SELECT setting_value FROM settings WHERE setting_key = ?");
    mysqli_stmt_bind_param($stmt, "s", $key);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $setting = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    return $setting ? $setting['setting_value'] : $default;
}

/**
 * Set setting value
 */
function setSetting($connection, $key, $value, $description = '') {
    $stmt = mysqli_prepare($connection, 
        "INSERT INTO settings (setting_key, setting_value, description) VALUES (?, ?, ?) 
         ON DUPLICATE KEY UPDATE setting_value = ?, description = ?");
    mysqli_stmt_bind_param($stmt, "sssss", $key, $value, $description, $value, $description);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

/**
 * Format tanggal Indonesia dengan Hari
 */
function formatTanggalHariIndo($tanggal) {
    $hari = [
        'Sunday' => 'Minggu',
        'Monday' => 'Senin',
        'Tuesday' => 'Selasa',
        'Wednesday' => 'Rabu',
        'Thursday' => 'Kamis',
        'Friday' => 'Jumat',
        'Saturday' => 'Sabtu'
    ];
    
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    
    $timestamp = strtotime($tanggal);
    $nama_hari = $hari[date('l', $timestamp)];
    $tgl = date('d', $timestamp);
    $bln = $bulan[(int)date('m', $timestamp)];
    $thn = date('Y', $timestamp);
    
    return $nama_hari . ', ' . $tgl . ' ' . $bln . ' ' . $thn;
}

/**
 * Format tanggal Indonesia
 */
function formatTanggalIndo($tanggal) {
    $bulan = [
        1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni',
        'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'
    ];
    
    $split = explode('-', $tanggal);
    return $split[2] . ' ' . $bulan[(int)$split[1]] . ' ' . $split[0];
}

/**
 * Time ago helper
 */
function timeAgo($datetime) {
    $timestamp = strtotime($datetime);
    $difference = time() - $timestamp;
    
    $periods = [
        'detik' => 1,
        'menit' => 60,
        'jam' => 3600,
        'hari' => 86400,
        'minggu' => 604800,
        'bulan' => 2592000,
        'tahun' => 31536000
    ];
    
    foreach ($periods as $key => $value) {
        if ($difference < $value) break;
        $time = $difference / $value;
    }
    
    $time = round($time);
    return $time . ' ' . $key . ' yang lalu';
}

/**
 * Pagination helper
 */
function getPagination($total_records, $current_page = 1, $per_page = 10) {
    $total_pages = ceil($total_records / $per_page);
    $offset = ($current_page - 1) * $per_page;
    
    return [
        'total_records' => $total_records,
        'total_pages' => $total_pages,
        'current_page' => $current_page,
        'per_page' => $per_page,
        'offset' => $offset,
        'has_prev' => $current_page > 1,
        'has_next' => $current_page < $total_pages
    ];
}

// ============================================================================
// FUNGSI TAMBAHAN UNTUK SISTEM DENDA & STATUS ONGOING/LATE
// ============================================================================

/**
 * Hitung denda berdasarkan hari keterlambatan
 * 
 * @param int $peminjaman_id ID peminjaman
 * @return array ['hari_terlambat' => int, 'denda' => float, 'updated' => bool]
 */
function hitungDenda($peminjaman_id) {
    global $connection;
    
    // Get peminjaman data
    $query = "SELECT * FROM peminjaman WHERE peminjaman_id = ?";
    $stmt = mysqli_prepare($connection, $query);
    mysqli_stmt_bind_param($stmt, "i", $peminjaman_id);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    
    if (!$result || mysqli_num_rows($result) == 0) {
        return ['error' => 'Peminjaman tidak ditemukan'];
    }
    
    $peminjaman = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    // Hanya hitung untuk status late atau ongoing yang melewati batas
    if (!in_array($peminjaman['status'], ['late', 'ongoing'])) {
        return [
            'hari_terlambat' => 0,
            'denda' => 0,
            'updated' => false,
            'message' => 'Status tidak memerlukan denda'
        ];
    }
    
    // Get tanggal kembali rencana
    $tanggal_kembali = new DateTime($peminjaman['tanggal_kembali_rencana'] . ' ' . $peminjaman['jam_kembali_rencana']);
    $now = new DateTime();
    
    // Hitung selisih hari
    $interval = $tanggal_kembali->diff($now);
    $hari_terlambat = 0;
    
    if ($now > $tanggal_kembali) {
        $hari_terlambat = $interval->days;
    }
    
    // Get setting denda per hari
    $denda_per_hari = (float)getSetting($connection, 'denda_per_hari', 10000);
    
    // Hitung total denda
    $total_denda = $hari_terlambat * $denda_per_hari;
    
    // Update database jika ada keterlambatan
    if ($hari_terlambat > 0) {
        $update_query = "
            UPDATE peminjaman 
            SET hari_terlambat = ?,
                denda_keterlambatan = ?,
                total_bayar = biaya_sewa + biaya_deposit + ?,
                status = 'late'
            WHERE peminjaman_id = ?
        ";
        
        $stmt = mysqli_prepare($connection, $update_query);
        mysqli_stmt_bind_param($stmt, "iddi", $hari_terlambat, $total_denda, $total_denda, $peminjaman_id);
        $updated = mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        return [
            'hari_terlambat' => $hari_terlambat,
            'denda' => $total_denda,
            'denda_per_hari' => $denda_per_hari,
            'updated' => $updated,
            'message' => $updated ? 'Denda berhasil dihitung' : 'Gagal update denda'
        ];
    }
    
    return [
        'hari_terlambat' => 0,
        'denda' => 0,
        'updated' => false,
        'message' => 'Belum ada keterlambatan'
    ];
}

/**
/**
 * Update status peminjaman secara otomatis
 * Dipanggil dari cron job atau saat halaman dibuka
 * 
 * @return array Status update result
 */
function updateStatusPeminjaman() {
    global $connection;
    
    $result = [
        'approved_to_ongoing' => 0,
        'ongoing_to_late' => 0,
        'denda_updated' => 0,
        'errors' => []
    ];
    
    // 1. Update APPROVED → ONGOING (jika tanggal pinjam sudah tiba/lewat)
    $query1 = "
        UPDATE peminjaman 
        SET status = 'ongoing',
            updated_at = NOW()
        WHERE status = 'approved' 
        AND tanggal_pinjam <= CURDATE()
    ";
    
    if (mysqli_query($connection, $query1)) {
        $result['approved_to_ongoing'] = mysqli_affected_rows($connection);
    } else {
        $result['errors'][] = 'Error updating approved to ongoing: ' . mysqli_error($connection);
    }
    
    // 2. Update ONGOING → LATE (jika melewati tanggal kembali)
    $query2 = "
        UPDATE peminjaman 
        SET status = 'late',
            hari_terlambat = GREATEST(0, DATEDIFF(CURDATE(), tanggal_kembali_rencana)),
            updated_at = NOW()
        WHERE status = 'ongoing' 
        AND tanggal_kembali_rencana < CURDATE()
    ";
    
    if (mysqli_query($connection, $query2)) {
        $result['ongoing_to_late'] = mysqli_affected_rows($connection);
        
        // 3. Hitung denda untuk yang baru jadi late
        if ($result['ongoing_to_late'] > 0) {
            $denda_per_hari = (float)getSetting($connection, 'denda_per_hari', 10000);
            
            $query3 = "
                UPDATE peminjaman 
                SET denda_keterlambatan = hari_terlambat * ?,
                    total_bayar = biaya_sewa + biaya_deposit + (hari_terlambat * ?)
                WHERE status = 'late' 
                AND hari_terlambat > 0
            ";
            
            $stmt = mysqli_prepare($connection, $query3);
            mysqli_stmt_bind_param($stmt, "dd", $denda_per_hari, $denda_per_hari);
            if (mysqli_stmt_execute($stmt)) {
                $result['denda_updated'] = mysqli_affected_rows($connection);
            }
            mysqli_stmt_close($stmt);
        }
    } else {
        $result['errors'][] = 'Error updating ongoing to late: ' . mysqli_error($connection);
    }
    
    // 4. Update hari_terlambat untuk yang sudah late (bertambah tiap hari)
    $denda_per_hari = (float)getSetting($connection, 'denda_per_hari', 10000);
    $query4 = "
        UPDATE peminjaman 
        SET hari_terlambat = GREATEST(0, DATEDIFF(CURDATE(), tanggal_kembali_rencana)),
            denda_keterlambatan = GREATEST(0, DATEDIFF(CURDATE(), tanggal_kembali_rencana)) * {$denda_per_hari},
            total_bayar = biaya_sewa + biaya_deposit + (GREATEST(0, DATEDIFF(CURDATE(), tanggal_kembali_rencana)) * {$denda_per_hari})
        WHERE status = 'late'
    ";
    
    mysqli_query($connection, $query4);
    
    return $result;
}

/**
 * Get hari terlambat dari tanggal kembali rencana
 * 
 * @param string $tanggal_kembali_rencana Format: Y-m-d
 * @param string $jam_kembali_rencana Format: H:i:s
 * @return int Jumlah hari terlambat (0 jika belum terlambat)
 */
function getHariTerlambat($tanggal_kembali_rencana, $jam_kembali_rencana = '00:00:00') {
    $tanggal_kembali = new DateTime($tanggal_kembali_rencana . ' ' . $jam_kembali_rencana);
    $now = new DateTime();
    
    if ($now <= $tanggal_kembali) {
        return 0;
    }
    
    $interval = $tanggal_kembali->diff($now);
    return $interval->days;
}

/**
 * Get info denda untuk peminjaman
 * 
 * @param array $peminjaman Data peminjaman dari database
 * @return array Info denda
 */
function getInfoDenda($peminjaman) {
    global $connection;
    
    $denda_per_hari = (float)getSetting($connection, 'denda_per_hari', 10000);
    
    // Calculate real-time late status
    $tanggal_kembali = new DateTime($peminjaman['tanggal_kembali_rencana'] . ' ' . ($peminjaman['jam_kembali_rencana'] ?? '00:00:00'));
    $now = new DateTime();
    
    $is_late = $now > $tanggal_kembali;
    $hari_terlambat = 0;
    $total_denda = 0;
    
    if ($is_late && in_array($peminjaman['status'], ['ongoing', 'late', 'approved'])) {
        // Calculate days late (minimum 1 day if late by any amount)
        $interval = $tanggal_kembali->diff($now);
        
        // If late by hours only (same day or less than 24 hours), count as 1 day
        $total_seconds = ($interval->days * 86400) + ($interval->h * 3600) + ($interval->i * 60);
        $hari_terlambat = max(1, $interval->days);
        
        // If late by just hours, still count as 1 day minimum
        if ($interval->days == 0 && $total_seconds > 0) {
            $hari_terlambat = 1;
        }
        
        $total_denda = $hari_terlambat * $denda_per_hari;
    }
    
    return [
        'hari_terlambat' => $hari_terlambat,
        'denda_per_hari' => $denda_per_hari,
        'total_denda' => $total_denda,
        'has_denda' => $hari_terlambat > 0 && $total_denda > 0,
        'is_late' => $is_late,
        'formatted_denda' => formatRupiah($total_denda)
    ];
}

/**
 * Check apakah peminjaman sudah terlambat
 * 
 * @param array $peminjaman Data peminjaman
 * @return bool
 */
function isPeminjamanTerlambat($peminjaman) {
    if ($peminjaman['status'] == 'late') {
        return true;
    }
    
    if (!in_array($peminjaman['status'], ['approved', 'ongoing'])) {
        return false;
    }
    
    $tanggal_kembali = new DateTime($peminjaman['tanggal_kembali_rencana'] . ' ' . $peminjaman['jam_kembali_rencana']);
    $now = new DateTime();
    
    return $now > $tanggal_kembali;
}

/**
 * Format status badge untuk display
 * 
 * @param string $status Status peminjaman
 * @return array ['class' => string, 'text' => string, 'icon' => string]
 */
function getStatusBadge($status) {
    $badges = [
        'pending' => [
            'class' => 'warning',
            'text' => 'Menunggu Persetujuan',
            'icon' => 'fa-clock'
        ],
        'approved' => [
            'class' => 'info',
            'text' => 'Disetujui',
            'icon' => 'fa-check'
        ],
        'ongoing' => [
            'class' => 'success',
            'text' => 'Sedang Dipinjam',
            'icon' => 'fa-hourglass-half'
        ],
        'late' => [
            'class' => 'danger',
            'text' => 'Terlambat',
            'icon' => 'fa-exclamation-triangle'
        ],
        'returned' => [
            'class' => 'secondary',
            'text' => 'Dikembalikan',
            'icon' => 'fa-undo'
        ],
        'rejected' => [
            'class' => 'dark',
            'text' => 'Ditolak',
            'icon' => 'fa-times'
        ],
        'cancelled' => [
            'class' => 'secondary',
            'text' => 'Dibatalkan',
            'icon' => 'fa-ban'
        ]
    ];
    
    return $badges[$status] ?? [
        'class' => 'secondary',
        'text' => ucfirst($status),
        'icon' => 'fa-circle'
    ];
}

/**
 * Get sisa waktu peminjaman
 * 
 * @param string $tanggal_kembali Format: Y-m-d
 * @param string $jam_kembali Format: H:i:s
 * @return array ['days' => int, 'hours' => int, 'minutes' => int, 'expired' => bool, 'formatted' => string]
 */
function getSisaWaktuPeminjaman($tanggal_kembali, $jam_kembali = '00:00:00') {
    $kembali = new DateTime($tanggal_kembali . ' ' . $jam_kembali);
    $now = new DateTime();
    
    $interval = $now->diff($kembali);
    $expired = $now > $kembali;
    
    $formatted = '';
    if ($expired) {
        $formatted = 'Terlambat ' . $interval->days . ' hari';
    } else {
        $parts = [];
        if ($interval->days > 0) $parts[] = $interval->days . ' hari';
        if ($interval->h > 0) $parts[] = $interval->h . ' jam';
        if ($interval->i > 0 && $interval->days == 0) $parts[] = $interval->i . ' menit';
        $formatted = 'Sisa ' . implode(' ', $parts);
    }
    
    return [
        'days' => $interval->days,
        'hours' => $interval->h,
        'minutes' => $interval->i,
        'expired' => $expired,
        'formatted' => $formatted
    ];
}

/**
 * Get statistik peminjaman berdasarkan status
 * 
 * @param int $user_id Optional - filter by user
 * @return array Statistik per status
 */
function getStatistikPeminjaman($user_id = null) {
    global $connection;
    
    $where = $user_id ? "WHERE user_id = " . (int)$user_id : "";
    
    $query = "
        SELECT 
            COUNT(*) as total,
            SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending,
            SUM(CASE WHEN status = 'approved' THEN 1 ELSE 0 END) as approved,
            SUM(CASE WHEN status = 'ongoing' THEN 1 ELSE 0 END) as ongoing,
            SUM(CASE WHEN status = 'late' THEN 1 ELSE 0 END) as late,
            SUM(CASE WHEN status = 'returned' THEN 1 ELSE 0 END) as returned,
            SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
            SUM(CASE WHEN status = 'cancelled' THEN 1 ELSE 0 END) as cancelled,
            SUM(denda_keterlambatan) as total_denda
        FROM peminjaman
        $where
    ";
    
    $result = mysqli_query($connection, $query);
    return mysqli_fetch_assoc($result);
}

// ============================================
// SURAT PEMINJAMAN FUNCTIONS (NEW)
// ============================================

/**
 * Generate nomor surat peminjaman
 * Format: SP-YYYYMMDD-XXXX
 */
function generateNomorSurat() {
    global $connection;
    
    $tanggal = date('Ymd');
    $query = "SELECT COUNT(*) as count FROM surat_peminjaman WHERE DATE(created_at) = CURDATE()";
    $result = mysqli_query($connection, $query);
    $row = mysqli_fetch_assoc($result);
    $count = $row['count'] + 1;
    $nomor = sprintf("SP-%s-%04d", $tanggal, $count);
    
    return $nomor;
}

/**
 * Create surat peminjaman (dari kepala departemen)
 */
function createSuratPeminjaman($data) {
    global $connection;
    
    // Validate required fields
    $required = ['kepala_departemen_id', 'tanggal_mulai_pinjam', 'tanggal_selesai_pinjam', 'keperluan', 'items'];
    foreach ($required as $field) {
        if (empty($data[$field])) {
            return ['success' => false, 'message' => "Field $field wajib diisi"];
        }
    }
    
    $nomor_surat = generateNomorSurat();
    $kepala_departemen_id = (int)$data['kepala_departemen_id'];
    $departemen = mysqli_real_escape_string($connection, $data['departemen']);
    $tanggal_surat = $data['tanggal_surat'] ?? date('Y-m-d');
    $tanggal_mulai = $data['tanggal_mulai_pinjam'];
    $tanggal_selesai = $data['tanggal_selesai_pinjam'];
    $jam_mulai = $data['jam_mulai_pinjam'] ?? '08:00';
    $jam_selesai = $data['jam_selesai_pinjam'] ?? '17:00';
    $keperluan = mysqli_real_escape_string($connection, $data['keperluan']);
    $keterangan = mysqli_real_escape_string($connection, $data['keterangan_peminjaman'] ?? '');
    
    // Calculate duration
    $datetime1 = new DateTime($tanggal_mulai);
    $datetime2 = new DateTime($tanggal_selesai);
    $interval = $datetime1->diff($datetime2);
    $durasi = max(1, $interval->days + 1);
    
    // Handle file upload
    $file_surat = null;
    if (!empty($_FILES['file_surat']['name'])) {
        $file_surat = uploadFileSuratPeminjaman($_FILES['file_surat']);
        if (!$file_surat) {
            return ['success' => false, 'message' => 'Gagal upload file surat'];
        }
    }
    
    // Start transaction
    mysqli_query($connection, "START TRANSACTION");
    
    try {
        // Insert surat_peminjaman
        $query = "
            INSERT INTO surat_peminjaman 
            (nomor_surat, kepala_departemen_id, departemen, tanggal_surat, tanggal_mulai_pinjam, 
             jam_mulai_pinjam, tanggal_selesai_pinjam, jam_selesai_pinjam, durasi_hari, 
             keperluan, keterangan_peminjaman, file_surat, status)
            VALUES 
            ('$nomor_surat', $kepala_departemen_id, '$departemen', '$tanggal_surat', '$tanggal_mulai',
             '$jam_mulai', '$tanggal_selesai', '$jam_selesai', $durasi,
             '$keperluan', '$keterangan', '$file_surat', 'draft')
        ";
        
        if (!mysqli_query($connection, $query)) {
            throw new Exception(mysqli_error($connection));
        }
        
        $surat_id = mysqli_insert_id($connection);
        
        // Insert detail items
        $total_biaya = 0;
        $items = $data['items'];
        
        foreach ($items as $item) {
            $barang_id = (int)$item['barang_id'];
            $jumlah = (int)$item['jumlah'];
            
            // Get barang info
            $barang_query = "SELECT harga_sewa_per_hari, deposit FROM barang WHERE barang_id = $barang_id";
            $barang_result = mysqli_query($connection, $barang_query);
            if (!$barang_result || mysqli_num_rows($barang_result) == 0) {
                throw new Exception("Barang ID $barang_id tidak ditemukan");
            }
            
            $barang = mysqli_fetch_assoc($barang_result);
            $harga_sewa = $barang['harga_sewa_per_hari'];
            $deposit = $barang['deposit'];
            
            $subtotal_sewa = $harga_sewa * $durasi * $jumlah;
            $subtotal_deposit = $deposit * $jumlah;
            $total_biaya += ($subtotal_sewa + $subtotal_deposit);
            
            // Insert detail
            $detail_query = "
                INSERT INTO surat_peminjaman_detail 
                (surat_id, barang_id, jumlah, harga_sewa_per_hari, deposit_per_item, 
                 durasi_hari, subtotal_sewa, subtotal_deposit)
                VALUES 
                ($surat_id, $barang_id, $jumlah, $harga_sewa, $deposit, 
                 $durasi, $subtotal_sewa, $subtotal_deposit)
            ";
            
            if (!mysqli_query($connection, $detail_query)) {
                throw new Exception(mysqli_error($connection));
            }
        }
        
        // Update total_biaya
        $update_query = "UPDATE surat_peminjaman SET total_biaya = $total_biaya WHERE surat_id = $surat_id";
        if (!mysqli_query($connection, $update_query)) {
            throw new Exception(mysqli_error($connection));
        }
        
        // Log activity
        addApprovalLog($surat_id, $_SESSION['user_id'] ?? null, 'created', 'Surat peminjaman dibuat');
        
        mysqli_query($connection, "COMMIT");
        
        return [
            'success' => true, 
            'message' => 'Surat peminjaman berhasil dibuat',
            'surat_id' => $surat_id,
            'nomor_surat' => $nomor_surat
        ];
        
    } catch (Exception $e) {
        mysqli_query($connection, "ROLLBACK");
        return [
            'success' => false,
            'message' => 'Error: ' . $e->getMessage()
        ];
    }
}

/**
 * Upload file surat peminjaman
 */
function uploadFileSuratPeminjaman($file) {
    $allowed_types = ['application/pdf', 'image/jpeg', 'image/png', 'application/msword', 
                      'application/vnd.openxmlformats-officedocument.wordprocessingml.document'];
    $max_size = 5 * 1024 * 1024; // 5MB
    
    if (!isset($file['error']) || $file['error'] !== UPLOAD_ERR_OK) {
        return false;
    }
    
    if ($file['size'] > $max_size) {
        return false;
    }
    
    $finfo = finfo_open(FILEINFO_MIME_TYPE);
    $mime_type = finfo_file($finfo, $file['tmp_name']);
    finfo_close($finfo);
    
    if (!in_array($mime_type, $allowed_types)) {
        return false;
    }
    
    $upload_dir = __DIR__ . '/../uploads/surat_peminjaman/';
    if (!is_dir($upload_dir)) {
        mkdir($upload_dir, 0755, true);
    }
    
    $filename = 'surat_' . date('YmdHis') . '_' . uniqid() . '.' . pathinfo($file['name'], PATHINFO_EXTENSION);
    $filepath = $upload_dir . $filename;
    
    if (move_uploaded_file($file['tmp_name'], $filepath)) {
        return 'surat_peminjaman/' . $filename;
    }
    
    return false;
}

/**
 * Send surat peminjaman (status: draft -> dikirim)
 */
function sendSuratPeminjaman($surat_id) {
    global $connection;
    
    $surat_id = (int)$surat_id;
    $query = "
        UPDATE surat_peminjaman 
        SET status = 'dikirim', 
            tanggal_pengiriman = NOW(),
            dikirim_oleh = {$_SESSION['user_id']}
        WHERE surat_id = $surat_id AND status = 'draft'
    ";
    
    if (mysqli_query($connection, $query)) {
        addApprovalLog($surat_id, $_SESSION['user_id'], 'sent', 'Surat dikirim ke kepala inventaris');
        return ['success' => true, 'message' => 'Surat berhasil dikirim'];
    } else {
        return ['success' => false, 'message' => 'Error: ' . mysqli_error($connection)];
    }
}

/**
 * Approve surat peminjaman (by kepala inventaris)
 */
function approveSuratPeminjaman($surat_id, $catatan = '') {
    global $connection;
    
    $surat_id = (int)$surat_id;
    $catatan = mysqli_real_escape_string($connection, $catatan);
    $kepala_id = (int)$_SESSION['user_id'];
    
    mysqli_query($connection, "START TRANSACTION");
    
    try {
        $query = "
            UPDATE surat_peminjaman 
            SET status = 'disetujui', 
                disetujui_oleh = $kepala_id,
                tanggal_persetujuan = NOW(),
                catatan_approval = '$catatan'
            WHERE surat_id = $surat_id AND status = 'dikirim'
        ";
        
        if (!mysqli_query($connection, $query)) {
            throw new Exception(mysqli_error($connection));
        }
        
        addApprovalLog($surat_id, $kepala_id, 'approved', 'Surat disetujui oleh kepala inventaris');
        
        mysqli_query($connection, "COMMIT");
        
        return ['success' => true, 'message' => 'Surat berhasil disetujui'];
        
    } catch (Exception $e) {
        mysqli_query($connection, "ROLLBACK");
        return ['success' => false, 'message' => 'Error: ' . $e->getMessage()];
    }
}

/**
 * Reject surat peminjaman
 */
function rejectSuratPeminjaman($surat_id, $alasan = '') {
    global $connection;
    
    $surat_id = (int)$surat_id;
    $alasan = mysqli_real_escape_string($connection, $alasan);
    $kepala_id = (int)$_SESSION['user_id'];
    
    $query = "
        UPDATE surat_peminjaman 
        SET status = 'ditolak', 
            disetujui_oleh = $kepala_id,
            tanggal_penolakan = NOW(),
            alasan_penolakan = '$alasan'
        WHERE surat_id = $surat_id AND status = 'dikirim'
    ";
    
    if (mysqli_query($connection, $query)) {
        addApprovalLog($surat_id, $kepala_id, 'rejected', 'Surat ditolak: ' . $alasan);
        return ['success' => true, 'message' => 'Surat berhasil ditolak'];
    } else {
        return ['success' => false, 'message' => 'Error: ' . mysqli_error($connection)];
    }
}

/**
 * Get surat peminjaman by ID with full details
 */
function getSuratPeminjamanDetail($surat_id) {
    global $connection;
    
    $surat_id = (int)$surat_id;
    $query = "
        SELECT 
            sp.*,
            u_kepala.nama_lengkap as kepala_nama,
            u_kepala.email as kepala_email,
            u_kepala.no_telepon as kepala_telepon,
            u_approve.nama_lengkap as approved_by_nama,
            u_send.nama_lengkap as dikirim_oleh_nama
        FROM surat_peminjaman sp
        LEFT JOIN users u_kepala ON sp.kepala_departemen_id = u_kepala.user_id
        LEFT JOIN users u_approve ON sp.disetujui_oleh = u_approve.user_id
        LEFT JOIN users u_send ON sp.dikirim_oleh = u_send.user_id
        WHERE sp.surat_id = $surat_id
    ";
    
    $result = mysqli_query($connection, $query);
    return mysqli_fetch_assoc($result);
}

/**
 * Get surat peminjaman items
 */
function getSuratPeminjamanItems($surat_id) {
    global $connection;
    
    $surat_id = (int)$surat_id;
    $query = "
        SELECT 
            spd.*,
            b.nama_barang,
            b.kode_barang,
            k.nama_kategori
        FROM surat_peminjaman_detail spd
        LEFT JOIN barang b ON spd.barang_id = b.barang_id
        LEFT JOIN kategori k ON b.kategori_id = k.kategori_id
        WHERE spd.surat_id = $surat_id
        ORDER BY spd.detail_id
    ";
    
    $result = mysqli_query($connection, $query);
    $items = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $items[] = $row;
    }
    return $items;
}

/**
 * Add approval log
 */
function addApprovalLog($surat_id, $user_id, $action, $keterangan = '') {
    global $connection;
    
    $surat_id = (int)$surat_id;
    $user_id = (int)$user_id;
    $action = mysqli_real_escape_string($connection, $action);
    $keterangan = mysqli_real_escape_string($connection, $keterangan);
    
    $query = "
        INSERT INTO surat_peminjaman_approval_log 
        (surat_id, user_id, action, keterangan)
        VALUES 
        ($surat_id, $user_id, '$action', '$keterangan')
    ";
    
    return mysqli_query($connection, $query);
}

/**
 * Get approval log
 */
function getApprovalLog($surat_id) {
    global $connection;
    
    $surat_id = (int)$surat_id;
    $query = "
        SELECT 
            sal.*,
            u.nama_lengkap
        FROM surat_peminjaman_approval_log sal
        LEFT JOIN users u ON sal.user_id = u.user_id
        WHERE sal.surat_id = $surat_id
        ORDER BY sal.created_at DESC
    ";
    
    $result = mysqli_query($connection, $query);
    $logs = [];
    while ($row = mysqli_fetch_assoc($result)) {
        $logs[] = $row;
    }
    return $logs;
}