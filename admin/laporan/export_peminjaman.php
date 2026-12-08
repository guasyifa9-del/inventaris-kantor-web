<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

$start_date = $_GET['start_date'] ?? date('Y-m-01');
$end_date = $_GET['end_date'] ?? date('Y-m-d');
$status = $_GET['status'] ?? '';

$query = "SELECT p.*, u.nama_lengkap, u.email FROM peminjaman p LEFT JOIN users u ON p.user_id=u.user_id WHERE DATE(p.tanggal_pinjam) BETWEEN '$start_date' AND '$end_date'";
if($status) $query .= " AND p.status='$status'";
$query .= " ORDER BY p.tanggal_pinjam DESC";
$result = mysqli_query($connection, $query);

header('Content-Type: text/csv; charset=utf-8');
header('Content-Disposition: attachment; filename=laporan_peminjaman_'.$start_date.'_'.$end_date.'.csv');
$output = fopen('php://output', 'w');
fprintf($output, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
fputcsv($output, ['Tanggal Pinjam','Kode','Peminjam','Email','Durasi (hari)','Biaya Sewa','Deposit','Total Bayar','Status','Status Bayar']);
while($row = mysqli_fetch_assoc($result)){
    fputcsv($output, [
        date('d/m/Y',strtotime($row['tanggal_pinjam'])),
        $row['kode_peminjaman'],
        $row['nama_lengkap'],
        $row['email'],
        $row['durasi_hari'],
        $row['biaya_sewa'],
        $row['biaya_deposit'],
        $row['total_bayar'],
        $row['status'],
        $row['status_pembayaran']
    ]);
}
fclose($output);
exit;
