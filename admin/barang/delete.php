<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

$id = (int)$_GET['id'];
$barang = mysqli_fetch_assoc(mysqli_query($connection, "SELECT * FROM barang WHERE barang_id = $id"));
if ($barang) {
    if ($barang['gambar']) deleteFile('../../uploads/barang/' . $barang['gambar']);
    mysqli_query($connection, "DELETE FROM barang WHERE barang_id = $id");
    setFlashMessage('success', 'Barang berhasil dihapus!');
} else {
    setFlashMessage('error', 'Barang tidak ditemukan!');
}
header('Location: index.php');
exit;
