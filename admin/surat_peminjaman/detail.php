<?php
/**
 * ============================================================================
 * SURAT PEMINJAMAN - DETAIL & APPROVAL
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$user = getCurrentUser();

$surat_id = (int)($_GET['id'] ?? 0);
if (!$surat_id) {
    header('Location: index.php');
    exit();
}

// Get surat detail
$surat = getSuratPeminjamanDetail($surat_id);
if (!$surat) {
    header('Location: index.php');
    exit();
}

// Check access
$is_kepala_inventaris = ($user['jenis_pengguna'] === 'inventory_manager');
$is_pembuat = ($surat['kepala_departemen_id'] == $user['user_id']);
$is_admin = ($user['role'] === 'admin');
$can_access = $is_admin || $is_kepala_inventaris || $is_pembuat;

if (!$can_access) {
    header('Location: index.php');
    exit();
}

// Get items
$items = getSuratPeminjamanItems($surat_id);

// Get approval log
$logs = getApprovalLog($surat_id);

// Process actions
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $action = $_POST['action'] ?? '';
    
    if ($action === 'send' && $is_pembuat && $surat['status'] === 'draft') {
        $result = sendSuratPeminjaman($surat_id);
        if ($result['success']) {
            $success = $result['message'];
            $surat['status'] = 'dikirim';
            $surat['tanggal_pengiriman'] = date('Y-m-d H:i:s');
        } else {
            $error = $result['message'];
        }
    } elseif ($action === 'approve' && $is_kepala_inventaris && $surat['status'] === 'dikirim') {
        $catatan = mysqli_real_escape_string($connection, $_POST['catatan_approval'] ?? '');
        $result = approveSuratPeminjaman($surat_id, $catatan);
        if ($result['success']) {
            $success = $result['message'];
            $surat['status'] = 'disetujui';
            $surat['disetujui_oleh'] = $user['user_id'];
            $surat['approved_by_nama'] = $user['nama_lengkap'];
            $surat['tanggal_persetujuan'] = date('Y-m-d H:i:s');
            $surat['catatan_approval'] = $catatan;
        } else {
            $error = $result['message'];
        }
    } elseif ($action === 'reject' && $is_kepala_inventaris && $surat['status'] === 'dikirim') {
        $alasan = mysqli_real_escape_string($connection, $_POST['alasan_penolakan'] ?? '');
        $result = rejectSuratPeminjaman($surat_id, $alasan);
        if ($result['success']) {
            $success = $result['message'];
            $surat['status'] = 'ditolak';
            $surat['alasan_penolakan'] = $alasan;
        } else {
            $error = $result['message'];
        }
    } elseif ($action === 'cancel' && $is_pembuat && in_array($surat['status'], ['draft', 'dikirim'])) {
        $query = "UPDATE surat_peminjaman SET status = 'cancelled' WHERE surat_id = $surat_id";
        if (mysqli_query($connection, $query)) {
            addApprovalLog($surat_id, $user['user_id'], 'cancelled', 'Surat dibatalkan');
            $success = 'Surat berhasil dibatalkan';
            $surat['status'] = 'cancelled';
        } else {
            $error = 'Error: ' . mysqli_error($connection);
        }
    }
    
    // Refresh data
    $surat = getSuratPeminjamanDetail($surat_id);
    $logs = getApprovalLog($surat_id);
}

// Status badges
$status_badges = [
    'draft' => ['bg-secondary', 'Konsep', 'far fa-file-alt'],
    'dikirim' => ['bg-info', 'Dikirim (Menunggu Approval)', 'fas fa-paper-plane'],
    'disetujui' => ['bg-success', 'Disetujui', 'fas fa-check-circle'],
    'ditolak' => ['bg-danger', 'Ditolak', 'fas fa-times-circle'],
    'sedang_digunakan' => ['bg-warning', 'Sedang Digunakan', 'fas fa-cogs'],
    'selesai' => ['bg-primary', 'Selesai', 'fas fa-flag-checkered'],
    'cancelled' => ['bg-dark', 'Dibatalkan', 'fas fa-ban']
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Surat Peminjaman - Inventaris Kantor</title>
    <link href="../../assets/css/style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; font-size: 14px; }
        
        /* Sidebar styles are included from sidebar_admin.php */
        
        .main-content { margin-left: 260px; padding: 18px; min-height: 100vh; }

        /* Page Header */
        .page-header {
            background: white;
            border-radius: 7px;
            padding: 14px 16px;
            box-shadow: 0 1px 3px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: flex-start;
            margin-bottom: 14px;
        }
        .page-header h2 { font-size: 17px; font-weight: 700; margin: 0; color: #1f2937; }
        .page-header .breadcrumb { margin: 3px 0 0 0; }
        .page-header .breadcrumb-item { font-size: 11px; }

        /* Cards */
        .card {
            border: none;
            border-radius: 7px;
            box-shadow: 0 1px 2px rgba(0,0,0,0.08);
            transition: all 0.2s ease;
            margin-bottom: 14px;
        }
        .card:hover { box-shadow: 0 2px 6px rgba(0,0,0,0.10); }
        .card-header { border-radius: 7px 7px 0 0 !important; border: none; padding: 11px 14px; }
        .card-body { padding: 14px; }

        /* Info Boxes */
        .info-box {
            background: #f8fafc;
            padding: 10px 11px;
            border-radius: 5px;
            border-left: 3px solid #0d6efd;
            margin-bottom: 10px;
        }
        .info-box:last-child { margin-bottom: 0; }

        /* Table Styles */
        .table { margin-bottom: 0; font-size: 12px; }
        .table thead th { 
            background: #f8fafc; 
            border: none;
            font-weight: 600; 
            font-size: 11px;
            text-transform: uppercase;
            padding: 9px 11px;
            color: #6b7280;
        }
        .table tbody td { 
            padding: 11px;
            vertical-align: middle;
            border-color: #e5e7eb;
            font-size: 12px;
        }
        .table tbody tr { 
            transition: background 0.2s;
            border-bottom: 1px solid #e5e7eb;
        }
        .table tbody tr:hover { 
            background: #f8fafc;
        }

        /* Badges */
        .badge { 
            padding: 5px 10px; 
            font-weight: 500;
            border-radius: 5px;
            font-size: 11px;
        }

        /* Buttons */
        .btn { 
            border-radius: 5px;
            font-weight: 500;
            transition: all 0.2s;
            padding: 6px 11px;
            font-size: 12px;
        }
        .btn-sm { padding: 5px 9px; font-size: 11px; }
        .btn-primary { 
            background: linear-gradient(135deg, #3b82f6, #2563eb); 
            border: none;
        }
        .btn-primary:hover { 
            background: linear-gradient(135deg, #2563eb, #1d4ed8);
            transform: translateY(-1px);
            box-shadow: 0 2px 8px rgba(59, 130, 246, 0.3);
        }

        /* Alert Styles */
        .alert {
            border: none;
            border-radius: 5px;
            margin-bottom: 11px;
            padding: 9px 12px;
            font-size: 12px;
        }
        .alert-success { background: #d1fae5; border-left: 2px solid #10b981; color: #065f46; }
        .alert-danger { background: #fee2e2; border-left: 2px solid #ef4444; color: #7f1d1d; }

        /* Timeline */
        .timeline {
            position: relative;
            padding: 10px 0;
        }
        .timeline-item {
            margin-bottom: 14px;
            position: relative;
            padding-left: 30px;
            font-size: 12px;
        }
        .timeline-item::before {
            content: '';
            position: absolute;
            left: 7px;
            top: 1px;
            width: 9px;
            height: 9px;
            border-radius: 50%;
            background-color: #0d6efd;
            border: 2px solid white;
            box-shadow: 0 0 0 1.5px #0d6efd;
        }
        .timeline-item.completed::before {
            background-color: #198754;
            box-shadow: 0 0 0 1.5px #198754;
        }
        .timeline-item.pending::before {
            background-color: #ffc107;
            box-shadow: 0 0 0 1.5px #ffc107;
        }
        .timeline-item.rejected::before {
            background-color: #dc3545;
            box-shadow: 0 0 0 1.5px #dc3545;
        }
        .timeline-item:not(:last-child)::after {
            content: '';
            position: absolute;
            left: 11.5px;
            top: 11px;
            width: 1px;
            height: 18px;
            background-color: #dee2e6;
        }

        /* Utilities */
        .fw-600 { font-weight: 600; }
        .text-uppercase { letter-spacing: 0.3px; }
        
        h2 { font-size: 17px; }
        h3 { font-size: 15px; }
        h4 { font-size: 13px; }
        h5 { font-size: 12px; }
        h6 { font-size: 11px; }
        
        p { margin-bottom: 7px; }
        .mb-0 { margin-bottom: 0 !important; }
        .mb-1 { margin-bottom: 3px !important; }
        .mb-2 { margin-bottom: 6px !important; }
        .mb-3 { margin-bottom: 10px !important; }
        .mb-4 { margin-bottom: 14px !important; }

        /* Row Columns */
        .row { margin-right: -7px; margin-left: -7px; }
        .col-md-5, .col-md-6, .col-md-7, .col-12 { padding-right: 7px; padding-left: 7px; }

        .text-md-end { text-align: right; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>
            
            <main class="main-content">
                <!-- Page Header -->
                <div class="page-header">
                    <div>
                        <h2 class="mb-1">
                            <i class="fas fa-file-contract"></i> Detail Surat
                        </h2>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0 small">
                                <li class="breadcrumb-item"><a href="../../index.php" style="font-size: 11px;">Home</a></li>
                                <li class="breadcrumb-item"><a href="index.php" style="font-size: 11px;">Surat</a></li>
                                <li class="breadcrumb-item active" style="font-size: 11px;"><?php echo htmlspecialchars($surat['nomor_surat']); ?></li>
                            </ol>
                        </nav>
                    </div>
                    <div class="d-flex gap-2" style="gap: 6px !important;">
                        <a href="print.php?id=<?php echo $surat_id; ?>" class="btn btn-success btn-sm" target="_blank">
                            <i class="fas fa-print"></i> Cetak
                        </a>
                        <a href="index.php" class="btn btn-outline-secondary btn-sm">
                            <i class="fas fa-arrow-left"></i> Kembali
                        </a>
                    </div>
                </div>

                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle"></i> <?php echo htmlspecialchars($success); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <!-- Main Info Card -->
                <div class="card">
                    <div class="card-body">
                        <div class="row g-2">
                            <div class="col-12 col-md-6">
                                <div class="mb-3">
                                    <div class="text-muted small text-uppercase fw-600 mb-1" style="font-size: 10px;">No. Surat</div>
                                    <h5 class="mb-0" style="font-size: 14px;"><?php echo htmlspecialchars($surat['nomor_surat']); ?></h5>
                                </div>

                                <div class="mb-3">
                                    <div class="text-muted small text-uppercase fw-600 mb-1" style="font-size: 10px;">Kepala Departemen</div>
                                    <div>
                                        <h6 class="mb-1" style="font-size: 12px;"><?php echo htmlspecialchars($surat['kepala_nama']); ?></h6>
                                        <span class="badge bg-light text-dark" style="font-size: 10px;"><?php echo htmlspecialchars($surat['departemen']); ?></span>
                                    </div>
                                </div>

                                <div class="mb-0">
                                    <div class="text-muted small text-uppercase fw-600 mb-1" style="font-size: 10px;">Keperluan</div>
                                    <p class="mb-1" style="font-size: 12px;"><strong><?php echo htmlspecialchars($surat['keperluan']); ?></strong></p>
                                    <?php if ($surat['keterangan_peminjaman']): ?>
                                        <p class="text-muted small mb-0" style="font-size: 11px;"><?php echo htmlspecialchars($surat['keterangan_peminjaman']); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <div class="col-12 col-md-6">
                                <!-- Status Badge -->
                                <div class="mb-3">
                                    <span class="badge <?php echo $status_badges[$surat['status']][0]; ?>" style="font-size: 12px; padding: 7px 11px;">
                                        <i class="<?php echo $status_badges[$surat['status']][2]; ?>"></i>
                                        <?php echo $status_badges[$surat['status']][1]; ?>
                                    </span>
                                </div>

                                <!-- Period -->
                                <div class="info-box mb-2">
                                    <div class="text-muted small text-uppercase fw-600 mb-1" style="font-size: 10px;">Periode</div>
                                    <p class="mb-1" style="font-size: 11px;">
                                        <strong>
                                            <?php 
                                            $start = new DateTime($surat['tanggal_mulai_pinjam']);
                                            $end = new DateTime($surat['tanggal_selesai_pinjam']);
                                            echo $start->format('d M Y');
                                            if ($surat['jam_mulai_pinjam']) {
                                                echo ' ' . substr($surat['jam_mulai_pinjam'], 0, 5);
                                            }
                                            ?>
                                        </strong>
                                    </p>
                                    <p class="mb-1" style="font-size: 11px;">
                                        <strong>
                                            <?php 
                                            echo $end->format('d M Y');
                                            if ($surat['jam_selesai_pinjam']) {
                                                echo ' ' . substr($surat['jam_selesai_pinjam'], 0, 5);
                                            }
                                            ?>
                                        </strong>
                                    </p>
                                    <small class="text-muted" style="font-size: 10px;"><?php echo $surat['durasi_hari']; ?> hari</small>
                                </div>

                                <!-- Total Cost -->
                                <div class="info-box">
                                    <div class="text-muted small text-uppercase fw-600 mb-1" style="font-size: 10px;">Total Biaya</div>
                                    <p class="mb-0" style="font-size: 18px; font-weight: 700; color: #0d6efd;">
                                        <?php echo formatRupiah($surat['total_biaya']); ?>
                                    </p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Items Table -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0"><i class="fas fa-box"></i> Barang/Ruang (<?php echo count($items); ?> item)</h6>
                    </div>
                    <div class="table-responsive">
                        <table class="table table-hover mb-0">
                            <thead>
                                <tr>
                                    <th>Nama Barang</th>
                                    <th>Kategori</th>
                                    <th class="text-center">Jumlah</th>
                                    <th class="text-end">Harga/Hari</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($items as $item): ?>
                                    <tr>
                                        <td>
                                            <strong style="font-size: 12px;"><?php echo htmlspecialchars($item['nama_barang']); ?></strong>
                                            <br>
                                            <small class="text-muted"><?php echo htmlspecialchars($item['kode_barang']); ?></small>
                                        </td>
                                        <td>
                                            <span class="badge bg-light text-dark" style="font-size: 10px;">
                                                <?php echo htmlspecialchars($item['nama_kategori']); ?>
                                            </span>
                                        </td>
                                        <td class="text-center"><?php echo $item['jumlah']; ?> unit</td>
                                        <td class="text-end"><?php echo formatRupiah($item['harga_sewa_per_hari']); ?></td>
                                        <td class="text-end">
                                            <strong style="font-size: 12px;"><?php echo formatRupiah($item['subtotal_sewa'] + $item['subtotal_deposit']); ?></strong>
                                            <br>
                                            <small class="text-muted">
                                                Sewa: <?php echo formatRupiah($item['subtotal_sewa']); ?><br>
                                                Deposit: <?php echo formatRupiah($item['subtotal_deposit']); ?>
                                            </small>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>

                <!-- Approval Section -->
                <?php if ($is_kepala_inventaris && $surat['status'] === 'dikirim'): ?>
                    <div class="card" style="border-left: 3px solid #fbbf24 !important;">
                        <div class="card-header bg-warning bg-opacity-10 border-0">
                            <h6 class="mb-0 text-warning"><i class="fas fa-clipboard-check"></i> Persetujuan</h6>
                        </div>
                        <div class="card-body">
                            <form method="POST" id="form-approval">
                                <div class="mb-2">
                                    <label class="form-label fw-600" style="font-size: 12px;">Catatan</label>
                                    <textarea class="form-control" name="catatan_approval" rows="2" style="border-radius: 6px; font-size: 12px;"
                                        placeholder="Catatan jika ada..."></textarea>
                                </div>

                                <div class="d-flex gap-2">
                                    <button type="submit" name="action" value="approve" class="btn btn-success btn-sm">
                                        <i class="fas fa-check-circle"></i> Setujui
                                    </button>
                                    <button type="button" class="btn btn-outline-danger btn-sm" data-bs-toggle="modal" data-bs-target="#rejectModal">
                                        <i class="fas fa-times-circle"></i> Tolak
                                    </button>
                                </div>
                            </form>
                        </div>
                    </div>

                    <!-- Reject Modal -->
                    <div class="modal fade" id="rejectModal" tabindex="-1">
                        <div class="modal-dialog modal-sm">
                            <div class="modal-content border-0">
                                <div class="modal-header bg-danger text-white border-0">
                                    <h6 class="modal-title">Tolak Surat</h6>
                                    <button type="button" class="btn-close btn-close-white" data-bs-dismiss="modal"></button>
                                </div>
                                <form method="POST">
                                    <div class="modal-body" style="font-size: 12px;">
                                        <textarea class="form-control" name="alasan_penolakan" rows="2" required
                                            placeholder="Alasan penolakan..." style="font-size: 12px;"></textarea>
                                    </div>
                                    <div class="modal-footer" style="gap: 8px;">
                                        <button type="button" class="btn btn-secondary btn-sm" data-bs-dismiss="modal">Batal</button>
                                        <button type="submit" name="action" value="reject" class="btn btn-danger btn-sm">
                                            Tolak
                                        </button>
                                    </div>
                                </form>
                            </div>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Action Buttons -->
                <?php if ($is_pembuat && in_array($surat['status'], ['draft', 'dikirim'])): ?>
                    <div class="card" style="border-left: 3px solid #06b6d4 !important;">
                        <div class="card-header bg-info bg-opacity-10 border-0">
                            <h6 class="mb-0 text-info"><i class="fas fa-cog"></i> Aksi</h6>
                        </div>
                        <div class="card-body">
                            <?php if ($surat['status'] === 'draft'): ?>
                                <p class="text-muted mb-2" style="font-size: 12px;">Surat masih dalam konsep.</p>
                                <form method="POST" class="d-inline">
                                    <button type="submit" name="action" value="send" class="btn btn-primary btn-sm">
                                        <i class="fas fa-paper-plane"></i> Kirim
                                    </button>
                                </form>
                            <?php elseif ($surat['status'] === 'dikirim'): ?>
                                <p class="text-muted mb-2" style="font-size: 12px;">Menunggu approval dari Kepala Inventaris.</p>
                            <?php endif; ?>
                            
                            <form method="POST" class="d-inline">
                                <button type="submit" name="action" value="cancel" class="btn btn-outline-danger btn-sm"
                                    onclick="return confirm('Batalkan surat?')">
                                    <i class="fas fa-ban"></i> Batalkan
                                </button>
                            </form>
                        </div>
                    </div>
                <?php endif; ?>

                <!-- Timeline / Approval Log -->
                <div class="card">
                    <div class="card-header bg-primary text-white">
                        <h6 class="mb-0"><i class="fas fa-history"></i> Riwayat</h6>
                    </div>
                    <div class="card-body">
                        <div class="timeline">
                            <?php foreach ($logs as $log): ?>
                                <div class="timeline-item <?php 
                                    if ($log['action'] === 'approved') echo 'completed';
                                    elseif ($log['action'] === 'rejected') echo 'rejected';
                                    elseif ($log['action'] === 'sent') echo 'pending';
                                ?>">
                                    <strong><?php echo htmlspecialchars($log['nama_lengkap'] ?? 'System'); ?></strong>
                                    <p class="mb-1">
                                        <?php 
                                        $action_text = [
                                            'created' => 'Membuat surat',
                                            'sent' => 'Mengirim surat ke Kepala Inventaris',
                                            'approved' => 'Menyetujui surat',
                                            'rejected' => 'Menolak surat',
                                            'cancelled' => 'Membatalkan surat'
                                        ];
                                        echo $action_text[$log['action']] ?? ucfirst($log['action']);
                                        ?>
                                    </p>
                                    <?php if ($log['keterangan']): ?>
                                        <p class="text-muted mb-1">
                                            <i class="fas fa-quote-left"></i> <?php echo htmlspecialchars($log['keterangan']); ?>
                                        </p>
                                    <?php endif; ?>
                                    <small class="text-muted">
                                        <?php echo date('d M Y H:i', strtotime($log['created_at'])); ?>
                                    </small>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
