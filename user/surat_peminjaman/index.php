<?php
/**
 * ============================================================================
 * SURAT PEMINJAMAN - Index untuk Kepala Departemen
 * Kepala Departemen bisa melihat dan membuat surat peminjaman
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAuth();
$user = getCurrentUser();

// Only allow kepala_departemen
if ($user['jenis_pengguna'] !== 'kepala_departemen') {
    $_SESSION['error_message'] = 'Halaman ini hanya untuk Kepala Departemen!';
    header('Location: /inventaris/user/dashboard.php');
    exit();
}

// Get flash message
$flash = getFlashMessage();

// Get surat peminjaman untuk departemen ini
$query = "
    SELECT 
        sp.*,
        u_kepala.nama_lengkap as kepala_nama,
        u_approve.nama_lengkap as approved_by_nama,
        (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp
    LEFT JOIN users u_kepala ON sp.kepala_departemen_id = u_kepala.user_id
    LEFT JOIN users u_approve ON sp.disetujui_oleh = u_approve.user_id
    WHERE sp.kepala_departemen_id = {$user['user_id']}
    ORDER BY 
        CASE 
            WHEN sp.status = 'pending_payment' THEN 0
            WHEN sp.status = 'paid_waiting_confirm' THEN 1
            WHEN sp.status = 'dikirim' THEN 2
            WHEN sp.status = 'sedang_digunakan' THEN 3
            WHEN sp.status = 'menunggu_konfirmasi_kembali' THEN 4
            WHEN sp.status = 'disetujui' THEN 5
            WHEN sp.status = 'draft' THEN 6
            ELSE 7
        END,
        sp.created_at DESC
";

$result = mysqli_query($connection, $query);
$surats = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $surats[] = $row;
    }
}

// Status badges
$status_badges = [
    'draft' => ['bg-secondary', 'Konsep'],
    'dikirim' => ['bg-info', 'Dikirim (Menunggu Approval)'],
    'disetujui' => ['bg-success', 'Disetujui'],
    'ditolak' => ['bg-danger', 'Ditolak'],
    'sedang_digunakan' => ['bg-warning', 'Sedang Digunakan'],
    'menunggu_konfirmasi_kembali' => ['bg-info', 'Menunggu Konfirmasi Kembali'],
    'pending_payment' => ['bg-danger', 'Ada Tagihan Denda'],
    'paid_waiting_confirm' => ['bg-success', 'Sudah Bayar - Menunggu Konfirmasi'],
    'selesai' => ['bg-primary', 'Selesai'],
    'cancelled' => ['bg-dark', 'Dibatalkan']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Surat Peminjaman - Kepala Departemen</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; }
        
        .page-header { background: white; border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); display: flex; justify-content: space-between; align-items: center; }
        .page-header h2 { font-size: 1.5rem; font-weight: 700; margin: 0; }
        
        .card { border: none; border-radius: 12px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .table { margin-bottom: 0; }
        .table thead th { border: none; background: #f8fafc; font-weight: 600; font-size: 0.8rem; text-transform: uppercase; padding: 15px; }
        .table tbody td { padding: 15px; vertical-align: middle; }
        .table tbody tr { transition: background 0.2s; cursor: pointer; }
        .table tbody tr:hover { background: #f8fafc; }
        
        .badge { padding: 6px 12px; font-weight: 500; }
        .btn-primary { background: linear-gradient(135deg, #3b82f6, #2563eb); border: none; }
        .empty-state { text-align: center; padding: 60px 30px; color: #6b7280; }
        .empty-state i { font-size: 48px; margin-bottom: 15px; opacity: 0.5; }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include __DIR__ . '/../../views/default/sidebar_user.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header">
            <div>
                <h2><i class="fas fa-file-contract me-2"></i>Surat Peminjaman</h2>
                <p class="text-muted mb-0">Buat dan kelola surat peminjaman barang untuk departemen Anda</p>
            </div>
            <a href="create.php" class="btn btn-primary">
                <i class="fas fa-plus me-2"></i>Buat Surat Baru
            </a>
        </div>
        
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show" role="alert">
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- Info Box -->
        <div class="alert alert-info mb-4">
            <i class="fas fa-info-circle me-2"></i>
            <strong>Alur Peminjaman:</strong> 
            Buat Surat → Kirim ke Kepala Inventaris → Tunggu Approval → Staff ambil barang → Kembalikan setelah selesai
        </div>
        
        <!-- Surat List -->
        <div class="card">
            <?php if (empty($surats)): ?>
                <div class="empty-state">
                    <i class="fas fa-inbox"></i>
                    <h5>Belum Ada Surat Peminjaman</h5>
                    <p>Klik "Buat Surat Baru" untuk membuat surat peminjaman pertama Anda</p>
                    <a href="create.php" class="btn btn-primary mt-3">
                        <i class="fas fa-plus me-2"></i>Buat Surat Baru
                    </a>
                </div>
            <?php else: ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>No. Surat</th>
                                <th>Keperluan</th>
                                <th>Periode</th>
                                <th>Items</th>
                                <th>Status</th>
                                <th>Tanggal</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($surats as $surat): ?>
                                <tr onclick="window.location.href='detail.php?id=<?= $surat['surat_id'] ?>'">
                                    <td><strong><?= htmlspecialchars($surat['nomor_surat']) ?></strong></td>
                                    <td><?= htmlspecialchars(substr($surat['keperluan'], 0, 50)) ?>...</td>
                                    <td>
                                        <?php 
                                        $start = new DateTime($surat['tanggal_mulai_pinjam']);
                                        $end = new DateTime($surat['tanggal_selesai_pinjam']);
                                        echo $start->format('d M') . ' - ' . $end->format('d M Y');
                                        ?>
                                    </td>
                                    <td><span class="badge bg-light text-dark"><?= $surat['jumlah_item'] ?? 0 ?> item</span></td>
                                    <td>
                                        <?php $badge = $status_badges[$surat['status']] ?? ['bg-secondary', 'Unknown']; ?>
                                        <span class="badge <?= $badge[0] ?>"><?= $badge[1] ?></span>
                                    </td>
                                    <td><small class="text-muted"><?= date('d M Y', strtotime($surat['created_at'])) ?></small></td>
                                    <td onclick="event.stopPropagation();">
                                        <a href="detail.php?id=<?= $surat['surat_id'] ?>" class="btn btn-sm btn-info" title="Lihat Detail">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                        <?php if ($surat['status'] === 'draft'): ?>
                                            <a href="create.php?id=<?= $surat['surat_id'] ?>" class="btn btn-sm btn-warning" title="Edit">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                        <?php elseif ($surat['status'] === 'pending_payment'): ?>
                                            <a href="/inventaris/user/tagihan/bayar.php?type=surat&id=<?= $surat['surat_id'] ?>" class="btn btn-sm btn-danger" title="Bayar Denda">
                                                <i class="fas fa-money-bill-wave me-1"></i>Bayar
                                            </a>
                                        <?php endif; ?>
                                    </td>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                </div>
            <?php endif; ?>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
