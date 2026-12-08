<?php
/**
 * ============================================================================
 * PENGEMBALIAN BARANG - Index untuk Kepala Departemen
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

// Get surat peminjaman yang sudah disetujui dan belum dikembalikan
$query = "
    SELECT 
        sp.*,
        'surat' as source_type,
        sp.surat_id as item_id,
        (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp
    WHERE sp.kepala_departemen_id = {$user['user_id']}
    AND sp.status IN ('disetujui', 'sedang_digunakan', 'menunggu_konfirmasi_kembali')
    ORDER BY sp.tanggal_selesai_pinjam ASC
";

$result = mysqli_query($connection, $query);
$peminjaman_aktif = [];
if ($result) {
    while ($row = mysqli_fetch_assoc($result)) {
        $peminjaman_aktif[] = $row;
    }
}

// ALSO get from legacy peminjaman table (direct borrowing)
$legacy_query = "
    SELECT 
        p.peminjaman_id as item_id,
        p.kode_peminjaman as nomor_surat,
        p.keperluan,
        p.tanggal_pinjam as tanggal_mulai_pinjam,
        p.tanggal_kembali_rencana as tanggal_selesai_pinjam,
        p.status,
        p.created_at,
        'legacy' as source_type,
        (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM peminjaman p
    WHERE p.user_id = {$user['user_id']}
    AND p.status IN ('approved', 'ongoing', 'late')
    ORDER BY p.tanggal_kembali_rencana ASC
";

$legacy_result = mysqli_query($connection, $legacy_query);
if ($legacy_result) {
    while ($row = mysqli_fetch_assoc($legacy_result)) {
        $row['status_display'] = [
            'approved' => 'disetujui',
            'ongoing' => 'sedang_digunakan',
            'late' => 'sedang_digunakan'
        ][$row['status']] ?? $row['status'];
        $peminjaman_aktif[] = $row;
    }
}

// Get riwayat pengembalian (surat peminjaman)
$history_query = "
    SELECT sp.*,
        'surat' as source_type,
        (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp
    WHERE sp.kepala_departemen_id = {$user['user_id']}
    AND sp.status = 'selesai'
    ORDER BY sp.updated_at DESC
    LIMIT 10
";
$history_result = mysqli_query($connection, $history_query);
$riwayat = [];
if ($history_result) {
    while ($row = mysqli_fetch_assoc($history_result)) {
        $riwayat[] = $row;
    }
}

// Also get legacy return history
$legacy_history_query = "
    SELECT 
        p.peminjaman_id,
        p.kode_peminjaman as nomor_surat,
        p.keperluan,
        p.tanggal_pinjam as tanggal_mulai_pinjam,
        p.tanggal_kembali_rencana as tanggal_selesai_pinjam,
        p.tanggal_kembali_actual,
        p.updated_at,
        'legacy' as source_type,
        (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM peminjaman p
    WHERE p.user_id = {$user['user_id']}
    AND p.status = 'returned'
    ORDER BY p.updated_at DESC
    LIMIT 10
";
$legacy_hist_result = mysqli_query($connection, $legacy_history_query);
if ($legacy_hist_result) {
    while ($row = mysqli_fetch_assoc($legacy_hist_result)) {
        $row['kondisi_pengembalian'] = null;
        $riwayat[] = $row;
    }
}

usort($riwayat, function($a, $b) {
    return strtotime($b['updated_at'] ?? 'now') - strtotime($a['updated_at'] ?? 'now');
});
$riwayat = array_slice($riwayat, 0, 10);

$flash = getFlashMessage();

$status_badges = [
    'disetujui' => ['bg-success', 'Siap Diambil'],
    'sedang_digunakan' => ['bg-warning text-dark', 'Sedang Digunakan'],
    'menunggu_konfirmasi_kembali' => ['bg-info', 'Menunggu Konfirmasi'],
    'selesai' => ['bg-primary', 'Selesai']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Pengembalian Barang - Kepala Departemen</title>
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f8fafc; min-height: 100vh; }
        
        /* Page Header */
        .page-header { background: white; border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); }
        .page-header h2 { font-size: 1.5rem; font-weight: 700; margin: 0; display: flex; align-items: center; gap: 12px; }
        
        /* Summary Stats */
        .summary-stats {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 25px;
        }
        
        .stat-box {
            background: white;
            border-radius: 12px;
            padding: 20px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.05);
            display: flex;
            align-items: center;
            gap: 15px;
        }
        
        .stat-icon {
            width: 50px; height: 50px;
            border-radius: 10px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.3rem;
        }
        
        .stat-icon.aktif { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
        .stat-icon.selesai { background: linear-gradient(135deg, #10b981, #059669); color: white; }
        .stat-icon.terlambat { background: linear-gradient(135deg, #ef4444, #dc2626); color: white; }
        
        .stat-info h3 { font-size: 1.5rem; font-weight: 800; margin: 0; color: #1f2937; }
        .stat-info p { margin: 0; color: #6b7280; font-size: 0.85rem; }
        
        /* Card */
        .card { border: none; border-radius: 14px; box-shadow: 0 2px 10px rgba(0,0,0,0.05); margin-bottom: 25px; overflow: hidden; }
        .card-header { padding: 18px 25px; font-weight: 700; font-size: 1rem; border: none; display: flex; align-items: center; gap: 10px; }
        .card-header.bg-primary { background: linear-gradient(135deg, #667eea 0%, #764ba2 100%) !important; color: white; }
        .card-header.bg-secondary { background: linear-gradient(135deg, #6b7280, #4b5563) !important; color: white; }
        
        .card-body { padding: 25px; }
        
        /* Peminjaman Card */
        .peminjaman-item {
            background: #f9fafb;
            border-radius: 12px;
            padding: 20px;
            margin-bottom: 15px;
            border-left: 4px solid #3b82f6;
            transition: all 0.2s;
        }
        
        .peminjaman-item:hover { box-shadow: 0 4px 15px rgba(0,0,0,0.08); }
        .peminjaman-item.late { border-left-color: #dc3545; background: linear-gradient(90deg, #fef2f2 0%, #f9fafb 100%); }
        .peminjaman-item.pending-return { border-left-color: #17a2b8; background: linear-gradient(90deg, #f0f9ff 0%, #f9fafb 100%); }
        
        .peminjaman-kode { font-weight: 700; font-size: 1.05rem; color: #1f2937; }
        .badge-source { font-size: 0.65rem; padding: 3px 8px; border-radius: 4px; vertical-align: middle; margin-left: 8px; }
        
        /* Deadline Badge */
        .deadline-badge { font-size: 0.8rem; padding: 6px 12px; border-radius: 20px; font-weight: 600; }
        .deadline-badge.overdue { background: #fee2e2; color: #dc2626; }
        .deadline-badge.soon { background: #fef3c7; color: #d97706; }
        .deadline-badge.ok { background: #d1fae5; color: #059669; }
        
        /* Buttons */
        .btn-return {
            background: linear-gradient(135deg, #10b981, #059669);
            border: none;
            color: white;
            padding: 10px 20px;
            border-radius: 8px;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-return:hover { transform: translateY(-2px); box-shadow: 0 4px 12px rgba(16, 185, 129, 0.4); color: white; }
        
        /* Table */
        .table thead th { background: #f9fafb; font-weight: 700; text-transform: uppercase; font-size: 0.75rem; letter-spacing: 0.5px; padding: 14px 12px; border: none; }
        .table tbody td { padding: 15px 12px; vertical-align: middle; font-size: 0.9rem; }
        
        /* Empty State */
        .empty-state { text-align: center; padding: 50px 20px; }
        .empty-state i { font-size: 4rem; color: #10b981; margin-bottom: 15px; }
        .empty-state h5 { font-weight: 700; color: #1f2937; }
        
        /* Responsive */
        @media (max-width: 768px) {
            .summary-stats { grid-template-columns: 1fr; }
        }
    </style>
</head>
<body>
    <!-- Sidebar -->
    <?php include __DIR__ . '/../../views/default/sidebar_user.php'; ?>
    
    <!-- Main Content -->
    <div class="main-content">
        <div class="page-header">
            <h2><i class="fas fa-undo"></i> Pengembalian Barang</h2>
            <p class="text-muted mb-0 mt-2">Ajukan pengembalian barang yang sudah selesai digunakan</p>
        </div>
        
        <?php if ($flash): ?>
            <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
                <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'info-circle' ?> me-2"></i>
                <?= htmlspecialchars($flash['message']) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
        <?php endif; ?>
        
        <!-- Summary Stats -->
        <?php 
        $count_late = 0;
        foreach ($peminjaman_aktif as $p) {
            $deadline = new DateTime($p['tanggal_selesai_pinjam']);
            $today = new DateTime();
            if ($today > $deadline) $count_late++;
        }
        ?>
        <div class="summary-stats">
            <div class="stat-box">
                <div class="stat-icon aktif"><i class="fas fa-clock"></i></div>
                <div class="stat-info">
                    <h3><?= count($peminjaman_aktif) ?></h3>
                    <p>Peminjaman Aktif</p>
                </div>
            </div>
            <div class="stat-box">
                <div class="stat-icon terlambat"><i class="fas fa-exclamation-triangle"></i></div>
                <div class="stat-info">
                    <h3><?= $count_late ?></h3>
                    <p>Terlambat</p>
                </div>
            </div>
            <div class="stat-box">
                <div class="stat-icon selesai"><i class="fas fa-check-circle"></i></div>
                <div class="stat-info">
                    <h3><?= count($riwayat) ?></h3>
                    <p>Riwayat Pengembalian</p>
                </div>
            </div>
        </div>
        
        <!-- Peminjaman Aktif -->
        <div class="card">
            <div class="card-header bg-primary">
                <i class="fas fa-clock"></i> Peminjaman Aktif
                <span class="badge bg-light text-dark ms-auto"><?= count($peminjaman_aktif) ?> item</span>
            </div>
            <div class="card-body">
                <?php if (empty($peminjaman_aktif)): ?>
                    <div class="empty-state">
                        <i class="fas fa-check-circle"></i>
                        <h5>Tidak Ada Peminjaman Aktif</h5>
                        <p class="text-muted">Semua barang sudah dikembalikan. Bagus!</p>
                    </div>
                <?php else: ?>
                    <?php foreach ($peminjaman_aktif as $p): 
                        $deadline = new DateTime($p['tanggal_selesai_pinjam']);
                        $today = new DateTime();
                        $diff = $today->diff($deadline);
                        $days_left = $deadline >= $today ? $diff->days : -$diff->days;
                        
                        $deadline_class = 'ok';
                        if ($days_left < 0) $deadline_class = 'overdue';
                        elseif ($days_left <= 2) $deadline_class = 'soon';
                        
                        $is_legacy = ($p['source_type'] ?? '') === 'legacy';
                        $display_status = $is_legacy ? ($p['status_display'] ?? $p['status']) : $p['status'];
                        
                        $card_class = '';
                        if ($days_left < 0) $card_class = 'late';
                        elseif ($display_status === 'menunggu_konfirmasi_kembali') $card_class = 'pending-return';
                    ?>
                    <div class="peminjaman-item <?= $card_class ?>">
                        <div class="row align-items-center">
                            <div class="col-lg-5 col-md-12 mb-3 mb-lg-0">
                                <div class="peminjaman-kode">
                                    <?= htmlspecialchars($p['nomor_surat']) ?>
                                    <?php if ($is_legacy): ?>
                                        <span class="badge bg-secondary badge-source">Peminjaman Langsung</span>
                                    <?php endif; ?>
                                </div>
                                <p class="text-muted mb-2 mt-1"><?= htmlspecialchars($p['keperluan']) ?></p>
                                <div class="d-flex gap-2 flex-wrap">
                                    <span class="badge <?= $status_badges[$display_status][0] ?? 'bg-secondary' ?>">
                                        <?= $status_badges[$display_status][1] ?? $display_status ?>
                                    </span>
                                    <span class="badge bg-light text-dark">
                                        <i class="fas fa-box me-1"></i><?= $p['jumlah_item'] ?> item
                                    </span>
                                </div>
                            </div>
                            <div class="col-lg-3 col-md-6 text-lg-center mb-3 mb-lg-0">
                                <small class="text-muted d-block">Batas Pengembalian</small>
                                <strong><?= date('d M Y', strtotime($p['tanggal_selesai_pinjam'])) ?></strong>
                                <div class="mt-2">
                                    <span class="deadline-badge <?= $deadline_class ?>">
                                        <?php if ($days_left < 0): ?>
                                            <i class="fas fa-exclamation-triangle me-1"></i> Terlambat <?= abs($days_left) ?> hari
                                        <?php elseif ($days_left == 0): ?>
                                            <i class="fas fa-clock me-1"></i> Hari ini
                                        <?php else: ?>
                                            <i class="fas fa-calendar me-1"></i> <?= $days_left ?> hari lagi
                                        <?php endif; ?>
                                    </span>
                                </div>
                            </div>
                            <div class="col-lg-4 col-md-6 text-lg-end">
                                <?php if ($is_legacy): ?>
                                    <?php if (in_array($p['status'], ['approved', 'ongoing', 'late'])): ?>
                                        <a href="ajukan_legacy.php?id=<?= $p['item_id'] ?>" class="btn btn-return">
                                            <i class="fas fa-undo me-2"></i>Ajukan Pengembalian
                                        </a>
                                    <?php endif; ?>
                                <?php else: ?>
                                    <?php if ($p['status'] === 'menunggu_konfirmasi_kembali'): ?>
                                        <span class="badge bg-info fs-6 p-2">
                                            <i class="fas fa-hourglass-half me-1"></i>Menunggu Konfirmasi
                                        </span>
                                    <?php elseif ($p['status'] === 'sedang_digunakan'): ?>
                                        <a href="ajukan.php?id=<?= $p['item_id'] ?>" class="btn btn-return">
                                            <i class="fas fa-undo me-2"></i>Ajukan Pengembalian
                                        </a>
                                    <?php elseif ($p['status'] === 'disetujui'): ?>
                                        <a href="ambil.php?id=<?= $p['item_id'] ?>" class="btn btn-success" 
                                           onclick="return confirm('Konfirmasi bahwa barang sudah diambil?')">
                                            <i class="fas fa-box me-1"></i>Ambil Barang Dulu
                                        </a>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                    <?php endforeach; ?>
                <?php endif; ?>
            </div>
        </div>
        
        <!-- Riwayat Pengembalian -->
        <div class="card">
            <div class="card-header bg-secondary">
                <i class="fas fa-history"></i> Riwayat Pengembalian
            </div>
            <div class="card-body">
                <?php if (empty($riwayat)): ?>
                    <p class="text-muted text-center py-4">Belum ada riwayat pengembalian.</p>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover">
                            <thead>
                                <tr>
                                    <th>Nomor/Kode</th>
                                    <th>Keperluan</th>
                                    <th>Periode</th>
                                    <th>Item</th>
                                    <th>Kondisi</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($riwayat as $r): 
                                    $is_legacy_history = ($r['source_type'] ?? '') === 'legacy';
                                    $kondisi = $r['kondisi_pengembalian'] ?? null;
                                    
                                    // Handle various kondisi formats from admin input
                                    $kondisi_badge = [
                                        'baik' => ['bg-success', 'Baik'],
                                        'Baik' => ['bg-success', 'Baik'],
                                        'rusak_ringan' => ['bg-warning text-dark', 'Rusak Ringan'],
                                        'Rusak Ringan' => ['bg-warning text-dark', 'Rusak Ringan'],
                                        'rusak_berat' => ['bg-danger', 'Rusak Berat'],
                                        'Rusak Berat' => ['bg-danger', 'Rusak Berat'],
                                        'Hilang' => ['bg-danger', 'Hilang/Rusak Berat'],
                                        'hilang' => ['bg-danger', 'Hilang/Rusak Berat'],
                                    ];
                                    
                                    if ($kondisi && isset($kondisi_badge[$kondisi])) {
                                        $badge = $kondisi_badge[$kondisi];
                                    } elseif ($kondisi) {
                                        // If kondisi has a value but not in our mapping, show it directly
                                        $badge = ['bg-secondary', htmlspecialchars($kondisi)];
                                    } else {
                                        // Default: show 'Selesai' for completed returns without specific kondisi
                                        $badge = ['bg-success', 'Selesai'];
                                    }
                                ?>
                                <tr>
                                    <td>
                                        <strong><?= htmlspecialchars($r['nomor_surat']) ?></strong>
                                        <?php if ($is_legacy_history): ?>
                                            <br><small class="badge bg-secondary" style="font-size: 0.65rem;">Langsung</small>
                                        <?php endif; ?>
                                    </td>
                                    <td><?= htmlspecialchars($r['keperluan']) ?></td>
                                    <td>
                                        <?= date('d M', strtotime($r['tanggal_mulai_pinjam'])) ?> - 
                                        <?= date('d M Y', strtotime($r['tanggal_selesai_pinjam'])) ?>
                                    </td>
                                    <td>
                                        <span class="badge bg-light text-dark">
                                            <i class="fas fa-box me-1"></i><?= $r['jumlah_item'] ?> item
                                        </span>
                                    </td>
                                    <td><span class="badge <?= $badge[0] ?>"><?= $badge[1] ?></span></td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
