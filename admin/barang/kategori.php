<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

if($_SERVER['REQUEST_METHOD']=='POST'){
    if(isset($_POST['add'])){
        $nama = trim($_POST['nama_kategori']);
        $is_berbayar = isset($_POST['is_berbayar_default']) ? 1 : 0;
        mysqli_query($connection, "INSERT INTO kategori (nama_kategori, is_berbayar_default) VALUES ('$nama', $is_berbayar)");
        setFlashMessage('success', 'Kategori berhasil ditambahkan!');
    }elseif(isset($_POST['delete'])){
        $id = (int)$_POST['kategori_id'];
        mysqli_query($connection, "DELETE FROM kategori WHERE kategori_id=$id");
        setFlashMessage('warning', 'Kategori berhasil dihapus!');
    }
    header('Location: kategori.php');
    exit;
}

$result = mysqli_query($connection, "SELECT k.*, COUNT(b.barang_id) as total_barang FROM kategori k LEFT JOIN barang b ON k.kategori_id=b.kategori_id GROUP BY k.kategori_id ORDER BY k.nama_kategori");
$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html><head><title>Kelola Kategori</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f0f2f5;}.content{max-width:800px;margin:50px auto;padding:20px;}</style>
</head><body>
<div class="content"><div class="d-flex justify-content-between mb-4"><h2>Kelola Kategori</h2>
<a href="index.php" class="btn btn-secondary">Kembali</a></div>
<?php if($flash): ?><div class="alert alert-<?= $flash['type'] ?>"><?= htmlspecialchars($flash['message']) ?></div><?php endif; ?>
<div class="card shadow-sm mb-3"><div class="card-header bg-primary text-white"><h5 class="mb-0">Tambah Kategori Baru</h5></div>
<div class="card-body"><form method="POST" class="row g-3">
<div class="col-md-8"><input type="text" class="form-control" name="nama_kategori" placeholder="Nama kategori..." required></div>
<div class="col-md-2"><div class="form-check mt-2"><input type="checkbox" class="form-check-input" name="is_berbayar_default" id="ck">
<label class="form-check-label" for="ck">Berbayar</label></div></div>
<div class="col-md-2"><button type="submit" name="add" class="btn btn-primary w-100">Tambah</button></div>
</form></div></div>
<div class="card shadow-sm"><div class="card-body p-0"><table class="table mb-0"><thead class="table-light">
<tr><th>Nama Kategori</th><th>Default</th><th>Total Barang</th><th>Aksi</th></tr></thead><tbody>
<?php while($k=mysqli_fetch_assoc($result)): ?>
<tr><td><strong><?= htmlspecialchars($k['nama_kategori']) ?></strong></td>
<td><?= $k['is_berbayar_default']?'<span class="badge bg-warning">Berbayar</span>':'<span class="badge bg-success">Gratis</span>' ?></td>
<td><?= $k['total_barang'] ?> barang</td>
<td><form method="POST" style="display:inline;" onsubmit="return confirm('Hapus kategori?')">
<input type="hidden" name="kategori_id" value="<?= $k['kategori_id'] ?>">
<button type="submit" name="delete" class="btn btn-sm btn-danger" <?= $k['total_barang']>0?'disabled':'' ?>>Hapus</button>
</form></td></tr>
<?php endwhile; ?></tbody></table></div></div></div>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script></body></html>
