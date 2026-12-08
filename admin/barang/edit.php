<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

$id = (int)$_GET['id'];
$barang = mysqli_fetch_assoc(mysqli_query($connection, "SELECT * FROM barang WHERE barang_id = $id"));
if (!$barang) die('Barang tidak ditemukan');

// Get current borrowers
$peminjam_list = mysqli_query($connection, "
    SELECT u.nama_lengkap, u.departemen, pd.jumlah, p.kode_peminjaman, p.status,
           p.tanggal_kembali_rencana, p.jam_kembali_rencana
    FROM peminjaman_detail pd
    JOIN peminjaman p ON pd.peminjaman_id = p.peminjaman_id
    JOIN users u ON p.user_id = u.user_id
    WHERE pd.barang_id = $id AND p.status IN ('approved', 'ongoing', 'late')
    ORDER BY p.tanggal_kembali_rencana ASC
");
$total_dipinjam = 0;
$borrowers = [];
while ($row = mysqli_fetch_assoc($peminjam_list)) {
    $total_dipinjam += $row['jumlah'];
    $borrowers[] = $row;
}

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama_barang = trim($_POST['nama_barang']);
    $deskripsi = trim($_POST['deskripsi']);
    $lokasi = trim($_POST['lokasi']);
    $kondisi = $_POST['kondisi'];
    
    // Handle stock changes
    $tambah_stok = isset($_POST['tambah_stok']) ? (int)$_POST['tambah_stok'] : 0;
    $jumlah_total = $barang['jumlah_total'] + $tambah_stok;
    $jumlah_tersedia = $barang['jumlah_tersedia'] + $tambah_stok;
    
    // Ensure tersedia doesn't exceed total
    if ($jumlah_tersedia > $jumlah_total) {
        $jumlah_tersedia = $jumlah_total;
    }
    
    // Upload gambar baru
    $gambar = $barang['gambar'];
    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] == 0) {
        $upload = uploadFile($_FILES['gambar'], '../../uploads/barang/', ['jpg', 'jpeg', 'png', 'gif']);
        if ($upload['success']) {
            if ($gambar) deleteFile('../../uploads/barang/' . $gambar);
            $gambar = $upload['filename'];
        }
    }
    
    mysqli_query($connection, "UPDATE barang SET 
        nama_barang='$nama_barang', 
        deskripsi='$deskripsi', 
        gambar='$gambar', 
        jumlah_total=$jumlah_total, 
        jumlah_tersedia=$jumlah_tersedia,
        lokasi='$lokasi', 
        kondisi='$kondisi' 
        WHERE barang_id=$id");
    
    if ($tambah_stok > 0) {
        logActivity('TAMBAH_STOK', "Menambah stok $tambah_stok unit untuk barang: {$nama_barang}");
    }
    
    setFlashMessage('success', 'Barang berhasil diupdate!' . ($tambah_stok > 0 ? " +$tambah_stok stok ditambahkan." : ''));
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html><head><title>Edit Barang</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
<style>
body{background:#f0f2f5;}
.content{max-width:900px;margin:50px auto;padding:20px;}
.stock-info{background:linear-gradient(135deg,#3b82f6,#1e40af);color:white;border-radius:12px;padding:20px;margin-bottom:20px;}
.borrower-card{background:#fef3c7;border-left:4px solid #f59e0b;padding:12px;margin:8px 0;border-radius:8px;}
.add-stock-box{background:#d1fae5;border:2px dashed #10b981;padding:20px;border-radius:12px;margin-top:20px;}
</style>
</head><body>
<div class="content">
    <!-- Current Stock Info -->
    <div class="stock-info">
        <div class="row align-items-center">
            <div class="col-md-8">
                <h4><i class="fas fa-box me-2"></i><?= htmlspecialchars($barang['nama_barang']) ?></h4>
                <p class="mb-0 opacity-75">Kode: <?= $barang['kode_barang'] ?></p>
            </div>
            <div class="col-md-4 text-end">
                <div class="d-flex justify-content-end gap-3">
                    <div class="text-center">
                        <small class="d-block opacity-75">Total</small>
                        <h3 class="mb-0"><?= $barang['jumlah_total'] ?></h3>
                    </div>
                    <div class="text-center">
                        <small class="d-block opacity-75">Tersedia</small>
                        <h3 class="mb-0"><?= $barang['jumlah_tersedia'] ?></h3>
                    </div>
                    <div class="text-center">
                        <small class="d-block opacity-75">Dipinjam</small>
                        <h3 class="mb-0"><?= $total_dipinjam ?></h3>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Current Borrowers -->
    <?php if (count($borrowers) > 0): ?>
    <div class="card mb-3">
        <div class="card-header bg-warning text-dark">
            <h6 class="mb-0"><i class="fas fa-users me-2"></i>Sedang Dipinjam Oleh (<?= count($borrowers) ?> peminjam)</h6>
        </div>
        <div class="card-body" style="max-height: 200px; overflow-y: auto;">
            <?php foreach ($borrowers as $b): ?>
            <div class="borrower-card">
                <div class="d-flex justify-content-between align-items-center">
                    <div>
                        <strong><?= htmlspecialchars($b['nama_lengkap']) ?></strong>
                        <small class="text-muted d-block"><?= $b['departemen'] ?> - <?= $b['kode_peminjaman'] ?></small>
                    </div>
                    <div class="text-end">
                        <span class="badge bg-info"><?= $b['jumlah'] ?> unit</span>
                        <small class="d-block text-muted">s/d <?= date('d/m/Y H:i', strtotime($b['tanggal_kembali_rencana'] . ' ' . $b['jam_kembali_rencana'])) ?></small>
                    </div>
                </div>
            </div>
            <?php endforeach; ?>
        </div>
    </div>
    <?php endif; ?>

    <div class="card shadow">
        <div class="card-header bg-warning text-dark">
            <h5 class="mb-0"><i class="fas fa-edit me-2"></i>Edit Barang</h5>
        </div>
        <div class="card-body">
            <form method="POST" enctype="multipart/form-data">
                <div class="mb-3">
                    <label class="form-label fw-bold">Nama Barang</label>
                    <input type="text" class="form-control" name="nama_barang" value="<?= htmlspecialchars($barang['nama_barang']) ?>" required>
                </div>
                <div class="mb-3">
                    <label class="form-label fw-bold">Deskripsi</label>
                    <textarea class="form-control" name="deskripsi" rows="3"><?= htmlspecialchars($barang['deskripsi']) ?></textarea>
                </div>
                
                <?php if ($barang['gambar']): ?>
                <div class="mb-3">
                    <label class="form-label fw-bold">Gambar Saat Ini</label><br>
                    <img src="../../uploads/barang/<?= $barang['gambar'] ?>" class="img-thumbnail" style="max-height:150px;">
                </div>
                <?php endif; ?>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">Upload Gambar Baru</label>
                    <input type="file" class="form-control" name="gambar" accept="image/*">
                </div>
                
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">Lokasi</label>
                        <input type="text" class="form-control" name="lokasi" value="<?= htmlspecialchars($barang['lokasi']) ?>">
                    </div>
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">Kondisi</label>
                        <select class="form-select" name="kondisi">
                            <option value="Baik" <?= $barang['kondisi']=='Baik'?'selected':'' ?>>Baik</option>
                            <option value="Rusak" <?= $barang['kondisi']=='Rusak'?'selected':'' ?>>Rusak</option>
                            <option value="Maintenance" <?= $barang['kondisi']=='Maintenance'?'selected':'' ?>>Maintenance</option>
                            <option value="Hilang" <?= $barang['kondisi']=='Hilang'?'selected':'' ?>>Hilang</option>
                        </select>
                    </div>
                </div>
                
                <!-- Add Stock Section -->
                <div class="add-stock-box">
                    <h6 class="text-success mb-3"><i class="fas fa-plus-circle me-2"></i>Tambah Stok</h6>
                    <div class="row align-items-center">
                        <div class="col-md-4">
                            <label class="form-label">Stok Saat Ini</label>
                            <input type="text" class="form-control bg-light" value="<?= $barang['jumlah_total'] ?> unit" readonly>
                        </div>
                        <div class="col-md-4">
                            <label class="form-label fw-bold text-success">Tambah (+)</label>
                            <input type="number" class="form-control border-success" name="tambah_stok" value="0" min="0" id="tambahStok" onchange="updatePreview()">
                        </div>
                        <div class="col-md-4">
                            <label class="form-label">Stok Baru</label>
                            <input type="text" class="form-control bg-light" id="stokBaru" value="<?= $barang['jumlah_total'] ?> unit" readonly>
                        </div>
                    </div>
                    <small class="text-muted mt-2 d-block">
                        <i class="fas fa-info-circle me-1"></i>
                        Stok yang ditambahkan akan menambah jumlah total DAN jumlah tersedia.
                    </small>
                </div>
                
                <div class="mt-4">
                    <button type="submit" class="btn btn-warning btn-lg">
                        <i class="fas fa-save me-2"></i>Simpan Perubahan
                    </button>
                    <a href="index.php" class="btn btn-secondary btn-lg">Batal</a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function updatePreview() {
    const current = <?= $barang['jumlah_total'] ?>;
    const tambah = parseInt(document.getElementById('tambahStok').value) || 0;
    document.getElementById('stokBaru').value = (current + tambah) + ' unit';
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>

