<?php
/**
 * ============================================================================
 * ADMIN - PROSES PENGEMBALIAN LANGSUNG (TANPA PERMINTAAN USER)
 * ============================================================================
 * 
 * File: admin/pengembalian/process_direct.php
 * 
 * Digunakan ketika admin ingin memproses pengembalian langsung
 * tanpa menunggu permintaan dari user (misalnya user datang langsung)
 * 
 * Flow:
 * 1. Admin inspeksi barang
 * 2. Input biaya kerusakan/kehilangan
 * 3. Sistem hitung total denda (keterlambatan + kerusakan)
 * 4. Jika ada denda > 0:
 *    - Status peminjaman → 'pending_payment' 
 *    - Insert tagihan_denda
 * 5. Jika tidak ada denda:
 *    - Langsung selesai
 *    - Status → 'returned'
 * 
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$admin = getCurrentUser();
$user = $admin;

// Ambil peminjaman_id langsung
$peminjaman_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($peminjaman_id <= 0) {
    setFlashMessage('error', 'ID Peminjaman tidak valid!');
    header('Location: index.php?tab=menunggu');
    exit;
}

// Get peminjaman data
$query = "
    SELECT p.*, 
           u.nama_lengkap, 
           u.email, 
           u.departemen,
           (SELECT COUNT(*) FROM peminjaman_detail WHERE peminjaman_id = p.peminjaman_id) as jumlah_item
    FROM peminjaman p
    LEFT JOIN users u ON p.user_id = u.user_id
    WHERE p.peminjaman_id = ? 
    AND p.status IN ('ongoing', 'late', 'approved')
";

$stmt = mysqli_prepare($connection, $query);
mysqli_stmt_bind_param($stmt, "i", $peminjaman_id);
mysqli_stmt_execute($stmt);
$result = mysqli_stmt_get_result($stmt);
$peminjaman = mysqli_fetch_assoc($result);
mysqli_stmt_close($stmt);

if (!$peminjaman) {
    setFlashMessage('error', 'Peminjaman tidak ditemukan atau tidak dapat diproses!');
    header('Location: index.php?tab=menunggu');
    exit;
}

// Get peminjaman details
$details_query = "
    SELECT pd.*, 
           b.nama_barang, 
           b.kode_barang,
           b.kategori_id,
           COALESCE(k.nama_kategori, 'Tanpa Kategori') AS nama_kategori
    FROM peminjaman_detail pd
    LEFT JOIN barang b ON pd.barang_id = b.barang_id
    LEFT JOIN kategori k ON b.kategori_id = k.kategori_id
    WHERE pd.peminjaman_id = ?
";
$stmt = mysqli_prepare($connection, $details_query);
mysqli_stmt_bind_param($stmt, "i", $peminjaman_id);
mysqli_stmt_execute($stmt);
$details = mysqli_stmt_get_result($stmt);
mysqli_stmt_close($stmt);

// Calculate denda info
$denda_info = getInfoDenda($peminjaman);

// Process form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $tanggal_kembali = $_POST['tanggal_kembali'];
    $jam_kembali = $_POST['jam_kembali'];
    $kondisi_umum = $_POST['kondisi_barang'];
    $biaya_kerusakan = (float)($_POST['biaya_kerusakan'] ?? 0);
    $biaya_kehilangan = (float)($_POST['biaya_kehilangan'] ?? 0);
    $catatan_admin = trim($_POST['catatan'] ?? '');
    
    // Total biaya non-keterlambatan
    $total_biaya_kerusakan = $biaya_kerusakan + $biaya_kehilangan;
    
    // Total denda keseluruhan
    $denda_keterlambatan = $denda_info['total_denda'];
    $total_denda = $denda_keterlambatan + $total_biaya_kerusakan;
    
    mysqli_begin_transaction($connection);
    
    try {
        if ($total_denda > 0) {
            // ====================================================
            // ADA DENDA - BUTUH PEMBAYARAN
            // ====================================================
            
            // 1. Update status peminjaman menjadi 'pending_payment'
            $update_peminjaman = "
                UPDATE peminjaman 
                SET status = 'pending_payment',
                    tanggal_kembali_actual = ?,
                    jam_kembali_actual = ?,
                    hari_terlambat = ?,
                    denda_keterlambatan = ?,
                    updated_at = NOW()
                WHERE peminjaman_id = ?
            ";
            
            $stmt = mysqli_prepare($connection, $update_peminjaman);
            mysqli_stmt_bind_param($stmt, "ssidi", 
                $tanggal_kembali, 
                $jam_kembali, 
                $denda_info['hari_terlambat'], 
                $denda_keterlambatan, 
                $peminjaman_id
            );
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Gagal update peminjaman: " . mysqli_error($connection));
            }
            mysqli_stmt_close($stmt);
            
            // 2. Insert tagihan_denda (tagihan yang harus dibayar user)
            $insert_tagihan = "
                INSERT INTO tagihan_denda 
                (peminjaman_id, user_id, denda_keterlambatan, biaya_kerusakan, biaya_kehilangan, 
                 total_tagihan, kondisi_barang, catatan_admin, status, created_at)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'unpaid', NOW())
            ";
            
            $stmt = mysqli_prepare($connection, $insert_tagihan);
            mysqli_stmt_bind_param($stmt, "iiddddss",
                $peminjaman_id,
                $peminjaman['user_id'],
                $denda_keterlambatan,
                $biaya_kerusakan,
                $biaya_kehilangan,
                $total_denda,
                $kondisi_umum,
                $catatan_admin
            );
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Gagal insert tagihan denda: " . mysqli_error($connection));
            }
            mysqli_stmt_close($stmt);
            
            mysqli_commit($connection);
            
            logActivity('PROSES_PENGEMBALIAN', "Proses pengembalian langsung dengan denda: {$peminjaman['kode_peminjaman']} - " . formatRupiah($total_denda));
            
            setFlashMessage('success', 
                'Pengembalian diproses! Total denda: ' . formatRupiah($total_denda) . 
                '. User diminta untuk melakukan pembayaran.');
            
            header('Location: ../pembayaran_denda/index.php?tab=menunggu');
            exit;
            
        } else {
            // ====================================================
            // TIDAK ADA DENDA - LANGSUNG SELESAI
            // ====================================================
            
            // 1. Insert data pengembalian
            $deposit_dikembalikan = $peminjaman['biaya_deposit'];
            
            $insert_pengembalian = "
                INSERT INTO pengembalian 
                (peminjaman_id, tanggal_pengembalian, diterima_oleh, kondisi_umum,
                 biaya_perbaikan, deposit_awal, deposit_dipotong, deposit_dikembalikan,
                 catatan_kerusakan)
                VALUES (?, ?, ?, ?, 0, ?, 0, ?, ?)
            ";
            
            $tanggal_jam_kembali = $tanggal_kembali . ' ' . $jam_kembali;
            $stmt = mysqli_prepare($connection, $insert_pengembalian);
            mysqli_stmt_bind_param($stmt, "isisdds",
                $peminjaman_id,
                $tanggal_jam_kembali,
                $admin['user_id'],
                $kondisi_umum,
                $peminjaman['biaya_deposit'],
                $deposit_dikembalikan,
                $catatan_admin
            );
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Gagal insert pengembalian: " . mysqli_error($connection));
            }
            mysqli_stmt_close($stmt);
            
            // 2. Update status peminjaman menjadi 'returned'
            $update_peminjaman = "
                UPDATE peminjaman 
                SET status = 'returned',
                    tanggal_kembali_actual = ?,
                    jam_kembali_actual = ?,
                    updated_at = NOW()
                WHERE peminjaman_id = ?
            ";
            
            $stmt = mysqli_prepare($connection, $update_peminjaman);
            mysqli_stmt_bind_param($stmt, "ssi", 
                $tanggal_kembali, 
                $jam_kembali, 
                $peminjaman_id
            );
            
            if (!mysqli_stmt_execute($stmt)) {
                throw new Exception("Gagal update peminjaman: " . mysqli_error($connection));
            }
            mysqli_stmt_close($stmt);
            
            // 3. Restore stock barang
            mysqli_data_seek($details, 0); // Reset pointer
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
            
            logActivity('PROSES_PENGEMBALIAN', "Pengembalian langsung selesai tanpa denda: {$peminjaman['kode_peminjaman']}");
            
            setFlashMessage('success', 'Pengembalian berhasil diproses! Tidak ada denda.');
            header('Location: index.php?tab=riwayat');
            exit;
        }
        
    } catch (Exception $e) {
        mysqli_rollback($connection);
        setFlashMessage('error', 'Error: ' . $e->getMessage());
        header("Location: process_direct.php?id=$peminjaman_id");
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
    <title>Proses Pengembalian Langsung - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <link rel="stylesheet" href="/inventaris/assets/css/style.css">
</head>
<body>

<?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

<div class="main-content">
    <?php include __DIR__ . '/../../views/default/navbar_admin.php'; ?>
    
    <div class="container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-4">
            <h2><i class="fas fa-undo text-success me-2"></i>Proses Pengembalian Langsung</h2>
            <a href="index.php?tab=menunggu" class="btn btn-secondary">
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
            <!-- Info Peminjaman -->
            <div class="col-lg-5">
                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0"><i class="fas fa-info-circle me-2"></i>Informasi Peminjaman</h5>
                    </div>
                    <div class="card-body">
                        <table class="table table-borderless mb-0">
                            <tr>
                                <td width="40%"><strong>Kode:</strong></td>
                                <td><span class="badge bg-primary"><?= $peminjaman['kode_peminjaman'] ?></span></td>
                            </tr>
                            <tr>
                                <td><strong>Peminjam:</strong></td>
                                <td><?= htmlspecialchars($peminjaman['nama_lengkap']) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Departemen:</strong></td>
                                <td><?= $peminjaman['departemen'] ?></td>
                            </tr>
                            <tr>
                                <td><strong>Target Kembali:</strong></td>
                                <td><?= date('d/m/Y H:i', strtotime($peminjaman['tanggal_kembali_rencana'] . ' ' . $peminjaman['jam_kembali_rencana'])) ?></td>
                            </tr>
                            <tr>
                                <td><strong>Status:</strong></td>
                                <td>
                                    <?php if ($peminjaman['status'] == 'late'): ?>
                                    <span class="badge bg-danger">TERLAMBAT</span>
                                    <?php else: ?>
                                    <span class="badge bg-success">ON TIME</span>
                                    <?php endif; ?>
                                </td>
                            </tr>
                            <tr>
                                <td><strong>Deposit:</strong></td>
                                <td><strong class="text-success"><?= formatRupiah($peminjaman['biaya_deposit']) ?></strong></td>
                            </tr>
                        </table>

                        <?php if ($denda_info['has_denda']): ?>
                        <div class="alert alert-danger mt-3 mb-0">
                            <h6 class="mb-2">
                                <i class="fas fa-exclamation-triangle me-2"></i>Keterlambatan Terdeteksi
                            </h6>
                            <p class="mb-1">Terlambat: <strong><?= $denda_info['hari_terlambat'] ?> hari</strong></p>
                            <p class="mb-0">Denda Keterlambatan: <strong><?= formatRupiah($denda_info['total_denda']) ?></strong></p>
                        </div>
                        <?php else: ?>
                        <div class="alert alert-success mt-3 mb-0">
                            <i class="fas fa-check-circle me-2"></i>
                            <strong>Tidak ada denda keterlambatan</strong>
                        </div>
                        <?php endif; ?>
                    </div>
                </div>

                <!-- Barang Details -->
                <div class="card">
                    <div class="card-header bg-success text-white">
                        <h5 class="mb-0"><i class="fas fa-box me-2"></i>Barang yang Dikembalikan</h5>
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
                    <div class="card-header bg-warning">
                        <h5 class="mb-0"><i class="fas fa-clipboard-check me-2"></i>Form Inspeksi & Pengembalian</h5>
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
                                <div class="row">
                                    <div class="col-md-4 mb-2">
                                        <div class="form-check border rounded p-3">
                                            <input class="form-check-input" type="radio" name="kondisi_barang" 
                                                   id="kondisi_baik" value="Baik" required checked>
                                            <label class="form-check-label" for="kondisi_baik">
                                                <i class="fas fa-check-circle text-success me-2"></i>Baik
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-4 mb-2">
                                        <div class="form-check border rounded p-3">
                                            <input class="form-check-input" type="radio" name="kondisi_barang" 
                                                   id="kondisi_rusak" value="Rusak Ringan">
                                            <label class="form-check-label" for="kondisi_rusak">
                                                <i class="fas fa-exclamation-triangle text-warning me-2"></i>Rusak Ringan
                                            </label>
                                        </div>
                                    </div>
                                    <div class="col-md-4 mb-2">
                                        <div class="form-check border rounded p-3">
                                            <input class="form-check-input" type="radio" name="kondisi_barang" 
                                                   id="kondisi_hilang" value="Hilang">
                                            <label class="form-check-label" for="kondisi_hilang">
                                                <i class="fas fa-times-circle text-danger me-2"></i>Hilang/Rusak Berat
                                            </label>
                                        </div>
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
                                          placeholder="Jelaskan kondisi barang..."></textarea>
                            </div>

                            <!-- Calculation -->
                            <div class="card bg-light mb-3">
                                <div class="card-body">
                                    <h6><i class="fas fa-calculator me-2"></i>Perhitungan Total Denda</h6>
                                    <table class="table table-sm mb-0">
                                        <tr>
                                            <td>Denda Keterlambatan</td>
                                            <td class="text-end" id="displayDendaTelat"><?= formatRupiah($denda_info['total_denda']) ?></td>
                                        </tr>
                                        <tr>
                                            <td>Biaya Kerusakan</td>
                                            <td class="text-end" id="displayKerusakan">Rp 0</td>
                                        </tr>
                                        <tr>
                                            <td>Biaya Kehilangan</td>
                                            <td class="text-end" id="displayKehilangan">Rp 0</td>
                                        </tr>
                                        <tr class="table-primary">
                                            <td><strong>TOTAL TAGIHAN</strong></td>
                                            <td class="text-end"><strong id="displayTotal"><?= formatRupiah($denda_info['total_denda']) ?></strong></td>
                                        </tr>
                                    </table>
                                </div>
                            </div>

                            <div class="alert alert-info">
                                <i class="fas fa-info-circle me-2"></i>
                                <strong>Catatan:</strong> Jika total tagihan > 0, user akan diminta bayar sebelum pengembalian selesai.
                            </div>

                            <!-- Buttons -->
                            <div class="d-flex gap-3 justify-content-end">
                                <a href="index.php?tab=menunggu" class="btn btn-secondary">
                                    <i class="fas fa-times me-2"></i>Batal
                                </a>
                                <button type="submit" class="btn btn-primary btn-lg">
                                    <i class="fas fa-check me-2"></i>Proses Pengembalian
                                </button>
                            </div>
                        </form>
                    </div>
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
    const dendaTelat = <?= $denda_info['total_denda'] ?>;
    const kerusakan = parseFloat(document.getElementById('biayaKerusakan').value) || 0;
    const kehilangan = parseFloat(document.getElementById('biayaKehilangan').value) || 0;
    
    const total = dendaTelat + kerusakan + kehilangan;
    
    document.getElementById('displayKerusakan').textContent = 'Rp ' + kerusakan.toLocaleString('id-ID');
    document.getElementById('displayKehilangan').textContent = 'Rp ' + kehilangan.toLocaleString('id-ID');
    document.getElementById('displayTotal').textContent = 'Rp ' + total.toLocaleString('id-ID');
}

document.getElementById('returnForm').addEventListener('submit', function(e) {
    const total = document.getElementById('displayTotal').textContent;
    if (!confirm('Proses pengembalian dengan total tagihan: ' + total + '?')) {
        e.preventDefault();
    }
});
</script>

</body>
</html>
