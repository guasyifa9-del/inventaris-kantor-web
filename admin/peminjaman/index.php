<?php
/**
 * ============================================================================
 * ADMIN PEMINJAMAN INDEX - MODERN VERSION
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$user = getCurrentUser();

// Auto update status
$last_update_file = __DIR__ . '/../../logs/last_auto_update.txt';
$should_update = true;
$update_cooldown = 5; // minutes

if (!is_dir(__DIR__ . '/../../logs')) {
    mkdir(__DIR__ . '/../../logs', 0755, true);
}

if (file_exists($last_update_file)) {
    $last_update = (int)file_get_contents($last_update_file);
    $minutes_passed = (time() - $last_update) / 60;
    
    if ($minutes_passed < $update_cooldown) {
        $should_update = false;
    }
}

if ($should_update) {
    $update_result = updateStatusPeminjaman();
    file_put_contents($last_update_file, time());
    
    $log_file = __DIR__ . '/../../logs/auto_update_pageload.log';
    $log_msg = "[" . date('Y-m-d H:i:s') . "] Auto-update executed by: " . $user['nama_lengkap'] . "\n";
    $log_msg .= "  - Approved→Ongoing: {$update_result['approved_to_ongoing']}\n";
    $log_msg .= "  - Ongoing→Late: {$update_result['ongoing_to_late']}\n";
    $log_msg .= "  - Denda Updated: {$update_result['denda_updated']}\n";
    $log_msg .= str_repeat("-", 50) . "\n";
    file_put_contents($log_file, $log_msg, FILE_APPEND);
    
    if ($update_result['approved_to_ongoing'] > 0 || $update_result['ongoing_to_late'] > 0) {
        $update_message = "Auto-update: ";
        if ($update_result['approved_to_ongoing'] > 0) {
            $update_message .= "{$update_result['approved_to_ongoing']} peminjaman → Ongoing. ";
        }
        if ($update_result['ongoing_to_late'] > 0) {
            $update_message .= "{$update_result['ongoing_to_late']} peminjaman → Late!";
        }
        setFlashMessage('info', $update_message);
    }
}

// Get filter
$status_filter = $_GET['status'] ?? '';

// Get statistics
$stats = getStatistikPeminjaman();

// Get peminjaman data
$query = "
    SELECT p.*, 
           u.nama_lengkap,
           u.departemen,
           u.email,
           u.no_telepon,
           (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.user_id
    WHERE 1=1
";

if ($status_filter) {
    $query .= " AND p.status = '" . mysqli_real_escape_string($connection, $status_filter) . "'";
}

$query .= " ORDER BY 
    CASE 
        WHEN p.status = 'late' THEN 1
        WHEN p.status = 'ongoing' THEN 2
        WHEN p.status = 'pending' THEN 3
        WHEN p.status = 'approved' THEN 4
        ELSE 5
    END,
    p.created_at DESC
";

$result = mysqli_query($connection, $query);

// Flash message
$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Peminjaman - Admin Inventaris</title>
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
        
        /* Stat Cards */
        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: all 0.3s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            border: 2px solid transparent;
            text-decoration: none;
            color: inherit;
            display: block;
            height: 100%;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
            border-color: var(--primary);
        }
        
        .stat-card.active {
            border-color: var(--primary);
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.05), rgba(59, 130, 246, 0.05));
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
            margin: 0 auto 12px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.1);
        }
        
        .stat-number {
            font-size: 2rem;
            font-weight: 700;
            margin: 8px 0;
            line-height: 1;
        }
        
        .stat-label {
            color: #64748b;
            font-size: 0.85rem;
            font-weight: 500;
        }

        .user-card {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            border-radius: 15px;
            padding: 20px;
            margin: 20px 15px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            border: 1px solid rgba(37, 99, 235, 0.1);
        }

        .user-avatar {
            width: 50px;
            height: 50px;
            background: linear-gradient(135deg, #2563eb, #1e40af);
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 22px;
            margin: 0 auto 12px;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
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
        
        .alert-danger {
            border-left: 4px solid var(--danger);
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
            background: white;
            border-bottom: 2px solid #f1f5f9;
            padding: 20px 25px;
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
        
        .table-late {
            background: linear-gradient(90deg, rgba(220, 38, 38, 0.05) 0%, transparent 100%) !important;
        }
        
        .table-late:hover {
            background: linear-gradient(90deg, rgba(220, 38, 38, 0.08) 0%, transparent 100%) !important;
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
        
        .btn-outline-primary {
            border: 2px solid var(--primary);
            color: var(--primary);
            background: transparent;
        }
        
        .btn-outline-primary:hover {
            background: var(--primary);
            color: white;
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        
        /* Denda Display */
        .denda-info {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
            padding: 5px 12px;
            border-radius: 8px;
            font-size: 0.85em;
            display: inline-block;
            font-weight: 600;
            box-shadow: 0 2px 8px rgba(220, 38, 38, 0.3);
        }
        
        /* Countdown */
        .countdown {
            font-size: 0.85em;
            padding: 4px 10px;
            border-radius: 8px;
            font-weight: 500;
        }
        
        .countdown.danger {
            background-color: #fef2f2;
            color: #991b1b;
            border: 1px solid #fecaca;
        }
        
        .countdown.success {
            background-color: #f0fdf4;
            color: #166534;
            border: 1px solid #bbf7d0;
        }
        
        /* User Avatar in Table */
        .user-avatar-sm {
            width: 35px;
            height: 35px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 14px;
            font-weight: 600;
            margin-right: 10px;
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
        
        .empty-state p {
            color: #64748b;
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
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h2><i class="fas fa-clipboard-list me-2" style="color: var(--primary);"></i>Kelola Peminjaman</h2>
                <p class="text-muted mb-0" style="font-size: 0.95rem;">Manage semua peminjaman barang inventaris</p>
            </div>
            <div>
                <button class="btn btn-outline-primary" onclick="location.reload()" title="Refresh untuk update status">
                    <i class="fas fa-sync-alt me-2"></i>Refresh Status
                </button>
            </div>
        </div>
    </div>

    <!-- Flash Message -->
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-modern alert-dismissible fade show mb-4">
        <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : ($flash['type'] == 'info' ? 'info-circle' : 'exclamation-circle') ?> me-2"></i>
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Statistics Cards -->
    <div class="row mb-4">
        <div class="col-lg-2 col-md-4 col-6 mb-3">
            <a href="index.php" class="stat-card <?= $status_filter == '' ? 'active' : '' ?>">
                <div class="text-center">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #cbd5e1, #94a3b8); color: white;">
                        <i class="fas fa-list"></i>
                    </div>
                    <div class="stat-number" style="color: var(--dark);"><?= $stats['total'] ?></div>
                    <div class="stat-label">Semua</div>
                </div>
            </a>
        </div>

        <div class="col-lg-2 col-md-4 col-6 mb-3">
            <a href="?status=pending" class="stat-card <?= $status_filter == 'pending' ? 'active' : '' ?>">
                <div class="text-center">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #fbbf24, #f59e0b); color: white;">
                        <i class="fas fa-clock"></i>
                    </div>
                    <div class="stat-number" style="color: var(--warning);"><?= $stats['pending'] ?></div>
                    <div class="stat-label">Pending</div>
                </div>
            </a>
        </div>

        <div class="col-lg-2 col-md-4 col-6 mb-3">
            <a href="?status=approved" class="stat-card <?= $status_filter == 'approved' ? 'active' : '' ?>">
                <div class="text-center">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #06b6d4, #0891b2); color: white;">
                        <i class="fas fa-check"></i>
                    </div>
                    <div class="stat-number" style="color: var(--info);"><?= $stats['approved'] ?></div>
                    <div class="stat-label">Approved</div>
                </div>
            </a>
        </div>

        <div class="col-lg-2 col-md-4 col-6 mb-3">
            <a href="?status=ongoing" class="stat-card <?= $status_filter == 'ongoing' ? 'active' : '' ?>">
                <div class="text-center">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #10b981, #059669); color: white;">
                        <i class="fas fa-hourglass-half"></i>
                    </div>
                    <div class="stat-number" style="color: var(--success);"><?= $stats['ongoing'] ?></div>
                    <div class="stat-label">Ongoing</div>
                </div>
            </a>
        </div>

        <div class="col-lg-2 col-md-4 col-6 mb-3">
            <a href="?status=late" class="stat-card <?= $status_filter == 'late' ? 'active' : '' ?>">
                <div class="text-center">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #ef4444, #dc2626); color: white;">
                        <i class="fas fa-exclamation-triangle"></i>
                    </div>
                    <div class="stat-number badge-pulse" style="color: var(--danger);"><?= $stats['late'] ?></div>
                    <div class="stat-label">Late</div>
                </div>
            </a>
        </div>

        <div class="col-lg-2 col-md-4 col-6 mb-3">
            <a href="?status=returned" class="stat-card <?= $status_filter == 'returned' ? 'active' : '' ?>">
                <div class="text-center">
                    <div class="stat-icon" style="background: linear-gradient(135deg, #8b5cf6, #7c3aed); color: white;">
                        <i class="fas fa-undo"></i>
                    </div>
                    <div class="stat-number" style="color: #8b5cf6;"><?= $stats['returned'] ?></div>
                    <div class="stat-label">Returned</div>
                </div>
            </a>
        </div>
    </div>

    <!-- Alert untuk Late -->
    <?php if ($stats['late'] > 0): ?>
    <div class="alert alert-danger alert-modern d-flex align-items-center mb-4">
        <div style="width: 50px; height: 50px; background: rgba(220, 38, 38, 0.1); border-radius: 12px; display: flex; align-items: center; justify-content: center; margin-right: 20px;">
            <i class="fas fa-exclamation-circle fa-2x" style="color: var(--danger);"></i>
        </div>
        <div>
            <strong style="font-size: 1.1rem;">Perhatian!</strong>
            <div class="mt-1">
                Ada <strong><?= $stats['late'] ?></strong> peminjaman yang terlambat dikembalikan.
                Total denda yang harus dibayar: <strong><?= formatRupiah($stats['total_denda']) ?></strong>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <!-- Table -->
    <div class="card table-card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="mb-0" style="font-weight: 600; color: var(--dark);">
                    <i class="fas fa-table me-2"></i>
                    <?php if ($status_filter): ?>
                        Data Peminjaman - <span class="badge" style="background: var(--primary);"><?= strtoupper($status_filter) ?></span>
                    <?php else: ?>
                        Semua Data Peminjaman
                    <?php endif; ?>
                </h5>
                <span class="text-muted">Total: <strong><?= mysqli_num_rows($result) ?></strong> data</span>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (mysqli_num_rows($result) > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Kode</th>
                            <th>User</th>
                            <th>Tanggal Pinjam</th>
                            <th>Kembali</th>
                            <th>Items</th>
                            <th>Total</th>
                            <th>Status</th>
                            <th>Denda/Info</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while ($p = mysqli_fetch_assoc($result)): 
                            $row_class = $p['status'] == 'late' ? 'table-late' : '';
                            $status_badge = getStatusBadge($p['status']);
                            $sisa_waktu = getSisaWaktuPeminjaman($p['tanggal_kembali_rencana'], $p['jam_kembali_rencana']);
                        ?>
                        <tr class="<?= $row_class ?>">
                            <td>
                                <strong style="color: var(--primary);"><?= htmlspecialchars($p['kode_peminjaman']) ?></strong>
                                <?php if ($p['status'] == 'late'): ?>
                                <br><span class="badge bg-danger badge-pulse mt-1">
                                    <i class="fas fa-exclamation-triangle"></i> TERLAMBAT
                                </span>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="user-avatar-sm">
                                        <?= strtoupper(substr($p['nama_lengkap'], 0, 1)) ?>
                                    </div>
                                    <div>
                                        <div style="font-weight: 600;"><?= htmlspecialchars($p['nama_lengkap']) ?></div>
                                        <small class="text-muted"><?= htmlspecialchars($p['departemen']) ?></small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <div style="font-weight: 500;"><?= date('d/m/Y', strtotime($p['tanggal_pinjam'])) ?></div>
                                <small class="text-muted"><i class="far fa-clock me-1"></i><?= date('H:i', strtotime($p['jam_pinjam'])) ?></small>
                            </td>
                            <td>
                                <div style="font-weight: 500;"><?= date('d/m/Y', strtotime($p['tanggal_kembali_rencana'])) ?></div>
                                <small class="text-muted"><i class="far fa-clock me-1"></i><?= date('H:i', strtotime($p['jam_kembali_rencana'])) ?></small>
                                
                                <?php if (in_array($p['status'], ['ongoing', 'late'])): ?>
                                <br><small class="countdown <?= $sisa_waktu['expired'] ? 'danger' : 'success' ?> mt-1">
                                    <i class="fas fa-clock"></i> <?= $sisa_waktu['formatted'] ?>
                                </small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge" style="background: var(--info); color: white;">
                                    <i class="fas fa-box me-1"></i><?= $p['jumlah_item'] ?> item
                                </span>
                            </td>
                            <td>
                                <div style="font-weight: 600; color: var(--success);"><?= formatRupiah($p['total_bayar']) ?></div>
                                <?php if ($p['biaya_deposit'] > 0): ?>
                                <small class="text-muted">Deposit: <?= formatRupiah($p['biaya_deposit']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <span class="badge bg-<?= $status_badge['class'] ?>">
                                    <i class="fas <?= $status_badge['icon'] ?> me-1"></i><?= $status_badge['text'] ?>
                                </span>
                            </td>
                            <td>
                                <?php if ($p['status'] == 'late' && $p['hari_terlambat'] > 0): ?>
                                    <div class="denda-info mb-1">
                                        <i class="fas fa-money-bill-wave me-1"></i><?= formatRupiah($p['denda_keterlambatan']) ?>
                                    </div>
                                    <small class="text-danger">
                                        <i class="fas fa-calendar-times me-1"></i><?= $p['hari_terlambat'] ?> hari terlambat
                                    </small>
                                <?php elseif ($p['status'] == 'ongoing'): ?>
                                    <small class="text-success">
                                        <i class="fas fa-check-circle me-1"></i>On time
                                    </small>
                                <?php else: ?>
                                    <small class="text-muted">-</small>
                                <?php endif; ?>
                            </td>
                            <td>
                                <div class="d-flex gap-1">
                                    <a href="detail.php?id=<?= $p['peminjaman_id'] ?>" 
                                       class="btn btn-sm btn-info" 
                                       title="Lihat Detail">
                                        <i class="fas fa-eye"></i>
                                    </a>
                                    
                                    <?php if ($p['status'] == 'pending'): ?>
                                    <a href="approve.php?id=<?= $p['peminjaman_id'] ?>" 
                                       class="btn btn-sm btn-success" 
                                       title="Approve"
                                       onclick="return confirm('Setujui peminjaman ini?')">
                                        <i class="fas fa-check"></i>
                                    </a>
                                    <a href="reject.php?id=<?= $p['peminjaman_id'] ?>" 
                                       class="btn btn-sm btn-danger" 
                                       title="Reject"
                                       onclick="return confirm('Tolak peminjaman ini?')">
                                        <i class="fas fa-times"></i>
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-inbox"></i>
                <h5>Tidak ada data</h5>
                <p class="text-muted">
                    <?php if ($status_filter): ?>
                        Tidak ada peminjaman dengan status "<?= ucfirst($status_filter) ?>"
                    <?php else: ?>
                        Belum ada data peminjaman
                    <?php endif; ?>
                </p>
                <?php if ($status_filter): ?>
                <a href="index.php" class="btn btn-outline-primary mt-2">
                    <i class="fas fa-arrow-left me-2"></i>Lihat Semua Data
                </a>
                <?php endif; ?>
            </div>
            <?php endif; ?>
        </div>
    </div>

</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto dismiss alert
setTimeout(() => {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        const bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    });
}, 5000);

// Add entrance animations
document.addEventListener('DOMContentLoaded', function() {
    const cards = document.querySelectorAll('.stat-card, .table-card, .page-header, .alert-modern');
    cards.forEach((card, index) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        setTimeout(() => {
            card.style.transition = 'all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275)';
            card.style.opacity = '1';
            card.style.transform = 'translateY(0)';
        }, index * 50);
    });
});
</script>

</body>
</html>