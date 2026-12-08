<?php
/**
 * ============================================================================
 * ADMIN - VERIFIKASI PEMBAYARAN DENDA (VERSI BARU - FIX)
 * ============================================================================
 * File: admin/pembayaran_denda/verify.php
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$admin = getCurrentUser();

$pembayaran_id = $_GET['id'] ?? 0;
$action = $_GET['action'] ?? '';

if (!$pembayaran_id || !in_array($action, ['approve', 'reject'])) {
    setFlashMessage('danger', 'Parameter tidak valid');
    header("Location: index.php?tab=verifikasi");
    exit;
}

// Get pembayaran data
$query = "
    SELECT pd.*, 
        p.kode_peminjaman,
        p.peminjaman_id,
        p.biaya_deposit,
        p.user_id,
        t.tagihan_id,
        t.total_tagihan,
        t.denda_keterlambatan,
        t.biaya_kerusakan,
        t.biaya_kehilangan,
        t.kondisi_barang,
        t.catatan_admin
    FROM pembayaran_denda pd 
    LEFT JOIN peminjaman p ON pd.peminjaman_id = p.peminjaman_id
    LEFT JOIN tagihan_denda t ON pd.tagihan_id = t.tagihan_id
    WHERE pd.pembayaran_id = ? AND pd.status = 'pending'
";

$stmt = mysqli_prepare($connection, $query);
mysqli_stmt_bind_param($stmt, "i", $pembayaran_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$pembayaran = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$pembayaran) {
    setFlashMessage('danger', 'Data pembayaran tidak ditemukan atau sudah diproses');
    header("Location: index.php?tab=verifikasi");
    exit;
}

mysqli_begin_transaction($connection);

try {
    if ($action == 'approve') {
        // ====================================================
        // APPROVE - VERIFIKASI PEMBAYARAN
        // ====================================================
        
        // 1. Update status pembayaran_denda
        $update_pembayaran = "
            UPDATE pembayaran_denda 
            SET status = 'verified',
                verified_by = ?,
                verified_at = NOW(),
                updated_at = NOW()
            WHERE pembayaran_id = ?
        ";
        $stmt = mysqli_prepare($connection, $update_pembayaran);
        mysqli_stmt_bind_param($stmt, "ii", $admin['user_id'], $pembayaran_id);
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception('Gagal update pembayaran');
        }
        mysqli_stmt_close($stmt);
        
        // 2. Update status tagihan_denda
        // FIX: Menghapus 'paid_at = NOW()' karena kolom tidak ada di DB
        $update_tagihan = "
            UPDATE tagihan_denda 
            SET status = 'paid',
                updated_at = NOW()
            WHERE tagihan_id = ?
        ";
        $stmt = mysqli_prepare($connection, $update_tagihan);
        mysqli_stmt_bind_param($stmt, "i", $pembayaran['tagihan_id']);
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception('Gagal update tagihan');
        }
        mysqli_stmt_close($stmt);
        
        // 3. Hitung deposit yang dikembalikan
        $total_tagihan = $pembayaran['total_tagihan'];
        $deposit_awal = $pembayaran['biaya_deposit'];
        $deposit_dikembalikan = max(0, $deposit_awal - $total_tagihan);
        
        // 4. Insert data pengembalian
       $insert_pengembalian = "
            INSERT INTO pengembalian 
            (peminjaman_id, tanggal_pengembalian, diterima_oleh, kondisi_umum,
            biaya_perbaikan, deposit_awal, deposit_dipotong, deposit_dikembalikan,
            catatan_kerusakan)
            VALUES (?, NOW(), ?, ?, ?, ?, ?, ?, ?)
        ";

        $biaya_total = $pembayaran['biaya_kerusakan'] + $pembayaran['biaya_kehilangan'];

        // Pastikan kondisi_barang tidak null
        $kondisi_barang = $pembayaran['kondisi_barang'] ?? 'Baik';
        $catatan_admin = $pembayaran['catatan_admin'] ?? '-';

        $stmt = mysqli_prepare($connection, $insert_pengembalian);
        mysqli_stmt_bind_param($stmt, "iisdddds", 
            $pembayaran['peminjaman_id'],          // i
            $admin['user_id'],                     // i
            $kondisi_barang,                       // s
            $biaya_total,                          // d
            $deposit_awal,                         // d
            $total_tagihan,                        // d
            $deposit_dikembalikan,                 // d
            $catatan_admin                         // s
        );
        
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception('Gagal insert pengembalian: ' . mysqli_error($connection));
        }
        mysqli_stmt_close($stmt);
        
        // 5. Update status peminjaman ke 'returned'
        $update_peminjaman = "
            UPDATE peminjaman 
            SET status = 'returned',
                updated_at = NOW()
            WHERE peminjaman_id = ?
        ";
        $stmt = mysqli_prepare($connection, $update_peminjaman);
        mysqli_stmt_bind_param($stmt, "i", $pembayaran['peminjaman_id']);
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception('Gagal update peminjaman');
        }
        mysqli_stmt_close($stmt);
        
        // 6. Restore stock barang
        $details_query = "SELECT * FROM peminjaman_detail WHERE peminjaman_id = ?";
        $stmt = mysqli_prepare($connection, $details_query);
        mysqli_stmt_bind_param($stmt, "i", $pembayaran['peminjaman_id']);
        mysqli_stmt_execute($stmt);
        $details_result = mysqli_stmt_get_result($stmt);
        
        while ($detail = mysqli_fetch_assoc($details_result)) {
            $update_stock = "
                UPDATE barang 
                SET jumlah_tersedia = jumlah_tersedia + ?
                WHERE barang_id = ?
            ";
            $stmt2 = mysqli_prepare($connection, $update_stock);
            mysqli_stmt_bind_param($stmt2, "ii", $detail['jumlah'], $detail['barang_id']);
            mysqli_stmt_execute($stmt2);
            mysqli_stmt_close($stmt2);
        }
        mysqli_stmt_close($stmt);
        
        mysqli_commit($connection);
        
        logActivity('VERIFIKASI_PEMBAYARAN', "Verifikasi pembayaran: {$pembayaran['kode_peminjaman']} - " . formatRupiah($pembayaran['total_tagihan']));
        
        setFlashMessage('success', 
            'Pembayaran berhasil diverifikasi! Pengembalian untuk ' . 
            $pembayaran['kode_peminjaman'] . ' telah selesai. Deposit dikembalikan: ' . 
            formatRupiah($deposit_dikembalikan)
        );
        
        header("Location: index.php?tab=approved");
        exit;
        
    } elseif ($action == 'reject') {
        // ====================================================
        // REJECT - TOLAK PEMBAYARAN
        // ====================================================
        
        $catatan_reject = "Bukti pembayaran tidak valid atau tidak sesuai. Silakan upload ulang bukti yang benar.";
        
        // Update status pembayaran_denda
        // FIX: Mengganti 'catatan_admin' menjadi 'catatan' (sesuai tabel pembayaran_denda)
        $update_pembayaran = "
            UPDATE pembayaran_denda 
            SET status = 'rejected',
                verified_by = ?,
                verified_at = NOW(),
                catatan = ?,
                updated_at = NOW()
            WHERE pembayaran_id = ?
        ";
        $stmt = mysqli_prepare($connection, $update_pembayaran);
        mysqli_stmt_bind_param($stmt, "isi", $admin['user_id'], $catatan_reject, $pembayaran_id);
        if (!mysqli_stmt_execute($stmt)) {
            throw new Exception('Gagal update pembayaran: ' . mysqli_error($connection));
        }
        mysqli_stmt_close($stmt);
        
        // Update tagihan kembali ke unpaid
        $update_tagihan = "
            UPDATE tagihan_denda 
            SET status = 'unpaid'
            WHERE tagihan_id = ?
        ";
        $stmt = mysqli_prepare($connection, $update_tagihan);
        mysqli_stmt_bind_param($stmt, "i", $pembayaran['tagihan_id']);
        mysqli_stmt_execute($stmt);
        mysqli_stmt_close($stmt);
        
        mysqli_commit($connection);
        
        logActivity('REJECT_PEMBAYARAN', "Tolak pembayaran: {$pembayaran['kode_peminjaman']}");
        
        setFlashMessage('warning', 
            'Pembayaran untuk ' . $pembayaran['kode_peminjaman'] . 
            ' ditolak. User perlu mengajukan pembayaran ulang dengan bukti yang valid.'
        );
        
        header("Location: index.php?tab=rejected");
        exit;
    }
    
} catch (Exception $e) {
    mysqli_rollback($connection);
    setFlashMessage('danger', 'Error: ' . $e->getMessage());
    header("Location: index.php?tab=verifikasi");
    exit;
}
?>