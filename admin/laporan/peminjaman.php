<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$status = $_GET['status'] ?? '';
$user_id = $_GET['user_id'] ?? '';

$query = "SELECT p.*, u.nama_lengkap 
          FROM peminjaman p 
          LEFT JOIN users u ON p.user_id = u.user_id 
          WHERE DATE(p.tanggal_pinjam) BETWEEN '$start_date' AND '$end_date'";

if ($status) $query .= " AND p.status = '$status'";
if ($user_id) $query .= " AND p.user_id = $user_id";
$query .= " ORDER BY p.tanggal_pinjam DESC";
$result = mysqli_query($connection, $query);

// Statistics
$stats = mysqli_fetch_assoc(mysqli_query($connection, 
    "SELECT 
        COUNT(*) as total,
        SUM(biaya_sewa) as total_sewa,
        SUM(biaya_deposit) as total_deposit,
        SUM(total_bayar) as total_bayar
     FROM peminjaman 
     WHERE DATE(tanggal_pinjam) BETWEEN '$start_date' AND '$end_date'"));

$user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Laporan Peminjaman - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        :root{--primary:#2563eb;--primary-dark:#1e40af;--secondary:#3b82f6;}
        body{background:#f0f2f5;font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;}
        /* Sidebar styles are included from sidebar_admin.php */
        .content{margin-left:260px;padding:30px;}
        .stat-card{border-left:4px solid;transition:transform 0.3s;}
        .stat-card:hover{transform:translateY(-5px);}
    </style>
</head>
<body>

<?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

<div class="content">
    <h2 class="mb-4"><i class="fas fa-chart-bar me-2"></i>Laporan Peminjaman</h2>
    
    <!-- Filter -->
    <div class="card shadow-sm mb-4">
        <div class="card-body">
            <form method="GET" class="row g-3">
                <div class="col-md-3">
                    <label class="form-label">Dari Tanggal</label>
                    <input type="date" class="form-control" name="start_date" value="<?= $start_date ?>">
                </div>
                <div class="col-md-3">
                    <label class="form-label">Sampai Tanggal</label>
                    <input type="date" class="form-control" name="end_date" value="<?= $end_date ?>">
                </div>
                <div class="col-md-2">
                    <label class="form-label">Status</label>
                    <select class="form-select" name="status">
                        <option value="">Semua</option>
                        <option value="pending" <?= $status=='pending'?'selected':'' ?>>Pending</option>
                        <option value="approved" <?= $status=='approved'?'selected':'' ?>>Approved</option>
                        <option value="ongoing" <?= $status=='ongoing'?'selected':'' ?>>Ongoing</option>
                        <option value="returned" <?= $status=='returned'?'selected':'' ?>>Returned</option>
                    </select>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <button type="submit" class="btn btn-primary w-100"><i class="fas fa-filter"></i> Filter</button>
                </div>
                <div class="col-md-2">
                    <label class="form-label">&nbsp;</label>
                    <a href="export_peminjaman.php?start_date=<?= $start_date ?>&end_date=<?= $end_date ?>&status=<?= $status ?>" class="btn btn-success w-100">
                        <i class="fas fa-file-excel"></i> Export
                    </a>
                </div>
            </form>
        </div>
    </div>
    
    <!-- Stats -->
    <div class="row mb-4">
        <div class="col-md-3">
            <div class="card stat-card shadow-sm" style="border-left-color:#06b6d4;">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Peminjaman</h6>
                            <h3 class="mb-0"><?= number_format($stats['total']) ?></h3>
                        </div>
                        <div style="font-size:40px;opacity:0.3;"><i class="fas fa-clipboard-list"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card shadow-sm" style="border-left-color:#f59e0b;">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Sewa</h6>
                            <h3 class="mb-0"><?= formatRupiah($stats['total_sewa']) ?></h3>
                        </div>
                        <div style="font-size:40px;opacity:0.3;"><i class="fas fa-money-bill-wave"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card shadow-sm" style="border-left-color:#10b981;">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Deposit</h6>
                            <h3 class="mb-0"><?= formatRupiah($stats['total_deposit']) ?></h3>
                        </div>
                        <div style="font-size:40px;opacity:0.3;"><i class="fas fa-hand-holding-usd"></i></div>
                    </div>
                </div>
            </div>
        </div>
        <div class="col-md-3">
            <div class="card stat-card shadow-sm" style="border-left-color:#8b5cf6;">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="text-muted mb-1">Total Bayar</h6>
                            <h3 class="mb-0"><?= formatRupiah($stats['total_bayar']) ?></h3>
                        </div>
                        <div style="font-size:40px;opacity:0.3;"><i class="fas fa-dollar-sign"></i></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Table -->
    <div class="card shadow-sm">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Tanggal</th>
                            <th>Kode</th>
                            <th>Peminjam</th>
                            <th>Durasi</th>
                            <th>Biaya Sewa</th>
                            <th>Deposit</th>
                            <th>Total</th>
                            <th>Status</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php if($result && mysqli_num_rows($result)>0): 
                            while($row=mysqli_fetch_assoc($result)): ?>
                        <tr>
                            <td><?= date('d/m/Y',strtotime($row['tanggal_pinjam'])) ?></td>
                            <td><strong><?= $row['kode_peminjaman'] ?></strong></td>
                            <td><?= htmlspecialchars($row['nama_lengkap']) ?></td>
                            <td><?= $row['durasi_hari'] ?> hari</td>
                            <td><?= formatRupiah($row['biaya_sewa']) ?></td>
                            <td><?= formatRupiah($row['biaya_deposit']) ?></td>
                            <td><strong><?= formatRupiah($row['total_bayar']) ?></strong></td>
                            <td><span class="badge bg-<?= getStatusColor($row['status']) ?>"><?= ucfirst($row['status']) ?></span></td>
                        </tr>
                        <?php endwhile; else: ?>
                        <tr><td colspan="8" class="text-center py-4">Tidak ada data</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
