<?php
// lib/auth.php - Authentication with Role-Based Access Control
// Updated for: inventory_manager & kepala_departemen roles only

require_once __DIR__ . '/../config/database.php';

/**
 * Check if user is logged in
 */
function requireAuth() {
    if (!isset($_SESSION['user_id'])) {
        header('Location: /inventaris/login.php');
        exit;
    }
}

/**
 * Check if user can access inventory manager panel (admin panel)
 * Only allows: inventory_manager role
 */
function requireAdmin() {
    requireAuth();
    
    $role = $_SESSION['role'] ?? 'kepala_departemen';
    $jenis_pengguna = $_SESSION['jenis_pengguna'] ?? 'kepala_departemen';
    
    // Only inventory_manager can access admin panel
    if ($role != 'inventory_manager' && $jenis_pengguna != 'inventory_manager') {
        $_SESSION['error_message'] = 'Akses ditolak! Halaman ini hanya untuk Inventory Manager.';
        header('Location: /inventaris/user/dashboard.php');
        exit;
    }
}

/**
 * Check if user is kepala_departemen (redirects inventory_manager to admin)
 */
function requireUser() {
    requireAuth();
    
    $role = $_SESSION['role'] ?? 'kepala_departemen';
    $jenis_pengguna = $_SESSION['jenis_pengguna'] ?? 'kepala_departemen';
    
    // Inventory manager should use admin dashboard
    if ($role == 'inventory_manager' || $jenis_pengguna == 'inventory_manager') {
        header('Location: /inventaris/admin/dashboard.php');
        exit;
    }
    
    // kepala_departemen stays here
}

/**
 * Check if current user is inventory manager
 */
function isInventoryManager() {
    return isset($_SESSION['role']) && $_SESSION['role'] == 'inventory_manager';
}

/**
 * Legacy alias - check if current user is admin (inventory manager)
 */
function isAdmin() {
    return isInventoryManager();
}

/**
 * Check if current user is kepala departemen
 */
function isKepalaDepartemen() {
    return isset($_SESSION['jenis_pengguna']) && $_SESSION['jenis_pengguna'] == 'kepala_departemen';
}

/**
 * Legacy alias - check if current user is kepala inventaris (now inventory_manager)
 */
function isKepalaInventaris() {
    return isInventoryManager();
}

/**
 * Check if current user can create surat peminjaman (Kepala Departemen only)
 */
function canCreateSuratPeminjaman() {
    return isKepalaDepartemen();
}

/**
 * Check if current user can approve surat peminjaman (Inventory Manager only)
 */
function canApproveSuratPeminjaman() {
    return isInventoryManager();
}

/**
 * Legacy alias - check if current user is regular user (now kepala_departemen)
 */
function isUser() {
    return isKepalaDepartemen();
}

/**
 * Get current user data
 */
function getCurrentUser() {
    global $connection;
    
    if (!isset($_SESSION['user_id'])) {
        return null;
    }
    
    $stmt = mysqli_prepare($connection, "SELECT * FROM users WHERE user_id = ?");
    mysqli_stmt_bind_param($stmt, "i", $_SESSION['user_id']);
    mysqli_stmt_execute($stmt);
    $result = mysqli_stmt_get_result($stmt);
    $user = mysqli_fetch_assoc($result);
    mysqli_stmt_close($stmt);
    
    return $user;
}

/**
 * Log user activity
 */
function logActivity($aktivitas, $keterangan = '') {
    global $connection;
    
    if (!isset($_SESSION['user_id'])) {
        return false;
    }
    
    $user_id = $_SESSION['user_id'];
    $ip = $_SERVER['REMOTE_ADDR'];
    
    $stmt = mysqli_prepare($connection, 
        "INSERT INTO log_aktivitas (user_id, aktivitas, keterangan, ip_address) VALUES (?, ?, ?, ?)");
    mysqli_stmt_bind_param($stmt, "isss", $user_id, $aktivitas, $keterangan, $ip);
    $result = mysqli_stmt_execute($stmt);
    mysqli_stmt_close($stmt);
    
    return $result;
}

/**
 * Check if user can access a resource
 * For example, user can only edit their own peminjaman
 */
function canAccess($resource_user_id) {
    // Inventory Manager can access everything
    if (isInventoryManager()) {
        return true;
    }
    
    // Kepala Departemen can only access their own resources
    return isset($_SESSION['user_id']) && $_SESSION['user_id'] == $resource_user_id;
}

/**
 * Sanitize input
 */
function sanitize($data) {
    $data = trim($data);
    $data = stripslashes($data);
    $data = htmlspecialchars($data, ENT_QUOTES, 'UTF-8');
    return $data;
}

/**
 * Redirect helper
 */
function redirect($url) {
    header('Location: ' . $url);
    exit;
}

/**
 * Set flash message
 */
function setFlashMessage($type, $message) {
    $_SESSION['flash_type'] = $type; // success, error, warning, info
    $_SESSION['flash_message'] = $message;
}

/**
 * Get and clear flash message
 */
function getFlashMessage() {
    if (isset($_SESSION['flash_message'])) {
        $message = [
            'type' => $_SESSION['flash_type'] ?? 'info',
            'message' => $_SESSION['flash_message']
        ];
        unset($_SESSION['flash_type'], $_SESSION['flash_message']);
        return $message;
    }
    return null;
}

/**
 * Get role display label
 */
function getRoleLabel($role) {
    $labels = [
        'inventory_manager' => 'Inventory Manager',
        'kepala_departemen' => 'Kepala Departemen'
    ];
    return $labels[$role] ?? ucfirst($role);
}
