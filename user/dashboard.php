<?php
session_start();
require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/../lib/functions.php';
require_once __DIR__ . '/../lib/auth.php';

requireUser();
$user = getCurrentUser();

// Get statistics from surat_peminjaman
$stats = [
    'total_peminjaman' => 0,
    'active_peminjaman' => 0,
    'completed_peminjaman' => 0,
    'pending_peminjaman' => 0
];

$user_id = $user['user_id'];

// Total surat peminjaman
$result = mysqli_query($connection, "SELECT COUNT(*) as total FROM surat_peminjaman WHERE kepala_departemen_id = $user_id");
$stats['total_peminjaman'] = mysqli_fetch_assoc($result)['total'];

// Active peminjaman (disetujui atau sedang_digunakan)
$result = mysqli_query($connection, "SELECT COUNT(*) as total FROM surat_peminjaman WHERE kepala_departemen_id = $user_id AND status IN ('disetujui', 'sedang_digunakan')");
$stats['active_peminjaman'] = mysqli_fetch_assoc($result)['total'];

// Completed (selesai)
$result = mysqli_query($connection, "SELECT COUNT(*) as total FROM surat_peminjaman WHERE kepala_departemen_id = $user_id AND status = 'selesai'");
$stats['completed_peminjaman'] = mysqli_fetch_assoc($result)['total'];

// Pending (dikirim)
$result = mysqli_query($connection, "SELECT COUNT(*) as total FROM surat_peminjaman WHERE kepala_departemen_id = $user_id AND status = 'dikirim'");
$stats['pending_peminjaman'] = mysqli_fetch_assoc($result)['total'];

// Get pending tagihan for surat peminjaman (jika kepala departemen)
$pending_tagihan = [];
if ($user['jenis_pengguna'] === 'kepala_departemen') {
    $tagihan_query = "
        SELECT sp.surat_id, sp.nomor_surat, sp.total_denda, sp.status
        FROM surat_peminjaman sp
        WHERE sp.kepala_departemen_id = $user_id 
        AND sp.status = 'pending_payment'
    ";
    $tagihan_result = mysqli_query($connection, $tagihan_query);
    if ($tagihan_result) {
        while ($row = mysqli_fetch_assoc($tagihan_result)) {
            $pending_tagihan[] = $row;
        }
    }
}

