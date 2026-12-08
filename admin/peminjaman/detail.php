<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

$id = (int)$_GET['id'];
$peminjaman = mysqli_fetch_assoc(mysqli_query($connection, "SELECT p.*, u.nama_lengkap, u.email, u.no_telepon, u.departemen, admin.nama_lengkap as admin_nama FROM peminjaman p LEFT JOIN users u ON p.user_id=u.user_id LEFT JOIN users admin ON p.approved_by=admin.user_id WHERE p.peminjaman_id=$id"));
if(!$peminjaman) die('Peminjaman tidak ditemukan');
$details = mysqli_query($connection, "SELECT pd.*, b.nama_barang FROM peminjaman_detail pd LEFT JOIN barang b ON pd.barang_id=b.barang_id WHERE pd.peminjaman_id=$id");

$user = getCurrentUser();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Detail Peminjaman - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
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
            font-size: 14px;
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
        
        .content {
            max-width: 1200px;
            margin: 40px auto;
            padding: 0 20px;
            position: relative;
            z-index: 1;
        }
        
        .page-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 25px 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .page-header h2 {
            font-size: 1.75rem;
            font-weight: 700;
        }
        
        .page-header p {
            font-size: 0.9rem;
        }
        
        .card-modern {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
            margin-bottom: 20px;
            overflow: hidden;
        }
        
        .card-header-modern {
            padding: 18px 25px;
            font-weight: 600;
            font-size: 0.95rem;
            border-bottom: 2px solid #f1f5f9;
        }
        
        .card-header-modern h6 {
            font-size: 0.95rem;
            margin: 0;
        }
        
        .card-body-modern {
            padding: 25px;
        }
        
        .info-row {
            display: flex;
            padding: 12px 0;
            border-bottom: 1px solid #f1f5f9;
            font-size: 0.9rem;
        }
        
        .info-row:last-child {
            border-bottom: none;
        }
        
        .info-label {
            width: 40%;
            color: #64748b;
            font-weight: 500;
            font-size: 0.875rem;
        }
        
        .info-value {
            width: 60%;
            font-weight: 600;
            color: var(--dark);
            font-size: 0.9rem;
        }
        
        .badge {
            padding: 6px 12px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.8rem;
            letter-spacing: 0.3px;
        }
        
        .badge-lg {
            padding: 10px 20px;
            font-size: 0.95rem;
        }
        
        .table-modern {
            margin: 0;
        }
        
        .table-modern thead th {
            background: #f8fafc;
            color: var(--dark);
            font-weight: 600;
            border: none;
            padding: 12px;
            font-size: 0.8rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .table-modern tbody tr {
            border-bottom: 1px solid #f1f5f9;
        }
        
        .table-modern tbody td {
            padding: 14px 12px;
            vertical-align: middle;
            border: none;
            font-size: 0.875rem;
        }
        
        .summary-card {
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            color: white;
            border-radius: 20px;
            padding: 25px;
            box-shadow: 0 8px 25px rgba(37, 99, 235, 0.3);
        }
        
        .summary-card h5 {
            font-size: 1.1rem;
            font-weight: 600;
        }
        
        .summary-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            font-size: 0.9rem;
        }
        
        .summary-row strong {
            font-size: 0.95rem;
        }
        
        .summary-row.large {
            font-size: 1rem;
        }
        
        .summary-row.large strong {
            font-size: 1.15rem;
        }
        
        .summary-divider {
            border: none;
            border-top: 2px solid rgba(255, 255, 255, 0.3);
            margin: 15px 0;
        }
        
        .btn {
            border-radius: 12px;
            font-weight: 500;
            padding: 10px 20px;
            transition: all 0.3s;
            border: none;
            font-size: 0.9rem;
        }
        
        .btn-secondary {
            background: #64748b;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #475569;
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(100, 116, 139, 0.3);
            color: white;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #059669, #047857);
            color: white;
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.3);
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(5, 150, 105, 0.4);
            color: white;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.3);
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(220, 38, 38, 0.4);
            color: white;
        }
        
        .status-badge-wrapper {
            display: inline-block;
            animation: fadeInDown 0.5s;
        }
        
        @keyframes fadeInDown {
            from {
                opacity: 0;
                transform: translateY(-20px);
            }
            to {
                opacity: 1;
                transform: translateY(0);
            }
        }
        
        .user-avatar {
            width: 60px;
            height: 60px;
            background: linear-gradient(135deg, var(--primary), var(--secondary));
            border-radius: 50%;
            display: flex;
            align-items: center;
            justify-content: center;
            color: white;
            font-size: 24px;
            font-weight: 700;
            margin-bottom: 15px;
        }
        
        .user-name {
            font-size: 1.15rem;
            font-weight: 600;
        }
        
        .kode-peminjaman {
            font-size: 1.8rem;
            font-weight: 700;
        }
        
        small {
            font-size: 0.8rem;
        }
        
        @media (max-width: 768px) {
            .content {
                padding: 20px 15px;
            }
            
            .info-row {
                flex-direction: column;
            }
            
            .info-label, .info-value {
                width: 100%;
            }
            
            .info-label {
                margin-bottom: 5px;
            }
            
            .kode-peminjaman {
                font-size: 1.5rem;
            }
            
            .page-header h2 {
                font-size: 1.5rem;
            }
        }
    </style>
