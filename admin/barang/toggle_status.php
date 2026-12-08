<?php
/**
 * Toggle Status Ketersediaan Barang
 * Admin dapat mengubah status barang menjadi tersedia/tidak tersedia
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();

$barang_id = intval($_GET['id'] ?? 0);
$new_status = $_GET['status'] ?? '';

if (!$barang_id || !in_array($new_status, ['active', 'inactive'])) {
    setFlashMessage('danger', 'Parameter tidak valid');
    header('Location: index.php');
    exit;
}

// Update status
$query = "UPDATE barang SET status = ? WHERE barang_id = ?";
$stmt = mysqli_prepare($connection, $query);
mysqli_stmt_bind_param($stmt, 'si', $new_status, $barang_id);

if (mysqli_stmt_execute($stmt)) {
    $status_text = $new_status === 'active' ? 'TERSEDIA' : 'TIDAK TERSEDIA';
    setFlashMessage('success', "Status barang berhasil diubah menjadi $status_text");
} else {
    setFlashMessage('danger', 'Gagal mengubah status: ' . mysqli_error($connection));
}

header('Location: index.php');
exit;
