<?php
/**
 * ============================================================================
 * ADMIN MANAJEMEN PINJAMAN - UNIFIED VERSION
 * Menggabungkan Peminjaman & Pengembalian dalam satu halaman
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$admin = getCurrentUser();
$user = $admin;

// Get active tab (default: approval untuk pending peminjaman)
$active_tab = $_GET['tab'] ?? 'approval';

// Process approval/rejection for PEMINJAMAN BARU
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['action'])) {
    $action = $_POST['action'];
    $catatan_admin = trim($_POST['catatan_admin'] ?? '');
    
    // Handle approval/rejection untuk peminjaman baru
    if ($action == 'approve_peminjaman' || $action == 'reject_peminjaman') {
        $peminjaman_id = (int)$_POST['peminjaman_id'];
        $peminjaman = mysqli_fetch_assoc(mysqli_query($connection, "SELECT * FROM peminjaman WHERE peminjaman_id = $peminjaman_id"));
        
        if ($peminjaman && $peminjaman['status'] == 'pending') {
            if ($action == 'approve_peminjaman') {
                $update = "UPDATE peminjaman SET status = 'approved', approved_by = ?, approved_at = NOW() WHERE peminjaman_id = ?";
                $stmt = mysqli_prepare($connection, $update);
                mysqli_stmt_bind_param($stmt, "ii", $admin['user_id'], $peminjaman_id);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
                
                logActivity('APPROVE_PEMINJAMAN', "Menyetujui peminjaman: {$peminjaman['kode_peminjaman']}");
                setFlashMessage('success', "Peminjaman {$peminjaman['kode_peminjaman']} berhasil disetujui!");
            } else {
                // Reject - kembalikan stok barang
                $details = mysqli_query($connection, "SELECT * FROM peminjaman_detail WHERE peminjaman_id = $peminjaman_id");
                while ($d = mysqli_fetch_assoc($details)) {
                    mysqli_query($connection, "UPDATE barang SET jumlah_tersedia = jumlah_tersedia + {$d['jumlah']} WHERE barang_id = {$d['barang_id']}");
                }
                
                mysqli_query($connection, "UPDATE peminjaman SET status = 'rejected', catatan_admin = '$catatan_admin' WHERE peminjaman_id = $peminjaman_id");
                
                logActivity('REJECT_PEMINJAMAN', "Menolak peminjaman: {$peminjaman['kode_peminjaman']}");
                setFlashMessage('warning', "Peminjaman {$peminjaman['kode_peminjaman']} ditolak. Stok dikembalikan.");
            }
        }
        
        header('Location: index.php?tab=approval');
        exit;
    }
    
    // Handle regular peminjaman return requests
    if ($action == 'approve' || $action == 'reject') {
        $permintaan_id = (int)$_POST['permintaan_id'];
        
        if ($action == 'approve') {
            $update = "UPDATE permintaan_pengembalian 
                       SET status = 'approved', approved_by = ?, approved_at = NOW(), catatan_admin = ?
                       WHERE permintaan_id = ?";
            $stmt = mysqli_prepare($connection, $update);
            mysqli_stmt_bind_param($stmt, "isi", $admin['user_id'], $catatan_admin, $permintaan_id);
            mysqli_stmt_execute($stmt);
            mysqli_stmt_close($stmt);
            
            // LANGSUNG REDIRECT KE PROSES PENGEMBALIAN
            // Agar admin bisa cek kerusakan dan denda
            setFlashMessage('success', 'Permintaan disetujui! Silakan proses pengembalian dan cek kondisi barang.');
            header('Location: process.php?request_id=' . $permintaan_id);
            exit;
        } elseif ($action == 'reject') {
            $update = "UPDATE permintaan_pengembalian 
                       SET status = 'rejected', approved_by = ?, approved_at = NOW(), catatan_admin = ?
                       WHERE permintaan_id = ?";
            $stmt = mysqli_prepare($connection, $update);
            mysqli_stmt_bind_param($stmt, "isi", $admin['user_id'], $catatan_admin, $permintaan_id);
            mysqli_stmt_execute($stmt);
            setFlashMessage('warning', 'Permintaan pengembalian ditolak.');
            mysqli_stmt_close($stmt);
            
            header('Location: index.php?tab=permintaan');
            exit;
        }
    }
    
    // Handle surat peminjaman return requests
    if ($action == 'approve_surat' || $action == 'reject_surat') {
        $surat_id = (int)$_POST['surat_id'];
        
        // Get surat data
        $surat = mysqli_fetch_assoc(mysqli_query($connection, "SELECT * FROM surat_peminjaman WHERE surat_id = $surat_id"));
        
        if ($surat) {
            if ($action == 'approve_surat') {
                // JANGAN LANGSUNG SELESAI - REDIRECT KE PROSES PENGECEKAN KERUSAKAN
                logActivity('APPROVE_PERMINTAAN_SURAT', "Menyetujui permintaan pengembalian surat: {$surat['nomor_surat']}");
                setFlashMessage('success', 'Permintaan pengembalian disetujui! Silakan cek kondisi barang.');
                header('Location: process_surat.php?surat_id=' . $surat_id);
                exit;
            } else {
                // Reject - revert to ongoing
                mysqli_query($connection, "UPDATE surat_peminjaman SET status = 'ongoing', catatan_pengembalian = 'Ditolak: $catatan_admin' WHERE surat_id = $surat_id");
                setFlashMessage('warning', 'Permintaan pengembalian surat ditolak.');
                
                header('Location: index.php?tab=permintaan');
                exit;
            }
        }
    }
    
    // Handle confirm payment for surat peminjaman
    if ($action == 'confirm_payment') {
        $surat_id = (int)$_POST['surat_id'];
        
        // Get surat data
        $surat = mysqli_fetch_assoc(mysqli_query($connection, "SELECT sp.*, u.user_id as kepala_user_id FROM surat_peminjaman sp LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id WHERE sp.surat_id = $surat_id AND sp.status = 'paid_waiting_confirm'"));
        
        if ($surat) {
            mysqli_begin_transaction($connection);
            try {
                // Get admin ID
                $admin_id = $_SESSION['user_id'] ?? 0;
                $tanggal_konfirmasi = date('Y-m-d H:i:s');
                
                // Update surat_peminjaman with confirmation details
                $update_query = "
                    UPDATE surat_peminjaman 
                    SET status = 'selesai',
                        dikonfirmasi_oleh = $admin_id,
                        tanggal_konfirmasi = '$tanggal_konfirmasi',
                        catatan_pengembalian = CONCAT(IFNULL(catatan_pengembalian,''), ' | Dikonfirmasi admin: " . date('d/m/Y H:i') . "')
                    WHERE surat_id = $surat_id
                ";
                mysqli_query($connection, $update_query);
                
                // Return items to inventory
                $details = mysqli_query($connection, "SELECT * FROM surat_peminjaman_detail WHERE surat_id = $surat_id");
                while ($d = mysqli_fetch_assoc($details)) {
                    mysqli_query($connection, "UPDATE barang SET jumlah_tersedia = jumlah_tersedia + {$d['jumlah']} WHERE barang_id = {$d['barang_id']}");
                }
                
                mysqli_commit($connection);
                
                logActivity('CONFIRM_PAYMENT_SURAT', "Konfirmasi pembayaran denda surat: {$surat['nomor_surat']} - " . formatRupiah($surat['total_denda']));
                setFlashMessage('success', 'Pembayaran berhasil dikonfirmasi! Barang dikembalikan ke stok.');
            } catch (Exception $e) {
                mysqli_rollback($connection);
                setFlashMessage('error', 'Gagal konfirmasi pembayaran: ' . $e->getMessage());
            }
        } else {
            setFlashMessage('error', 'Surat tidak ditemukan atau status tidak valid!');
        }
        
        header('Location: index.php?tab=pembayaran');
        exit;
    }
}

// Query for tabs

$permintaan_query = "
    SELECT pr.*, p.kode_peminjaman, p.status as peminjaman_status,
           u.nama_lengkap, u.departemen,
           (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM permintaan_pengembalian pr
    LEFT JOIN peminjaman p ON pr.peminjaman_id = p.peminjaman_id
    LEFT JOIN users u ON pr.user_id = u.user_id
    WHERE pr.status = 'pending'
    ORDER BY pr.created_at DESC
";
$permintaan_result = mysqli_query($connection, $permintaan_query);

$riwayat_query = "
    SELECT p.*, pen.*, u.nama_lengkap,
           u_admin.nama_lengkap as admin_diterima,
           (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM peminjaman p
    LEFT JOIN pengembalian pen ON p.peminjaman_id = pen.peminjaman_id
    LEFT JOIN users u ON p.user_id = u.user_id
    LEFT JOIN users u_admin ON pen.diterima_oleh = u_admin.user_id
    WHERE p.status = 'returned'
    ORDER BY p.tanggal_kembali_actual DESC
    LIMIT 10
";
$riwayat_result = mysqli_query($connection, $riwayat_query);

// Query for surat peminjaman return requests (from kepala departemen)
$surat_permintaan_query = "
    SELECT sp.*, 
           u.nama_lengkap, u.departemen,
           (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp
    LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id
    WHERE sp.status = 'menunggu_konfirmasi_kembali'
    ORDER BY sp.tanggal_pengajuan_kembali DESC
";
$surat_permintaan_result = mysqli_query($connection, $surat_permintaan_query);

// Store results

$permintaan_data = [];
if ($permintaan_result) {
    while ($row = mysqli_fetch_assoc($permintaan_result)) {
        $row['source'] = 'peminjaman'; // Mark the source
        $permintaan_data[] = $row;
    }
}

// Add surat peminjaman return requests to permintaan_data
$surat_permintaan_data = [];
if ($surat_permintaan_result) {
    while ($row = mysqli_fetch_assoc($surat_permintaan_result)) {
        $row['source'] = 'surat'; // Mark the source
        $surat_permintaan_data[] = $row;
    }
}
$count_permintaan = count($permintaan_data) + count($surat_permintaan_data);

$riwayat_data = [];
if ($riwayat_result) {
    while ($row = mysqli_fetch_assoc($riwayat_result)) {
        $riwayat_data[] = $row;
    }
}
$count_riwayat = count($riwayat_data);

// Query untuk pending peminjaman (untuk tab Approval)
$pending_query = "
    SELECT p.*, 
           u.nama_lengkap, u.departemen, u.email, u.no_telepon,
           (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.user_id
    WHERE p.status = 'pending'
    ORDER BY p.created_at DESC
";
$pending_result = mysqli_query($connection, $pending_query);
$pending_data = [];
if ($pending_result) {
    while ($row = mysqli_fetch_assoc($pending_result)) {
        $pending_data[] = $row;
    }
}
$count_pending = count($pending_data);

// Query untuk surat peminjaman yang menunggu pembayaran denda
$payment_query = "
    SELECT sp.*, 
           u.nama_lengkap, u.email,
           k.nama_karyawan,
           (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp
    LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id
    LEFT JOIN karyawan k ON sp.karyawan_id = k.karyawan_id
    WHERE sp.status IN ('pending_payment', 'paid_waiting_confirm')
    ORDER BY 
        CASE WHEN sp.status = 'paid_waiting_confirm' THEN 0 ELSE 1 END,
        sp.updated_at DESC
";
$payment_result = mysqli_query($connection, $payment_query);
$payment_data = [];
if ($payment_result) {
    while ($row = mysqli_fetch_assoc($payment_result)) {
        $payment_data[] = $row;
    }
}
$count_payment = count($payment_data);

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Manajemen Pinjaman - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        :root {
            --primary: #2563eb;
            --primary-dark: #1e40af;
            --secondary: #3b82f6;
            --success: #059669;
            --warning: #d97706;
            --danger: #dc2626;
            --info: #0891b2;
            --dark: #1e293b;
            --light: #f8fafc;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: #f1f5f9;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }
        
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, #e0f2fe 0%, #dbeafe 50%, #e0e7ff 100%);
            z-index: 0;
            pointer-events: none;
        }
        
        
        /* Sidebar styles are in sidebar_admin.php */
        
        /* Content */
        .content {
            margin-left: 260px;
            padding: 40px;
            position: relative;
            z-index: 1;
        }
        
        .page-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 25px 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .page-header h2 {
            color: var(--dark);
            font-weight: 700;
            margin: 0;
            font-size: 1.75rem;
        }
        
        /* Nav Tabs */
        .nav-tabs {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 15px;
            padding: 10px;
            border: none;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 20px;
        }
        
        .nav-tabs .nav-link {
            border: none;
            color: #64748b;
            font-weight: 500;
            padding: 12px 20px;
            border-radius: 10px;
            transition: all 0.3s;
            margin: 0 5px;
        }
        
        .nav-tabs .nav-link:hover {
            background: rgba(37, 99, 235, 0.1);
            color: var(--primary);
        }
        
        .nav-tabs .nav-link.active {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        
        /* Alert */
        .alert-modern {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 15px;
            border: none;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            padding: 20px;
        }
        
        /* Table Card */
        .table-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .table-card .card-header {
            padding: 20px 25px;
            border-bottom: 2px solid #f1f5f9;
            font-weight: 600;
        }
        
        .table thead th {
            background: #f8fafc;
            color: var(--dark);
            font-weight: 600;
            border: none;
            padding: 16px;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .table tbody tr {
            transition: all 0.3s;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .table tbody tr:hover {
            background: linear-gradient(90deg, rgba(37, 99, 235, 0.04) 0%, transparent 100%);
            transform: scale(1.002);
        }
        
        .table tbody td {
            padding: 18px 16px;
            vertical-align: middle;
            border: none;
        }
        
        .table-success {
            background: linear-gradient(90deg, rgba(5, 150, 105, 0.08) 0%, transparent 100%) !important;
        }
        
        .table-warning {
            background: linear-gradient(90deg, rgba(217, 119, 6, 0.08) 0%, transparent 100%) !important;
        }
        
        /* Badge */
        .badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.75rem;
            letter-spacing: 0.3px;
        }
        
        .badge-pulse {
            animation: pulse 2s infinite;
        }
        
        @keyframes pulse {
            0%, 100% { opacity: 1; transform: scale(1); }
            50% { opacity: 0.8; transform: scale(1.05); }
        }
        
        /* Buttons */
        .btn {
            border-radius: 10px;
            font-weight: 500;
            padding: 8px 16px;
            transition: all 0.3s;
            border: none;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #0891b2, #0e7490);
            color: white;
            box-shadow: 0 4px 12px rgba(8, 145, 178, 0.2);
        }
        
        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(8, 145, 178, 0.3);
            color: white;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #059669, #047857);
            color: white;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.2);
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.3);
            color: white;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.2);
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 38, 38, 0.3);
            color: white;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.3);
            color: white;
        }
        
        .btn-secondary {
            background: #64748b;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #475569;
            color: white;
        }
        
        /* Modal */
        .modal-content {
            border-radius: 20px;
            border: none;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
        }
        
        .modal-header {
            border-radius: 20px 20px 0 0;
            border: none;
            padding: 20px 25px;
        }
        
        /* Empty State */
        .empty-state {
            padding: 60px 20px;
            text-align: center;
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #cbd5e1;
            margin-bottom: 20px;
        }
        
        .empty-state h5 {
            color: var(--dark);
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .content {
                margin-left: 0;
                padding: 20px;
            }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

<!-- Main Content -->
<div class="content">
    <!-- Header -->
    <div class="page-header">
        <h2><i class="fas fa-exchange-alt me-2" style="color: var(--primary);"></i>Manajemen Pinjaman</h2>
        <p class="text-muted mb-0" style="font-size: 0.95rem;">Kelola peminjaman & pengembalian barang</p>
    </div>

    <!-- Flash Message -->
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-modern alert-dismissible fade show mb-4">
        <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i>
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Tabs -->
    <ul class="nav nav-tabs" role="tablist">
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'approval' ? 'active' : '' ?>" href="?tab=approval">
                <i class="fas fa-clipboard-check me-2"></i>Approval Peminjaman
                <?php if ($count_pending > 0): ?>
                <span class="badge bg-<?= $active_tab == 'approval' ? 'white text-primary' : 'danger' ?> badge-pulse ms-2"><?= $count_pending ?></span>
                <?php endif; ?>
            </a>
        </li>

        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'permintaan' ? 'active' : '' ?>" href="?tab=permintaan">
                <i class="fas fa-paper-plane me-2"></i>Permintaan Pengembalian
                <?php if ($count_permintaan > 0): ?>
                <span class="badge bg-<?= $active_tab == 'permintaan' ? 'white text-primary' : 'info' ?> ms-2"><?= $count_permintaan ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'pembayaran' ? 'active' : '' ?>" href="?tab=pembayaran">
                <i class="fas fa-money-bill-wave me-2"></i>Menunggu Pembayaran
                <?php if ($count_payment > 0): ?>
                <span class="badge bg-<?= $active_tab == 'pembayaran' ? 'white text-primary' : 'danger' ?> badge-pulse ms-2"><?= $count_payment ?></span>
                <?php endif; ?>
            </a>
        </li>
        <li class="nav-item">
            <a class="nav-link <?= $active_tab == 'riwayat' ? 'active' : '' ?>" href="?tab=riwayat">
                <i class="fas fa-history me-2"></i>Riwayat
            </a>
        </li>
    </ul>

    <!-- Tab Content -->
    <div class="card table-card">
        
        <!-- TAB 0: Approval Peminjaman Baru -->
        <?php if ($active_tab == 'approval'): ?>
        <div class="card-header" style="background: linear-gradient(135deg, #2563eb, #1e40af); color: white;">
            <h5 class="mb-0"><i class="fas fa-clipboard-check me-2"></i>Approval Peminjaman Baru</h5>
        </div>
        <div class="card-body p-0">
            <?php if ($count_pending > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>Peminjam</th>
                            <th>Tanggal Pengajuan</th>
                            <th>Periode Pinjam</th>
                            <th>Item</th>
                            <th>Total Biaya</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($pending_data as $p): ?>
                        <tr>
                            <td>
                                <strong style="color: var(--primary);"><?= $p['kode_peminjaman'] ?></strong>
                            </td>
                            <td>
                                <div style="font-weight: 600;"><?= htmlspecialchars($p['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= $p['departemen'] ?></small>
                            </td>
                            <td><?= date('d/m/Y H:i', strtotime($p['created_at'])) ?></td>
                            <td>
                                <?= date('d/m/Y', strtotime($p['tanggal_pinjam'])) ?> - 
                                <?= date('d/m/Y', strtotime($p['tanggal_kembali_rencana'])) ?>
                                <br><small class="text-muted"><?= $p['durasi_hari'] ?> hari</small>
                            </td>
                            <td><span class="badge bg-info"><?= $p['jumlah_item'] ?> item</span></td>
                            <td style="font-weight: 600; color: var(--success);">
                                <?= formatRupiah($p['total_bayar']) ?>
                            </td>
                            <td>
                                <div class="d-flex gap-1">
                                    <a href="../peminjaman/detail.php?id=<?= $p['peminjaman_id'] ?>" 
                                       class="btn btn-sm btn-info" title="Lihat Detail">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    <button class="btn btn-sm btn-success" 
                                            onclick="approvePeminjaman(<?= $p['peminjaman_id'] ?>, '<?= $p['kode_peminjaman'] ?>')">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    <button class="btn btn-sm btn-danger" 
                                            onclick="rejectPeminjaman(<?= $p['peminjaman_id'] ?>, '<?= $p['kode_peminjaman'] ?>')">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-check-circle" style="color: var(--success);"></i>
                <h5>Tidak Ada Peminjaman Pending</h5>
                <p class="text-muted">Semua permintaan peminjaman sudah diproses</p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- TAB 2: Permintaan Pengembalian (HANYA TOMBOL APPROVE/REJECT) -->
        <?php if ($active_tab == 'permintaan'): ?>
        <div class="card-header" style="background: linear-gradient(135deg, #0891b2, #0e7490); color: white;">
            <h5 class="mb-0"><i class="fas fa-paper-plane me-2"></i>Permintaan Pengembalian dari User</h5>
        </div>
        <div class="card-body p-0">
            <?php if ($count_permintaan > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Sumber</th>
                            <th>Kode</th>
                            <th>User</th>
                            <th>Tanggal Request</th>
                            <th>Kondisi Barang</th>
                            <th>Catatan</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php 
                        // Display permintaan from peminjaman biasa
                        foreach ($permintaan_data as $pr):
                        ?>
                        <tr>
                            <td><span class="badge bg-primary">Peminjaman</span></td>
                            <td>
                                <strong style="color: var(--primary);"><?= $pr['kode_peminjaman'] ?></strong>
                                <br><small class="text-muted"><i class="fas fa-box me-1"></i><?= $pr['jumlah_item'] ?> item</small>
                            </td>
                            <td>
                                <div style="font-weight: 600;"><?= htmlspecialchars($pr['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= $pr['departemen'] ?></small>
                            </td>
                            <td>
                                <?= date('d/m/Y H:i', strtotime($pr['created_at'])) ?>
                                <br><small class="text-muted">Jadwal: <?= date('d/m/Y H:i', strtotime($pr['tanggal_pengembalian_request'] . ' ' . $pr['jam_pengembalian_request'])) ?></small>
                            </td>
                            <td>
                                <?php if ($pr['kondisi_barang_laporan'] == 'Baik'): ?>
                                    <span class="badge bg-success">✓ Baik</span>
                                <?php elseif ($pr['kondisi_barang_laporan'] == 'Rusak Ringan'): ?>
                                    <span class="badge bg-warning">⚠ Ada Kerusakan</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">✗ Ada yang Hilang</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($pr['catatan_user'])): ?>
                                    <small title="<?= htmlspecialchars($pr['catatan_user']) ?>">
                                        <?= substr(htmlspecialchars($pr['catatan_user']), 0, 30) ?>...
                                    </small>
                                <?php else: ?>
                                    <small class="text-muted">-</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <!-- HANYA TOMBOL APPROVE/REJECT -->
                                <div class="d-flex gap-1">
                                    <button class="btn btn-sm btn-success"
                                            onclick="approveRequest(<?= $pr['permintaan_id'] ?>, '<?= $pr['kode_peminjaman'] ?>')">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    <button class="btn btn-sm btn-danger"
                                            onclick="rejectRequest(<?= $pr['permintaan_id'] ?>, '<?= $pr['kode_peminjaman'] ?>')">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                    <a href="../peminjaman/detail.php?id=<?= $pr['peminjaman_id'] ?>" 
                                       class="btn btn-sm btn-info">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                        
                        <?php 
                        // Display permintaan from surat peminjaman (kepala departemen)
                        foreach ($surat_permintaan_data as $sp):
                        ?>
                        <tr class="table-info">
                            <td><span class="badge bg-info">Surat Peminjaman</span></td>
                            <td>
                                <strong style="color: var(--info);"><?= htmlspecialchars($sp['nomor_surat']) ?></strong>
                                <br><small class="text-muted"><i class="fas fa-box me-1"></i><?= $sp['jumlah_item'] ?> item</small>
                            </td>
                            <td>
                                <div style="font-weight: 600;"><?= htmlspecialchars($sp['nama_lengkap']) ?></div>
                                <small class="text-muted"><?= $sp['departemen'] ?> (Kepala Dept.)</small>
                            </td>
                            <td>
                                <?= $sp['tanggal_pengajuan_kembali'] ? date('d/m/Y H:i', strtotime($sp['tanggal_pengajuan_kembali'])) : '-' ?>
                            </td>
                            <td>
                                <?php 
                                $kondisi = $sp['kondisi_pengembalian'] ?? 'baik';
                                if ($kondisi == 'baik'): ?>
                                    <span class="badge bg-success">✓ Baik</span>
                                <?php elseif ($kondisi == 'rusak_ringan'): ?>
                                    <span class="badge bg-warning">⚠ Rusak Ringan</span>
                                <?php else: ?>
                                    <span class="badge bg-danger">✗ Rusak Berat</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if (!empty($sp['catatan_pengembalian'])): ?>
                                    <small title="<?= htmlspecialchars($sp['catatan_pengembalian']) ?>">
                                        <?= substr(htmlspecialchars($sp['catatan_pengembalian']), 0, 30) ?>...
                                    </small>
                                <?php else: ?>
                                    <small class="text-muted">-</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <!-- TOMBOL APPROVE/REJECT untuk SURAT -->
                                <div class="d-flex gap-1">
                                    <button class="btn btn-sm btn-success"
                                            onclick="approveSurat(<?= $sp['surat_id'] ?>, '<?= htmlspecialchars($sp['nomor_surat']) ?>')">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    <button class="btn btn-sm btn-danger"
                                            onclick="rejectSurat(<?= $sp['surat_id'] ?>, '<?= htmlspecialchars($sp['nomor_surat']) ?>')">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                    <a href="../surat_peminjaman/detail.php?id=<?= $sp['surat_id'] ?>" 
                                       class="btn btn-sm btn-info">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-inbox" style="color: #cbd5e1;"></i>
                <h5>Tidak Ada Permintaan Pengembalian</h5>
                <p class="text-muted">Belum ada user yang mengajukan permintaan pengembalian</p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- TAB: Menunggu Pembayaran Denda -->
        <?php if ($active_tab == 'pembayaran'): ?>
        <div class="card-header" style="background: linear-gradient(135deg, #dc2626, #b91c1c); color: white;">
            <h5 class="mb-0"><i class="fas fa-money-bill-wave me-2"></i>Menunggu Pembayaran Denda</h5>
        </div>
        <div class="card-body p-0">
            <?php if ($count_payment > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Nomor Surat</th>
                            <th>Pemohon</th>
                            <th>Departemen</th>
                            <th>Kondisi</th>
                            <th>Total Tagihan</th>
                            <th>Status Pembayaran</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($payment_data as $pay): ?>
                        <tr class="<?= $pay['status'] == 'paid_waiting_confirm' ? 'table-success' : '' ?>">
                            <td>
                                <strong style="color: var(--primary);"><?= htmlspecialchars($pay['nomor_surat']) ?></strong>
                            </td>
                            <td>
                                <div style="font-weight: 600;"><?= htmlspecialchars($pay['nama_lengkap']) ?></div>
                                <?php if ($pay['nama_karyawan']): ?>
                                <small class="text-muted">Untuk: <?= htmlspecialchars($pay['nama_karyawan']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= $pay['departemen'] ?></td>
                            <td>
                                <?php if (isset($pay['kondisi_pengembalian'])): ?>
                                    <?php if ($pay['kondisi_pengembalian'] == 'Baik'): ?>
                                        <span class="badge bg-success">Baik</span>
                                    <?php elseif ($pay['kondisi_pengembalian'] == 'Rusak Ringan'): ?>
                                        <span class="badge bg-warning">Rusak</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">Hilang</span>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <span class="badge bg-secondary">-</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight: 700; color: var(--danger);">
                                <?= formatRupiah($pay['total_denda'] ?? 0) ?>
                            </td>
                            <td>
                                <?php if ($pay['status'] == 'paid_waiting_confirm'): ?>
                                    <span class="badge bg-success">
                                        <i class="fas fa-check me-1"></i>User Sudah Bayar
                                    </span>
                                <?php else: ?>
                                    <span class="badge bg-warning">
                                        <i class="fas fa-clock me-1"></i>Belum Bayar
                                    </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex gap-1">
                                    <?php if ($pay['status'] == 'paid_waiting_confirm'): ?>
                                    <button class="btn btn-sm btn-success" 
                                            onclick="confirmPayment(<?= $pay['surat_id'] ?>, '<?= htmlspecialchars($pay['nomor_surat']) ?>', '<?= formatRupiah($pay['total_denda'] ?? 0) ?>')">
                                        <i class="fas fa-check me-1"></i>Konfirmasi Bayar
                                    </button>
                                    <?php else: ?>
                                    <span class="text-muted small">
                                        <i class="fas fa-hourglass-half me-1"></i>Menunggu User Bayar
                                    </span>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-check-circle" style="color: var(--success);"></i>
                <h5>Tidak Ada Tagihan Pending</h5>
                <p class="text-muted">Semua pembayaran denda sudah dikonfirmasi</p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- TAB 3: Riwayat -->
        <?php if ($active_tab == 'riwayat'): ?>
        <div class="card-header" style="background: linear-gradient(135deg, #059669, #047857); color: white;">
            <h5 class="mb-0"><i class="fas fa-history me-2"></i>Riwayat Pengembalian (10 Terakhir)</h5>
        </div>
        <div class="card-body p-0">
            <?php if ($count_riwayat > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Tanggal Kembali</th>
                            <th>Kode</th>
                            <th>Peminjam</th>
                            <th>Kondisi</th>
                            <th>Keterlambatan</th>
                            <th>Denda</th>
                            <th>Deposit Kembali</th>
                            <th>Diterima Oleh</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($riwayat_data as $r): ?>
                        <tr>
                            <td><?= date('d/m/Y H:i', strtotime($r['tanggal_kembali_actual'] . ' ' . $r['jam_kembali_actual'])) ?></td>
                            <td><strong style="color: var(--primary);"><?= $r['kode_peminjaman'] ?></strong></td>
                            <td><?= htmlspecialchars($r['nama_lengkap']) ?></td>
                            <td>
                                <?php if ($r['kondisi_umum'] == 'Baik'): ?>
                                    <span class="badge bg-success">Baik</span>
                                <?php else: ?>
                                    <span class="badge bg-warning">Ada Kerusakan</span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <?php if ($r['hari_terlambat'] > 0): ?>
                                    <span class="badge bg-danger"><?= $r['hari_terlambat'] ?> hari</span>
                                <?php else: ?>
                                    <span class="badge bg-success">Tepat Waktu</span>
                                <?php endif; ?>
                            </td>
                            <td style="font-weight: 600; color: var(--danger);"><?= formatRupiah($r['denda_keterlambatan'] ?? 0) ?></td>
                            <td style="font-weight: 600; color: var(--success);"><?= formatRupiah($r['deposit_dikembalikan'] ?? 0) ?></td>
                            <td><?= htmlspecialchars($r['admin_diterima'] ?? '-') ?></td>
                        </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-inbox" style="color: #cbd5e1;"></i>
                <h5>Belum Ada Riwayat</h5>
                <p class="text-muted">Belum ada pengembalian yang telah diselesaikan</p>
            </div>
            <?php endif; ?>
        </div>
        <?php endif; ?>

    </div>
</div>

<!-- Modal Approve -->
<div class="modal fade" id="approveModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header" style="background: linear-gradient(135deg, #059669, #047857); color: white;">
                    <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Setujui Permintaan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="permintaan_id" id="approve_id">
                    <input type="hidden" name="action" value="approve">
                    <div class="alert alert-info">
                        Setujui permintaan pengembalian untuk: <strong id="approve_kode"></strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Catatan (Opsional)</label>
                        <textarea class="form-control" name="catatan_admin" rows="2" placeholder="Tambahkan catatan jika perlu..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Setujui Permintaan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Reject -->
<div class="modal fade" id="rejectModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc2626, #b91c1c); color: white;">
                    <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Tolak Permintaan</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="permintaan_id" id="reject_id">
                    <input type="hidden" name="action" value="reject">
                    <div class="alert alert-warning">
                        Tolak permintaan pengembalian untuk: <strong id="reject_kode"></strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Alasan Penolakan <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="catatan_admin" rows="2" required placeholder="Harap berikan alasan penolakan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Tolak Permintaan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Approve Surat -->
<div class="modal fade" id="approveSuratModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header" style="background: linear-gradient(135deg, #059669, #047857); color: white;">
                    <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Setujui Pengembalian Surat</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="surat_id" id="approve_surat_id">
                    <input type="hidden" name="action" value="approve_surat">
                    <div class="alert alert-info">
                        Setujui permintaan pengembalian surat: <strong id="approve_surat_kode"></strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Catatan (Opsional)</label>
                        <textarea class="form-control" name="catatan_admin" rows="2" placeholder="Tambahkan catatan jika perlu..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">Setujui Permintaan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Reject Surat -->
<div class="modal fade" id="rejectSuratModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc2626, #b91c1c); color: white;">
                    <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Tolak Pengembalian Surat</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="surat_id" id="reject_surat_id">
                    <input type="hidden" name="action" value="reject_surat">
                    <div class="alert alert-warning">
                        Tolak permintaan pengembalian surat: <strong id="reject_surat_kode"></strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Alasan Penolakan <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="catatan_admin" rows="2" required placeholder="Harap berikan alasan penolakan..."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">Tolak Permintaan</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function approveRequest(id, kode) {
    document.getElementById('approve_id').value = id;
    document.getElementById('approve_kode').textContent = kode;
    const modal = new bootstrap.Modal(document.getElementById('approveModal'));
    modal.show();
}

function rejectRequest(id, kode) {
    document.getElementById('reject_id').value = id;
    document.getElementById('reject_kode').textContent = kode;
    const modal = new bootstrap.Modal(document.getElementById('rejectModal'));
    modal.show();
}

function approveSurat(id, kode) {
    document.getElementById('approve_surat_id').value = id;
    document.getElementById('approve_surat_kode').textContent = kode;
    const modal = new bootstrap.Modal(document.getElementById('approveSuratModal'));
    modal.show();
}

function rejectSurat(id, kode) {
    document.getElementById('reject_surat_id').value = id;
    document.getElementById('reject_surat_kode').textContent = kode;
    const modal = new bootstrap.Modal(document.getElementById('rejectSuratModal'));
    modal.show();
}

// Peminjaman baru functions
function approvePeminjaman(id, kode) {
    document.getElementById('approve_peminjaman_id').value = id;
    document.getElementById('approve_peminjaman_kode').textContent = kode;
    const modal = new bootstrap.Modal(document.getElementById('approvePeminjamanModal'));
    modal.show();
}

function rejectPeminjaman(id, kode) {
    document.getElementById('reject_peminjaman_id').value = id;
    document.getElementById('reject_peminjaman_kode').textContent = kode;
    const modal = new bootstrap.Modal(document.getElementById('rejectPeminjamanModal'));
    modal.show();
}
</script>

<!-- Modal Approve Peminjaman Baru -->
<div class="modal fade" id="approvePeminjamanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header" style="background: linear-gradient(135deg, #059669, #047857); color: white;">
                    <h5 class="modal-title"><i class="fas fa-check-circle me-2"></i>Setujui Peminjaman</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="peminjaman_id" id="approve_peminjaman_id">
                    <input type="hidden" name="action" value="approve_peminjaman">
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        Setujui peminjaman: <strong id="approve_peminjaman_kode"></strong>
                    </div>
                    <p class="text-muted mb-0">Dengan menyetujui, status peminjaman akan berubah menjadi <strong>Approved</strong> dan user dapat mulai menggunakan barang.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i>Setujui Peminjaman</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Reject Peminjaman Baru -->
<div class="modal fade" id="rejectPeminjamanModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header" style="background: linear-gradient(135deg, #dc2626, #b91c1c); color: white;">
                    <h5 class="modal-title"><i class="fas fa-times-circle me-2"></i>Tolak Peminjaman</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="peminjaman_id" id="reject_peminjaman_id">
                    <input type="hidden" name="action" value="reject_peminjaman">
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Tolak peminjaman: <strong id="reject_peminjaman_kode"></strong>
                    </div>
                    <div class="mb-3">
                        <label class="form-label">Alasan Penolakan <span class="text-danger">*</span></label>
                        <textarea class="form-control" name="catatan_admin" rows="3" required placeholder="Berikan alasan penolakan..."></textarea>
                    </div>
                    <p class="text-muted small mb-0"><i class="fas fa-info-circle me-1"></i>Stok barang akan dikembalikan secara otomatis.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger"><i class="fas fa-times me-1"></i>Tolak Peminjaman</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Confirm Payment -->
<div class="modal fade" id="confirmPaymentModal" tabindex="-1" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header" style="background: linear-gradient(135deg, #059669, #047857); color: white;">
                    <h5 class="modal-title"><i class="fas fa-money-bill-wave me-2"></i>Konfirmasi Pembayaran</h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="surat_id" id="confirm_payment_surat_id">
                    <input type="hidden" name="action" value="confirm_payment">
                    <div class="alert alert-success">
                        <i class="fas fa-check-circle me-2"></i>
                        Konfirmasi pembayaran untuk: <strong id="confirm_payment_kode"></strong>
                    </div>
                    <div class="alert alert-info mb-0">
                        <strong>Total Denda:</strong> <span id="confirm_payment_amount" class="fs-5"></span>
                    </div>
                    <p class="text-muted mt-3 mb-0"><i class="fas fa-info-circle me-1"></i>Setelah dikonfirmasi, stok barang akan dikembalikan dan surat peminjaman dianggap selesai.</p>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success"><i class="fas fa-check me-1"></i>Konfirmasi Pembayaran</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function confirmPayment(id, kode, amount) {
    document.getElementById('confirm_payment_surat_id').value = id;
    document.getElementById('confirm_payment_kode').textContent = kode;
    document.getElementById('confirm_payment_amount').textContent = amount;
    const modal = new bootstrap.Modal(document.getElementById('confirmPaymentModal'));
    modal.show();
}
</script>

</body>
</html>