</head>
<body>

<div class="content">
    <!-- Header -->
    <div class="page-header">
        <div class="d-flex justify-content-between align-items-center">
            <div>
                <h2 class="mb-1"><i class="fas fa-file-alt me-2" style="color: var(--primary);"></i>Detail Peminjaman</h2>
                <p class="text-muted mb-0">Informasi lengkap peminjaman barang</p>
            </div>
            <a href="index.php" class="btn btn-secondary">
                <i class="fas fa-arrow-left me-2"></i>Kembali
            </a>
        </div>
    </div>
    
    <div class="row">
        <!-- Left Column -->
        <div class="col-lg-8">
            <!-- Kode Peminjaman & Status -->
            <div class="card-modern">
                <div class="card-body-modern">
                    <div class="row align-items-center">
                        <div class="col-md-6">
                            <small class="text-muted text-uppercase" style="font-size: 0.7rem; letter-spacing: 0.5px;">Kode Peminjaman</small>
                            <h3 class="mt-2 mb-0 kode-peminjaman" style="color: var(--primary);">
                                <?= $peminjaman['kode_peminjaman'] ?>
                            </h3>
                        </div>
                        <div class="col-md-6 text-md-end mt-3 mt-md-0">
                            <div class="status-badge-wrapper">
                                <span class="badge badge-lg bg-<?= getStatusColor($peminjaman['status']) ?>">
                                    <?= ucfirst($peminjaman['status']) ?>
                                </span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
            
            <!-- Informasi Peminjam -->
            <div class="card-modern">
                <div class="card-header-modern" style="background: linear-gradient(135deg, #0891b2, #0e7490); color: white;">
                    <h6><i class="fas fa-user me-2"></i>Informasi Peminjam</h6>
                </div>
                <div class="card-body-modern">
                    <div class="text-center mb-4">
                        <div class="user-avatar mx-auto">
                            <?= strtoupper(substr($peminjaman['nama_lengkap'], 0, 1)) ?>
                        </div>
                        <h5 class="mb-1 user-name"><?= htmlspecialchars($peminjaman['nama_lengkap']) ?></h5>
                        <p class="text-muted mb-0" style="font-size: 0.875rem;"><?= htmlspecialchars($peminjaman['departemen'] ?? '-') ?></p>
                    </div>
                    
                    <div class="info-row">
                        <div class="info-label"><i class="fas fa-envelope me-2"></i>Email</div>
                        <div class="info-value"><?= htmlspecialchars($peminjaman['email']) ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label"><i class="fas fa-phone me-2"></i>No. Telepon</div>
                        <div class="info-value"><?= htmlspecialchars($peminjaman['no_telepon']) ?></div>
                    </div>
                </div>
            </div>
            
            <!-- Barang yang Dipinjam -->
            <div class="card-modern">
                <div class="card-header-modern" style="background: linear-gradient(135deg, #059669, #047857); color: white;">
                    <h6><i class="fas fa-boxes me-2"></i>Barang yang Dipinjam</h6>
                </div>
                <div class="card-body-modern p-0">
                    <div class="table-responsive">
                        <table class="table table-modern mb-0">
                            <thead>
                                <tr>
                                    <th>Nama Barang</th>
                                    <th class="text-center">Qty</th>
                                    <th class="text-end">Harga/hari</th>
                                    <th class="text-end">Deposit</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php 
                                $details_data = [];
                                while($d = mysqli_fetch_assoc($details)) {
                                    $details_data[] = $d;
                                }
                                foreach($details_data as $d): 
                                ?>
                                <tr>
                                    <td>
                                        <strong style="font-size: 0.9rem;"><?= htmlspecialchars($d['nama_barang']) ?></strong>
                                    </td>
                                    <td class="text-center">
                                        <span class="badge bg-info"><?= $d['jumlah'] ?></span>
                                    </td>
                                    <td class="text-end"><?= formatRupiah($d['harga_sewa_per_hari']) ?></td>
                                    <td class="text-end"><?= formatRupiah($d['deposit_per_item']) ?></td>
                                    <td class="text-end">
                                        <strong style="color: var(--success); font-size: 0.9rem;">
                                            <?= formatRupiah($d['subtotal_sewa'] + $d['subtotal_deposit']) ?>
                                        </strong>
                                    </td>
                                </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
            
            <!-- Detail Waktu -->
            <div class="card-modern">
                <div class="card-header-modern" style="background: linear-gradient(135deg, #f59e0b, #d97706); color: white;">
                    <h6><i class="fas fa-clock me-2"></i>Detail Waktu & Keperluan</h6>
                </div>
                <div class="card-body-modern">
                    <div class="info-row">
                        <div class="info-label"><i class="fas fa-calendar-check me-2"></i>Tanggal Pinjam</div>
                        <div class="info-value"><?= date('d/m/Y H:i', strtotime($peminjaman['tanggal_pinjam'].' '.$peminjaman['jam_pinjam'])) ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label"><i class="fas fa-calendar-times me-2"></i>Tanggal Kembali</div>
                        <div class="info-value"><?= date('d/m/Y H:i', strtotime($peminjaman['tanggal_kembali_rencana'].' '.$peminjaman['jam_kembali_rencana'])) ?></div>
                    </div>
                    <div class="info-row">
                        <div class="info-label"><i class="fas fa-hourglass-half me-2"></i>Durasi</div>
                        <div class="info-value">
                            <span class="badge bg-info"><?= $peminjaman['durasi_hari'] ?> hari</span>
                        </div>
                    </div>
                    <div class="info-row">
                        <div class="info-label"><i class="fas fa-file-alt me-2"></i>Keperluan</div>
                        <div class="info-value"><?= nl2br(htmlspecialchars($peminjaman['keperluan'])) ?></div>
                    </div>
                    
                    <?php if($peminjaman['approved_by']): ?>
                    <hr class="my-3">
                    <div class="info-row">
                        <div class="info-label"><i class="fas fa-user-check me-2"></i>Disetujui oleh</div>
                        <div class="info-value">
                            <?= htmlspecialchars($peminjaman['admin_nama']) ?>
                            <br><small class="text-muted"><?= date('d/m/Y H:i', strtotime($peminjaman['approved_at'])) ?></small>
                        </div>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
        
        <!-- Right Column -->
        <div class="col-lg-4">
            <!-- Summary Card -->
            <div class="summary-card mb-4">
                <h5 class="mb-3"><i class="fas fa-calculator me-2"></i>Ringkasan Biaya</h5>
                <hr class="summary-divider">
                
                <div class="summary-row">
                    <span>Biaya Sewa</span>
                    <strong><?= formatRupiah($peminjaman['biaya_sewa']) ?></strong>
                </div>
                <div class="summary-row">
                    <span>Biaya Deposit</span>
                    <strong><?= formatRupiah($peminjaman['biaya_deposit']) ?></strong>
                </div>
                
                <hr class="summary-divider" style="border-top-width: 3px;">
                
                <div class="summary-row large">
                    <strong>TOTAL BAYAR</strong>
                    <strong><?= formatRupiah($peminjaman['total_bayar']) ?></strong>
                </div>
                
                <hr class="summary-divider">
                
                <div class="mt-3">
                    <strong style="font-size: 0.85rem;">Status Pembayaran:</strong>
                    <div class="mt-2">
                        <span class="badge bg-light text-dark w-100 py-2" style="font-size: 0.85rem;">
                            <?= str_replace('_', ' ', ucwords($peminjaman['status_pembayaran'])) ?>
                        </span>
                    </div>
                </div>
            </div>
            
            <!-- Action Buttons for Pending -->
            <?php if($peminjaman['status'] == 'pending'): ?>
            <div class="card-modern">
                <div class="card-header-modern" style="background: var(--dark); color: white;">
                    <h6><i class="fas fa-tasks me-2"></i>Aksi Admin</h6>
                </div>
                <div class="card-body-modern">
                    <a href="approve.php?id=<?= $id ?>" 
                       class="btn btn-success w-100 mb-3" 
                       onclick="return confirm('Setujui peminjaman ini?')">
                        <i class="fas fa-check-circle me-2"></i>Approve Peminjaman
                    </a>
                    <a href="reject.php?id=<?= $id ?>" 
                       class="btn btn-danger w-100" 
                       onclick="return confirm('Tolak peminjaman ini?')">
                        <i class="fas fa-times-circle me-2"></i>Reject Peminjaman
                    </a>
                </div>
            </div>
            <?php endif; ?>
            
            <!-- Additional Info -->
            <div class="card-modern">
                <div class="card-body-modern">
                    <small class="text-muted d-block mb-2">
                        <i class="fas fa-info-circle me-2"></i>Informasi Tambahan
                    </small>
                    <div class="d-flex justify-content-between mb-2">
                        <small class="text-muted">Dibuat pada:</small>
                        <small><strong><?= date('d/m/Y H:i', strtotime($peminjaman['created_at'])) ?></strong></small>
                    </div>
                    <?php if($peminjaman['updated_at']): ?>
                    <div class="d-flex justify-content-between">
                        <small class="text-muted">Update terakhir:</small>
                        <small><strong><?= date('d/m/Y H:i', strtotime($peminjaman['updated_at'])) ?></strong></small>
                    </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Add entrance animations
document.addEventListener('DOMContentLoaded', function() {
    const cards = document.querySelectorAll('.card-modern, .summary-card');
    cards.forEach((card, index) => {
        card.style.opacity = '0';
        card.style.transform = 'translateY(20px)';
        setTimeout(() => {
            card.style.transition = 'all 0.5s cubic-bezier(0.175, 0.885, 0.32, 1.275)';
            card.style.opacity = '1';
            card.style.transform = 'translateY(0)';
        }, index * 80);
    });
});
</script>
</body>
</html>