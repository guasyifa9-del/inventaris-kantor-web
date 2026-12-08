<?php
session_start();
require_once 'lib/auth.php';

if (isset($_SESSION['user_id'])) {
    logActivity('LOGOUT', 'Logout dari sistem');
}

session_destroy();
header('Location: login.php');
exit;
