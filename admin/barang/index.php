<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();

// Get all barang with category
$search = $_GET['search'] ?? '';
$kategori = $_GET['kategori'] ?? '';
$kondisi = $_GET['kondisi'] ?? '';
$is_berbayar = $_GET['is_berbayar'] ?? '';
$status_filter = $_GET['status'] ?? '';
$stok_filter = $_GET['stok'] ?? '';

$query = "SELECT b.*, k.nama_kategori,
          (SELECT SUM(pd.jumlah) FROM peminjaman_detail pd 
           JOIN peminjaman p ON pd.peminjaman_id = p.peminjaman_id 
           WHERE pd.barang_id = b.barang_id AND p.status IN ('approved', 'ongoing', 'late')) as sedang_dipinjam,
          (SELECT GROUP_CONCAT(DISTINCT CONCAT(u.nama_lengkap, ' (s/d ', DATE_FORMAT(p.tanggal_kembali_rencana, '%d/%m/%Y'), ' ', TIME_FORMAT(p.jam_kembali_rencana, '%H:%i'), ')') SEPARATOR ', ')
           FROM peminjaman_detail pd 
           JOIN peminjaman p ON pd.peminjaman_id = p.peminjaman_id 
           JOIN users u ON p.user_id = u.user_id
           WHERE pd.barang_id = b.barang_id AND p.status IN ('approved', 'ongoing', 'late')) as info_peminjam
          FROM barang b 
          LEFT JOIN kategori k ON b.kategori_id = k.kategori_id 
          WHERE 1=1";

if (!empty($search)) {
    $search_safe = mysqli_real_escape_string($connection, $search);
    $query .= " AND (b.nama_barang LIKE '%$search_safe%' OR b.kode_barang LIKE '%$search_safe%')";
}

if (!empty($kategori)) {
    $query .= " AND b.kategori_id = " . (int)$kategori;
}

if (!empty($kondisi)) {
    $kondisi_safe = mysqli_real_escape_string($connection, $kondisi);
    $query .= " AND b.kondisi = '$kondisi_safe'";
}

if ($is_berbayar !== '') {
    $query .= " AND b.is_berbayar = " . (int)$is_berbayar;
}

if (!empty($status_filter)) {
    $status_safe = mysqli_real_escape_string($connection, $status_filter);
    $query .= " AND b.status = '$status_safe'";
}

// Filter by stock availability
if (!empty($stok_filter)) {
    if ($stok_filter === 'available') {
        $query .= " AND b.jumlah_tersedia > 0";
    } elseif ($stok_filter === 'in_use') {
        $query .= " AND b.jumlah_tersedia < b.jumlah_total AND b.jumlah_tersedia > 0";
    } elseif ($stok_filter === 'out_of_stock') {
        $query .= " AND b.jumlah_tersedia = 0";
    }
}

$query .= " ORDER BY b.created_at DESC";
$result = mysqli_query($connection, $query);

