<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

$id = (int)$_GET['id'];
$peminjaman = mysqli_fetch_assoc(mysqli_query($connection, "SELECT * FROM peminjaman WHERE peminjaman_id=$id AND status='pending'"));
if($peminjaman){
    $admin_id = $_SESSION['user_id'];
    
    // Determine payment status based on total_bayar
    // If total_bayar is 0, keep 'gratis'; otherwise set to 'lunas' (assuming payment is done before approval)
    $new_status_pembayaran = ($peminjaman['total_bayar'] == 0) ? 'gratis' : 'lunas';
    
    mysqli_query($connection, "UPDATE peminjaman SET status='approved', status_pembayaran='$new_status_pembayaran', approved_by=$admin_id, approved_at=NOW() WHERE peminjaman_id=$id");
    logActivity('APPROVE_PEMINJAMAN', "Menyetujui peminjaman: {$peminjaman['kode_peminjaman']}");
    setFlashMessage('success', 'Peminjaman berhasil disetujui!');
}
header('Location: index.php');
exit;
