<?php
session_start();
require_once __DIR__ . '/config/database.php';
require_once __DIR__ . '/lib/functions.php';
require_once __DIR__ . '/lib/auth.php';

// If already logged in, redirect based on role
if (isset($_SESSION['user_id'])) {
    $role = $_SESSION['role'] ?? 'kepala_departemen';
    if ($role == 'inventory_manager') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: user/dashboard.php');
    }
    exit;
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $username_or_email = trim($_POST['username']);
    $password = $_POST['password'];
    
    if (empty($username_or_email) || empty($password)) {
        $error = 'Username/email dan password harus diisi!';
    } else {
        // Check login
        $stmt = mysqli_prepare($connection, "SELECT * FROM users WHERE username = ? OR email = ?");
        mysqli_stmt_bind_param($stmt, "ss", $username_or_email, $username_or_email);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        if ($user = mysqli_fetch_assoc($result)) {
            if (password_verify($password, $user['password'])) {
                // Check status
                if ($user['status'] == 'active') {
                    // Login success - store all relevant session data
                    $_SESSION['user_id'] = $user['user_id'];
                    $_SESSION['username'] = $user['username'];
                    $_SESSION['nama_lengkap'] = $user['nama_lengkap'];
                    $_SESSION['role'] = $user['role'];
                    $_SESSION['email'] = $user['email'];
                    $_SESSION['departemen'] = $user['departemen'] ?? '';
                    $_SESSION['jenis_pengguna'] = $user['jenis_pengguna'] ?? 'kepala_departemen';
                    $_SESSION['jabatan'] = $user['jabatan'] ?? '';
                    
                    // Update last login
                    mysqli_query($connection, "UPDATE users SET last_login = NOW() WHERE user_id = {$user['user_id']}");
                    
                    // Log activity
                    logActivity('LOGIN', "User {$user['username']} logged in as {$user['role']}");
                    
                    // Redirect based on role
                    if ($user['role'] == 'inventory_manager') {
                        header('Location: admin/dashboard.php');
                    } else {
                        header('Location: user/dashboard.php');
                    }
                    exit;
                } elseif ($user['status'] == 'pending') {
                    $error = 'Akun Anda belum diaktifkan. Menunggu persetujuan Inventory Manager.';
                } elseif ($user['status'] == 'blocked') {
                    $error = 'Akun Anda diblokir. Hubungi Inventory Manager.';
                } else {
                    $error = 'Status akun tidak valid.';
                }
            } else {
                $error = 'Password salah!';
            }
        } else {
            $error = 'Username/email tidak ditemukan!';
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0, maximum-scale=1.0, user-scalable=no">
    <title>Login - Inventaris Kantor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            padding: 20px;
        }
        
        .login-container {
            width: 100%;
            max-width: 450px;
            background: white;
            border-radius: 20px;
            box-shadow: 0 10px 40px rgba(0,0,0,0.2);
            overflow: hidden;
        }
        
        .login-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            padding: 30px;
            text-align: center;
            color: white;
        }
        
        .login-header h2 {
            margin: 10px 0;
            font-size: 24px;
            font-weight: 700;
        }
        
        .login-header p {
            margin: 0;
            opacity: 0.9;
            font-size: 14px;
        }
        
        .role-selector {
            display: flex;
            gap: 15px;
            justify-content: center;
            margin: 20px 0;
        }
        
        .role-card {
            background: white;
            border: 2px solid transparent;
            border-radius: 15px;
            padding: 20px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            flex: 1;
            max-width: 150px;
        }
        
        .role-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 5px 20px rgba(0,0,0,0.1);
        }
        
        .role-card.active {
            border-color: #667eea;
            background: #f0f4ff;
        }
        
        .role-card i {
            font-size: 40px;
            margin-bottom: 10px;
        }
        
        .role-card.kepala i {
            color: #10b981;
        }
        
        .role-card.manager i {
            color: #f59e0b;
        }
        
        .role-card h5 {
            font-size: 14px;
            font-weight: 600;
            margin: 0;
        }
        
        .role-card p {
            font-size: 11px;
            color: #666;
            margin: 5px 0 0 0;
        }
        
        .login-body {
            padding: 30px;
        }
        
        .form-control {
            border-radius: 10px;
            padding: 12px 15px;
            border: 1px solid #ddd;
            font-size: 14px;
        }
        
        .form-control:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .input-group-text {
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-radius: 10px 0 0 10px;
        }
        
        .btn-login {
            width: 100%;
            padding: 12px;
            border-radius: 10px;
            font-weight: 600;
            font-size: 16px;
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            color: white;
            transition: all 0.3s;
        }
        
        .btn-login:hover {
            transform: translateY(-2px);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.4);
        }
        
        .toggle-password {
            cursor: pointer;
            background: #f8f9fa;
            border: 1px solid #ddd;
            border-left: none;
            border-radius: 0 10px 10px 0;
        }
        
        .alert {
            border-radius: 10px;
            font-size: 14px;
        }
        
        .register-link {
            text-align: center;
            margin-top: 20px;
            padding-top: 20px;
            border-top: 1px solid #eee;
        }
        
        .register-link a {
            color: #667eea;
            font-weight: 600;
            text-decoration: none;
        }
        
        .demo-accounts {
            background: #f8f9fa;
            border-radius: 10px;
            padding: 15px;
            margin-top: 15px;
            font-size: 12px;
        }
        
        .demo-accounts h6 {
            font-size: 13px;
            font-weight: 600;
            margin-bottom: 10px;
        }
        
        .demo-accounts div {
            margin: 5px 0;
        }
        
        @media (max-width: 576px) {
            .login-container {
                max-width: 100%;
                border-radius: 15px;
            }
            
            .login-header {
                padding: 20px;
            }
            
            .login-header h2 {
                font-size: 20px;
            }
            
            .login-body {
                padding: 20px;
            }
            
            .role-card {
                padding: 15px;
                max-width: 120px;
            }
            
            .role-card i {
                font-size: 30px;
            }
            
            .role-card h5 {
                font-size: 12px;
            }
            
            .role-card p {
                font-size: 10px;
            }
        }
    </style>
