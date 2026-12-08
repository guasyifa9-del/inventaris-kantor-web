<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireUser();
$user = getCurrentUser();
$is_kepala_departemen = ($user['jenis_pengguna'] ?? '') === 'kepala_departemen';

// Get filter
$kategori_filter = isset($_GET['kategori']) ? $_GET['kategori'] : '';
$search = isset($_GET['search']) ? $_GET['search'] : '';
$stok_filter = isset($_GET['stok']) ? $_GET['stok'] : '';

// Build query - Show ALL items, including out of stock
$query = "SELECT b.*, k.nama_kategori,
          (SELECT COUNT(*) FROM surat_peminjaman_detail spd 
           INNER JOIN surat_peminjaman sp ON spd.surat_id = sp.surat_id 
           WHERE spd.barang_id = b.barang_id AND sp.status IN ('sedang_digunakan', 'disetujui')) as jumlah_dipinjam
          FROM barang b 
          LEFT JOIN kategori k ON b.kategori_id = k.kategori_id 
          WHERE b.status = 'active'";

if ($kategori_filter) {
    $query .= " AND b.kategori_id = " . intval($kategori_filter);
}

if ($search) {
    $search_safe = mysqli_real_escape_string($connection, $search);
    $query .= " AND (b.nama_barang LIKE '%$search_safe%' OR b.kode_barang LIKE '%$search_safe%')";
}

// Stock filter
if (!empty($stok_filter)) {
    if ($stok_filter === 'available') {
        $query .= " AND b.jumlah_tersedia > 0";
    } elseif ($stok_filter === 'in_use') {
        $query .= " AND b.jumlah_tersedia < b.jumlah_total AND b.jumlah_tersedia >= 0";
    } elseif ($stok_filter === 'out_of_stock') {
        $query .= " AND b.jumlah_tersedia = 0";
    }
}

$query .= " ORDER BY b.nama_barang ASC";

$result = mysqli_query($connection, $query);

// Get categories for filter
$categories = mysqli_query($connection, "SELECT * FROM kategori ORDER BY nama_kategori ASC");