// Get recent surat peminjaman
$recent = mysqli_query($connection, "
    SELECT sp.surat_id, sp.nomor_surat as kode_peminjaman, 
           sp.tanggal_mulai_pinjam as tanggal_pinjam,
           sp.tanggal_selesai_pinjam as tanggal_kembali_rencana,
           sp.total_biaya as total_bayar, sp.status,
           (SELECT COUNT(*) FROM surat_peminjaman_detail WHERE surat_id = sp.surat_id) as jumlah_item
    FROM surat_peminjaman sp 
    WHERE sp.kepala_departemen_id = $user_id
    ORDER BY sp.created_at DESC 
    LIMIT 5
");
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Dashboard User - Inventaris Kantor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #e8f0fe;
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        
        /* Sidebar styles are in sidebar_user.php */

        /* Main Content */
        .main-content {
            margin-left: 260px;
            min-height: 100vh;
            padding: 30px;
        }
        
        /* Welcome Hero */
        .welcome-hero {
            background: white;
            border-radius: 16px;
            padding: 30px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .welcome-text h2 {
            font-size: 1.8rem;
            font-weight: 700;
            margin-bottom: 8px;
            color: #1f2937;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .welcome-text p {
            font-size: 0.95rem;
            color: #6b7280;
            margin: 0;
        }
        
        .welcome-time {
            text-align: right;
        }
        
        .welcome-time small {
            display: block;
            color: #6b7280;
            font-size: 0.85rem;
            margin-bottom: 3px;
        }
        
        .welcome-time .time {
            font-size: 1.1rem;
            font-weight: 600;
            color: #1f2937;
        }
        
        /* Stat Cards Grid */
        .stat-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(250px, 1fr));
            gap: 20px;
            margin-bottom: 30px;
        }
        
        .stat-card {
            background: white;
            border-radius: 14px;
            padding: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            transition: all 0.3s ease;
            position: relative;
            overflow: hidden;
        }
        
        .stat-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 8px 25px rgba(0,0,0,0.12);
        }
        
        .stat-card-header {
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 15px;
        }
        
        .stat-card-icon {
            width: 55px;
            height: 55px;
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 1.6rem;
            color: white;
        }
        
        .stat-card.total .stat-card-icon {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
        }
        
        .stat-card.pending .stat-card-icon {
            background: linear-gradient(135deg, #f59e0b, #d97706);
        }
        
        .stat-card.active .stat-card-icon {
            background: linear-gradient(135deg, #10b981, #059669);
        }
        
        .stat-card.completed .stat-card-icon {
            background: linear-gradient(135deg, #8b5cf6, #7c3aed);
        }
        
        .stat-card-label {
            font-size: 0.85rem;
            color: #6b7280;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.5px;
            margin-bottom: 8px;
        }
        
        .stat-card-value {
            font-size: 2.5rem;
            font-weight: 800;
            color: #1f2937;
            line-height: 1;
            margin-bottom: 10px;
        }
        
        .stat-card-link {
            display: inline-flex;
            align-items: center;
            gap: 6px;
            color: #3b82f6;
            font-weight: 600;
            font-size: 0.85rem;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .stat-card-link:hover {
            gap: 10px;
            color: #2563eb;
        }
        
        /* Quick Actions */
        .quick-actions {
            background: white;
            border-radius: 14px;
            padding: 28px;
            margin-bottom: 30px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        .quick-actions-title {
            font-size: 1.2rem;
            font-weight: 700;
            margin-bottom: 20px;
            color: #1f2937;
        }
        
        .quick-actions-grid {
            display: grid;
            grid-template-columns: repeat(auto-fit, minmax(160px, 1fr));
            gap: 15px;
        }
        
        .action-btn {
            display: flex;
            flex-direction: column;
            align-items: center;
            justify-content: center;
            padding: 25px 15px;
            border-radius: 12px;
            border: 2px solid #e5e7eb;
            background: white;
            transition: all 0.3s ease;
            text-decoration: none;
            color: #1f2937;
            font-weight: 600;
            font-size: 0.9rem;
            gap: 12px;
        }
        
        .action-btn i {
            font-size: 2rem;
            color: #3b82f6;
            transition: all 0.3s ease;
        }
        
        .action-btn:hover {
            border-color: #3b82f6;
            background: #eff6ff;
            color: #1e40af;
            transform: translateY(-3px);
            box-shadow: 0 5px 20px rgba(59, 130, 246, 0.2);
        }
        
        .action-btn:hover i {
            transform: scale(1.1);
            color: #1e40af;
        }
        
        /* Recent Transaction Card */
        .recent-card {
            background: white;
            border-radius: 14px;
            overflow: hidden;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
        }
        
        .recent-card-header {
            background: linear-gradient(135deg, #1e40af, #3b82f6);
            color: white;
            padding: 20px 28px;
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .recent-card-header h5 {
            margin: 0;
            font-size: 1.15rem;
            font-weight: 700;
            display: flex;
            align-items: center;
            gap: 10px;
        }
        
        .view-all-btn {
            background: rgba(255,255,255,0.2);
            color: white;
            border: 1.5px solid rgba(255,255,255,0.5);
            padding: 8px 18px;
            border-radius: 8px;
            text-decoration: none;
            font-weight: 600;
            font-size: 0.85rem;
            transition: all 0.3s ease;
            display: inline-flex;
            align-items: center;
            gap: 6px;
        }
        
        .view-all-btn:hover {
            background: white;
            color: #1e40af;
            transform: translateY(-2px);
        }
        
        .recent-card-body {
            padding: 28px;
        }
        
        .table {
            margin-bottom: 0;
        }
        
        .table thead th {
            border: none;
            color: #6b7280;
            font-weight: 700;
            text-transform: uppercase;
            font-size: 0.75rem;
            letter-spacing: 0.5px;
            padding: 15px 12px;
            border-bottom: 2px solid #f3f4f6;
            background: #f9fafb;
        }
        
        .table tbody td {
            padding: 16px 12px;
            border-color: #f3f4f6;
            color: #374151;
            font-size: 0.9rem;
            vertical-align: middle;
        }
        
        .table tbody tr {
            transition: all 0.3s ease;
        }
        
        .table tbody tr:hover {
            background: #f9fafb;
        }
        
        .badge {
            padding: 6px 12px;
            font-weight: 600;
            font-size: 0.75rem;
            border-radius: 6px;
            letter-spacing: 0.3px;
        }
        
        .action-icon-btn {
            display: inline-flex;
            align-items: center;
            justify-content: center;
            width: 36px;
            height: 36px;
            border-radius: 8px;
            background: linear-gradient(135deg, #06b6d4, #0891b2);
            color: white;
            text-decoration: none;
            transition: all 0.3s ease;
        }
        
        .action-icon-btn:hover {
            transform: scale(1.1);
            box-shadow: 0 5px 15px rgba(6, 182, 212, 0.4);
            color: white;
        }
        
        /* Empty State */
        .empty-state {
            text-align: center;
            padding: 60px 30px;
        }
        
        .empty-icon {
            font-size: 4rem;
            color: #d1d5db;
            margin-bottom: 16px;
        }
        
        .empty-state p {
            color: #6b7280;
            font-size: 0.95rem;
            margin-bottom: 20px;
        }
        
        .start-btn {
            background: linear-gradient(135deg, #3b82f6, #2563eb);
            color: white;
            padding: 12px 32px;
            border-radius: 10px;
            text-decoration: none;
            font-weight: 700;
            font-size: 0.9rem;
            display: inline-flex;
            align-items: center;
            gap: 8px;
            transition: all 0.3s ease;
            border: none;
            box-shadow: 0 4px 15px rgba(59, 130, 246, 0.3);
        }
        
        .start-btn:hover {
            transform: translateY(-3px);
            box-shadow: 0 8px 25px rgba(59, 130, 246, 0.4);
            color: white;
        }
        
        /* Responsive */
        @media (max-width: 1200px) {
            .stat-grid {
                grid-template-columns: repeat(2, 1fr);
            }
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            
            .main-content {
                margin-left: 0;
                padding: 20px 15px;
            }
            
            .welcome-hero {
                flex-direction: column;
                align-items: flex-start;
                gap: 15px;
            }
            
            .welcome-time {
                text-align: left;
            }
            
            .stat-grid {
                grid-template-columns: 1fr;
            }
            
            .quick-actions-grid {
                grid-template-columns: repeat(2, 1fr);
            }
            
            .table-responsive {
                overflow-x: auto;
            }
        }
    </style>
</head>
<body>

<?php
// Determine role and panel title
$jenis_pengguna = $user['jenis_pengguna'] ?? 'staff';
$is_kepala_departemen = ($jenis_pengguna === 'kepala_departemen');

$role_labels = [
    'admin' => 'Administrator',
    'kepala_inventaris' => 'Kepala Inventaris',
    'kepala_departemen' => 'Kepala Departemen',
    'staff' => 'Staff'
];
$user_role_label = $role_labels[$jenis_pengguna] ?? 'Staff';
$panel_title = 'KEPALA DEPARTEMEN';
?>

<!-- Sidebar -->
<?php include __DIR__ . '/../views/default/sidebar_user.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <!-- Welcome Hero -->
    <div class="welcome-hero">
        <div class="welcome-text">
            <h2>👋 Selamat Datang, <?= htmlspecialchars(explode(' ', $user['nama_lengkap'])[0]) ?>!</h2>
            <p>Kelola dan pantau peminjaman barang kantor Anda dengan mudah</p>
        </div>
        <div class="welcome-time">
            <small><i class="far fa-calendar"></i> <?= date('l, d F Y') ?></small>
            <div class="time"><i class="far fa-clock"></i> <span id="current-time"></span></div>
        </div>
    </div>

    <?php if (!empty($pending_tagihan)): ?>
    <!-- TAGIHAN DENDA ALERT -->
    <div class="alert-tagihan" style="background: linear-gradient(135deg, #dc2626, #b91c1c); color: white; border-radius: 16px; padding: 25px; margin-bottom: 25px; box-shadow: 0 4px 20px rgba(220, 38, 38, 0.3);">
        <div style="display: flex; align-items: center; gap: 15px; flex-wrap: wrap;">
            <div style="background: rgba(255,255,255,0.2); border-radius: 50%; width: 60px; height: 60px; display: flex; align-items: center; justify-content: center;">
                <i class="fas fa-exclamation-triangle" style="font-size: 1.8rem;"></i>
            </div>
            <div style="flex: 1;">
                <h4 style="margin: 0 0 5px 0; font-weight: 700;"><i class="fas fa-file-invoice-dollar me-2"></i>Anda Memiliki Tagihan Denda!</h4>
                <p style="margin: 0; opacity: 0.9;">Segera lakukan pembayaran untuk menyelesaikan proses pengembalian barang.</p>
            </div>
            <?php foreach ($pending_tagihan as $tagihan): ?>
            <a href="/inventaris/user/tagihan/bayar.php?type=surat&id=<?= $tagihan['surat_id'] ?>" 
               style="background: white; color: #dc2626; padding: 12px 25px; border-radius: 10px; text-decoration: none; font-weight: 700; display: flex; align-items: center; gap: 8px; transition: all 0.3s;">
                <i class="fas fa-money-bill-wave"></i>
                Bayar <?= number_format($tagihan['total_denda'], 0, ',', '.') ?>
            </a>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <!-- Statistics -->
    <div class="stat-grid">
        <div class="stat-card total">
            <div class="stat-card-header">
                <div>
                    <div class="stat-card-label">Total Peminjaman</div>
                    <div class="stat-card-value"><?= $stats['total_peminjaman'] ?></div>
                    <a href="/inventaris/user/peminjaman/index.php" class="stat-card-link">
                        <span>Lihat Detail</span>
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div class="stat-card-icon">
                    <i class="fas fa-list-check"></i>
                </div>
            </div>
        </div>

        <div class="stat-card pending">
            <div class="stat-card-header">
                <div>
                    <div class="stat-card-label">Menunggu Approval</div>
                    <div class="stat-card-value"><?= $stats['pending_peminjaman'] ?></div>
                    <a href="/inventaris/user/surat_peminjaman/index.php" class="stat-card-link">
                        <span>Lihat Detail</span>
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div class="stat-card-icon">
                    <i class="fas fa-hourglass-end"></i>
                </div>
            </div>
        </div>

        <div class="stat-card active">
            <div class="stat-card-header">
                <div>
                    <div class="stat-card-label">Sedang Dipinjam</div>
                    <div class="stat-card-value"><?= $stats['active_peminjaman'] ?></div>
                    <a href="/inventaris/user/surat_peminjaman/index.php?status=sedang_digunakan" class="stat-card-link">
                        <span>Lihat Detail</span>
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div class="stat-card-icon">
                    <i class="fas fa-box-open"></i>
                </div>
            </div>
        </div>

        <div class="stat-card completed">
            <div class="stat-card-header">
                <div>
                    <div class="stat-card-label">Sudah Dikembalikan</div>
                    <div class="stat-card-value"><?= $stats['completed_peminjaman'] ?></div>
                    <a href="/inventaris/user/surat_peminjaman/index.php?status=selesai" class="stat-card-link">
                        <span>Lihat Detail</span>
                        <i class="fas fa-arrow-right"></i>
                    </a>
                </div>
                <div class="stat-card-icon">
                    <i class="fas fa-check-double"></i>
                </div>
            </div>
        </div>
    </div>

    <!-- Quick Actions -->
    <div class="quick-actions">
        <h4 class="quick-actions-title">
            <i class="fas fa-bolt"></i> Akses Cepat
        </h4>
        <div class="quick-actions-grid">
            <a href="/inventaris/user/barang/index.php" class="action-btn">
                <i class="fas fa-boxes"></i>
                <span>Katalog Barang</span>
            </a>
            <a href="/inventaris/user/peminjaman/add.php" class="action-btn">
                <i class="fas fa-plus-circle"></i>
                <span>Pinjam Barang</span>
            </a>
            <a href="/inventaris/user/peminjaman/index.php" class="action-btn">
                <i class="fas fa-history"></i>
                <span>Riwayat</span>
            </a>
            <a href="/inventaris/user/profile/index.php" class="action-btn">
                <i class="fas fa-user-gear"></i>
                <span>Pengaturan</span>
            </a>
        </div>
    </div>

    <!-- Recent Peminjaman -->
    <div class="recent-card">
        <div class="recent-card-header">
            <h5><i class="fas fa-clock-rotate-left"></i>Peminjaman Terbaru</h5>
            <a href="/inventaris/user/peminjaman/index.php" class="view-all-btn">
                Lihat Semua <i class="fas fa-arrow-right"></i>
            </a>
        </div>
        <div class="recent-card-body">
            <?php if (mysqli_num_rows($recent) > 0): ?>
                <div class="table-responsive">
                    <table class="table">
                        <thead>
                            <tr>
                                <th>Kode Peminjaman</th>
                                <th>Tanggal Pinjam</th>
                                <th>Tanggal Kembali</th>
                                <th>Item</th>
                                <th>Total</th>
                                <th>Status</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php while ($p = mysqli_fetch_assoc($recent)): 
                                // Map surat_peminjaman status to display
                                $badge_styles = [
                                    'draft' => 'background: #f3f4f6; color: #4b5563;',
                                    'dikirim' => 'background: #fef3c7; color: #92400e;',
                                    'disetujui' => 'background: #dbeafe; color: #1e40af;',
                                    'sedang_digunakan' => 'background: #dcfce7; color: #166534;',
                                    'selesai' => 'background: #f3f4f6; color: #4b5563;',
                                    'ditolak' => 'background: #fee2e2; color: #991b1b;',
                                    'menunggu_konfirmasi_kembali' => 'background: #dbeafe; color: #1e40af;',
                                    'cancelled' => 'background: #f3f4f6; color: #4b5563;'
                                ];
                                $text = [
                                    'draft' => 'Draft',
                                    'dikirim' => 'Pending',
                                    'disetujui' => 'Disetujui',
                                    'sedang_digunakan' => 'Sedang Dipinjam',
                                    'selesai' => 'Selesai',
                                    'ditolak' => 'Ditolak',
                                    'menunggu_konfirmasi_kembali' => 'Menunggu Konfirmasi',
                                    'cancelled' => 'Dibatalkan'
                                ][$p['status']] ?? $p['status'];
                            ?>
                                <tr>
                                    <td><strong><?= htmlspecialchars($p['kode_peminjaman']) ?></strong></td>
                                    <td><i class="far fa-calendar me-1"></i><?= date('d/m/Y', strtotime($p['tanggal_pinjam'])) ?></td>
                                    <td><i class="far fa-calendar me-1"></i><?= date('d/m/Y', strtotime($p['tanggal_kembali_rencana'])) ?></td>
                                    <td><span class="badge" style="background: #dbeafe; color: #1e40af;"><?= $p['jumlah_item'] ?> item</span></td>
                                    <td><strong><?= formatRupiah($p['total_bayar']) ?></strong></td>
                                    <td>
                                        <span class="badge" style="<?= $badge_styles[$p['status']] ?? 'background: #e5e7eb; color: #6b7280;' ?>"><?= $text ?></span>
                                    </td>
                                    <td>
                                        <a href="/inventaris/user/surat_peminjaman/detail.php?id=<?= $p['surat_id'] ?>" class="action-icon-btn" title="Lihat Detail">
                                            <i class="fas fa-eye"></i>
                                        </a>
                                    </td>
                                </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="empty-state">
                    <i class="fas fa-inbox empty-icon"></i>
                    <p>Belum ada riwayat peminjaman</p>
                    <a href="/inventaris/user/peminjaman/add.php" class="start-btn">
                        <i class="fas fa-plus-circle"></i> Mulai Pinjam Barang
                    </a>
                </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Update current time
function updateTime() {
    const now = new Date();
    const timeString = now.toLocaleTimeString('id-ID', { 
        hour: '2-digit', 
        minute: '2-digit',
        second: '2-digit'
    });
    document.getElementById('current-time').textContent = timeString;
}

updateTime();
setInterval(updateTime, 1000);
</script>
</body>
</html>