</head>
<body>

<div class="login-container">
    <div class="login-header">
        <i class="fas fa-box fa-3x"></i>
        <h2>INVENTARIS KANTOR</h2>
        <p>Manajemen Inventaris & Peminjaman Barang</p>
        
        <div class="role-selector">
            <div class="role-card kepala active" onclick="selectRole('kepala')">
                <i class="fas fa-building"></i>
                <h5>Kepala Departemen</h5>
                <p>Peminjam barang</p>
            </div>
            <div class="role-card manager" onclick="selectRole('manager')">
                <i class="fas fa-user-tie"></i>
                <h5>Inventory Manager</h5>
                <p>Kelola sistem</p>
            </div>
        </div>
    </div>
    
    <div class="login-body">
        <?php if ($error): ?>
        <div class="alert alert-danger alert-dismissible fade show">
            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error) ?>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>
        
        <form method="POST">
            <div class="mb-3">
                <label class="form-label fw-bold">Username atau Email</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-user"></i></span>
                    <input type="text" class="form-control" name="username" placeholder="Masukkan username" required autofocus>
                </div>
            </div>
            
            <div class="mb-3">
                <label class="form-label fw-bold">Password</label>
                <div class="input-group">
                    <span class="input-group-text"><i class="fas fa-lock"></i></span>
                    <input type="password" class="form-control" name="password" id="password" placeholder="Masukkan password" required>
                    <button class="btn toggle-password" type="button" onclick="togglePassword()">
                        <i class="fas fa-eye" id="toggleIcon"></i>
                    </button>
                </div>
            </div>
            
            <button type="submit" class="btn btn-login">
                <i class="fas fa-sign-in-alt me-2"></i>LOGIN
            </button>
        </form>
        
        <div class="register-link">
            Belum punya akun? 
            <a href="register.php"><i class="fas fa-user-plus me-1"></i>Daftar Sekarang</a>
        </div>
        
        <div class="demo-accounts">
            <h6><i class="fas fa-info-circle me-2"></i>Contoh Akun:</h6>
            <div><strong>Inventory Manager:</strong> inventory_manager / password</div>
            <div><strong>Kepala HR:</strong> kepala_hr / password</div>
            <div><strong>Kepala Finance:</strong> kepala_finance / password</div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePassword() {
    const password = document.getElementById('password');
    const icon = document.getElementById('toggleIcon');
    
    if (password.type === 'password') {
        password.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        password.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}

function selectRole(role) {
    document.querySelectorAll('.role-card').forEach(card => {
        card.classList.remove('active');
    });
    
    const selectedCard = document.querySelector('.role-card.' + role);
    selectedCard.classList.add('active');
}

// Auto dismiss alert
setTimeout(() => {
    const alert = document.querySelector('.alert');
    if (alert) {
        const bsAlert = new bootstrap.Alert(alert);
        bsAlert.close();
    }
}, 5000);
</script>
</body>
</html>
