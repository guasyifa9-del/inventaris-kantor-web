<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();
$id = (int)$_GET['id'];
mysqli_query($connection, "UPDATE users SET status='blocked' WHERE user_id=$id");
setFlashMessage('warning', 'User berhasil diblokir!');
header('Location: index.php');
exit;
