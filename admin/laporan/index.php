<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();

$user = getCurrentUser();

// Filter parameters
$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date   = $_GET['end_date'] ?? date('Y-m-t');
$status     = $_GET['status'] ?? '';
$jenis      = $_GET['jenis'] ?? '';

// Build WHERE clauses safely
$where_clauses = ["DATE(sp.created_at) BETWEEN '$start_date' AND '$end_date'"];
if ($status) {
    $where_clauses[] = "sp.status = '$status'";
}
$where_sql = implode(' AND ', $where_clauses);

// Get laporan data from surat_peminjaman
$query = "
    SELECT 
        sp.surat_id,
        sp.nomor_surat as kode_peminjaman,
        sp.tanggal_mulai_pinjam as tanggal_pinjam,
        sp.tanggal_selesai_pinjam as tanggal_kembali,
        sp.total_biaya as total_bayar,
        sp.status,
        sp.created_at,
        u.nama_lengkap,
        u.departemen,
        u.email,
        u.no_telepon,
        COUNT(spd.detail_id) as jumlah_item,
        COALESCE(SUM(spd.subtotal_sewa), 0) as total_harga_sewa
    FROM surat_peminjaman sp
    LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id
    LEFT JOIN surat_peminjaman_detail spd ON sp.surat_id = spd.surat_id
    WHERE $where_sql
    GROUP BY sp.surat_id
    ORDER BY sp.created_at DESC
";

$result = mysqli_query($connection, $query);

// Calculate statistics from surat_peminjaman
$stats_query = "
    SELECT 
        COUNT(*) as total_transaksi,
        SUM(CASE WHEN status = 'selesai' THEN 1 ELSE 0 END) as selesai,
        SUM(CASE WHEN status IN ('dikirim', 'disetujui') THEN 1 ELSE 0 END) as pending,
        SUM(CASE WHEN status = 'sedang_digunakan' THEN 1 ELSE 0 END) as aktif,
        SUM(total_biaya) as total_pendapatan
    FROM surat_peminjaman 
    WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
";

$stats_result = mysqli_query($connection, $stats_query);
$stats = mysqli_fetch_assoc($stats_result);

