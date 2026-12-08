<?php
/**
 * ============================================================================
 * ADMIN - KELOLA PERMINTAAN PENGEMBALIAN
 * ============================================================================
 * 
 * File: admin/pengembalian/permintaan.php
 * 
 * Features:
 * - List semua permintaan pengembalian dari user
 * - Approve/Reject permintaan
 * - Set jadwal pengembalian
 * 
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$admin = getCurrentUser();
$user = $admin; // For navbar compatibility

// Process approval/rejection
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $permintaan_id = (int)$_POST['permintaan_id'];
    $action = $_POST['action']; // approve or reject
    $catatan_admin = trim($_POST['catatan_admin'] ?? '');
    
    if ($action == 'approve') {
        $update_query = "
            UPDATE permintaan_pengembalian 
            SET status = 'approved',
                approved_by = ?,
                approved_at = NOW(),
                catatan_admin = ?
            WHERE permintaan_id = ?
        ";
        
        $stmt = mysqli_prepare($connection, $update_query);
        mysqli_stmt_bind_param($stmt, "isi", $admin['user_id'], $catatan_admin, $permintaan_id);
        
        if (mysqli_stmt_execute($stmt)) {
            setFlashMessage('success', 'Permintaan pengembalian berhasil disetujui!');
        } else {
            setFlashMessage('error', 'Gagal menyetujui permintaan!');
        }
        mysqli_stmt_close($stmt);
        
    } elseif ($action == 'reject') {
        $update_query = "
            UPDATE permintaan_pengembalian 
            SET status = 'rejected',
                approved_by = ?,
                approved_at = NOW(),
                catatan_admin = ?
            WHERE permintaan_id = ?
        ";
        
        $stmt = mysqli_prepare($connection, $update_query);
        mysqli_stmt_bind_param($stmt, "isi", $admin['user_id'], $catatan_admin, $permintaan_id);
        
        if (mysqli_stmt_execute($stmt)) {
            setFlashMessage('success', 'Permintaan pengembalian ditolak!');
        } else {
            setFlashMessage('error', 'Gagal menolak permintaan!');
        }
        mysqli_stmt_close($stmt);
    }
    
    header('Location: permintaan.php');
    exit;
}

// Get filter
$status_filter = $_GET['status'] ?? 'pending';

// Get permintaan pengembalian
$query = "
    SELECT pr.*, p.kode_peminjaman, p.tanggal_pinjam, p.tanggal_kembali_rencana,
           u.nama_lengkap, u.departemen,
           admin.nama_lengkap as approved_by_name,
           (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM permintaan_pengembalian pr
    LEFT JOIN peminjaman p ON pr.peminjaman_id = p.peminjaman_id
    LEFT JOIN users u ON pr.user_id = u.user_id
    LEFT JOIN users admin ON pr.approved_by = admin.user_id
";

if ($status_filter) {
    $query .= " WHERE pr.status = '$status_filter'";
}

$query .= " ORDER BY pr.created_at DESC";

$result = mysqli_query($connection, $query);

// Get statistics
$stats = [
    'pending' => 0,
    'approved' => 0,
    'rejected' => 0,
    'completed' => 0
];

foreach (['pending', 'approved', 'rejected', 'completed'] as $status) {
    $count_query = mysqli_query($connection, 
        "SELECT COUNT(*) as total FROM permintaan_pengembalian WHERE status = '$status'");
    $stats[$status] = mysqli_fetch_assoc($count_query)['total'];
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Permintaan Pengembalian - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="/inventaris/assets/css/style.css">
    <style>
        .stat-card {
            transition: transform 0.2s;
            cursor: pointer;
        }
        .stat-card:hover {
            transform: translateY(-5px);
        }
        .stat-card.active {
            border: 2px solid #0891b2;
            background-color: #f0f9ff;
        }
        .badge-pending {
            animation: pulse 2s infinite;
        }
        @keyframes pulse {
            0%, 100% { opacity: 1; }
            50% { opacity: 0.6; }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <!-- Navbar -->
    <?php include __DIR__ . '/../../views/default/navbar_admin.php'; ?>
    
    <div class="container-fluid">
        <div class="mb-4">
            <h2><i class="fas fa-clipboard-check text-primary me-2"></i>Kelola Permintaan Pengembalian</h2>
            <p class="text-muted">Approve atau reject permintaan pengembalian dari user</p>
        </div>

        <!-- Flash Message -->
        <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
            <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i>
            <?= htmlspecialchars($flash['message']) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <!-- Statistics Cards -->
        <div class="row mb-4">
            <div class="col-md-3 mb-3">
                <a href="?status=pending" class="text-decoration-none">
                    <div class="card stat-card shadow-sm <?= $status_filter == 'pending' ? 'active' : '' ?>">
                        <div class="card-body text-center">
                            <i class="fas fa-clock fa-2x text-warning mb-2"></i>
                            <h3 class="mb-0 badge-pending"><?= $stats['pending'] ?></h3>
                            <small class="text-muted">Menunggu Approval</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-md-3 mb-3">
                <a href="?status=approved" class="text-decoration-none">
                    <div class="card stat-card shadow-sm <?= $status_filter == 'approved' ? 'active' : '' ?>">
                        <div class="card-body text-center">
                            <i class="fas fa-check-circle fa-2x text-success mb-2"></i>
                            <h3 class="mb-0"><?= $stats['approved'] ?></h3>
                            <small class="text-muted">Disetujui</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-md-3 mb-3">
                <a href="?status=rejected" class="text-decoration-none">
                    <div class="card stat-card shadow-sm <?= $status_filter == 'rejected' ? 'active' : '' ?>">
                        <div class="card-body text-center">
                            <i class="fas fa-times-circle fa-2x text-danger mb-2"></i>
                            <h3 class="mb-0"><?= $stats['rejected'] ?></h3>
                            <small class="text-muted">Ditolak</small>
                        </div>
                    </div>
                </a>
            </div>

            <div class="col-md-3 mb-3">
                <a href="?status=completed" class="text-decoration-none">
                    <div class="card stat-card shadow-sm <?= $status_filter == 'completed' ? 'active' : '' ?>">
                        <div class="card-body text-center">
                            <i class="fas fa-check-double fa-2x text-info mb-2"></i>
                            <h3 class="mb-0"><?= $stats['completed'] ?></h3>
                            <small class="text-muted">Selesai</small>
                        </div>
                    </div>
                </a>
            </div>
        </div>

        <!-- Table -->
        <div class="card shadow-sm">
            <div class="card-header bg-white">
                <h5 class="mb-0">
                    <i class="fas fa-list me-2"></i>
                    Permintaan Pengembalian - 
                    <span class="badge bg-primary"><?= strtoupper($status_filter) ?></span>
                </h5>
            </div>
            <div class="card-body p-0">
                <?php if (mysqli_num_rows($result) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead class="table-light">
                            <tr>
                                <th>Kode Peminjaman</th>
                                <th>User</th>
                                <th>Tanggal Request</th>
                                <th>Jadwal Pengembalian</th>
                                <th>Kondisi Barang</th>
                                <th>Items</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($pr = mysqli_fetch_assoc($result)): ?>
                            <tr>
                                <td>
                                    <strong><?= $pr['kode_peminjaman'] ?></strong>
                                    <br><small class="text-muted">
                                        Deadline: <?= date('d/m/Y', strtotime($pr['tanggal_kembali_rencana'])) ?>
                                    </small>
                                </td>
                                <td>
                                    <strong><?= htmlspecialchars($pr['nama_lengkap']) ?></strong>
                                    <br><small class="text-muted"><?= htmlspecialchars($pr['departemen']) ?></small>
                                </td>
                                <td><?= date('d/m/Y H:i', strtotime($pr['created_at'])) ?></td>
                                <td>
                                    <strong><?= date('d/m/Y', strtotime($pr['tanggal_pengembalian_request'])) ?></strong>
                                    <br><small class="text-muted"><?= date('H:i', strtotime($pr['jam_pengembalian_request'])) ?></small>
                                </td>
                                <td>
                                    <?php if ($pr['kondisi_barang_laporan'] == 'Baik'): ?>
                                        <span class="badge bg-success">✓ Baik</span>
                                    <?php elseif ($pr['kondisi_barang_laporan'] == 'Rusak Ringan'): ?>
                                        <span class="badge bg-warning">⚠ Ada Kerusakan</span>
                                    <?php else: ?>
                                        <span class="badge bg-danger">✗ Ada yang Hilang</span>
                                    <?php endif; ?>
                                    
                                    <?php if ($pr['catatan_user']): ?>
                                    <br><small class="text-muted" title="<?= htmlspecialchars($pr['catatan_user']) ?>">
                                        <i class="fas fa-comment"></i> Ada catatan
                                    </small>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <span class="badge bg-info"><?= $pr['jumlah_item'] ?> item</span>
                                </td>
                                <td>
                                    <?php if ($pr['status'] == 'pending'): ?>
                                        <span class="badge bg-warning badge-pending">Menunggu</span>
                                    <?php elseif ($pr['status'] == 'approved'): ?>
                                        <span class="badge bg-success">Disetujui</span>
                                        <?php if ($pr['approved_by_name']): ?>
                                        <br><small class="text-muted">oleh <?= $pr['approved_by_name'] ?></small>
                                        <?php endif; ?>
                                    <?php elseif ($pr['status'] == 'rejected'): ?>
                                        <span class="badge bg-danger">Ditolak</span>
                                    <?php else: ?>
                                        <span class="badge bg-info">Selesai</span>
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <?php if ($pr['status'] == 'pending'): ?>
                                    <button class="btn btn-sm btn-success mb-1" 
                                            onclick="approveRequest(<?= $pr['permintaan_id'] ?>, '<?= $pr['kode_peminjaman'] ?>')">
                                        <i class="fas fa-check"></i> Approve
                                    </button>
                                    <button class="btn btn-sm btn-danger mb-1" 
                                            onclick="rejectRequest(<?= $pr['permintaan_id'] ?>, '<?= $pr['kode_peminjaman'] ?>')">
                                        <i class="fas fa-times"></i> Reject
                                    </button>
                                    <?php endif; ?>
                                    
                                    <?php if ($pr['status'] == 'approved'): ?>
                                    <a href="process.php?id=<?= $pr['peminjaman_id'] ?>" 
                                       class="btn btn-sm btn-primary mb-1">
                                        <i class="fas fa-undo"></i> Proses Pengembalian
                                    </a>
                                    <?php endif; ?>
                                    
                                    <?php if ($pr['status'] == 'completed'): ?>
                                    <a href="detail.php?id=<?= $pr['permintaan_id'] ?>" 
                                       class="btn btn-sm btn-info mb-1">
                                        <i class="fas fa-eye"></i> Lihat Detail
                                    </a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
                <?php else: ?>
                <div class="text-center py-5">
                    <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                    <h5>Tidak Ada Permintaan</h5>
                    <p class="text-muted">
                        Tidak ada permintaan pengembalian dengan status "<?= ucfirst($status_filter) ?>"
                    </p>
                </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<!-- Modal Approve -->
<div class="modal fade" id="approveModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-success text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-check-circle me-2"></i>Setujui Permintaan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="permintaan_id" id="approve_permintaan_id">
                    <input type="hidden" name="action" value="approve">
                    
                    <div class="alert alert-info">
                        <i class="fas fa-info-circle me-2"></i>
                        Anda akan menyetujui permintaan pengembalian: <strong id="approve_kode"></strong>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Catatan Admin (Opsional)</label>
                        <textarea class="form-control" 
                                  name="catatan_admin" 
                                  rows="3"
                                  placeholder="Contoh: Jadwal disetujui. Harap datang tepat waktu."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-success">
                        <i class="fas fa-check me-2"></i>Setujui
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal Reject -->
<div class="modal fade" id="rejectModal" tabindex="-1">
    <div class="modal-dialog">
        <div class="modal-content">
            <form method="POST">
                <div class="modal-header bg-danger text-white">
                    <h5 class="modal-title">
                        <i class="fas fa-times-circle me-2"></i>Tolak Permintaan
                    </h5>
                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                </div>
                <div class="modal-body">
                    <input type="hidden" name="permintaan_id" id="reject_permintaan_id">
                    <input type="hidden" name="action" value="reject">
                    
                    <div class="alert alert-warning">
                        <i class="fas fa-exclamation-triangle me-2"></i>
                        Anda akan menolak permintaan pengembalian: <strong id="reject_kode"></strong>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label">Alasan Penolakan <span class="text-danger">*</span></label>
                        <textarea class="form-control" 
                                  name="catatan_admin" 
                                  rows="3"
                                  required
                                  placeholder="Contoh: Jadwal tidak tersedia. Silakan ajukan jadwal lain."></textarea>
                    </div>
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Batal</button>
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-times me-2"></i>Tolak
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function approveRequest(id, kode) {
    document.getElementById('approve_permintaan_id').value = id;
    document.getElementById('approve_kode').textContent = kode;
    new bootstrap.Modal(document.getElementById('approveModal')).show();
}

function rejectRequest(id, kode) {
    document.getElementById('reject_permintaan_id').value = id;
    document.getElementById('reject_kode').textContent = kode;
    new bootstrap.Modal(document.getElementById('rejectModal')).show();
}
</script>

</body>
</html>