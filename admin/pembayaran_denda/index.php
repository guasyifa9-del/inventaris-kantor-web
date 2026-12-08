<?php
/**
 * ============================================================================
 * ADMIN - KELOLA PEMBAYARAN DENDA (VERSI BARU)
 * ============================================================================
 * File: admin/pembayaran_denda/index_new.php
 * 
 * Tabs:
 * 1. Menunggu Pembayaran (tagihan yang belum dibayar)
 * 2. Verifikasi Pembayaran (pending verification)
 * 3. Sudah Diverifikasi (approved)
 * 4. Ditolak (rejected - butuh upload ulang)
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$user = getCurrentUser();

$tab = $_GET['tab'] ?? 'menunggu';
$flash = getFlashMessage();

// Query untuk setiap tab
if ($tab == 'menunggu') {
    // Tagihan yang belum ada bukti bayar
    $query = "
        SELECT t.*, 
               p.kode_peminjaman,
               p.tanggal_kembali_actual,
               u.nama_lengkap as nama_user,
               u.email,
               u.departemen
        FROM tagihan_denda t
        LEFT JOIN peminjaman p ON t.peminjaman_id = p.peminjaman_id
        LEFT JOIN users u ON t.user_id = u.user_id
        WHERE t.status = 'unpaid'
        ORDER BY t.created_at DESC
    ";
} elseif ($tab == 'verifikasi') {
    // Pembayaran yang perlu diverifikasi
    $query = "
        SELECT pd.*, 
               p.kode_peminjaman,
               t.total_tagihan,
               t.denda_keterlambatan,
               t.biaya_kerusakan,
               t.biaya_kehilangan,
               u.nama_lengkap as nama_user,
               u.email,
               u.departemen
        FROM pembayaran_denda pd
        LEFT JOIN peminjaman p ON pd.peminjaman_id = p.peminjaman_id
        LEFT JOIN tagihan_denda t ON pd.tagihan_id = t.tagihan_id
        LEFT JOIN users u ON pd.user_id = u.user_id
        WHERE pd.status = 'pending'
        ORDER BY pd.created_at DESC
    ";
} elseif ($tab == 'approved') {
    // Pembayaran yang sudah diverifikasi
    $query = "
        SELECT pd.*, 
               p.kode_peminjaman,
               t.total_tagihan,
               u.nama_lengkap as nama_user,
               admin.nama_lengkap as nama_verifikator
        FROM pembayaran_denda pd
        LEFT JOIN peminjaman p ON pd.peminjaman_id = p.peminjaman_id
        LEFT JOIN tagihan_denda t ON pd.tagihan_id = t.tagihan_id
        LEFT JOIN users u ON pd.user_id = u.user_id
        LEFT JOIN users admin ON pd.verified_by = admin.user_id
        WHERE pd.status = 'verified'
        ORDER BY pd.verified_at DESC
    ";
} else { // rejected
    $query = "
        SELECT pd.*, 
               p.kode_peminjaman,
               t.total_tagihan,
               u.nama_lengkap as nama_user,
               admin.nama_lengkap as nama_verifikator
        FROM pembayaran_denda pd
        LEFT JOIN peminjaman p ON pd.peminjaman_id = p.peminjaman_id
        LEFT JOIN tagihan_denda t ON pd.tagihan_id = t.tagihan_id
        LEFT JOIN users u ON pd.user_id = u.user_id
        LEFT JOIN users admin ON pd.verified_by = admin.user_id
        WHERE pd.status = 'rejected'
        ORDER BY pd.verified_at DESC
    ";
}

$result = mysqli_query($connection, $query);

// Get statistics
$stats_query = "
    SELECT 
        (SELECT COUNT(*) FROM tagihan_denda WHERE status = 'unpaid') as unpaid,
        (SELECT COUNT(*) FROM pembayaran_denda WHERE status = 'pending') as pending,
        (SELECT COUNT(*) FROM pembayaran_denda WHERE status = 'verified') as verified,
        (SELECT COUNT(*) FROM pembayaran_denda WHERE status = 'rejected') as rejected,
        (SELECT SUM(total_tagihan) FROM tagihan_denda WHERE status = 'paid') as total_terbayar
";
$stats_result = mysqli_query($connection, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola Pembayaran Denda - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700;800&display=swap');
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #e0f2fe 0%, #dbeafe 50%, #e0e7ff 100%);
            min-height: 100vh;
        }
        
        /* Content area - sidebar styles are in sidebar_admin.php */
            margin-left: 260px;
            padding: 40px;
        }
        
        .page-header {
            background: white;
            border-radius: 20px;
            padding: 25px 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        
        .stat-cards {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 15px;
            padding: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            transition: all 0.3s;
            cursor: pointer;
            text-decoration: none;
            color: inherit;
            display: block;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 30px rgba(0,0,0,0.12);
        }
        
        .stat-card.active {
            border: 2px solid #2563eb;
        }
        
        .stat-icon {
            width: 60px;
            height: 60px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.8rem;
            margin-bottom: 15px;
        }
        
        .stat-card.unpaid .stat-icon { background: linear-gradient(135deg, #f59e0b, #d97706); color: white; }
        .stat-card.pending .stat-icon { background: linear-gradient(135deg, #06b6d4, #0891b2); color: white; }
        .stat-card.approved .stat-icon { background: linear-gradient(135deg, #10b981, #059669); color: white; }
        .stat-card.rejected .stat-icon { background: linear-gradient(135deg, #ef4444, #dc2626); color: white; }
        
        .stat-count {
            font-size: 2.5rem;
            font-weight: 800;
            color: #1f2937;
        }
        
        .stat-label {
            color: #6b7280;
            font-size: 0.9rem;
            font-weight: 600;
        }
        
        .tabs-custom {
            background: white;
            border-radius: 15px;
            padding: 10px;
            margin-bottom: 25px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        
        .tabs-custom .nav-link {
            color: #64748b;
            padding: 12px 25px;
            border-radius: 10px;
            font-weight: 600;
            margin: 0 5px;
        }
        
        .tabs-custom .nav-link.active {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
        }
        
        .table-card {
            background: white;
            border-radius: 20px;
            overflow: hidden;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        
        .table thead th {
            background: #f9fafb;
            color: #6b7280;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.75rem;
            padding: 15px 12px;
            border: none;
        }
        
        .table tbody td {
            padding: 15px 12px;
            vertical-align: middle;
        }
        
        .table tbody tr:hover {
            background: #f9fafb;
        }
        
        .btn-verify {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-verify:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
            color: white;
        }
        
        .btn-reject {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            color: white;
            border: none;
            padding: 8px 15px;
            border-radius: 8px;
            font-size: 0.85rem;
            font-weight: 600;
            transition: all 0.3s;
        }
        
        .btn-reject:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
            color: white;
        }
        
        .btn-view {
            background: linear-gradient(135deg, #06b6d4, #0891b2);
            color: white;
            border: none;
            padding: 6px 12px;
            border-radius: 6px;
            font-size: 0.8rem;
        }
        
        @media (max-width: 768px) {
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

<!-- Content -->
<div class="content">
    <div class="page-header">
        <h2><i class="fas fa-money-check-alt text-primary me-2"></i>Kelola Pembayaran Denda</h2>
        <p class="text-muted mb-0">Verifikasi pembayaran denda dari user</p>
    </div>

    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stat-cards">
        <a href="?tab=menunggu" class="stat-card unpaid <?= $tab == 'menunggu' ? 'active' : '' ?>">
            <div class="stat-icon"><i class="fas fa-hourglass-half"></i></div>
            <div class="stat-count"><?= $stats['unpaid'] ?></div>
            <div class="stat-label">Menunggu Pembayaran</div>
        </a>

        <a href="?tab=verifikasi" class="stat-card pending <?= $tab == 'verifikasi' ? 'active' : '' ?>">
            <div class="stat-icon"><i class="fas fa-clock"></i></div>
            <div class="stat-count"><?= $stats['pending'] ?></div>
            <div class="stat-label">Perlu Verifikasi</div>
        </a>

        <a href="?tab=approved" class="stat-card approved <?= $tab == 'approved' ? 'active' : '' ?>">
            <div class="stat-icon"><i class="fas fa-check-circle"></i></div>
            <div class="stat-count"><?= $stats['verified'] ?></div>
            <div class="stat-label">Sudah Diverifikasi</div>
        </a>

        <a href="?tab=rejected" class="stat-card rejected <?= $tab == 'rejected' ? 'active' : '' ?>">
            <div class="stat-icon"><i class="fas fa-times-circle"></i></div>
            <div class="stat-count"><?= $stats['rejected'] ?></div>
            <div class="stat-label">Ditolak</div>
        </a>
    </div>

    <!-- Table -->
    <div class="table-card">
        <div class="table-responsive">
            <table class="table table-hover mb-0">
                <thead>
                    <tr>
                        <?php if ($tab == 'menunggu'): ?>
                        <th>Kode</th>
                        <th>User</th>
                        <th>Total Tagihan</th>
                        <th>Rincian</th>
                        <th>Dibuat</th>
                        <th>Status</th>
                        <?php elseif ($tab == 'verifikasi'): ?>
                        <th>Kode</th>
                        <th>User</th>
                        <th>Jumlah</th>
                        <th>Metode</th>
                        <th>Bukti</th>
                        <th>Upload</th>
                        <th>Aksi</th>
                        <?php elseif ($tab == 'approved'): ?>
                        <th>Kode</th>
                        <th>User</th>
                        <th>Jumlah</th>
                        <th>Metode</th>
                        <th>Bukti</th>
                        <th>Verifikator</th>
                        <th>Tanggal</th>
                        <?php else: // rejected ?>
                        <th>Kode</th>
                        <th>User</th>
                        <th>Jumlah</th>
                        <th>Metode</th>
                        <th>Alasan</th>
                        <th>Tanggal</th>
                        <?php endif; ?>
                    </tr>
                </thead>
                <tbody>
                    <?php if (mysqli_num_rows($result) > 0): ?>
                        <?php while ($row = mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <?php if ($tab == 'menunggu'): ?>
                            <td><strong><?= $row['kode_peminjaman'] ?? '-' ?></strong></td>
                            <td>
                                <strong><?= htmlspecialchars($row['nama_user']) ?></strong><br>
                                <small class="text-muted"><?= $row['departemen'] ?></small>
                            </td>
                            <td>
                                <strong class="text-danger"><?= formatRupiah($row['total_tagihan']) ?></strong>
                            </td>
                            <td>
                                <?php if ($row['denda_keterlambatan'] > 0): ?>
                                <small>Terlambat: <?= formatRupiah($row['denda_keterlambatan']) ?></small><br>
                                <?php endif; ?>
                                <?php if ($row['biaya_kerusakan'] > 0): ?>
                                <small>Kerusakan: <?= formatRupiah($row['biaya_kerusakan']) ?></small><br>
                                <?php endif; ?>
                                <?php if ($row['biaya_kehilangan'] > 0): ?>
                                <small>Kehilangan: <?= formatRupiah($row['biaya_kehilangan']) ?></small>
                                <?php endif; ?>
                            </td>
                            <td><?= date('d/m/Y', strtotime($row['created_at'])) ?></td>
                            <td><span class="badge bg-warning">Belum Bayar</span></td>

                            <?php elseif ($tab == 'verifikasi'): ?>
                            <td><strong><?= $row['kode_peminjaman'] ?></strong></td>
                            <td>
                                <strong><?= htmlspecialchars($row['nama_user']) ?></strong><br>
                                <small class="text-muted"><?= $row['departemen'] ?></small>
                            </td>
                            <td><strong><?= formatRupiah($row['jumlah_denda']) ?></strong></td>
                            <td><?= $row['metode_bayar'] ?></td>
                            <td>
                                <a href="/inventaris/uploads/bukti_bayar/<?= $row['bukti_bayar'] ?>" 
                                   target="_blank" class="btn-view btn-sm">
                                    <i class="fas fa-eye"></i> Lihat
                                </a>
                            </td>
                            <td><?= date('d/m/Y H:i', strtotime($row['created_at'])) ?></td>
                            <td>
                                <a href="verify.php?id=<?= $row['pembayaran_id'] ?>&action=approve" 
                                   class="btn-verify btn-sm mb-1"
                                   onclick="return confirm('Verifikasi pembayaran ini?')">
                                    <i class="fas fa-check me-1"></i>Approve
                                </a>
                                <a href="verify.php?id=<?= $row['pembayaran_id'] ?>&action=reject" 
                                   class="btn-reject btn-sm"
                                   onclick="return confirm('Tolak pembayaran ini?')">
                                    <i class="fas fa-times me-1"></i>Reject
                                </a>
                            </td>

                            <?php elseif ($tab == 'approved'): ?>
                            <td><strong><?= $row['kode_peminjaman'] ?></strong></td>
                            <td><?= htmlspecialchars($row['nama_user']) ?></td>
                            <td><strong><?= formatRupiah($row['jumlah_denda']) ?></strong></td>
                            <td><?= $row['metode_bayar'] ?></td>
                            <td>
                                <a href="/inventaris/uploads/bukti_bayar/<?= $row['bukti_bayar'] ?>" 
                                   target="_blank" class="btn-view btn-sm">
                                    <i class="fas fa-eye"></i> Lihat
                                </a>
                            </td>
                            <td><?= $row['nama_verifikator'] ?></td>
                            <td><?= date('d/m/Y H:i', strtotime($row['verified_at'])) ?></td>

                            <?php else: // rejected ?>
                            <td><strong><?= $row['kode_peminjaman'] ?></strong></td>
                            <td><?= htmlspecialchars($row['nama_user']) ?></td>
                            <td><strong><?= formatRupiah($row['jumlah_denda']) ?></strong></td>
                            <td><?= $row['metode_bayar'] ?></td>
                            <td>
                                <small><?= $row['catatan_admin'] ?? 'Bukti tidak valid' ?></small>
                            </td>
                            <td><?= date('d/m/Y H:i', strtotime($row['verified_at'])) ?></td>
                            <?php endif; ?>
                        </tr>
                        <?php endwhile; ?>
                    <?php else: ?>
                        <tr>
                            <td colspan="7" class="text-center py-5">
                                <i class="fas fa-inbox fa-3x text-muted mb-3"></i>
                                <p class="text-muted">Tidak ada data</p>
                            </td>
                        </tr>
                    <?php endif; ?>
                </tbody>
            </table>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>