$user = getCurrentUser();
$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Barang - Admin</title>
    <!-- ✅ DIPERBAIKI: HAPUS SPASI DI AKHIR URL -->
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
        
        /* Sidebar styles are included from sidebar_admin.php */
        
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
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .page-header h2 {
            color: var(--dark);
            font-weight: 700;
            margin: 0;
            font-size: 1.75rem;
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
        
        /* Filter Card */
        .filter-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
            padding: 25px;
            margin-bottom: 30px;
        }
        
        /* Barang Card */
        .barang-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            border: 1px solid rgba(255,255,255,0.3);
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: all 0.4s cubic-bezier(0.175, 0.885, 0.32, 1.275);
            overflow: hidden;
            height: 100%;
        }
        
        .barang-card:hover {
            transform: translateY(-10px) scale(1.02);
            box-shadow: 0 12px 40px rgba(37, 99, 235, 0.15);
        }
        
        .barang-card .card-header {
            padding: 15px 20px;
            border: none;
            font-weight: 600;
        }
        
        .barang-card .card-body {
            padding: 20px;
        }
        
        .barang-card .card-footer {
            background: rgba(248, 250, 252, 0.8);
            border: none;
            padding: 12px;
        }
        
        .barang-image-container {
            position: relative;
            width: 100%;
            height: 180px;
            border-radius: 15px;
            overflow: hidden;
            margin-bottom: 15px;
        }
        
        .barang-image-container img {
            width: 100%;
            height: 100%;
            object-fit: cover;
            transition: transform 0.3s;
        }
        
        .barang-card:hover .barang-image-container img {
            transform: scale(1.1);
        }
        
        .barang-image-placeholder {
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, #dbeafe 0%, #bfdbfe 100%);
            display: flex;
            align-items: center;
            justify-content: center;
        }
        
        .barang-image-placeholder i {
            font-size: 60px;
            color: var(--primary);
            opacity: 0.3;
        }
        
        /* Badge */
        .badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.75rem;
            letter-spacing: 0.3px;
        }
        
        .badge-gratis {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 0.75rem;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }
        
        .badge-berbayar {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            padding: 8px 16px;
            border-radius: 10px;
            font-size: 0.75rem;
            font-weight: 600;
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.3);
        }
        
        /* Progress */
        .progress {
            height: 10px;
            border-radius: 10px;
            background: rgba(226, 232, 240, 0.5);
            overflow: hidden;
        }
        
        .progress-bar {
            border-radius: 10px;
            transition: width 0.6s ease;
        }
        
        /* Buttons */
        .btn {
            border-radius: 10px;
            font-weight: 500;
            padding: 8px 16px;
            transition: all 0.3s;
            border: none;
        }
        
        .btn-lg {
            padding: 12px 24px;
            font-size: 1rem;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4);
            color: white;
        }
        
        .btn-secondary {
            background: #64748b;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #475569;
            color: white;
            transform: translateY(-2px);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            box-shadow: 0 2px 8px rgba(245, 158, 11, 0.3);
        }
        
        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.4);
            color: white;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #0891b2, #0e7490);
            color: white;
            box-shadow: 0 2px 8px rgba(8, 145, 178, 0.3);
        }
        
        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(8, 145, 178, 0.4);
            color: white;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
            box-shadow: 0 2px 8px rgba(220, 38, 38, 0.3);
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.4);
            color: white;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e2e8f0;
            padding: 10px 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        
        /* Empty State */
        .empty-state {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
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
        
        /* Info Box */
        .info-box {
            display: flex;
            justify-content: space-between;
            align-items: center;
            padding: 8px 0;
            border-bottom: 1px solid rgba(226, 232, 240, 0.5);
        }
        
        .info-box:last-child {
            border-bottom: none;
        }
        
        .info-box .label {
            color: #64748b;
            font-size: 0.875rem;
        }
        
        .info-box .value {
            font-weight: 600;
            color: var(--dark);
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .content {
                margin-left: 0;
                padding: 20px;
            }
            .page-header {
                flex-direction: column;
                gap: 15px;
                text-align: center;
            }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

<!-- Content -->
<div class="content">
    <!-- Header -->
    <div class="page-header">
        <div>
            <h2><i class="fas fa-boxes me-2" style="color: var(--primary);"></i>Kelola Barang</h2>
            <p class="text-muted mb-0" style="font-size: 0.95rem;">Manajemen barang inventaris</p>
        </div>
        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-plus-circle me-2"></i>Tambah Barang Baru
        </a>
    </div>

    <!-- Flash Message -->
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-modern alert-dismissible fade show mb-4">
        <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i>
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <!-- Filter -->
    <div class="filter-card">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-search me-1"></i>Cari Barang
                </label>
                <input type="text" class="form-control" name="search" placeholder="Nama atau kode barang..." value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-tag me-1"></i>Kategori
                </label>
                <select class="form-select" name="kategori">
                    <option value="">Semua Kategori</option>
                    <?php
                    $kat_query = mysqli_query($connection, "SELECT * FROM kategori ORDER BY nama_kategori");
                    while($k = mysqli_fetch_assoc($kat_query)):
                    ?>
                    <option value="<?= $k['kategori_id'] ?>" <?= $kategori == $k['kategori_id'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($k['nama_kategori']) ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-tools me-1"></i>Kondisi
                </label>
                <select class="form-select" name="kondisi">
                    <option value="">Semua Kondisi</option>
                    <option value="Baik" <?= $kondisi == 'Baik' ? 'selected' : '' ?>>Baik</option>
                    <option value="Rusak" <?= $kondisi == 'Rusak' ? 'selected' : '' ?>>Rusak</option>
                    <option value="Maintenance" <?= $kondisi == 'Maintenance' ? 'selected' : '' ?>>Maintenance</option>
                    <option value="Hilang" <?= $kondisi == 'Hilang' ? 'selected' : '' ?>>Hilang</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-money-bill-wave me-1"></i>Tipe
                </label>
                <select class="form-select" name="is_berbayar">
                    <option value="">Gratis & Berbayar</option>
                    <option value="0" <?= $is_berbayar === '0' ? 'selected' : '' ?>>Gratis</option>
                    <option value="1" <?= $is_berbayar === '1' ? 'selected' : '' ?>>Berbayar</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-check-circle me-1"></i>Status
                </label>
                <select class="form-select" name="status">
                    <option value="">Semua Status</option>
                    <option value="active" <?= $status_filter === 'active' ? 'selected' : '' ?>>Tersedia</option>
                    <option value="inactive" <?= $status_filter === 'inactive' ? 'selected' : '' ?>>Tidak Tersedia</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-warehouse me-1"></i>Stok
                </label>
                <select class="form-select" name="stok">
                    <option value="">Semua Stok</option>
                    <option value="available" <?= $stok_filter === 'available' ? 'selected' : '' ?>>Tersedia</option>
                    <option value="in_use" <?= $stok_filter === 'in_use' ? 'selected' : '' ?>>Sedang Digunakan</option>
                    <option value="out_of_stock" <?= $stok_filter === 'out_of_stock' ? 'selected' : '' ?>>Stok Habis</option>
                </select>
            </div>
            <div class="col-md-2 d-flex align-items-end gap-2">
                <button type="submit" class="btn btn-primary flex-fill">
                    <i class="fas fa-filter me-1"></i> Filter
                </button>
                <a href="index.php" class="btn btn-secondary">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </form>
    </div>
    
    <!-- Barang Grid -->
    <?php if ($result && mysqli_num_rows($result) > 0): ?>
    <div class="row">
        <?php while($row = mysqli_fetch_assoc($result)): 
            $kondisi_color = getKondisiColor($row['kondisi']);
            $stok_persen = $row['jumlah_total'] > 0 ? ($row['jumlah_tersedia'] / $row['jumlah_total'] * 100) : 0;
            $stok_color = $stok_persen > 50 ? 'success' : ($stok_persen > 20 ? 'warning' : 'danger');
            $is_inactive = ($row['status'] === 'inactive');
        ?>
        <div class="col-md-6 col-lg-4 col-xl-3 mb-4">
            <div class="card barang-card <?= $is_inactive ? 'opacity-75' : '' ?>" style="<?= $is_inactive ? 'border: 2px dashed #dc2626;' : '' ?>">
                <div class="card-header" style="background: linear-gradient(135deg, <?= $is_inactive ? '#6b7280' : ($row['is_berbayar'] ? '#f59e0b' : '#10b981') ?>, <?= $is_inactive ? '#4b5563' : ($row['is_berbayar'] ? '#d97706' : '#059669') ?>); color: white;">
                    <div class="d-flex justify-content-between align-items-center">
                        <strong style="font-size: 0.9rem;"><?= htmlspecialchars($row['kode_barang']) ?></strong>
                        <?php if ($is_inactive): ?>
                            <span class="badge bg-dark">TIDAK TERSEDIA</span>
                        <?php else: ?>
                            <span class="badge bg-<?= $kondisi_color ?>"><?= $row['kondisi'] ?></span>
                        <?php endif; ?>
                    </div>
                </div>
                
                <div class="card-body">
                    <!-- Gambar -->
                    <div class="barang-image-container">
                        <?php if (!empty($row['gambar']) && file_exists("../../uploads/barang/" . $row['gambar'])): ?>
                            <img src="../../uploads/barang/<?= htmlspecialchars($row['gambar']) ?>" 
                                 alt="<?= htmlspecialchars($row['nama_barang']) ?>">
                        <?php else: ?>
                            <div class="barang-image-placeholder">
                                <i class="fas fa-box"></i>
                            </div>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Nama Barang -->
                    <h6 class="fw-bold mb-2" style="min-height: 45px; font-size: 0.95rem; color: var(--dark);">
                        <?= htmlspecialchars($row['nama_barang']) ?>
                    </h6>
                    
                    <!-- Kategori -->
                    <p class="text-muted small mb-3">
                        <i class="fas fa-tag me-1" style="color: var(--primary);"></i>
                        <?= htmlspecialchars($row['nama_kategori']) ?>
                    </p>
                    
                    <!-- Label Gratis/Berbayar -->
                    <div class="mb-3 text-center">
                        <?php if ($row['is_berbayar']): ?>
                            <span class="badge-berbayar">
                                <i class="fas fa-money-bill-wave me-1"></i>BERBAYAR
                            </span>
                        <?php else: ?>
                            <span class="badge-gratis">
                                <i class="fas fa-gift me-1"></i>GRATIS
                            </span>
                        <?php endif; ?>
                    </div>
                    
                    <!-- Harga & Deposit -->
                    <div class="mb-3">
                        <div class="info-box">
                            <span class="label">Sewa/hari:</span>
                            <span class="value" style="color: var(--primary);"><?= formatRupiah($row['harga_sewa_per_hari']) ?></span>
                        </div>
                        <div class="info-box">
                            <span class="label">Deposit:</span>
                            <span class="value" style="color: var(--warning);"><?= formatRupiah($row['deposit']) ?></span>
                        </div>
                    </div>
                    
                    <!-- Stok -->
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-2">
                            <small class="text-muted fw-500">Ketersediaan Stok</small>
                            <small class="fw-bold" style="color: var(--dark);">
                                <span style="color: var(--<?= $stok_color ?>);"><?= $row['jumlah_tersedia'] ?></span> / <?= $row['jumlah_total'] ?>
                            </small>
                        </div>
                        <div class="progress">
                            <div class="progress-bar bg-<?= $stok_color ?>" 
                                 style="width: <?= $stok_persen ?>%"
                                 role="progressbar"></div>
                        </div>
                        
                        <!-- Status Badge -->
                        <?php 
                        $sedang_digunakan = $row['jumlah_total'] - $row['jumlah_tersedia'];
                        if ($row['jumlah_tersedia'] == 0): ?>
                            <div class="mt-2 text-center">
                                <span class="badge bg-danger" style="padding: 8px 15px; font-size: 0.8rem;">
                                    <i class="fas fa-times-circle me-1"></i>STOK HABIS
                                </span>
                            </div>
                        <?php elseif ($sedang_digunakan > 0): ?>
                            <div class="mt-2 text-center">
                                <span class="badge bg-info" style="padding: 8px 15px; font-size: 0.8rem;">
                                    <i class="fas fa-user-clock me-1"></i><?= $sedang_digunakan ?> SEDANG DIGUNAKAN
                                </span>
                            </div>
                        <?php endif; ?>
                        
                        <!-- Borrower Info -->
                        <?php if (!empty($row['info_peminjam'])): ?>
                        <div class="mt-2 p-2" style="background: #fef3c7; border-radius: 8px; border-left: 3px solid #f59e0b;">
                            <small class="text-dark d-block">
                                <i class="fas fa-user me-1 text-warning"></i>
                                <strong>Dipinjam oleh:</strong>
                            </small>
                            <small class="text-muted" style="font-size: 0.75rem;">
                                <?= htmlspecialchars($row['info_peminjam']) ?>
                            </small>
                        </div>
                        <?php endif; ?>
                    </div>
                    
                    <?php if (!empty($row['lokasi'])): ?>
                    <p class="small text-muted mb-0">
                        <i class="fas fa-map-marker-alt me-1" style="color: var(--danger);"></i>
                        <?= htmlspecialchars($row['lokasi']) ?>
                    </p>
                    <?php endif; ?>
                </div>
                
                <div class="card-footer">
                    <div class="d-grid gap-2">
                        <div class="btn-group" role="group">
                            <a href="edit.php?id=<?= $row['barang_id'] ?>" 
                               class="btn btn-sm btn-warning" 
                               title="Edit Barang">
                                <i class="fas fa-edit me-1"></i>Edit
                            </a>
                            <a href="set_harga.php?id=<?= $row['barang_id'] ?>" 
                               class="btn btn-sm btn-info" 
                               title="Set Harga & Deposit">
                                <i class="fas fa-dollar-sign me-1"></i>Harga
                            </a>
                            <a href="delete.php?id=<?= $row['barang_id'] ?>" 
                               class="btn btn-sm btn-danger" 
                               title="Hapus Barang" 
                               onclick="return confirm('Yakin ingin menghapus barang ini?')">
                                <i class="fas fa-trash me-1"></i>Hapus
                            </a>
                        </div>
                        <div class="mt-2">
                            <?php if ($row['status'] === 'active'): ?>
                                <a href="toggle_status.php?id=<?= $row['barang_id'] ?>&status=inactive" 
                                   class="btn btn-sm btn-outline-danger w-100"
                                   onclick="return confirm('Ubah status menjadi TIDAK TERSEDIA?')">
                                    <i class="fas fa-ban me-1"></i>Set Tidak Tersedia
                                </a>
                            <?php else: ?>
                                <a href="toggle_status.php?id=<?= $row['barang_id'] ?>&status=active" 
                                   class="btn btn-sm btn-success w-100"
                                   onclick="return confirm('Ubah status menjadi TERSEDIA?')">
                                    <i class="fas fa-check me-1"></i>Set Tersedia
                                </a>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php else: ?>
    <div class="empty-state">
        <i class="fas fa-box-open" style="color: #cbd5e1;"></i>
        <h5>Tidak Ada Barang Ditemukan</h5>
        <p class="text-muted">Tidak ada barang yang sesuai dengan filter Anda.</p>
        <a href="add.php" class="btn btn-primary mt-3">
            <i class="fas fa-plus-circle me-2"></i>Tambah Barang Baru
        </a>
    </div>
    <?php endif; ?>
</div>

<!-- ✅ DIPERBAIKI: HAPUS SPASI DI AKHIR URL -->
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto dismiss alerts after 5 seconds
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }, 5000);
    });
});
</script>

</body>
</html>