// Get statistics
$total_barang = mysqli_num_rows($result);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Katalog Barang - Inventaris Kantor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8fafc;
            background-image: 
                radial-gradient(at 0% 0%, rgba(59, 130, 246, 0.08) 0px, transparent 50%),
                radial-gradient(at 100% 0%, rgba(139, 92, 246, 0.08) 0px, transparent 50%);
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        /* Sidebar */
        .sidebar {
            position: fixed;
            top: 0;
            left: 0;
            height: 100vh;
            width: 260px;
            background: linear-gradient(180deg, #1e40af 0%, #3b82f6 100%);
            color: white;
            overflow-y: auto;
            z-index: 1000;
            box-shadow: 4px 0 20px rgba(0,0,0,0.1);
        }
        
        .sidebar-header {
            padding: 30px 20px;
            text-align: center;
            border-bottom: 1px solid rgba(255,255,255,0.1);
        }
        
        .sidebar-logo {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            background: rgba(255,255,255,0.15);
            display: flex;
            align-items: center;
            justify-content: center;
            margin: 0 auto 15px;
            font-size: 1.8rem;
            backdrop-filter: blur(10px);
        }
        
        .sidebar-header h5 {
            font-weight: 700;
            font-size: 1.1rem;
            margin-bottom: 5px;
            color: white;
        }
        
        .sidebar-header small {
            color: rgba(255,255,255,0.8);
            display: block;
            font-size: 0.85rem;
        }
        
        .sidebar .nav-link {
            color: rgba(255,255,255,0.85);
            padding: 13px 20px;
            margin: 3px 15px;
            border-radius: 10px;
            transition: all 0.3s ease;
            font-weight: 500;
            font-size: 0.95rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .sidebar .nav-link:hover {
            background: rgba(255,255,255,0.15);
            color: white;
            transform: translateX(5px);
        }
        
        .sidebar .nav-link.active {
            background: rgba(255,255,255,0.25);
            color: white;
            font-weight: 600;
        }
        
        .sidebar .nav-link i {
            font-size: 1.1rem;
            width: 22px;
        }
        
        .sidebar hr {
            border-color: rgba(255,255,255,0.15);
            margin: 20px 15px;
        }
        
        .user-profile-box {
            position: absolute;
            bottom: 0;
            left: 0;
            right: 0;
            padding: 20px;
            background: rgba(0,0,0,0.15);
            border-top: 1px solid rgba(255,255,255,0.1);
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .user-avatar {
            width: 45px;
            height: 45px;
            border-radius: 50%;
            background: linear-gradient(135deg, #60a5fa, #3b82f6);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.2rem;
            color: white;
        }
        
        .user-info h6 {
            margin: 0;
            font-size: 0.9rem;
            font-weight: 600;
            color: white;
        }
        
        .user-info small {
            font-size: 0.75rem;
            color: rgba(255,255,255,0.7);
        }
        
        /* Main Content */
        .main-content {
            margin-left: 260px;
            min-height: 100vh;
            padding: 30px;
        }
        
        /* Hero Section */
        .hero-section {
            background: white;
            border-radius: 16px;
            padding: 28px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .hero-content h2 {
            color: #1f2937;
            font-weight: 700;
            margin: 0;
            font-size: 1.6rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .hero-content p {
            color: #6b7280;
            margin: 0;
            font-size: 0.95rem;
        }
        
        .stat-card {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            padding: 18px 25px;
            border-radius: 12px;
            text-align: center;
            min-width: 180px;
        }
        
        .stat-card .text-muted {
            opacity: 0.9;
            font-size: 0.85rem;
            margin-bottom: 6px;
        }
        
        .stat-card .stat-number {
            font-size: 2rem;
            font-weight: 800;
            margin: 0;
        }
        
        /* Filter Section */
        .filter-card {
            background: white;
            border-radius: 14px;
            padding: 25px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        .filter-card .form-label {
            color: #1f2937;
            font-weight: 600;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .filter-card .form-control,
        .filter-card .form-select {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 15px;
            transition: all 0.3s ease;
            font-size: 0.9rem;
        }
        
        .filter-card .form-control:focus,
        .filter-card .form-select:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .filter-btn,
        .reset-btn {
            padding: 10px 22px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            text-decoration: none;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
            border: none;
            cursor: pointer;
        }
        
        .filter-btn {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
        }
        
        .filter-btn:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(59, 130, 246, 0.3);
        }
        
        .reset-btn {
            background: #f3f4f6;
            color: #374151;
        }
        
        .reset-btn:hover {
            background: #e5e7eb;
            transform: translateY(-2px);
        }
        
        /* Product Card */
        .product-card {
            background: white;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            height: 100%;
            display: flex;
            flex-direction: column;
            border: 1px solid #e5e7eb;
        }
        
        .product-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 20px rgba(59, 130, 246, 0.15);
            border-color: #3b82f6;
        }
        
        .product-image {
            position: relative;
            height: 160px;
            display: flex;
            align-items: center;
            justify-content: center;
            background: #f9fafb;
            overflow: hidden;
        }
        
        .product-image img {
            max-width: 70%;
            max-height: 70%;
            object-fit: contain;
            transition: transform 0.3s ease;
        }
        
        .product-card:hover .product-image img {
            transform: scale(1.05);
        }
        
        .product-badge {
            position: absolute;
            top: 12px;
            right: 12px;
            padding: 6px 12px;
            border-radius: 20px;
            font-weight: 700;
            font-size: 0.75rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .badge-berbayar {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }
        
        .badge-gratis {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }
        
        .product-body {
            padding: 20px;
            flex: 1;
            display: flex;
            flex-direction: column;
        }
        
        .product-title {
            color: #1f2937;
            font-weight: 700;
            font-size: 1rem;
            margin: 0 0 12px 0;
            line-height: 1.4;
            min-height: 40px;
        }
        
        .product-category {
            color: #6b7280;
            font-size: 0.8rem;
            margin-bottom: 16px;
            display: inline-block;
        }
        
        .product-info {
            flex: 1;
        }
        
        .info-item {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            border-bottom: 1px solid #f3f4f6;
        }
        
        .info-item:last-child {
            border-bottom: none;
        }
        
        .info-label {
            color: #6b7280;
            font-size: 0.8rem;
            font-weight: 500;
        }
        
        .info-value {
            color: #1f2937;
            font-weight: 600;
            font-size: 0.85rem;
        }
        
        .stock-badge {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            padding: 3px 10px;
            border-radius: 20px;
            font-weight: 700;
            font-size: 0.8rem;
        }
        
        .product-card.out-of-stock {
            opacity: 0.85;
        }
        
        .product-card.out-of-stock .product-image {
            filter: grayscale(30%);
        }
        
        .stock-notification {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            text-align: center;
            padding: 10px 15px;
            font-weight: 600;
            font-size: 0.8rem;
            margin: -20px -20px 15px -20px;
            border-radius: 0;
        }
        
        .stock-notification.in-use {
            background: linear-gradient(135deg, #f59e0b, #d97706);
        }
        
        .stock-notification i {
            margin-right: 8px;
        }
        
        .btn-pinjam {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.85rem;
            display: inline-flex;
            align-items: center;
            gap: 6px;
            transition: all 0.3s ease;
            border: none;
            width: 100%;
            justify-content: center;
            margin-top: 12px;
        }
        
        .btn-pinjam:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(59, 130, 246, 0.3);
            color: white;
        }
        
        .btn-pinjam.disabled {
            background: #9ca3af;
            cursor: not-allowed;
            pointer-events: none;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 30px;
            background: white;
            border-radius: 14px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #d1d5db;
            margin-bottom: 16px;
        }
        
        .empty-state h4 {
            color: #1f2937;
            font-weight: 700;
            margin-bottom: 10px;
            font-size: 1.3rem;
        }
        
        .empty-state p {
            color: #6b7280;
            font-size: 0.95rem;
            margin-bottom: 20px;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px 15px;
            }
            
            .hero-section {
                flex-direction: column;
                text-align: center;
            }
            
            .stat-card {
                width: 100%;
            }
            
            .filter-card .row {
                flex-direction: column;
            }
            
            .filter-card .col-md-3 {
                margin-top: 15px;
            }
            
            .product-card {
                border-radius: 12px;
            }
            
            .product-title {
                font-size: 0.95rem;
                min-height: auto;
            }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<?php include __DIR__ . '/../../views/default/sidebar_user.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <!-- Navbar -->
    <?php 
    $navbar_path = $_SERVER['DOCUMENT_ROOT'] . '/inventaris/views/default/navbar_user.php';
    if (file_exists($navbar_path)) {
        include $navbar_path;
    }
    ?>
    
    <div class="container-fluid">
        <!-- Hero Section -->
        <div class="hero-section">
            <div class="hero-content">
                <h2><i class="fas fa-boxes me-3"></i>Katalog Barang</h2>
                <p class="mb-0">
                    Temukan dan pinjam barang kantor yang Anda butuhkan dengan mudah
                </p>
            </div>
            <div class="stat-card">
                <div class="text-muted">Total Barang Tersedia</div>
                <div class="stat-number"><?= $total_barang ?></div>
            </div>
        </div>

        <!-- Filter Section -->
        <div class="filter-card">
            <form method="GET" class="row g-3 align-items-end">
                <div class="col-md-5">
                    <label class="form-label">
                        <i class="fas fa-search me-2"></i>Cari Barang
                    </label>
                    <input type="text" class="form-control" name="search" 
                           placeholder="Nama atau kode barang..." 
                           value="<?= htmlspecialchars($search) ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">
                        <i class="fas fa-filter me-2"></i>Kategori
                    </label>
                    <select class="form-select" name="kategori">
                        <option value="">Semua Kategori</option>
                        <?php 
                        mysqli_data_seek($categories, 0);
                        while ($cat = mysqli_fetch_assoc($categories)): 
                        ?>
                        <option value="<?= $cat['kategori_id'] ?>" 
                                <?= $kategori_filter == $cat['kategori_id'] ? 'selected' : '' ?>>
                            <?= htmlspecialchars($cat['nama_kategori']) ?>
                        </option>
                        <?php endwhile; ?>
                    </select>
                </div>
                <?php if ($is_kepala_departemen): ?>
                <div class="col-md-2">
                    <label class="form-label">
                        <i class="fas fa-warehouse me-2"></i>Stok
                    </label>
                    <select class="form-select" name="stok">
                        <option value="">Semua Stok</option>
                        <option value="available" <?= $stok_filter === 'available' ? 'selected' : '' ?>>Tersedia</option>
                        <option value="in_use" <?= $stok_filter === 'in_use' ? 'selected' : '' ?>>Sedang Digunakan</option>
                        <option value="out_of_stock" <?= $stok_filter === 'out_of_stock' ? 'selected' : '' ?>>Stok Habis</option>
                    </select>
                </div>
                <?php endif; ?>
                <div class="col-md-2">
                    <div class="d-flex gap-2">
                        <button type="submit" class="filter-btn">
                            <i class="fas fa-search"></i> Filter
                        </button>
                        <a href="index.php" class="reset-btn">
                            <i class="fas fa-redo"></i> Reset
                        </a>
                    </div>
                </div>
            </form>
        </div>

        <!-- Products Grid -->
        <div class="row g-4">
            <?php if (mysqli_num_rows($result) > 0): ?>
                <?php 
                mysqli_data_seek($result, 0);
                while ($barang = mysqli_fetch_assoc($result)): 
                ?>
                <div class="col-xl-3 col-lg-4 col-md-6 col-sm-12">
                    <?php 
                    $stok_tersedia = $barang['jumlah_tersedia'];
                    $stok_total = $barang['jumlah_total'];
                    $jumlah_dipinjam = $barang['jumlah_dipinjam'] ?? 0;
                    $is_out_of_stock = ($stok_tersedia == 0);
                    $is_in_use = ($stok_total > $stok_tersedia && $stok_tersedia > 0);
                    ?>
                    <div class="product-card <?= $is_out_of_stock ? 'out-of-stock' : '' ?>">
                        <!-- Image -->
                        <div class="product-image">
                            <?php if ($barang['gambar'] && file_exists(__DIR__ . '/../../uploads/barang/' . $barang['gambar'])): ?>
                                <img src="/inventaris/uploads/barang/<?= $barang['gambar'] ?>" 
                                     alt="<?= htmlspecialchars($barang['nama_barang']) ?>">
                            <?php else: ?>
                                <i class="fas fa-box fa-3x text-muted" style="opacity: 0.3;"></i>
                            <?php endif; ?>
                            
                            <!-- Badge -->
                            <?php if ($barang['is_berbayar']): ?>
                                <span class="product-badge badge-berbayar">
                                    <i class="fas fa-dollar-sign me-1"></i>BERBAYAR
                                </span>
                            <?php else: ?>
                                <span class="product-badge badge-gratis">
                                    <i class="fas fa-gift me-1"></i>GRATIS
                                </span>
                            <?php endif; ?>
                        </div>
                        
                        <div class="product-body">
                            <!-- Stock Notification Banner -->
                            <?php if ($is_out_of_stock): ?>
                            <div class="stock-notification">
                                <i class="fas fa-exclamation-circle"></i>
                                STOK HABIS - Semua unit sedang dipinjam
                            </div>
                            <?php elseif ($is_in_use): ?>
                            <div class="stock-notification in-use">
                                <i class="fas fa-info-circle"></i>
                                <?= $stok_total - $stok_tersedia ?> dari <?= $stok_total ?> unit sedang dipinjam
                            </div>
                            <?php endif; ?>
                            
                            <h6 class="product-title"><?= htmlspecialchars($barang['nama_barang']) ?></h6>
                            
                            <span class="product-category">
                                <i class="fas fa-tag me-1"></i>
                                <?= htmlspecialchars($barang['nama_kategori']) ?>
                            </span>
                            
                            <div class="product-info">
                                <div class="info-item">
                                    <span class="info-label">
                                        <i class="fas fa-barcode me-1"></i>Kode
                                    </span>
                                    <span class="info-value"><?= htmlspecialchars($barang['kode_barang']) ?></span>
                                </div>
                                
                                <div class="info-item">
                                    <span class="info-label">
                                        <i class="fas fa-cubes me-1"></i>Stok Tersedia
                                    </span>
                                    <?php if ($stok_tersedia == 0): ?>
                                        <span class="badge bg-danger" style="font-size: 0.75rem;">
                                            <i class="fas fa-times-circle me-1"></i>0 Unit
                                        </span>
                                    <?php elseif ($stok_tersedia < $stok_total): ?>
                                        <span class="stock-badge"><?= $stok_tersedia ?> Unit</span>
                                    <?php else: ?>
                                        <span class="stock-badge"><?= $stok_tersedia ?> Unit</span>
                                    <?php endif; ?>
                                </div>
                                
                                <?php if ($barang['is_berbayar']): ?>
                                <div class="info-item">
                                    <span class="info-label">
                                        <i class="fas fa-money-bill-wave me-1"></i>Sewa/Hari
                                    </span>
                                    <span class="info-value text-success">
                                        <?= formatRupiah($barang['harga_sewa_per_hari']) ?>
                                    </span>
                                </div>
                                <div class="info-item">
                                    <span class="info-label">
                                        <i class="fas fa-shield-alt me-1"></i>Deposit
                                    </span>
                                    <span class="info-value text-warning">
                                        <?= formatRupiah($barang['deposit']) ?>
                                    </span>
                                </div>
                                <?php endif; ?>
                            </div>
                            
                            <?php if ($stok_tersedia > 0): ?>
                            <a href="/inventaris/user/surat_peminjaman/create.php?barang_id=<?= $barang['barang_id'] ?>" 
                               class="btn-pinjam">
                                <i class="fas fa-file-contract"></i> Buat Surat Peminjaman
                            </a>
                            <?php else: ?>
                            <div class="btn-pinjam disabled">
                                <i class="fas fa-ban"></i> Stok Tidak Tersedia
                            </div>
                            <?php endif; ?>
                        </div>
                    </div>
                </div>
                <?php endwhile; ?>
            <?php else: ?>
                <div class="col-12">
                    <div class="empty-state">
                        <i class="fas fa-inbox"></i>
                        <h4 class="mb-2">Tidak Ada Barang Tersedia</h4>
                        <p class="text-muted mb-4">Maaf, tidak ada barang yang sesuai dengan filter yang Anda pilih</p>
                        <a href="index.php" class="btn-pinjam" style="width: auto; padding: 10px 25px;">
                            <i class="fas fa-redo me-2"></i>Lihat Semua Barang
                        </a>
                    </div>
                </div>
            <?php endif; ?>
        </div>

    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>