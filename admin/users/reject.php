<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();
$id = (int)$_GET['id'];
mysqli_query($connection, "DELETE FROM users WHERE user_id=$id");
setFlashMessage('warning', 'User ditolak dan dihapus!');
header('Location: index.php');
exit;
