<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/functions.php';
require_once __DIR__ . '/../lib/auth.php';

requireAdmin();

// Get statistics
$stats = [];

// Today's surat peminjaman
$today = date('Y-m-d');
$result_today = mysqli_query($connection, "SELECT COUNT(*) as total FROM surat_peminjaman WHERE DATE(created_at) = '$today'");
$stats['today_peminjaman'] = mysqli_fetch_assoc($result_today)['total'] ?? 0;

// Pending approvals (status = 'dikirim')
$result_pending = mysqli_query($connection, "SELECT COUNT(*) as total FROM surat_peminjaman WHERE status = 'dikirim'");
$stats['pending_approvals'] = mysqli_fetch_assoc($result_pending)['total'] ?? 0;

// Ongoing peminjaman (status = 'sedang_digunakan' or 'disetujui')
$result_ongoing = mysqli_query($connection, "SELECT COUNT(*) as total FROM surat_peminjaman WHERE status IN ('sedang_digunakan', 'disetujui')");
$stats['ongoing'] = mysqli_fetch_assoc($result_ongoing)['total'] ?? 0;

// Total barang
$result_barang = mysqli_query($connection, "SELECT COUNT(*) as total FROM barang WHERE status = 'active'");
$stats['total_barang'] = mysqli_fetch_assoc($result_barang)['total'] ?? 0;

// Barang hampir habis
$result_low_stock = mysqli_query($connection, "SELECT COUNT(*) as total FROM barang WHERE jumlah_tersedia <= 2 AND status = 'active'");
$stats['low_stock'] = mysqli_fetch_assoc($result_low_stock)['total'] ?? 0;

// Total users (kepala_departemen)
$result_users = mysqli_query($connection, "SELECT COUNT(*) as total FROM users WHERE jenis_pengguna = 'kepala_departemen' AND status = 'active'");
$stats['total_users'] = mysqli_fetch_assoc($result_users)['total'] ?? 0;

// Pendapatan bulan ini dari surat_peminjaman
$month = date('Y-m');
$result_revenue = mysqli_query($connection, "SELECT COALESCE(SUM(total_biaya), 0) as total FROM surat_peminjaman WHERE DATE_FORMAT(created_at, '%Y-%m') = '$month' AND status = 'selesai'");
$stats['monthly_revenue'] = mysqli_fetch_assoc($result_revenue)['total'] ?? 0;

