<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireUser();
$user = getCurrentUser();
$flash = getFlashMessage();

// Get karyawan list for this kepala departemen
$user_id = $user['user_id'];
$result = mysqli_query($connection, "
    SELECT * FROM karyawan 
    WHERE kepala_departemen_id = $user_id 
    ORDER BY nama_karyawan ASC
");
$total_karyawan = mysqli_num_rows($result);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Karyawan - Inventaris</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700&display=swap');
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', sans-serif; background: #f8fafc; min-height: 100vh; }
        
        .sidebar {
            position: fixed; top: 0; left: 0; height: 100vh; width: 260px;
            background: linear-gradient(180deg, #1e40af 0%, #3b82f6 100%);
            color: white; z-index: 1000;
        }
        
        .main-content { margin-left: 260px; padding: 30px; }
        
        .page-header {
            background: white; border-radius: 16px; padding: 25px;
            margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        .card-modern {
            background: white; border-radius: 12px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08); border: none;
        }
        
        .employee-card {
            background: white; border-radius: 12px; padding: 20px;
            border: 1px solid #e2e8f0; transition: all 0.3s ease;
        }
        
        .employee-card:hover {
            border-color: #3b82f6; transform: translateY(-2px);
            box-shadow: 0 4px 15px rgba(59,130,246,0.15);
        }
        
        .employee-avatar {
            width: 50px; height: 50px; border-radius: 50%;
            background: linear-gradient(135deg, #3b82f6, #1e40af);
            display: flex; align-items: center; justify-content: center;
            color: white; font-size: 1.3rem; font-weight: 600;
        }
        
        .btn-action { padding: 8px 12px; border-radius: 8px; font-size: 0.85rem; }
        
        .empty-state {
            text-align: center; padding: 60px; color: #64748b;
        }
        
        .empty-state i { font-size: 4rem; margin-bottom: 20px; opacity: 0.3; }
    </style>
</head>
<body>

<?php include __DIR__ . '/../../views/default/sidebar_user.php'; ?>

<div class="main-content">
    <div class="page-header d-flex justify-content-between align-items-center">
        <div>
            <h2 class="mb-1"><i class="fas fa-users me-2 text-primary"></i>Kelola Karyawan</h2>
            <p class="text-muted mb-0">Daftar karyawan di departemen <?= htmlspecialchars($user['departemen']) ?></p>
        </div>
        <a href="add.php" class="btn btn-primary">
            <i class="fas fa-plus me-2"></i>Tambah Karyawan
        </a>
    </div>
    
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show" role="alert">
        <?= $flash['message'] ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <!-- Stats -->
    <div class="row mb-4">
        <div class="col-md-4">
            <div class="card-modern p-4">
                <div class="d-flex align-items-center">
                    <div class="rounded-circle bg-primary bg-opacity-10 p-3 me-3">
                        <i class="fas fa-users fa-2x text-primary"></i>
                    </div>
                    <div>
                        <h3 class="mb-0"><?= $total_karyawan ?></h3>
                        <small class="text-muted">Total Karyawan</small>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Karyawan List -->
    <?php if ($total_karyawan > 0): ?>
    <div class="row">
        <?php while ($k = mysqli_fetch_assoc($result)): ?>
        <div class="col-md-6 col-lg-4 mb-4">
            <div class="employee-card">
                <div class="d-flex align-items-start">
                    <div class="employee-avatar me-3">
                        <?= strtoupper(substr($k['nama_karyawan'], 0, 1)) ?>
                    </div>
                    <div class="flex-grow-1">
                        <h6 class="mb-1 fw-bold"><?= htmlspecialchars($k['nama_karyawan']) ?></h6>
                        <p class="text-primary mb-1 small">
                            <i class="fas fa-briefcase me-1"></i><?= htmlspecialchars($k['jabatan'] ?: 'Belum diset') ?>
                        </p>
                        <?php if ($k['nik']): ?>
                        <small class="text-muted d-block">
                            <i class="fas fa-id-card me-1"></i>NIK: <?= htmlspecialchars($k['nik']) ?>
                        </small>
                        <?php endif; ?>
                        <?php if ($k['email']): ?>
                        <small class="text-muted d-block">
                            <i class="fas fa-envelope me-1"></i><?= htmlspecialchars($k['email']) ?>
                        </small>
                        <?php endif; ?>
                        <?php if ($k['no_telepon']): ?>
                        <small class="text-muted d-block">
                            <i class="fas fa-phone me-1"></i><?= htmlspecialchars($k['no_telepon']) ?>
                        </small>
                        <?php endif; ?>
                    </div>
                </div>
                <hr class="my-3">
                <div class="d-flex gap-2">
                    <a href="edit.php?id=<?= $k['karyawan_id'] ?>" class="btn btn-sm btn-outline-warning btn-action">
                        <i class="fas fa-edit me-1"></i>Edit
                    </a>
                    <a href="delete.php?id=<?= $k['karyawan_id'] ?>" class="btn btn-sm btn-outline-danger btn-action"
                       onclick="return confirm('Yakin ingin menghapus karyawan ini?')">
                        <i class="fas fa-trash me-1"></i>Hapus
                    </a>
                </div>
            </div>
        </div>
        <?php endwhile; ?>
    </div>
    <?php else: ?>
    <div class="card-modern">
        <div class="empty-state">
            <i class="fas fa-users"></i>
            <h4>Belum Ada Karyawan</h4>
            <p>Tambahkan karyawan di departemen Anda untuk dapat meminjamkan barang atas nama mereka.</p>
            <a href="add.php" class="btn btn-primary">
                <i class="fas fa-plus me-2"></i>Tambah Karyawan Pertama
            </a>
        </div>
    </div>
    <?php endif; ?>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
