<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $kode_barang = trim($_POST['kode_barang']);
    $kategori_id = (int)$_POST['kategori_id'];
    $nama_barang = trim($_POST['nama_barang']);
    $deskripsi = trim($_POST['deskripsi']);
    $jumlah_total = (int)$_POST['jumlah_total'];
    $lokasi = trim($_POST['lokasi']);
    $kondisi = $_POST['kondisi'];
    $is_berbayar = isset($_POST['is_berbayar']) ? 1 : 0;
    $harga_sewa = $is_berbayar ? (float)$_POST['harga_sewa_per_hari'] : 0;
    $deposit = (float)($_POST['deposit'] ?? 0);
    $catatan_deposit = trim($_POST['catatan_deposit'] ?? '');
    
    // Upload gambar
    $gambar = null;
    if (isset($_FILES['gambar']) && $_FILES['gambar']['error'] == 0) {
        $upload = uploadFile($_FILES['gambar'], '../../uploads/barang/', ['jpg', 'jpeg', 'png', 'gif']);
        if ($upload['success']) {
            $gambar = $upload['filename'];
        }
    }
    
    $stmt = mysqli_prepare($connection, 
        "INSERT INTO barang (kode_barang, kategori_id, nama_barang, deskripsi, gambar, jumlah_total, jumlah_tersedia, lokasi, kondisi, is_berbayar, harga_sewa_per_hari, deposit, catatan_deposit) 
         VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "sisssiissidds", 
        $kode_barang, $kategori_id, $nama_barang, $deskripsi, $gambar, 
        $jumlah_total, $jumlah_total, $lokasi, $kondisi, $is_berbayar, 
        $harga_sewa, $deposit, $catatan_deposit);
    
    if (mysqli_stmt_execute($stmt)) {
        logActivity('CREATE_BARANG', "Menambah barang: $nama_barang");
        setFlashMessage('success', 'Barang berhasil ditambahkan!');
        header('Location: index.php');
        exit;
    } else {
        $error = 'Gagal menambah barang!';
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Tambah Barang - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        body { background: #f0f2f5; }
        .content { max-width: 800px; margin: 50px auto; padding: 20px; }
    </style>
</head>
<body>

<div class="content">
    <div class="card shadow">
        <div class="card-header bg-primary text-white">
            <h4 class="mb-0"><i class="fas fa-plus-circle me-2"></i>Tambah Barang Baru</h4>
        </div>
        <div class="card-body">
            <?php if (isset($error)): ?>
            <div class="alert alert-danger"><?= $error ?></div>
            <?php endif; ?>
            
            <form method="POST" enctype="multipart/form-data">
                <div class="row">
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Kode Barang <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="kode_barang" required placeholder="MJ-001">
                    </div>
                    
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Kategori <span class="text-danger">*</span></label>
                        <select class="form-select" name="kategori_id" required>
                            <option value="">Pilih Kategori</option>
                            <?php
                            $kat = mysqli_query($connection, "SELECT * FROM kategori ORDER BY nama_kategori");
                            while($k = mysqli_fetch_assoc($kat)):
                            ?>
                            <option value="<?= $k['kategori_id'] ?>"><?= htmlspecialchars($k['nama_kategori']) ?></option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                </div>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">Nama Barang <span class="text-danger">*</span></label>
                    <input type="text" class="form-control" name="nama_barang" required>
                </div>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">Deskripsi</label>
                    <textarea class="form-control" name="deskripsi" rows="3"></textarea>
                </div>
                
                <div class="mb-3">
                    <label class="form-label fw-bold">Upload Gambar</label>
                    <input type="file" class="form-control" name="gambar" accept="image/*">
                    <small class="text-muted">Format: JPG, PNG, GIF (Max 2MB)</small>
                </div>
                
                <div class="row">
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">Jumlah Total <span class="text-danger">*</span></label>
                        <input type="number" class="form-control" name="jumlah_total" required min="1">
                    </div>
                    
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">Lokasi</label>
                        <input type="text" class="form-control" name="lokasi" placeholder="Gudang Lt.1">
                    </div>
                    
                    <div class="col-md-4 mb-3">
                        <label class="form-label fw-bold">Kondisi</label>
                        <select class="form-select" name="kondisi">
                            <option value="Baik">Baik</option>
                            <option value="Rusak">Rusak</option>
                            <option value="Maintenance">Maintenance</option>
                        </select>
                    </div>
                </div>
                
                <hr class="my-4">
                <h5>💰 Pengaturan Harga & Deposit</h5>
                
                <div class="mb-3 form-check">
                    <input type="checkbox" class="form-check-input" id="is_berbayar" name="is_berbayar" onchange="toggleHarga()">
                    <label class="form-check-label fw-bold" for="is_berbayar">
                        Barang ini BERBAYAR (ada biaya sewa)
                    </label>
                </div>
                
                <div id="harga-section" style="display: none;">
                    <div class="row">
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Harga Sewa per Hari (Rp)</label>
                            <input type="number" class="form-control" name="harga_sewa_per_hari" min="0" step="1000" placeholder="150000">
                        </div>
                        
                        <div class="col-md-6 mb-3">
                            <label class="form-label fw-bold">Deposit/Jaminan (Rp)</label>
                            <input type="number" class="form-control" name="deposit" min="0" step="1000" placeholder="100000">
                        </div>
                    </div>
                    
                    <div class="mb-3">
                        <label class="form-label fw-bold">Catatan Deposit</label>
                        <textarea class="form-control" name="catatan_deposit" rows="2" placeholder="Deposit untuk jaminan kebersihan dan peralatan"></textarea>
                    </div>
                </div>
                
                <div class="alert alert-info">
                    <strong>Tips:</strong>
                    <ul class="mb-0">
                        <li>Barang <strong>GRATIS</strong>: Tidak dicentang, bisa tetap ada deposit untuk jaminan</li>
                        <li>Barang <strong>BERBAYAR</strong>: Centang checkbox, isi harga sewa dan deposit</li>
                    </ul>
                </div>
                
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary">
                        <i class="fas fa-save me-2"></i>Simpan Barang
                    </button>
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times me-2"></i>Batal
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function toggleHarga() {
    const checkbox = document.getElementById('is_berbayar');
    const section = document.getElementById('harga-section');
    section.style.display = checkbox.checked ? 'block' : 'none';
}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