// Late returns - based on surat_peminjaman due date
$result_late = mysqli_query($connection, "
    SELECT COUNT(*) as total 
    FROM surat_peminjaman 
    WHERE status IN ('sedang_digunakan', 'disetujui') 
    AND CONCAT(tanggal_selesai_pinjam, ' ', COALESCE(jam_selesai_pinjam, '17:00:00')) < NOW()
");
$stats['late_returns'] = mysqli_fetch_assoc($result_late)['total'] ?? 0;

// ============================================================================
// STATISTIK PEMBAYARAN DENDA (BARU)
// ============================================================================
$payment_stats_query = "
    SELECT 
        COUNT(*) as total_pembayaran,
        SUM(CASE WHEN status = 'pending' THEN 1 ELSE 0 END) as pending_verification,
        SUM(CASE WHEN status = 'verified' THEN 1 ELSE 0 END) as verified,
        SUM(CASE WHEN status = 'rejected' THEN 1 ELSE 0 END) as rejected,
        SUM(CASE WHEN status = 'verified' THEN jumlah_denda ELSE 0 END) as total_terkumpul
    FROM pembayaran_denda
    WHERE MONTH(created_at) = MONTH(CURDATE()) AND YEAR(created_at) = YEAR(CURDATE())
";
$payment_stats = mysqli_query($connection, $payment_stats_query);
$payment_data = mysqli_fetch_assoc($payment_stats) ?? [
    'total_pembayaran' => 0,
    'pending_verification' => 0,
    'verified' => 0,
    'rejected' => 0,
    'total_terkumpul' => 0
];

// Tagihan yang belum dibayar
$unpaid_tags_query = "SELECT COUNT(*) as unpaid FROM tagihan_denda WHERE status IN ('unpaid', 'pending_verification')";
$unpaid_tags = mysqli_query($connection, $unpaid_tags_query);
$unpaid_data = mysqli_fetch_assoc($unpaid_tags) ?? ['unpaid' => 0];

// Count pending return confirmations
$pending_return_query = "SELECT COUNT(*) as total FROM surat_peminjaman WHERE status = 'menunggu_konfirmasi_kembali'";
$pending_return_result = mysqli_query($connection, $pending_return_query);
$pending_returns = mysqli_fetch_assoc($pending_return_result)['total'] ?? 0;

$user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Admin Dashboard - Inventaris Kantor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.1/font/bootstrap-icons.css">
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
        
        .content {
            margin-left: 260px;
            padding: 40px;
            position: relative;
            z-index: 1;
        }
        
        .page-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 25px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .page-header h2 {
            color: var(--dark);
            font-weight: 700;
            margin: 0;
            font-size: 2rem;
        }
        
        .page-header .breadcrumb {
            background: transparent;
            padding: 0;
            margin: 10px 0 0 0;
        }
        
        .page-header-actions {
            display: flex;
            gap: 10px;
            align-items: center;
        }
        
        .btn-logout {
            background: linear-gradient(135deg, #dc2626, #b91c1c) !important;
            border: none;
            padding: 10px 20px;
            border-radius: 12px;
            color: white;
            font-weight: 600;
            display: flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }
        
        .btn-logout:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 38, 38, 0.4);
            background: linear-gradient(135deg, #b91c1c, #991b1b) !important;
            color: white;
        }
        
        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 25px;
            padding: 30px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border: 2px solid rgba(255,255,255,0.3);
            position: relative;
            overflow: hidden;
            height: 100%;
            cursor: pointer;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, transparent 0%, rgba(255,255,255,0.1) 100%);
            opacity: 0;
            transition: opacity 0.4s;
        }
        
        .stat-card:hover {
            transform: translateY(-12px) scale(1.02);
            box-shadow: 0 20px 60px rgba(0,0,0,0.15);
            border-color: rgba(37, 99, 235, 0.2);
        }
        
        .stat-card:hover::before {
            opacity: 1;
        }
        
        .stat-card.payment-alert {
            border: 2px solid #f59e0b;
            animation: pulse-payment 2s infinite;
            background: linear-gradient(135deg, rgba(255, 255, 255, 0.95), rgba(254, 243, 199, 0.3));
        }
        
        @keyframes pulse-payment {
            0%, 100% {
                border-color: #f59e0b;
                box-shadow: 0 10px 40px rgba(245, 158, 11, 0.2);
            }
            50% {
                border-color: #dc2626;
                box-shadow: 0 10px 40px rgba(220, 38, 38, 0.3);
            }
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 22px;
            color: white;
            position: relative;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
            animation: icon-float 3s ease-in-out infinite;
        }
        
        @keyframes icon-float {
            0%, 100% { transform: translateY(0px); }
            50% { transform: translateY(-5px); }
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            line-height: 1;
            margin: 15px 0 5px 0;
        }
        
        .stat-label {
            color: #64748b;
            font-size: 0.85rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        /* Menu and user card styles are in sidebar_admin.php */
        
        .table-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 25px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.1);
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .table-card .card-header {
            background: linear-gradient(135deg, #1e40af 0%, #2563eb 100%);
            color: white;
            padding: 20px 30px;
            border: none;
        }
        
        .table-card .card-header h5 {
            margin: 0;
            font-weight: 600;
            font-size: 1.1rem;
        }
        
        .alert-payment {
            background: linear-gradient(135deg, #fef3c7, #fde68a);
            border: 2px solid #f59e0b;
            border-radius: 20px;
            padding: 25px;
            margin-bottom: 30px;
            box-shadow: 0 10px 30px rgba(245, 158, 11, 0.2);
            animation: pulse-alert 2s infinite;
        }
        
        @keyframes pulse-alert {
            0%, 100% { transform: scale(1); }
            50% { transform: scale(1.01); }
        }
        
        .table {
            margin: 0;
        }
        
        .table thead th {
            background: #f8fafc;
            color: var(--dark);
            font-weight: 600;
            border: none;
            padding: 18px 20px;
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
            transform: scale(1.005);
        }
        
        .table tbody td {
            padding: 20px;
            vertical-align: middle;
            border: none;
        }
        
        .badge {
            padding: 6px 14px;
            border-radius: 10px;
            font-weight: 500;
            font-size: 0.75rem;
            letter-spacing: 0.3px;
        }
        
        .btn-sm {
            padding: 8px 16px;
            border-radius: 10px;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #06b6d4, #0891b2);
            border: none;
            box-shadow: 0 4px 12px rgba(6, 182, 212, 0.3);
        }
        
        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(6, 182, 212, 0.4);
        }
        
        .secondary-stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 30px rgba(0,0,0,0.08);
            transition: all 0.3s;
            border: 2px solid rgba(255,255,255,0.3);
            height: 100%;
            position: relative;
            overflow: hidden;
        }
        
        .secondary-stat-card::after {
            content: '';
            position: absolute;
            top: -50%;
            right: -50%;
            width: 100%;
            height: 100%;
            background: radial-gradient(circle, rgba(37, 99, 235, 0.05) 0%, transparent 70%);
            transition: all 0.3s;
        }
        
        .secondary-stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 12px 40px rgba(0,0,0,0.12);
            border-color: rgba(37, 99, 235, 0.2);
        }
        
        .secondary-stat-card:hover::after {
            top: -20%;
            right: -20%;
        }
        
        .secondary-icon {
            width: 48px;
            height: 48px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 20px;
        }
        
        .progress-bar-animated {
            animation: progress-animation 1.5s ease-in-out;
        }
        
        @keyframes progress-animation {
            from { width: 0; }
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
<?php include __DIR__ . '/../views/default/sidebar_admin.php'; ?>

<!-- Content -->
<div class="content">
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-start">
            <div style="flex: 1;">
                <h2 style="font-size: 1.75rem;">👋 Selamat Datang, <?= explode(' ', $user['nama_lengkap'])[0] ?>!</h2>
                <p class="text-muted mb-0" style="font-size: 0.95rem;">Kelola sistem inventaris kantor dengan mudah dan efisien</p>
            </div>
            <div class="page-header-actions">
                <div class="text-end" style="margin-right: 15px;">
                    <div class="text-muted small mb-1">
                        <i class="fas fa-calendar-alt me-2"></i><?= formatTanggalHariIndo($today) ?>
                    </div>
                    <div class="text-muted small">
                        <i class="fas fa-clock me-2"></i><span id="current-time"></span>
                    </div>
                </div>
                <a href="../logout.php" class="btn btn-logout">
                    <i class="fas fa-sign-out-alt"></i> Logout
                </a>
            </div>
        </div>
    </div>
    
    <!-- ALERT PEMBAYARAN PENDING (Jika ada) -->
    <?php if ($payment_data['pending_verification'] > 0): ?>
    <div class="alert-payment">
        <div class="d-flex align-items-center gap-3">
            <div style="font-size: 3rem; color: #f59e0b;">
                <i class="fas fa-exclamation-triangle"></i>
            </div>
            <div class="flex-grow-1">
                <h5 style="color: #92400e; font-weight: 700; margin-bottom: 5px;">
                    ⚠️ Ada Pembayaran yang Perlu Diverifikasi!
                </h5>
                <p style="color: #92400e; margin-bottom: 0; font-size: 0.95rem;">
                    Terdapat <strong><?= $payment_data['pending_verification'] ?></strong> pembayaran denda yang menunggu verifikasi Anda.
                </p>
            </div>
            <div>
                <a href="pembayaran_denda/index.php?tab=verifikasi" 
                   class="btn btn-danger" 
                   style="padding: 12px 25px; border-radius: 12px; font-weight: 700; box-shadow: 0 4px 15px rgba(220, 38, 38, 0.3);">
                    <i class="fas fa-check-circle me-2"></i>
                    Verifikasi Sekarang
                </a>
            </div>
        </div>
    </div>
    <?php endif; ?>
    
    <!-- Main Statistics -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card" onclick="window.location.href='peminjaman/index.php?status=pending'">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Pending Approval</div>
                        <div class="stat-number" style="color: var(--warning);"><?= $stats['pending_approvals'] ?></div>
                        <small class="text-muted">Menunggu persetujuan</small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #fbbf24, #f59e0b);">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
                <div class="mt-3">
                    <a href="peminjaman/index.php?status=pending" class="text-decoration-none fw-500" style="color: var(--warning);">
                        Lihat Detail <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card" onclick="window.location.href='peminjaman/index.php?status=ongoing'">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Sedang Dipinjam</div>
                        <div class="stat-number" style="color: var(--info);"><?= $stats['ongoing'] ?></div>
                        <small class="text-muted">Barang dalam peminjaman</small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #06b6d4, #0891b2);">
                        <i class="fas fa-hand-holding"></i>
                    </div>
                </div>
                <div class="mt-3">
                    <div class="progress" style="height: 6px; border-radius: 10px; background: #e2e8f0;">
                        <div class="progress-bar progress-bar-animated" role="progressbar" 
                             style="width: <?= ($stats['total_barang'] > 0) ? ($stats['ongoing'] / $stats['total_barang'] * 100) : 0 ?>%; background: linear-gradient(90deg, #06b6d4, #0891b2);"></div>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card" onclick="window.location.href='peminjaman/index.php?status=late'">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Terlambat</div>
                        <div class="stat-number" style="color: var(--danger);"><?= $stats['late_returns'] ?></div>
                        <small class="text-muted">Perlu tindak lanjut</small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #f87171, #ef4444);">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                </div>
                <div class="mt-3">
                    <a href="peminjaman/index.php?status=late" class="text-decoration-none fw-500" style="color: var(--danger);">
                        Tindak Lanjut <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                </div>
            </div>
        </div>
        
        <!-- CARD BARU: VERIFIKASI PEMBAYARAN -->
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card <?= $payment_data['pending_verification'] > 0 ? 'payment-alert' : '' ?>" 
                 onclick="window.location.href='pembayaran_denda/index.php?tab=verifikasi'">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Verifikasi Pembayaran</div>
                        <div class="stat-number" style="color: <?= $payment_data['pending_verification'] > 0 ? 'var(--danger)' : 'var(--warning)' ?>;">
                            <?= $payment_data['pending_verification'] ?>
                        </div>
                        <small class="text-muted">Pembayaran denda menunggu</small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #f59e0b, #dc2626);">
                        <i class="fas fa-money-check-alt"></i>
                    </div>
                </div>
                <div class="mt-3">
                    <?php if ($payment_data['pending_verification'] > 0): ?>
                    <a href="pembayaran_denda/index.php?tab=verifikasi" class="text-decoration-none fw-500" style="color: var(--danger);">
                        Verifikasi Sekarang <i class="fas fa-arrow-right ms-1"></i>
                    </a>
                    <?php else: ?>
                    <small class="text-success"><i class="fas fa-check-circle me-1"></i>Semua terverifikasi</small>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Secondary Stats -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="secondary-stat-card" onclick="window.location.href='barang/index.php'">
                <div class="d-flex align-items-center">
                    <div class="secondary-icon" style="background: linear-gradient(135deg, #e0f2fe, #bae6fd);">
                        <i class="fas fa-boxes" style="color: var(--info);"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="text-muted mb-1 fw-500">Total Barang</h6>
                        <h3 class="mb-0 fw-bold" style="color: var(--dark);"><?= $stats['total_barang'] ?> <small class="text-muted fs-6">Items</small></h3>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="secondary-stat-card" onclick="window.location.href='barang/index.php?filter=low_stock'">
                <div class="d-flex align-items-center">
                    <div class="secondary-icon" style="background: linear-gradient(135deg, #fef3c7, #fde68a);">
                        <i class="fas fa-exclamation-circle" style="color: var(--warning);"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="text-muted mb-1 fw-500">Stok Menipis</h6>
                        <h3 class="mb-0 fw-bold" style="color: var(--dark);"><?= $stats['low_stock'] ?> <small class="text-muted fs-6">Items</small></h3>
                    </div>
                </div>
            </div>
        </div>
        
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="secondary-stat-card" onclick="window.location.href='users/index.php'">
                <div class="d-flex align-items-center">
                    <div class="secondary-icon" style="background: linear-gradient(135deg, #dcfce7, #bbf7d0);">
                        <i class="fas fa-users" style="color: var(--success);"></i>
                    </div>
                    <div class="flex-grow-1 ms-3">
                        <h6 class="text-muted mb-1 fw-500">Active Users</h6>
                        <h3 class="mb-0 fw-bold" style="color: var(--dark);"><?= $stats['total_users'] ?> <small class="text-muted fs-6">Users</small></h3>
                    </div>
                </div>
            </div>
        </div>
        
        <!-- CARD BARU: PENDAPATAN DENDA -->
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="secondary-stat-card" style="background: linear-gradient(135deg, #ecfdf5, #d1fae5);" 
                 onclick="window.location.href='pembayaran_denda/index.php?tab=approved'">
                <div class="text-center">
                    <div class="secondary-icon mx-auto" style="background: linear-gradient(135deg, #10b981, #059669);">
                        <i class="fas fa-coins" style="color: white;"></i>
                    </div>
                    <h6 class="text-muted mb-1 fw-500 mt-3">Pendapatan Denda</h6>
                    <h3 class="mb-0 fw-bold" style="color: var(--success); font-size: 1.4rem;"><?= formatRupiah($payment_data['total_terkumpul']) ?></h3>
                    <small class="text-muted">Dari <?= $payment_data['verified'] ?> pembayaran</small>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Recent Peminjaman -->
    <div class="table-card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-history me-2"></i>Peminjaman Terbaru</h5>
                <a href="peminjaman/index.php" class="btn btn-light btn-sm" style="border-radius: 10px;">
                    Lihat Semua <i class="fas fa-arrow-right ms-1"></i>
                </a>
            </div>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>User</th>
                            <th>Tanggal Pinjam</th>
                            <th>Total Bayar</th>
                            <th>Status</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $recent = mysqli_query($connection, 
                            "SELECT sp.surat_id, sp.nomor_surat as kode_peminjaman, sp.tanggal_mulai_pinjam as tanggal_pinjam, 
                                    sp.total_biaya as total_bayar, sp.status, u.nama_lengkap 
                             FROM surat_peminjaman sp 
                             LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id 
                             ORDER BY sp.created_at DESC LIMIT 5");
                        
                        if(mysqli_num_rows($recent) > 0):
                            while($row = mysqli_fetch_assoc($recent)):
                                // Map surat_peminjaman status to colors
                                $status_colors = [
                                    'draft' => 'secondary',
                                    'dikirim' => 'warning',
                                    'disetujui' => 'info',
                                    'ditolak' => 'danger',
                                    'sedang_digunakan' => 'primary',
                                    'menunggu_konfirmasi_kembali' => 'info',
                                    'selesai' => 'success',
                                    'cancelled' => 'secondary'
                                ];
                                $status_labels = [
                                    'draft' => 'Draft',
                                    'dikirim' => 'Pending',
                                    'disetujui' => 'Disetujui',
                                    'ditolak' => 'Ditolak',
                                    'sedang_digunakan' => 'Sedang Dipinjam',
                                    'menunggu_konfirmasi_kembali' => 'Menunggu Konfirmasi',
                                    'selesai' => 'Selesai',
                                    'cancelled' => 'Dibatalkan'
                                ];
                        ?>
                        <tr>
                            <td>
                                <strong style="color: var(--primary);"><?= $row['kode_peminjaman'] ?></strong>
                            </td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div style="width: 35px; height: 35px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 14px; margin-right: 10px;">
                                        <?= strtoupper(substr($row['nama_lengkap'] ?? 'U', 0, 1)) ?>
                                    </div>
                                    <span><?= htmlspecialchars($row['nama_lengkap'] ?? 'Unknown') ?></span>
                                </div>
                            </td>
                            <td>
                                <i class="fas fa-calendar-alt text-muted me-2"></i>
                                <?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?>
                            </td>
                            <td>
                                <strong style="color: var(--success);"><?= formatRupiah($row['total_bayar'] ?? 0) ?></strong>
                            </td>
                            <td>
                                <span class="badge bg-<?= $status_colors[$row['status']] ?? 'secondary' ?>">
                                    <?= $status_labels[$row['status']] ?? ucfirst($row['status']) ?>
                                </span>
                            </td>
                            <td>
                                <a href="surat_peminjaman/detail.php?id=<?= $row['surat_id'] ?>" class="btn btn-sm btn-info">
                                    <i class="bi bi-eye"></i> Detail
                                </a>
                            </td>
                        </tr>
                        <?php 
                            endwhile;
                        else:
                        ?>
                        <tr>
                            <td colspan="6" class="text-center py-5">
                                <div style="font-size: 60px; opacity: 0.3;">📋</div>
                                <p class="text-muted mb-0 mt-3">Belum ada peminjaman</p>
                            </td>
                        </tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Real-time clock
    function updateTime() {
        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');
        document.getElementById('current-time').textContent = `${hours}:${minutes}:${seconds}`;
    }
    
    updateTime();
    setInterval(updateTime, 1000);
    
    // Add entrance animations
    document.addEventListener('DOMContentLoaded', function() {
        const cards = document.querySelectorAll('.stat-card, .secondary-stat-card, .table-card, .page-header, .alert-payment');
        cards.forEach((card, index) => {
            card.style.opacity = '0';
            card.style.transform = 'translateY(20px)';
            setTimeout(() => {
                card.style.transition = 'all 0.6s cubic-bezier(0.175, 0.885, 0.32, 1.275)';
                card.style.opacity = '1';
                card.style.transform = 'translateY(0)';
            }, index * 100);
        });
    });
</script>
</body>
</html>