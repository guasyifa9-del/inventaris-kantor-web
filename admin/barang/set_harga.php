<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

$id = (int)$_GET['id'];
$barang = mysqli_fetch_assoc(mysqli_query($connection, "SELECT * FROM barang WHERE barang_id = $id"));
if (!$barang) die('Barang tidak ditemukan');

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $is_berbayar = isset($_POST['is_berbayar']) ? 1 : 0;
    $harga_sewa = $is_berbayar ? (float)$_POST['harga_sewa_per_hari'] : 0;
    $deposit = (float)$_POST['deposit'];
    $catatan_deposit = trim($_POST['catatan_deposit']);
    
    mysqli_query($connection, "UPDATE barang SET is_berbayar=$is_berbayar, harga_sewa_per_hari=$harga_sewa, deposit=$deposit, catatan_deposit='$catatan_deposit' WHERE barang_id=$id");
    setFlashMessage('success', 'Harga & deposit berhasil diupdate!');
    header('Location: index.php');
    exit;
}
?>
<!DOCTYPE html>
<html><head><title>Set Harga & Deposit</title>
<link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
<style>body{background:#f0f2f5;}.content{max-width:700px;margin:50px auto;padding:20px;}</style>
</head><body>
<div class="content"><div class="card shadow">
<div class="card-header bg-info text-white"><h4 class="mb-0">💰 Set Harga & Deposit</h4></div>
<div class="card-body">
<h5><?= htmlspecialchars($barang['nama_barang']) ?></h5>
<p class="text-muted">Kode: <?= $barang['kode_barang'] ?></p>
<hr>
<form method="POST">
<div class="form-check mb-3">
<input type="checkbox" class="form-check-input" id="is_berbayar" name="is_berbayar" <?= $barang['is_berbayar']?'checked':'' ?> onchange="toggleHarga()">
<label class="form-check-label fw-bold" for="is_berbayar">Barang ini BERBAYAR (ada biaya sewa)</label>
</div>
<div id="harga-section" style="display:<?= $barang['is_berbayar']?'block':'none' ?>;">
<div class="mb-3"><label class="form-label fw-bold">Harga Sewa per Hari (Rp)</label>
<input type="number" class="form-control form-control-lg" name="harga_sewa_per_hari" value="<?= $barang['harga_sewa_per_hari'] ?>" min="0" step="1000">
</div></div>
<div class="mb-3"><label class="form-label fw-bold">Deposit/Jaminan (Rp)</label>
<input type="number" class="form-control form-control-lg" name="deposit" value="<?= $barang['deposit'] ?>" min="0" step="1000">
<small class="text-muted">Deposit bisa diatur untuk barang gratis maupun berbayar</small>
</div>
<div class="mb-3"><label class="form-label fw-bold">Catatan Deposit</label>
<textarea class="form-control" name="catatan_deposit" rows="2"><?= htmlspecialchars($barang['catatan_deposit']) ?></textarea>
</div>
<button type="submit" class="btn btn-info">Simpan Pengaturan</button>
<a href="index.php" class="btn btn-secondary">Batal</a>
</form></div></div></div>
<script>
function toggleHarga(){const c=document.getElementById('is_berbayar');const s=document.getElementById('harga-section');s.style.display=c.checked?'block':'none';}
</script>
<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
</body></html>
