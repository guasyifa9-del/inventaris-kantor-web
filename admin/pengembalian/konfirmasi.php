<?php
/**
 * ============================================================================
 * KONFIRMASI PENGEMBALIAN - Admin/Manager Inventaris
 * Admin mengkonfirmasi pengembalian barang dari Kepala Departemen
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$user = getCurrentUser();

// Get pending returns
$query = "
    SELECT 
        sp.*,
        u.nama_lengkap as kepala_nama,
        u.departemen as dept_kepala,
        (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp
    LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id
    WHERE sp.status = 'menunggu_konfirmasi_kembali'
    ORDER BY sp.tanggal_pengajuan_kembali ASC
";

$result = mysqli_query($connection, $query);
$pending_returns = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $pending_returns[] = $row;
    }
}

// Get recent completed returns
$completed_query = "
    SELECT sp.*, u.nama_lengkap as kepala_nama
    FROM surat_peminjaman sp
    LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id
    WHERE sp.status = 'selesai'
    ORDER BY sp.updated_at DESC
    LIMIT 10
";
$completed_result = mysqli_query($connection, $completed_query);
$completed_returns = [];
if ($completed_result) {
    while ($row = mysqli_fetch_assoc($completed_result)) {
        $completed_returns[] = $row;
    }
}

// Handle confirmation
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $surat_id = intval($_POST['surat_id'] ?? 0);
    $action = $_POST['action'] ?? '';
    $catatan_admin = trim($_POST['catatan_admin'] ?? '');
    
    if ($surat_id && $action === 'konfirmasi') {
        // Update status to selesai
        $update = "
            UPDATE surat_peminjaman 
            SET status = 'selesai',
                tanggal_pengembalian_aktual = NOW(),
                dikonfirmasi_oleh = {$user['user_id']},
                catatan_konfirmasi = '" . mysqli_real_escape_string($connection, $catatan_admin) . "'
            WHERE surat_id = $surat_id AND status = 'menunggu_konfirmasi_kembali'
        ";
        
        if (mysqli_query($connection, $update)) {
            // Return stock to barang
            $items_query = "SELECT * FROM surat_peminjaman_detail WHERE surat_id = $surat_id";
            $items_result = mysqli_query($connection, $items_query);
            while ($item = mysqli_fetch_assoc($items_result)) {
                $return_stock = "UPDATE barang SET jumlah_tersedia = jumlah_tersedia + {$item['jumlah']} WHERE barang_id = {$item['barang_id']}";
                mysqli_query($connection, $return_stock);
            }
            
            $success = 'Pengembalian berhasil dikonfirmasi! Stok barang sudah dikembalikan.';
            
            // Refresh data
            header("Location: " . $_SERVER['PHP_SELF'] . "?success=1");
            exit();
        } else {
            $error = 'Gagal mengkonfirmasi: ' . mysqli_error($connection);
        }
    }
}

if (isset($_GET['success'])) {
    $success = 'Pengembalian berhasil dikonfirmasi!';
}

$flash = getFlashMessage();

// Kondisi badges
$kondisi_badges = [
    'baik' => ['bg-success', 'Baik'],
    'rusak_ringan' => ['bg-warning text-dark', 'Rusak Ringan'],
    'rusak_berat' => ['bg-danger', 'Rusak Berat']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Konfirmasi Pengembalian - Manager Inventaris</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        body { font-family: 'Segoe UI', sans-serif; background: #f0f2f5; }
        
        .main-content { padding: 30px; }
        
        .page-header { background: white; border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        
        .card { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 20px; }
        .card-header { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; border-radius: 12px 12px 0 0 !important; padding: 15px 20px; }
        
        .return-card {
            background: white;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 4px solid #f59e0b;
        }
        
        .btn-confirm {
            background: linear-gradient(135deg, #10b981, #059669);
            border: none;
            color: white;
        }
        
        .stat-box {
            background: linear-gradient(135deg, #667eea, #764ba2);
            color: white;
            border-radius: 12px;
            padding: 20px;
            text-align: center;
        }
        
        .stat-box h3 { font-size: 2.5rem; margin: 0; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <?php include '../../views/default/sidebar_admin.php'; ?>
            
            <main class="col-md-9 ms-sm-auto px-md-4 main-content">
                <div class="page-header">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2><i class="fas fa-clipboard-check me-2"></i>Konfirmasi Pengembalian</h2>
                            <p class="text-muted mb-0">Konfirmasi pengembalian barang dari Kepala Departemen</p>
                        </div>
                        <a href="../dashboard.php" class="btn btn-outline-secondary">
                            <i class="fas fa-arrow-left me-2"></i>Dashboard
                        </a>
                    </div>
                </div>
                
                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show">
                        <i class="fas fa-check-circle me-2"></i><?= htmlspecialchars($success) ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>
                
                <?php if ($error): ?>
                    <div class="alert alert-danger"><?= htmlspecialchars($error) ?></div>
                <?php endif; ?>
                
                <!-- Stats -->
                <div class="row mb-4">
                    <div class="col-md-4">
                        <div class="stat-box">
                            <h3><?= count($pending_returns) ?></h3>
                            <p class="mb-0">Menunggu Konfirmasi</p>
                        </div>
                    </div>
                </div>
                
                <!-- Pending Returns -->
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-hourglass-half me-2"></i>Menunggu Konfirmasi (<?= count($pending_returns) ?>)
                    </div>
                    <div class="card-body">
                        <?php if (empty($pending_returns)): ?>
                            <div class="text-center py-4">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <p class="text-muted">Tidak ada pengembalian yang perlu dikonfirmasi.</p>
                            </div>
                        <?php else: ?>
                            <?php foreach ($pending_returns as $p): ?>
                            <div class="return-card">
                                <div class="row">
                                    <div class="col-md-8">
                                        <h5 class="mb-1"><?= htmlspecialchars($p['nomor_surat']) ?></h5>
                                        <p class="mb-2">
                                            <i class="fas fa-user me-1"></i><?= htmlspecialchars($p['kepala_nama']) ?> 
                                            <span class="badge bg-light text-dark"><?= htmlspecialchars($p['departemen']) ?></span>
                                        </p>
                                        <p class="text-muted mb-2"><?= htmlspecialchars($p['keperluan']) ?></p>
                                        
                                        <div class="d-flex gap-2 flex-wrap mb-2">
                                            <span class="badge bg-info"><?= $p['jumlah_item'] ?> item</span>
                                            <?php 
                                            $kondisi = $p['kondisi_pengembalian'] ?? 'baik';
                                            $kb = $kondisi_badges[$kondisi] ?? ['bg-secondary', 'Unknown'];
                                            ?>
                                            <span class="badge <?= $kb[0] ?>">Kondisi: <?= $kb[1] ?></span>
                                        </div>
                                        
                                        <?php if ($p['catatan_pengembalian']): ?>
                                        <div class="alert alert-light mb-0 py-2">
                                            <small><i class="fas fa-comment me-1"></i><?= htmlspecialchars($p['catatan_pengembalian']) ?></small>
                                        </div>
                                        <?php endif; ?>
                                    </div>
                                    <div class="col-md-4 text-end">
                                        <small class="text-muted d-block mb-2">
                                            Diajukan: <?= date('d M Y H:i', strtotime($p['tanggal_pengajuan_kembali'] ?? $p['updated_at'])) ?>
                                        </small>
                                        
                                        <button type="button" class="btn btn-confirm" data-bs-toggle="modal" data-bs-target="#confirmModal<?= $p['surat_id'] ?>">
                                            <i class="fas fa-check me-2"></i>Konfirmasi
                                        </button>
                                        
                                        <a href="../surat_peminjaman/detail.php?id=<?= $p['surat_id'] ?>" class="btn btn-outline-primary mt-2">
                                            <i class="fas fa-eye"></i> Detail
                                        </a>
                                    </div>
                                </div>
                            </div>
                            
                            <!-- Confirm Modal -->
                            <div class="modal fade" id="confirmModal<?= $p['surat_id'] ?>" tabindex="-1">
                                <div class="modal-dialog">
                                    <div class="modal-content">
                                        <div class="modal-header bg-success text-white">
                                            <h5 class="modal-title">Konfirmasi Pengembalian</h5>
                                            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                        </div>
                                        <form method="POST">
                                            <div class="modal-body">
                                                <input type="hidden" name="surat_id" value="<?= $p['surat_id'] ?>">
                                                <input type="hidden" name="action" value="konfirmasi">
                                                
                                                <p>Konfirmasi pengembalian barang dari:</p>
                                                <div class="alert alert-light">
                                                    <strong><?= htmlspecialchars($p['nomor_surat']) ?></strong><br>
                                                    <?= htmlspecialchars($p['kepala_nama']) ?> - <?= htmlspecialchars($p['departemen']) ?>
                                                </div>
                                                
                                                <div class="mb-3">
                                                    <label class="form-label">Catatan Admin (opsional)</label>
                                                    <textarea class="form-control" name="catatan_admin" rows="3" placeholder="Catatan tambahan..."></textarea>
                                                </div>
                                                
                                                <div class="alert alert-info mb-0">
                                                    <i class="fas fa-info-circle me-2"></i>
                                                    Stok barang akan otomatis dikembalikan ke inventaris.
                                                </div>
                                            </div>
                                            <div class="modal-footer">
                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                                                <button type="submit" class="btn btn-success">
                                                    <i class="fas fa-check me-2"></i>Konfirmasi Pengembalian
                                                </button>
                                            </div>
                                        </form>
                                    </div>
                                </div>
                            </div>
                            <?php endforeach; ?>
                        <?php endif; ?>
                    </div>
                </div>
                
                <!-- Recent Completed -->
                <div class="card">
                    <div class="card-header" style="background: linear-gradient(135deg, #10b981, #059669);">
                        <i class="fas fa-check-circle me-2"></i>Pengembalian Terbaru
                    </div>
                    <div class="card-body">
                        <?php if (empty($completed_returns)): ?>
                            <p class="text-muted text-center">Belum ada riwayat pengembalian.</p>
                        <?php else: ?>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Nomor Surat</th>
                                            <th>Kepala Dept</th>
                                            <th>Periode</th>
                                            <th>Dikembalikan</th>
                                            <th>Status</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($completed_returns as $r): ?>
                                        <tr>
                                            <td><strong><?= htmlspecialchars($r['nomor_surat']) ?></strong></td>
                                            <td><?= htmlspecialchars($r['kepala_nama']) ?></td>
                                            <td><?= date('d/m', strtotime($r['tanggal_mulai_pinjam'])) ?> - <?= date('d/m/Y', strtotime($r['tanggal_selesai_pinjam'])) ?></td>
                                            <td><?= $r['tanggal_pengembalian_aktual'] ? date('d/m/Y', strtotime($r['tanggal_pengembalian_aktual'])) : '-' ?></td>
                                            <td><span class="badge bg-success">Selesai</span></td>
                                        </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </main>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