// Export to Excel if requested
if (isset($_GET['export']) && $_GET['export'] == 'excel') {
    header('Content-Type: application/vnd.ms-excel');
    header('Content-Disposition: attachment; filename="laporan_surat_peminjaman_' . date('Y-m-d') . '.xls"');

    echo '<table border="1">';
    echo '<tr><th colspan="7">LAPORAN SURAT PEMINJAMAN BARANG</th></tr>';
    echo '<tr><th colspan="7">Periode: ' . date('d/m/Y', strtotime($start_date)) . ' - ' . date('d/m/Y', strtotime($end_date)) . '</th></tr>';
    echo '<tr>
        <th>No</th>
        <th>Nomor Surat</th>
        <th>Tanggal</th>
        <th>Peminjam</th>
        <th>Departemen</th>
        <th>Status</th>
        <th>Total Biaya</th>
    </tr>';

    $status_text_map = [
        'draft'     => 'Draft',
        'dikirim'   => 'Pending',
        'disetujui' => 'Disetujui',
        'ditolak'   => 'Ditolak',
        'sedang_digunakan' => 'Sedang Dipinjam',
        'menunggu_konfirmasi_kembali' => 'Menunggu Konfirmasi',
        'selesai'   => 'Selesai',
        'cancelled' => 'Dibatalkan'
    ];

    $no = 1;
    mysqli_data_seek($result, 0);
    while ($row = mysqli_fetch_assoc($result)) {
        $status_text = $status_text_map[$row['status']] ?? $row['status'];

        echo '<tr>
            <td>' . $no++ . '</td>
            <td>' . htmlspecialchars($row['kode_peminjaman']) . '</td>
            <td>' . date('d/m/Y', strtotime($row['tanggal_pinjam'])) . '</td>
            <td>' . htmlspecialchars($row['nama_lengkap'] ?? 'Unknown') . '</td>
            <td>' . htmlspecialchars($row['departemen'] ?? '-') . '</td>
            <td>' . $status_text . '</td>
            <td>' . formatRupiah($row['total_bayar'] ?? 0) . '</td>
        </tr>';
    }
    echo '</table>';
    exit;
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan - Admin Inventaris</title>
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

        /* Content area - sidebar styles are in sidebar_admin.php */

        .content {
            margin-left: 260px;
            padding: 18px;
            position: relative;
            z-index: 1;
        }

        .page-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 10px;
            padding: 14px 16px;
            margin-bottom: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border: 1px solid rgba(255,255,255,0.3);
        }

        .page-header h2 {
            color: var(--dark);
            font-weight: 700;
            margin: 0;
            font-size: 16px;
        }

        .page-header p {
            font-size: 12px;
            margin: 4px 0 0 0;
        }

        .page-header .text-end small {
            font-size: 11px;
        }

        .stat-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 10px;
            padding: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            transition: all 0.2s ease;
            border: 1px solid rgba(255,255,255,0.3);
            position: relative;
            overflow: hidden;
            height: 100%;
        }

        .stat-card::before {
            content: '';
            position: absolute;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, transparent 0%, rgba(255,255,255,0.1) 100%);
            opacity: 0;
            transition: opacity 0.2s;
        }

        .stat-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(0,0,0,0.08);
        }

        .stat-card:hover::before {
            opacity: 1;
        }

        .stat-icon {
            width: 40px;
            height: 40px;
            border-radius: 8px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 18px;
            color: white;
            position: relative;
            box-shadow: 0 2px 6px rgba(0,0,0,0.08);
        }

        .stat-number {
            font-size: 16px;
            font-weight: 700;
            line-height: 1;
            margin: 6px 0 2px 0;
        }

        .stat-label {
            color: #64748b;
            font-size: 10px;
            font-weight: 500;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }

        .stat-card small {
            font-size: 10px;
        }

        .filter-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 10px;
            padding: 14px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            border: 1px solid rgba(255,255,255,0.3);
            margin-bottom: 14px;
        }

        .filter-card h5 {
            font-size: 13px;
            font-weight: 600;
        }

        .form-control {
            border: 1px solid #e2e8f0;
            border-radius: 6px;
            padding: 6px 10px;
            font-size: 12px;
            transition: all 0.2s;
        }

        .form-control:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 2px rgba(37, 99, 235, 0.08);
        }

        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 4px;
            font-size: 11px;
        }

        .btn {
            border-radius: 6px;
            padding: 6px 14px;
            font-weight: 600;
            font-size: 11px;
            transition: all 0.2s;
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

        .btn-success {
            background: linear-gradient(135deg, #10b981, #059669);
            border: none;
            box-shadow: 0 4px 12px rgba(16, 185, 129, 0.3);
        }

        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(16, 185, 129, 0.4);
        }

        .btn-danger {
            background: linear-gradient(135deg, #ef4444, #dc2626);
            border: none;
            box-shadow: 0 4px 12px rgba(239, 68, 68, 0.3);
        }

        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(239, 68, 68, 0.4);
        }

        .btn-secondary {
            background: #f1f5f9;
            color: #64748b;
            border: none;
        }

        .btn-secondary:hover {
            background: #e2e8f0;
            color: var(--dark);
        }

        .table-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 10px;
            box-shadow: 0 2px 8px rgba(0,0,0,0.06);
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.3);
            margin-bottom: 14px;
        }

        .table-card .card-header {
            background: linear-gradient(135deg, #1e40af 0%, #2563eb 100%);
            color: white;
            padding: 10px 14px;
            border: none;
        }

        .table-card .card-header h5 {
            margin: 0;
            font-weight: 600;
            font-size: 12px;
        }

        .table-card .card-header span {
            font-size: 10px;
        }

        .table {
            margin: 0;
        }

        .table thead th {
            background: #f8fafc;
            color: var(--dark);
            font-weight: 600;
            border: none;
            padding: 8px 10px;
            font-size: 10px;
            text-transform: uppercase;
            letter-spacing: 0.2px;
        }

        .table tbody tr {
            transition: all 0.2s;
            border-bottom: 1px solid #f1f5f9;
        }

        .table tbody tr:hover {
            background: rgba(37, 99, 235, 0.04);
        }

        .table tbody td {
            padding: 8px 10px;
            vertical-align: middle;
            border: none;
            font-size: 11px;
        }

        .badge {
            padding: 3px 6px;
            border-radius: 4px;
            font-weight: 500;
            font-size: 9px;
            letter-spacing: 0.1px;
        }

        .btn-sm {
            padding: 4px 8px;
            border-radius: 4px;
            font-weight: 500;
            font-size: 10px;
            transition: all 0.2s;
        }

        .btn-info {
            background: linear-gradient(135deg, #06b6d4, #0891b2);
            border: none;
            box-shadow: 0 4px 12px rgba(6, 182, 212, 0.3);
        }

        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(6, 182, 212, 0.4);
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
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h2 style="font-size: 1.75rem;">📊 Laporan Inventaris</h2>
                <p class="text-muted mb-0" style="font-size: 0.95rem;">Analisis data peminjaman dan pengembalian barang</p>
            </div>
            <div class="text-end">
                <div class="text-muted small">
                    <i class="fas fa-calendar-alt me-2"></i><?= date('l, d F Y') ?>
                </div>
                <div class="text-muted small">
                    <i class="fas fa-clock me-2"></i><span id="current-time"></span>
                </div>
            </div>
        </div>
    </div>

    <!-- Main Statistics -->
    <div class="row mb-4">
        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Total Transaksi</div>
                        <div class="stat-number" style="color: var(--primary);"><?= $stats['total_transaksi'] ?? 0 ?></div>
                        <small class="text-muted">Periode: <?= date('d/m/Y', strtotime($start_date)) ?> - <?= date('d/m/Y', strtotime($end_date)) ?></small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #3b82f6, #2563eb);">
                        <i class="fas fa-receipt"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Sedang Dipinjam</div>
                        <div class="stat-number" style="color: var(--warning);"><?= $stats['aktif'] ?? 0 ?></div>
                        <small class="text-muted">Transaksi aktif</small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #fbbf24, #f59e0b);">
                        <i class="fas fa-clock"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Selesai</div>
                        <div class="stat-number" style="color: var(--success);"><?= $stats['selesai'] ?? 0 ?></div>
                        <small class="text-muted">Sudah dikembalikan</small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #34d399, #10b981);">
                        <i class="fas fa-check-circle"></i>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-3 col-md-6 mb-4">
            <div class="stat-card">
                <div class="d-flex justify-content-between align-items-start">
                    <div class="flex-grow-1">
                        <div class="stat-label">Total Pendapatan</div>
                        <div class="stat-number" style="color: var(--success); font-size: 1.5rem;"><?= formatRupiah($stats['total_pendapatan'] ?? 0) ?></div>
                        <small class="text-muted">Dari sewa barang</small>
                    </div>
                    <div class="stat-icon" style="background: linear-gradient(135deg, #34d399, #10b981);">
                        <i class="fas fa-money-bill-wave"></i>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Filter Card -->
    <div class="filter-card">
        <h5 class="mb-4" style="color: var(--dark); font-weight: 600;">
            <i class="fas fa-filter me-2"></i>Filter Laporan
        </h5>
        <form method="GET">
            <div class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Tanggal Mulai</label>
                    <input type="date" class="form-control" name="start_date" value="<?= htmlspecialchars($start_date) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Tanggal Akhir</label>
                    <input type="date" class="form-control" name="end_date" value="<?= htmlspecialchars($end_date) ?>" required>
                </div>
                <div class="col-md-3">
                    <label class="form-label">Status</label>
                    <select class="form-control" name="status">
                        <option value="">Semua Status</option>
                        <option value="dikirim" <?= $status == 'dikirim' ? 'selected' : '' ?>>Pending</option>
                        <option value="disetujui" <?= $status == 'disetujui' ? 'selected' : '' ?>>Disetujui</option>
                        <option value="sedang_digunakan" <?= $status == 'sedang_digunakan' ? 'selected' : '' ?>>Sedang Dipinjam</option>
                        <option value="selesai" <?= $status == 'selesai' ? 'selected' : '' ?>>Selesai</option>
                        <option value="ditolak" <?= $status == 'ditolak' ? 'selected' : '' ?>>Ditolak</option>
                    </select>
                </div>
                <div class="col-12">
                    <div class="d-flex gap-2">
                        <button type="submit" class="btn btn-primary">
                            <i class="fas fa-search me-2"></i>Filter Data
                        </button>
                        <a href="?" class="btn btn-secondary">
                            <i class="fas fa-sync me-2"></i>Reset
                        </a>
                        <div class="ms-auto d-flex gap-2">
                            <a href="?export=excel&<?= http_build_query($_GET) ?>" class="btn btn-success">
                                <i class="fas fa-file-excel me-2"></i>Export Excel
                            </a>
                            <!-- PDF export not implemented yet -->
                            <!-- <a href="?export=pdf&<?= http_build_query($_GET) ?>" class="btn btn-danger">
                                <i class="fas fa-file-pdf me-2"></i>Export PDF
                            </a> -->
                        </div>
                    </div>
                </div>
            </div>
        </form>
    </div>

    <!-- Data Table -->
    <div class="table-card">
        <div class="card-header">
            <div class="d-flex justify-content-between align-items-center">
                <h5 class="mb-0"><i class="fas fa-table me-2"></i>Data Laporan Peminjaman</h5>
                <span>Total: <?= mysqli_num_rows($result) ?> transaksi</span>
            </div>
        </div>
        <div class="card-body p-0">
            <?php if (mysqli_num_rows($result) > 0): ?>
                <div class="table-responsive">
                    <table class="table table-hover mb-0">
                        <thead>
                            <tr>
                                <th>No</th>
                                <th>Nomor Surat</th>
                                <th>Tanggal</th>
                                <th>Peminjam</th>
                                <th>Departemen</th>
                                <th>Status</th>
                                <th>Jumlah Item</th>
                                <th>Total Biaya</th>
                                <th>Aksi</th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php
                            $no = 1;
                            $status_badge_map = [
                                'draft'     => 'secondary',
                                'dikirim'   => 'warning',
                                'disetujui' => 'info',
                                'ditolak'   => 'danger',
                                'sedang_digunakan' => 'primary',
                                'menunggu_konfirmasi_kembali' => 'info',
                                'selesai'   => 'success',
                                'cancelled' => 'secondary'
                            ];

                            $status_text_map = [
                                'draft'     => 'Draft',
                                'dikirim'   => 'Pending',
                                'disetujui' => 'Disetujui',
                                'ditolak'   => 'Ditolak',
                                'sedang_digunakan' => 'Sedang Dipinjam',
                                'menunggu_konfirmasi_kembali' => 'Menunggu Konfirmasi',
                                'selesai'   => 'Selesai',
                                'cancelled' => 'Dibatalkan'
                            ];

                            while ($row = mysqli_fetch_assoc($result)):
                                $status_badge = $status_badge_map[$row['status']] ?? 'secondary';
                                $status_text = $status_text_map[$row['status']] ?? $row['status'];
                            ?>
                            <tr>
                                <td><?= $no++ ?></td>
                                <td><strong style="color: var(--primary);"><?= htmlspecialchars($row['kode_peminjaman']) ?></strong></td>
                                <td>
                                    <i class="fas fa-calendar-alt text-muted me-2"></i>
                                    <?= date('d/m/Y', strtotime($row['tanggal_pinjam'])) ?>
                                </td>
                                <td>
                                    <div class="d-flex align-items-center">
                                        <div style="width: 35px; height: 35px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; font-size: 14px; margin-right: 10px;">
                                            <?= strtoupper(substr($row['nama_lengkap'] ?? 'U', 0, 1)) ?>
                                        </div>
                                        <div>
                                            <div style="font-weight: 600;"><?= htmlspecialchars($row['nama_lengkap'] ?? 'Unknown') ?></div>
                                            <small class="text-muted"><?= htmlspecialchars($row['email'] ?? '') ?></small>
                                        </div>
                                    </div>
                                </td>
                                <td><?= htmlspecialchars($row['departemen'] ?? '-') ?></td>
                                <td>
                                    <span class="badge bg-<?= $status_badge ?>"><?= $status_text ?></span>
                                </td>
                                <td><span class="badge bg-info"><?= $row['jumlah_item'] ?> item</span></td>
                                <td><strong style="color: var(--success);"><?= formatRupiah($row['total_bayar'] ?? 0) ?></strong></td>
                                <td>
                                    <a href="/inventaris/admin/surat_peminjaman/detail.php?id=<?= $row['surat_id'] ?>" class="btn btn-sm btn-info">
                                        <i class="bi bi-eye"></i> Detail
                                    </a>
                                </td>
                            </tr>
                            <?php endwhile; ?>
                        </tbody>
                    </table>
                </div>
            <?php else: ?>
                <div class="text-center py-5">
                    <div style="font-size: 60px; opacity: 0.3;">📊</div>
                    <p class="text-muted mb-0 mt-3">Tidak ada data laporan</p>
                </div>
            <?php endif; ?>
        </div>
    </div>

    <!-- Summary Section -->
    <div class="row mt-4">
        <div class="col-md-6 mb-4">
            <div class="filter-card">
                <h5 class="mb-3" style="color: var(--info); font-weight: 600;">
                    <i class="fas fa-money-bill me-2"></i>Ringkasan Keuangan
                </h5>
                <table class="table table-sm mb-0">
                    <tr>
                        <td style="padding: 12px 0;">Total Pendapatan</td>
                        <td class="text-end" style="padding: 12px 0;"><strong style="color: var(--success);"><?= formatRupiah($stats['total_pendapatan'] ?? 0) ?></strong></td>
                    </tr>
                    <tr>
                        <td style="padding: 12px 0;">Transaksi Selesai</td>
                        <td class="text-end" style="padding: 12px 0;"><strong><?= $stats['selesai'] ?? 0 ?> transaksi</strong></td>
                    </tr>
                    <tr>
                        <td style="padding: 12px 0;">Transaksi Aktif</td>
                        <td class="text-end" style="padding: 12px 0;"><strong><?= $stats['aktif'] ?? 0 ?> transaksi</strong></td>
                    </tr>
                </table>
            </div>
        </div>

        <div class="col-md-6 mb-4">
            <div class="filter-card">
                <h5 class="mb-3" style="color: var(--success); font-weight: 600;">
                    <i class="fas fa-chart-pie me-2"></i>Statistik Status
                </h5>
                <?php
                $status_query = "
                    SELECT 
                        status,
                        COUNT(*) as jumlah
                    FROM surat_peminjaman 
                    WHERE DATE(created_at) BETWEEN '$start_date' AND '$end_date'
                    GROUP BY status
                ";
                $status_result = mysqli_query($connection, $status_query);
                $status_names = [
                    'draft'     => 'Draft',
                    'dikirim'   => 'Pending',
                    'disetujui' => 'Disetujui',
                    'ditolak'   => 'Ditolak',
                    'sedang_digunakan' => 'Sedang Dipinjam',
                    'menunggu_konfirmasi_kembali' => 'Menunggu Konfirmasi',
                    'selesai'   => 'Selesai',
                    'cancelled' => 'Dibatalkan'
                ];
                ?>
                <div class="row">
                    <?php while ($stat = mysqli_fetch_assoc($status_result)):
                        $percentage = $stats['total_transaksi'] > 0 ? round(($stat['jumlah'] / $stats['total_transaksi']) * 100, 1) : 0;
                    ?>
                    <div class="col-6 mb-3">
                        <div class="d-flex align-items-center p-3" style="background: #f8fafc; border-radius: 12px;">
                            <div style="width: 40px; height: 40px; background: linear-gradient(135deg, var(--primary), var(--secondary)); border-radius: 50%; display: flex; align-items: center; justify-content: center; color: white; margin-right: 12px;">
                                <strong><?= $stat['jumlah'] ?></strong>
                            </div>
                            <div>
                                <h6 class="mb-0" style="font-size: 0.9rem;"><?= $status_names[$stat['status']] ?? $stat['status'] ?></h6>
                                <small class="text-muted"><?= $percentage ?>%</small>
                            </div>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
    // Real-time clock
    function updateTime() {
        const now = new Date();
        const hours = String(now.getHours()).padStart(2, '0');
        const minutes = String(now.getMinutes()).padStart(2, '0');
        const seconds = String(now.getSeconds()).padStart(2, '0');
        document.getElementById('current-time').textContent = `${hours}:${minutes}:${seconds}`;
    }

    updateTime();
    setInterval(updateTime, 1000);

    // Add entrance animations
    document.addEventListener('DOMContentLoaded', function() {
        const cards = document.querySelectorAll('.stat-card, .filter-card, .table-card, .page-header');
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