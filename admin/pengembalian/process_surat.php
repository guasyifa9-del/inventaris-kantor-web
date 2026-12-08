<?php
/**
 * ============================================================================
 * ADMIN - PROSES PENGEMBALIAN SURAT PEMINJAMAN DENGAN DENDA/KERUSAKAN
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$admin = getCurrentUser();
$user = $admin;

$surat_id = isset($_GET['surat_id']) ? (int)$_GET['surat_id'] : 0;

if ($surat_id <= 0) {
    setFlashMessage('error', 'Surat ID tidak valid!');
    header('Location: index.php?tab=permintaan');
    exit;
}

// Get surat peminjaman data
$surat_query = "
    SELECT sp.*, 
           u.nama_lengkap, u.email, u.departemen as user_departemen,
           k.nama_karyawan
    FROM surat_peminjaman sp
    LEFT JOIN users u ON sp.kepala_departemen_id = u.user_id
    LEFT JOIN karyawan k ON sp.karyawan_id = k.karyawan_id
    WHERE sp.surat_id = ? 
    AND sp.status = 'menunggu_konfirmasi_kembali'
";

$stmt = mysqli_prepare($connection, $surat_query);
mysqli_stmt_bind_param($stmt, "i", $surat_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$surat = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$surat) {
    setFlashMessage('error', 'Surat peminjaman tidak valid atau status bukan menunggu konfirmasi kembali!');
    header('Location: index.php?tab=permintaan');
    exit;
}

// Get surat details
$details_query = "
    SELECT spd.*, b.nama_barang, b.kode_barang
    FROM surat_peminjaman_detail spd
    LEFT JOIN barang b ON spd.barang_id = b.barang_id
    WHERE spd.surat_id = ?
";
$stmt = mysqli_prepare($connection, $details_query);
mysqli_stmt_bind_param($stmt, "i", $surat_id);
mysqli_stmt_execute($stmt);
$details = mysqli_stmt_get_result($stmt);
mysqli_stmt_close($stmt);

// Calculate late days if any
$tanggal_kembali_rencana = strtotime($surat['tanggal_selesai_pinjam'] . ' ' . ($surat['jam_selesai_pinjam'] ?? '17:00'));
$now = time();
$hari_terlambat = 0;
$denda_keterlambatan = 0;

if ($now > $tanggal_kembali_rencana) {
    $diff = $now - $tanggal_kembali_rencana;
    $hari_terlambat = ceil($diff / (60 * 60 * 24));
    // Denda per hari bisa disesuaikan
    $denda_per_hari = 10000;
    $denda_keterlambatan = $hari_terlambat * $denda_per_hari;
}

// Process form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tanggal_kembali = $_POST['tanggal_kembali'];
    $jam_kembali = $_POST['jam_kembali'];
    $kondisi_umum = $_POST['kondisi_barang'];
    $biaya_kerusakan = (float)($_POST['biaya_kerusakan'] ?? 0);
    $biaya_kehilangan = (float)($_POST['biaya_kehilangan'] ?? 0);
    $catatan_admin = trim($_POST['catatan'] ?? '');
    
    $total_biaya_kerusakan = $biaya_kerusakan + $biaya_kehilangan;
    $total_denda = $denda_keterlambatan + $total_biaya_kerusakan;
    
    mysqli_begin_transaction($connection);
    
    try {
        if ($total_denda > 0) {
            // ADA DENDA - BUTUH PEMBAYARAN
            // Update surat status to pending_payment
            $update_surat = "
                UPDATE surat_peminjaman 
                SET status = 'pending_payment',
                    tanggal_kembali_aktual = ?,
                    kondisi_pengembalian = ?,
                    catatan_pengembalian = ?,
                    denda_keterlambatan = ?,
                    biaya_kerusakan = ?,
                    total_denda = ?
                WHERE surat_id = ?
            ";
            
            $stmt = mysqli_prepare($connection, $update_surat);
            mysqli_stmt_bind_param($stmt, "sssdddi", 
                $tanggal_kembali, 
                $kondisi_umum,
                $catatan_admin,
                $denda_keterlambatan,
                $total_biaya_kerusakan,
                $total_denda,
                $surat_id
            );
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Gagal update surat: " . mysqli_error($connection));
            }
            mysqli_stmt_close($stmt);
            
            mysqli_commit($connection);
            
            logActivity('PROSES_PENGEMBALIAN_SURAT', "Proses pengembalian surat {$surat['nomor_surat']} dengan denda " . formatRupiah($total_denda));
            setFlashMessage('success', 
                'Pengembalian diproses! Total denda: ' . formatRupiah($total_denda) . 
                '. User diminta untuk melakukan pembayaran.');
            
            header('Location: index.php?tab=pembayaran');
            exit;
            
        } else {
            // TIDAK ADA DENDA - LANGSUNG SELESAI
            // Update surat status to selesai
            $update_surat = "
                UPDATE surat_peminjaman 
                SET status = 'selesai',
                    tanggal_kembali_aktual = ?,
                    kondisi_pengembalian = ?,
                    catatan_pengembalian = ?
                WHERE surat_id = ?
            ";
            
            $stmt = mysqli_prepare($connection, $update_surat);
            mysqli_stmt_bind_param($stmt, "sssi", 
                $tanggal_kembali, 
                $kondisi_umum,
                $catatan_admin,
                $surat_id
            );
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Gagal update surat: " . mysqli_error($connection));
            }
            mysqli_stmt_close($stmt);
            
            // Restore stock barang
            mysqli_data_seek($details, 0);
            while ($detail = mysqli_fetch_assoc($details)) {
                $update_stock = "
                    UPDATE barang 
                    SET jumlah_tersedia = jumlah_tersedia + ?
                    WHERE barang_id = ?
                ";
                $stmt = mysqli_prepare($connection, $update_stock);
                mysqli_stmt_bind_param($stmt, "ii", $detail['jumlah'], $detail['barang_id']);
                mysqli_stmt_execute($stmt);
                mysqli_stmt_close($stmt);
            }
            
            mysqli_commit($connection);
            
            logActivity('SELESAI_PENGEMBALIAN_SURAT', "Pengembalian surat {$surat['nomor_surat']} selesai tanpa denda");
            setFlashMessage('success', 'Pengembalian berhasil diproses! Tidak ada denda. Stok barang dikembalikan.');
            header('Location: index.php?tab=riwayat');
            exit;
        }
        
    } catch (Exception $e) {
        mysqli_rollback($connection);
        setFlashMessage('error', 'Error: ' . $e->getMessage());
        header('Location: index.php?tab=permintaan');
        exit;
    }
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Proses Pengembalian Surat - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@400;500;600;700&display=swap');
        
        body {
            font-family: 'Poppins', sans-serif;
            background: linear-gradient(135deg, #e0f2fe 0%, #dbeafe 50%, #e0e7ff 100%);
            min-height: 100vh;
        }
        
        .content {
            margin-left: 260px;
            padding: 40px;
        }
        
        .card {
            border: none;
            border-radius: 15px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            margin-bottom: 25px;
        }
        
        .card-header {
            background: linear-gradient(135deg, #0891b2, #0e7490);
            color: white;
            border-radius: 15px 15px 0 0 !important;
            padding: 20px 25px;
            border: none;
        }
        
        .info-box {
            background: #f0f9ff;
            border-left: 4px solid #3b82f6;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .danger-box {
            background: #fee2e2;
            border-left: 4px solid #ef4444;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .warning-box {
            background: #fef3c7;
            border-left: 4px solid #f59e0b;
            padding: 15px;
            border-radius: 8px;
            margin-bottom: 20px;
        }
        
        .calculation-card {
            background: linear-gradient(135deg, #f9fafb, #f3f4f6);
            border: 2px solid #e5e7eb;
            border-radius: 12px;
            padding: 20px;
        }
        
        .calc-row {
            display: flex;
            justify-content: space-between;
            padding: 10px 0;
            border-bottom: 1px solid #e5e7eb;
        }
        
        .calc-row:last-child {
            border-bottom: none;
            padding-top: 15px;
            margin-top: 10px;
            border-top: 2px solid #3b82f6;
        }
        
        .calc-total {
            font-size: 1.5rem;
            font-weight: 800;
            color: #1e40af;
        }
        
        .kondisi-group .form-check {
            background: white;
            border: 2px solid #e5e7eb;
            padding: 15px;
            border-radius: 10px;
            margin-bottom: 10px;
            transition: all 0.3s;
        }
        
        .kondisi-group .form-check:hover {
            border-color: #3b82f6;
            background: #f0f9ff;
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

<!-- Content -->
<div class="content">
    <div class="d-flex justify-content-between align-items-center mb-4">
        <h2><i class="fas fa-file-contract text-info me-2"></i>Proses Pengembalian Surat Peminjaman</h2>
        <a href="index.php?tab=permintaan" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-2"></i>Kembali
        </a>
    </div>

    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>

    <div class="row">
        <!-- Info Surat -->
        <div class="col-lg-5">
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-info-circle me-2"></i>Informasi Surat Peminjaman</h5>
                </div>
                <div class="card-body">
                    <table class="table table-borderless">
                        <tr>
                            <td><strong>Nomor Surat:</strong></td>
                            <td><?= htmlspecialchars($surat['nomor_surat']) ?></td>
                        </tr>
                        <tr>
                            <td><strong>Peminjam:</strong></td>
                            <td><?= htmlspecialchars($surat['nama_lengkap']) ?></td>
                        </tr>
                        <tr>
                            <td><strong>Departemen:</strong></td>
                            <td><?= $surat['departemen'] ?></td>
                        </tr>
                        <tr>
                            <td><strong>Keperluan:</strong></td>
                            <td><?= htmlspecialchars($surat['keperluan']) ?></td>
                        </tr>
                        <tr>
                            <td><strong>Target Kembali:</strong></td>
                            <td><?= date('d/m/Y', strtotime($surat['tanggal_selesai_pinjam'])) ?></td>
                        </tr>
                    </table>

                    <?php if ($hari_terlambat > 0): ?>
                    <div class="danger-box">
                        <h6 class="text-danger mb-2">
                            <i class="fas fa-exclamation-triangle me-2"></i>Keterlambatan Terdeteksi
                        </h6>
                        <p class="mb-1">Terlambat: <strong><?= $hari_terlambat ?> hari</strong></p>
                        <p class="mb-0">Denda: <strong><?= formatRupiah($denda_keterlambatan) ?></strong></p>
                    </div>
                    <?php else: ?>
                    <div class="info-box">
                        <i class="fas fa-check-circle text-success me-2"></i>
                        <strong>Tidak ada denda keterlambatan</strong>
                    </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Barang Details -->
            <div class="card">
                <div class="card-header">
                    <h5><i class="fas fa-box me-2"></i>Barang yang Dikembalikan</h5>
                </div>
                <div class="card-body">
                    <?php 
                    mysqli_data_seek($details, 0); 
                    while ($item = mysqli_fetch_assoc($details)): 
                    ?>
                    <div class="d-flex align-items-center mb-3 p-2 bg-light rounded">
                        <div>
                            <h6 class="mb-1"><?= htmlspecialchars($item['nama_barang']) ?></h6>
                            <small class="text-muted">Kode: <?= $item['kode_barang'] ?> | Qty: <?= $item['jumlah'] ?></small>
                        </div>
                    </div>
                    <?php endwhile; ?>
                </div>
            </div>
        </div>

        <!-- Form Inspeksi -->
        <div class="col-lg-7">
            <div class="card">
                <div class="card-header" style="background: linear-gradient(135deg, #059669, #047857);">
                    <h5><i class="fas fa-clipboard-check me-2"></i>Form Inspeksi & Pengembalian</h5>
                </div>
                <div class="card-body">
                    <form method="POST" id="returnForm">
                        <!-- Tanggal & Jam -->
                        <div class="row mb-3">
                            <div class="col-md-6">
                                <label class="form-label">Tanggal Kembali <span class="text-danger">*</span></label>
                                <input type="date" class="form-control" name="tanggal_kembali" 
                                       value="<?= date('Y-m-d') ?>" required>
                            </div>
                            <div class="col-md-6">
                                <label class="form-label">Jam Kembali <span class="text-danger">*</span></label>
                                <input type="time" class="form-control" name="jam_kembali" 
                                       value="<?= date('H:i') ?>" required>
                            </div>
                        </div>

                        <!-- Kondisi Barang -->
                        <div class="mb-3">
                            <label class="form-label">Kondisi Barang <span class="text-danger">*</span></label>
                            <div class="kondisi-group">
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="kondisi_barang" 
                                           id="kondisi_baik" value="Baik" required>
                                    <label class="form-check-label" for="kondisi_baik">
                                        <i class="fas fa-check-circle text-success me-2"></i>Baik (Tidak ada kerusakan)
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="kondisi_barang" 
                                           id="kondisi_rusak" value="Rusak Ringan">
                                    <label class="form-check-label" for="kondisi_rusak">
                                        <i class="fas fa-exclamation-triangle text-warning me-2"></i>Rusak Ringan
                                    </label>
                                </div>
                                <div class="form-check">
                                    <input class="form-check-input" type="radio" name="kondisi_barang" 
                                           id="kondisi_hilang" value="Hilang">
                                    <label class="form-check-label" for="kondisi_hilang">
                                        <i class="fas fa-times-circle text-danger me-2"></i>Hilang/Rusak Berat
                                    </label>
                                </div>
                            </div>
                        </div>

                        <!-- Biaya Kerusakan -->
                        <div class="mb-3" id="biayaKerusakanDiv" style="display: none;">
                            <label class="form-label">Biaya Perbaikan Kerusakan</label>
                            <div class="input-group">
                                <span class="input-group-text">Rp</span>
                                <input type="number" class="form-control" name="biaya_kerusakan" 
                                       id="biayaKerusakan" value="0" min="0" step="1000">
                            </div>
                        </div>

                        <!-- Biaya Kehilangan -->
                        <div class="mb-3" id="biayaKehilanganDiv" style="display: none;">
                            <label class="form-label">Biaya Penggantian Barang Hilang</label>
                            <div class="input-group">
                                <span class="input-group-text">Rp</span>
                                <input type="number" class="form-control" name="biaya_kehilangan" 
                                       id="biayaKehilangan" value="0" min="0" step="1000">
                            </div>
                        </div>

                        <!-- Catatan -->
                        <div class="mb-3">
                            <label class="form-label">Catatan Inspeksi</label>
                            <textarea class="form-control" name="catatan" rows="3" 
                                      placeholder="Jelaskan kondisi barang, kerusakan yang ditemukan, dll..."></textarea>
                        </div>

                        <!-- Calculation -->
                        <div class="calculation-card">
                            <h6><i class="fas fa-calculator me-2"></i>Perhitungan Total Denda</h6>
                            <div class="calc-row">
                                <span>Denda Keterlambatan</span>
                                <span id="displayDendaTelat"><?= formatRupiah($denda_keterlambatan) ?></span>
                            </div>
                            <div class="calc-row">
                                <span>Biaya Kerusakan</span>
                                <span id="displayKerusakan">Rp 0</span>
                            </div>
                            <div class="calc-row">
                                <span>Biaya Kehilangan</span>
                                <span id="displayKehilangan">Rp 0</span>
                            </div>
                            <div class="calc-row">
                                <span><strong>TOTAL TAGIHAN</strong></span>
                                <span class="calc-total" id="displayTotal"><?= formatRupiah($denda_keterlambatan) ?></span>
                            </div>
                        </div>

                        <div class="warning-box mt-3">
                            <i class="fas fa-info-circle me-2"></i>
                            <strong>Catatan:</strong> Jika total tagihan = 0, barang akan langsung dikembalikan ke stok.
                        </div>

                        <!-- Buttons -->
                        <div class="d-flex gap-3 justify-content-end mt-4">
                            <a href="index.php?tab=permintaan" class="btn btn-secondary">
                                <i class="fas fa-times me-2"></i>Batal
                            </a>
                            <button type="submit" class="btn btn-success btn-lg">
                                <i class="fas fa-check me-2"></i>Proses Pengembalian
                            </button>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Show/hide biaya fields based on kondisi
document.querySelectorAll('input[name="kondisi_barang"]').forEach(radio => {
    radio.addEventListener('change', function() {
        const kerusakanDiv = document.getElementById('biayaKerusakanDiv');
        const kehilanganDiv = document.getElementById('biayaKehilanganDiv');
        
        if (this.value === 'Rusak Ringan') {
            kerusakanDiv.style.display = 'block';
            kehilanganDiv.style.display = 'none';
            document.getElementById('biayaKehilangan').value = 0;
        } else if (this.value === 'Hilang') {
            kerusakanDiv.style.display = 'none';
            kehilanganDiv.style.display = 'block';
            document.getElementById('biayaKerusakan').value = 0;
        } else {
            kerusakanDiv.style.display = 'none';
            kehilanganDiv.style.display = 'none';
            document.getElementById('biayaKerusakan').value = 0;
            document.getElementById('biayaKehilangan').value = 0;
        }
        updateCalculation();
    });
});

document.getElementById('biayaKerusakan').addEventListener('input', updateCalculation);
document.getElementById('biayaKehilangan').addEventListener('input', updateCalculation);

function updateCalculation() {
    const dendaTelat = <?= $denda_keterlambatan ?>;
    const kerusakan = parseFloat(document.getElementById('biayaKerusakan').value) || 0;
    const kehilangan = parseFloat(document.getElementById('biayaKehilangan').value) || 0;
    
    const total = dendaTelat + kerusakan + kehilangan;
    
    document.getElementById('displayKerusakan').textContent = 'Rp ' + kerusakan.toLocaleString('id-ID');
    document.getElementById('displayKehilangan').textContent = 'Rp ' + kehilangan.toLocaleString('id-ID');
    document.getElementById('displayTotal').textContent = 'Rp ' + total.toLocaleString('id-ID');
}

document.getElementById('returnForm').addEventListener('submit', function(e) {
    const kondisi = document.querySelector('input[name="kondisi_barang"]:checked');
    if (!kondisi) {
        alert('Pilih kondisi barang terlebih dahulu!');
        e.preventDefault();
        return;
    }
    
    const total = document.getElementById('displayTotal').textContent;
    if (!confirm('Proses pengembalian dengan total tagihan: ' + total + '?')) {
        e.preventDefault();
    }
});
</script>

</body>
</html>
