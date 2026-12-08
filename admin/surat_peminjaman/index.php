<?php
/**
 * ============================================================================
 * SURAT PEMINJAMAN - Index (List & Dashboard)
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$user = getCurrentUser();

// Check if user is kepala inventaris or kepala departemen
$is_kepala_inventaris = ($user['jenis_pengguna'] === 'inventory_manager');
$is_kepala_departemen = ($user['jenis_pengguna'] === 'kepala_departemen');
$is_admin = ($user['role'] === 'admin');

if (!$is_admin && !$is_kepala_inventaris && !$is_kepala_departemen) {
    header('Location: ../../user/dashboard.php');
    exit();
}

// Process actions
$flash = getFlashMessage();
$status_filter = $_GET['status'] ?? '';

// Get statistics
$stats = [
    'total' => 0,
    'draft' => 0,
    'dikirim' => 0,
    'disetujui' => 0,
    'ditolak' => 0,
    'sedang_digunakan' => 0,
    'selesai' => 0
];

$stat_query = "
    SELECT 
        COUNT(*) as total,
        SUM(CASE WHEN status = 'draft' THEN 1 ELSE 0 END) as draft,
        SUM(CASE WHEN status = 'dikirim' THEN 1 ELSE 0 END) as dikirim,
        SUM(CASE WHEN status = 'disetujui' THEN 1 ELSE 0 END) as disetujui,
        SUM(CASE WHEN status = 'ditolak' THEN 1 ELSE 0 END) as ditolak,
        SUM(CASE WHEN status = 'sedang_digunakan' THEN 1 ELSE 0 END) as sedang_digunakan,
        SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as selesai
    FROM surat_peminjaman
    WHERE 1=1
";

// Filter berdasarkan role
if ($is_kepala_departemen) {
    $stat_query .= " AND kepala_departemen_id = {$user['user_id']}";
}

$stat_result = mysqli_query($connection, $stat_query);
if ($stat_result) {
    $stat_data = mysqli_fetch_assoc($stat_result);
    $stats = $stat_data;
}

// Get surat peminjaman list
$query = "
    SELECT 
        sp.*,
        u_kepala.nama_lengkap as kepala_nama,
        u_approve.nama_lengkap as approved_by_nama,
        (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp
    LEFT JOIN users u_kepala ON sp.kepala_departemen_id = u_kepala.user_id
    LEFT JOIN users u_approve ON sp.disetujui_oleh = u_approve.user_id
    WHERE 1=1
";

// Filter berdasarkan role
if ($is_kepala_departemen) {
    $query .= " AND sp.kepala_departemen_id = {$user['user_id']}";
}

// Filter by status
if ($status_filter) {
    $query .= " AND sp.status = '" . mysqli_real_escape_string($connection, $status_filter) . "'";
}

$query .= " ORDER BY 
    CASE 
        WHEN sp.status = 'dikirim' THEN 1
        WHEN sp.status = 'sedang_digunakan' THEN 2
        WHEN sp.status = 'disetujui' THEN 3
        WHEN sp.status = 'draft' THEN 4
        ELSE 5
    END,
    sp.created_at DESC
";

$result = mysqli_query($connection, $query);
$surats = [];
while ($row = mysqli_fetch_assoc($result)) {
    $surats[] = $row;
}

// Status colors & badges
$status_badges = [
    'draft' => ['bg-secondary', 'Konsep'],
    'dikirim' => ['bg-info', 'Dikirim (Menunggu Approval)'],
    'disetujui' => ['bg-success', 'Disetujui'],
    'ditolak' => ['bg-danger', 'Ditolak'],
    'sedang_digunakan' => ['bg-warning', 'Sedang Digunakan'],
    'selesai' => ['bg-primary', 'Selesai'],
    'cancelled' => ['bg-dark', 'Dibatalkan']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Peminjaman - Inventaris Kantor</title>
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
        
        /* Sidebar styles are included from sidebar_admin.php */
        
        .main-content {
            margin-left: 260px;
            padding: 30px;
            position: relative;
            z-index: 1;
            min-height: 100vh;
        }
        
        .page-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .page-title {
            font-size: 2rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 8px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            -webkit-background-clip: text;
            -webkit-text-fill-color: transparent;
            background-clip: text;
        }
        
        .page-breadcrumb {
            color: rgba(30, 41, 59, 0.6);
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 8px;
        }
        
        .page-breadcrumb a {
            color: var(--primary);
            text-decoration: none;
            transition: all 0.3s;
        }
        
        .page-breadcrumb a:hover {
            color: var(--primary-dark);
        }
        
        /* Stat Cards */
        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 16px;
            padding: 24px;
            margin-bottom: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.06);
            border: 1px solid rgba(255,255,255,0.3);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            cursor: pointer;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 4px;
            height: 100%;
            transition: all 0.3s;
        }
        
        .stat-card:hover {
            transform: translateY(-8px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        
        .stat-card.stat-total::before { background: linear-gradient(180deg, #6366f1, #8b5cf6); }
        .stat-card.stat-draft::before { background: linear-gradient(180deg, #6c757d, #495057); }
        .stat-card.stat-dikirim::before { background: linear-gradient(180deg, #0891b2, #0e7490); }
        .stat-card.stat-disetujui::before { background: linear-gradient(180deg, #059669, #047857); }
        .stat-card.stat-ditolak::before { background: linear-gradient(180deg, #dc2626, #b91c1c); }
        .stat-card.stat-digunakan::before { background: linear-gradient(180deg, #f59e0b, #d97706); }
        .stat-card.stat-selesai::before { background: linear-gradient(180deg, #2563eb, #1e40af); }
        
        .stat-number {
            font-size: 2.5rem;
            font-weight: 700;
            color: var(--dark);
            margin-bottom: 5px;
        }
        
        .stat-label {
            color: rgba(30, 41, 59, 0.6);
            font-size: 0.9rem;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .stat-icon {
            width: 50px;
            height: 50px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 24px;
        }
        
        /* Table Card */
        .table-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .card-header {
            background: linear-gradient(135deg, rgba(37, 99, 235, 0.05), rgba(59, 130, 246, 0.05));
            padding: 20px 25px;
            border-bottom: 2px solid rgba(37, 99, 235, 0.1);
        }
        
        .card-header h5 {
            font-weight: 600;
            color: var(--dark);
            margin: 0;
        }
        
        .table {
            margin-bottom: 0;
        }
        
        .table thead th {
            background: rgba(37, 99, 235, 0.05);
            color: var(--dark);
            font-weight: 600;
            text-transform: uppercase;
            font-size: 0.8rem;
            letter-spacing: 0.5px;
            border: none;
            padding: 15px;
        }
        
        .table tbody tr {
            border-bottom: 1px solid rgba(0,0,0,0.05);
            transition: all 0.3s;
            cursor: pointer;
        }
        
        .table tbody tr:hover {
            background: rgba(37, 99, 235, 0.03);
            transform: scale(1.01);
        }
        
        .table tbody td {
            padding: 18px 15px;
            vertical-align: middle;
            border: none;
        }
        
        .badge {
            padding: 6px 14px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.8rem;
        }
        
        /* Filter Tabs */
        .filter-tabs {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 16px;
            padding: 20px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.06);
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .filter-tabs .btn-group {
            display: flex;
            flex-wrap: wrap;
            gap: 8px;
        }
        
        .filter-tabs .btn {
            border-radius: 10px;
            padding: 10px 18px;
            font-weight: 500;
            font-size: 0.9rem;
            border: 2px solid rgba(37, 99, 235, 0.2);
            background: white;
            color: var(--dark);
            transition: all 0.3s;
        }
        
        .filter-tabs .btn:hover {
            background: rgba(37, 99, 235, 0.05);
            border-color: var(--primary);
            color: var(--primary);
        }
        
        .filter-tabs .btn.active {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border-color: transparent;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        
        /* Alert Messages */
        .alert {
            border-radius: 12px;
            border: none;
            padding: 16px 20px;
            margin-bottom: 25px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }
        
        .alert-success {
            background: linear-gradient(135deg, #dcfce7, #bbf7d0);
            color: #047857;
        }
        
        .alert-danger {
            background: linear-gradient(135deg, #fee2e2, #fecaca);
            color: #b91c1c;
        }
        
        /* Buttons */
        .btn {
            border-radius: 10px;
            padding: 10px 20px;
            font-weight: 500;
            transition: all 0.3s;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border: none;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4);
        }
        
        .btn-info {
            background: linear-gradient(135deg, var(--info), #06b6d4);
            border: none;
            color: white;
        }
        
        .btn-light {
            background: rgba(255, 255, 255, 0.9);
            border: 2px solid rgba(37, 99, 235, 0.2);
            color: var(--dark);
        }
        
        .btn-light:hover {
            background: rgba(37, 99, 235, 0.05);
            border-color: var(--primary);
            color: var(--primary);
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

    <!-- Main Content -->
    <div class="main-content">
        <!-- Page Header -->
        <div class="page-header">
            <div class="d-flex justify-content-between align-items-center">
                <div>
                    <h1 class="page-title"><i class="fas fa-file-signature me-3"></i>Surat Peminjaman</h1>
                    <div class="page-breadcrumb">
                        <a href="../dashboard.php">Home</a>
                        <i class="fas fa-chevron-right" style="font-size: 10px;"></i>
                        <span>Surat Peminjaman</span>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($flash): ?>
        <div class="alert alert-<?php echo $flash['type']; ?> alert-dismissible fade show">
            <i class="fas fa-<?php echo $flash['type'] === 'success' ? 'check-circle' : 'exclamation-circle'; ?> me-2"></i>
            <?php echo $flash['message']; ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row">
            <div class="col-md-6 col-lg-2">
                <div class="stat-card stat-total" onclick="window.location.href='index.php'">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="stat-number"><?php echo $stats['total'] ?? 0; ?></div>
                            <div class="stat-label">Semua</div>
                        </div>
                        <div class="stat-icon" style="background: linear-gradient(135deg, #e0e7ff, #c7d2fe);">
                            <i class="fas fa-clipboard-list" style="color: #6366f1;"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6 col-lg-2">
                <div class="stat-card stat-draft" onclick="window.location.href='index.php?status=draft'">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="stat-number"><?php echo $stats['draft'] ?? 0; ?></div>
                            <div class="stat-label">Konsep</div>
                        </div>
                        <div class="stat-icon" style="background: linear-gradient(135deg, #e5e7eb, #d1d5db);">
                            <i class="fas fa-file" style="color: #6c757d;"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6 col-lg-2">
                <div class="stat-card stat-dikirim" onclick="window.location.href='index.php?status=dikirim'">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="stat-number"><?php echo $stats['dikirim'] ?? 0; ?></div>
                            <div class="stat-label">Dikirim</div>
                        </div>
                        <div class="stat-icon" style="background: linear-gradient(135deg, #cffafe, #a5f3fc);">
                            <i class="fas fa-paper-plane" style="color: #0891b2;"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6 col-lg-2">
                <div class="stat-card stat-disetujui" onclick="window.location.href='index.php?status=disetujui'">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="stat-number"><?php echo $stats['disetujui'] ?? 0; ?></div>
                            <div class="stat-label">Disetujui</div>
                        </div>
                        <div class="stat-icon" style="background: linear-gradient(135deg, #d1fae5, #a7f3d0);">
                            <i class="fas fa-check-circle" style="color: #059669;"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6 col-lg-2">
                <div class="stat-card stat-ditolak" onclick="window.location.href='index.php?status=ditolak'">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="stat-number"><?php echo $stats['ditolak'] ?? 0; ?></div>
                            <div class="stat-label">Ditolak</div>
                        </div>
                        <div class="stat-icon" style="background: linear-gradient(135deg, #fee2e2, #fecaca);">
                            <i class="fas fa-times-circle" style="color: #dc2626;"></i>
                        </div>
                    </div>
                </div>
            </div>
            
            <div class="col-md-6 col-lg-2">
                <div class="stat-card stat-digunakan" onclick="window.location.href='index.php?status=sedang_digunakan'">
                    <div class="d-flex justify-content-between align-items-start">
                        <div>
                            <div class="stat-number"><?php echo $stats['sedang_digunakan'] ?? 0; ?></div>
                            <div class="stat-label">Digunakan</div>
                        </div>
                        <div class="stat-icon" style="background: linear-gradient(135deg, #fef3c7, #fde68a);">
                            <i class="fas fa-cogs" style="color: #f59e0b;"></i>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- Filter Tabs -->
        <div class="filter-tabs">
            <div class="btn-group" role="group">
                <a href="index.php" class="btn <?php echo !$status_filter ? 'active' : ''; ?>">
                    Semua (<?php echo $stats['total'] ?? 0; ?>)
                </a>
                <a href="index.php?status=draft" class="btn <?php echo $status_filter === 'draft' ? 'active' : ''; ?>">
                    Konsep (<?php echo $stats['draft'] ?? 0; ?>)
                </a>
                <a href="index.php?status=dikirim" class="btn <?php echo $status_filter === 'dikirim' ? 'active' : ''; ?>">
                    Dikirim (<?php echo $stats['dikirim'] ?? 0; ?>)
                </a>
                <a href="index.php?status=disetujui" class="btn <?php echo $status_filter === 'disetujui' ? 'active' : ''; ?>">
                    Disetujui (<?php echo $stats['disetujui'] ?? 0; ?>)
                </a>
                <a href="index.php?status=ditolak" class="btn <?php echo $status_filter === 'ditolak' ? 'active' : ''; ?>">
                    Ditolak (<?php echo $stats['ditolak'] ?? 0; ?>)
                </a>
                <a href="index.php?status=sedang_digunakan" class="btn <?php echo $status_filter === 'sedang_digunakan' ? 'active' : ''; ?>">
                    Sedang Digunakan (<?php echo $stats['sedang_digunakan'] ?? 0; ?>)
                </a>
                <a href="index.php?status=selesai" class="btn <?php echo $status_filter === 'selesai' ? 'active' : ''; ?>">
                    Selesai (<?php echo $stats['selesai'] ?? 0; ?>)
                </a>
            </div>
        </div>

        <!-- Table -->
        <div class="table-card">
            <div class="card-header">
                <div class="d-flex justify-content-between align-items-center">
                    <h5 class="mb-0"><i class="fas fa-list me-2"></i>Daftar Surat Peminjaman</h5>
                </div>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>NO. SURAT</th>
                                <th>KEPALA DEPT</th>
                                <th>PERIODE</th>
                                <th>ITEMS</th>
                                <th>BIAYA</th>
                                <th>STATUS</th>
                                <th>AKSI</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php if (empty($surats)): ?>
                                <tr>
                                    <td colspan="7" class="text-center py-5">
                                        <div style="font-size: 60px; opacity: 0.3;">📋</div>
                                        <p class="text-muted mb-0 mt-3">Tidak ada surat peminjaman</p>
                                    </td>
                                </tr>
                            <?php else: ?>
                                <?php foreach ($surats as $surat): ?>
                                    <tr>
                                        <td>
                                            <strong style="color: var(--primary);"><?php echo htmlspecialchars($surat['nomor_surat']); ?></strong>
                                        </td>
                                        <td>
                                            <div class="d-flex align-items-center">
                                                <div style="width: 35px; height: 35px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 14px; margin-right: 10px;">
                                                    <?= strtoupper(substr($surat['kepala_nama'], 0, 1)) ?>
                                                </div>
                                                <div>
                                                    <div><?php echo htmlspecialchars($surat['kepala_nama']); ?></div>
                                                    <small class="text-muted"><?php echo htmlspecialchars($surat['departemen']); ?></small>
                                                </div>
                                            </div>
                                        </td>
                                        <td>
                                            <i class="fas fa-calendar-alt text-muted me-2"></i>
                                            <?php 
                                            $start = new DateTime($surat['tanggal_mulai_pinjam']);
                                            $end = new DateTime($surat['tanggal_selesai_pinjam']);
                                            echo $start->format('d M') . ' - ' . $end->format('d M Y');
                                            ?>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark"><?php echo $surat['jumlah_item'] ?? 0; ?> item</span>
                                        </td>
                                        <td>
                                            <strong style="color: var(--success);"><?php echo formatRupiah($surat['total_biaya'] ?? 0); ?></strong>
                                        </td>
                                        <td>
                                            <?php 
                                            $badge = $status_badges[$surat['status']] ?? ['bg-secondary', 'Unknown'];
                                            ?>
                                            <span class="badge <?php echo $badge[0]; ?>">
                                                <?php echo $badge[1]; ?>
                                            </span>
                                        </td>
                                        <td>
                                            <a href="detail.php?id=<?php echo $surat['surat_id']; ?>" class="btn btn-sm btn-info">
                                                <i class="bi bi-eye"></i> Detail
                                            </a>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        // Add entrance animations
        document.addEventListener('DOMContentLoaded', function() {
            const cards = document.qFuerySelectorAll('.stat-card, .filter-tabs, .table-card, .page-header, .alert');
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