<?php
session_start();

// Redirect jika sudah login
if (isset($_SESSION['user_id'])) {
    if ($_SESSION['role'] == 'inventory_manager') {
        header('Location: admin/dashboard.php');
    } else {
        header('Location: user/dashboard.php');
    }
    exit;
}

$success = '';
$error = '';

// Daftar departemen
$departemen_list = ['HR', 'IT', 'Finance', 'Marketing', 'Operasional', 'Produksi', 'Lainnya'];

if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    require_once 'config/database.php';
    
    $username = trim($_POST['username'] ?? '');
    $password = trim($_POST['password'] ?? '');
    $confirm_password = trim($_POST['confirm_password'] ?? '');
    $nama_lengkap = trim($_POST['nama_lengkap'] ?? '');
    $email = trim($_POST['email'] ?? '');
    $no_telepon = trim($_POST['no_telepon'] ?? '');
    $departemen = trim($_POST['departemen'] ?? '');
    $jenis_pengguna = $_POST['jenis_pengguna'] ?? 'kepala_departemen';
    
    // Validasi
    if (empty($username) || empty($password) || empty($nama_lengkap)) {
        $error = 'Username, password, dan nama lengkap harus diisi!';
    } elseif ($password !== $confirm_password) {
        $error = 'Password dan konfirmasi password tidak sama!';
    } elseif (strlen($password) < 6) {
        $error = 'Password minimal 6 karakter!';
    } elseif (empty($departemen)) {
        $error = 'Departemen harus dipilih!';
    } else {
        // Cek username sudah ada
        $check_stmt = mysqli_prepare($connection, "SELECT user_id FROM users WHERE username = ?");
        mysqli_stmt_bind_param($check_stmt, "s", $username);
        mysqli_stmt_execute($check_stmt);
        $check_result = mysqli_stmt_get_result($check_stmt);
        
        if (mysqli_num_rows($check_result) > 0) {
            $error = 'Username sudah digunakan!';
        } else {
            // Hash password
            $hashed_password = password_hash($password, PASSWORD_DEFAULT);
            
            // Determine role and status based on jenis_pengguna
            // All registrations need approval (pending status)
            if ($jenis_pengguna == 'inventory_manager') {
                $role = 'inventory_manager';
                $status = 'pending';
                $jabatan = 'Inventory Manager';
            } else {
                $role = 'kepala_departemen';
                $status = 'pending';
                $jabatan = 'Kepala Departemen ' . $departemen;
                $jenis_pengguna = 'kepala_departemen';
            }
            
            // Insert user
            $insert_stmt = mysqli_prepare($connection, 
                "INSERT INTO users (username, password, nama_lengkap, email, no_telepon, departemen, role, status, jenis_pengguna, jabatan) 
                 VALUES (?, ?, ?, ?, ?, ?, ?, ?, ?, ?)");
            mysqli_stmt_bind_param($insert_stmt, "ssssssssss", 
                $username, $hashed_password, $nama_lengkap, $email, $no_telepon, $departemen, $role, $status, $jenis_pengguna, $jabatan);
            
            if (mysqli_stmt_execute($insert_stmt)) {
                $success = 'Pendaftaran berhasil! Akun Anda menunggu persetujuan Inventory Manager. Silakan hubungi Inventory Manager untuk aktivasi.';
                
                // Log aktivitas
                $new_id = mysqli_insert_id($connection);
                $ip = $_SERVER['REMOTE_ADDR'];
                $log_stmt = mysqli_prepare($connection, "INSERT INTO log_aktivitas (user_id, aktivitas, keterangan, ip_address) VALUES (?, 'REGISTER', ?, ?)");
                $ket = "Registrasi akun baru sebagai " . $jenis_pengguna . " di departemen " . $departemen;
                mysqli_stmt_bind_param($log_stmt, "iss", $new_id, $ket, $ip);
                mysqli_stmt_execute($log_stmt);
            } else {
                $error = 'Terjadi kesalahan saat mendaftar! Pastikan database sudah diimport.';
            }
            mysqli_stmt_close($insert_stmt);
        }
        mysqli_stmt_close($check_stmt);
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Register - Inventaris Kantor</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            min-height: 100vh;
            padding: 40px 20px;
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
        }
        
        .register-container {
            background: white;
            border-radius: 20px;
            box-shadow: 0 20px 60px rgba(0,0,0,0.3);
            overflow: hidden;
            max-width: 600px;
            margin: 0 auto;
        }
        
        .register-header {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            color: white;
            padding: 35px;
            text-align: center;
        }
        
        .register-header h2 {
            margin: 10px 0;
            font-size: 24px;
            font-weight: 700;
        }
        
        .register-header p {
            margin: 0;
            opacity: 0.9;
            font-size: 14px;
        }
        
        .register-body {
            padding: 35px;
        }
        
        .role-selector {
            display: flex;
            gap: 15px;
            margin-bottom: 25px;
            justify-content: center;
        }
        
        .role-card {
            flex: 1;
            max-width: 200px;
            border: 3px solid #e5e7eb;
            border-radius: 15px;
            padding: 20px 15px;
            text-align: center;
            cursor: pointer;
            transition: all 0.3s;
            background: white;
        }
        
        .role-card:hover {
            border-color: #667eea;
            transform: translateY(-5px);
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.2);
        }
        
        .role-card.active {
            border-color: #667eea;
            background: linear-gradient(135deg, #f0f4ff 0%, #e8f0fe 100%);
            box-shadow: 0 5px 20px rgba(102, 126, 234, 0.3);
        }
        
        .role-card input[type="radio"] {
            display: none;
        }
        
        .role-icon {
            font-size: 45px;
            margin-bottom: 10px;
        }
        
        .role-card h6 {
            font-size: 14px;
            font-weight: 700;
            margin: 0 0 5px 0;
            color: #333;
        }
        
        .role-card small {
            font-size: 11px;
            color: #666;
        }
        
        /* Role-specific colors */
        .role-card.kepala .role-icon { color: #10b981; }
        .role-card.manager .role-icon { color: #f59e0b; }
        
        .form-control, .form-select {
            border-radius: 10px;
            padding: 12px 15px;
            border: 2px solid #e5e7eb;
            font-size: 14px;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #667eea;
            box-shadow: 0 0 0 0.2rem rgba(102, 126, 234, 0.25);
        }
        
        .btn-register {
            background: linear-gradient(135deg, #667eea 0%, #764ba2 100%);
            border: none;
            padding: 14px 30px;
            font-size: 16px;
            font-weight: 600;
            border-radius: 10px;
            width: 100%;
            color: white;
            transition: all 0.3s;
        }
        
        .btn-register:hover {
            transform: translateY(-2px);
            box-shadow: 0 10px 30px rgba(102, 126, 234, 0.4);
            color: white;
        }
        
        .info-box {
            background: #fffbeb;
            border: 1px solid #fcd34d;
            border-radius: 10px;
            padding: 15px;
            margin-bottom: 20px;
        }
        
        .info-box i {
            margin-right: 8px;
        }
        
        @media (max-width: 576px) {
            .role-card {
                min-width: 100px;
                padding: 15px 10px;
            }
            
            .role-icon {
                font-size: 35px;
            }
            
            .role-card h6 {
                font-size: 12px;
            }
        }
    </style>
</head>
<body>
    <div class="register-container">
        <!-- Header -->
        <div class="register-header">
            <div style="font-size: 60px;">📦</div>
            <h2>Daftar Akun Baru</h2>
            <p>Sistem Inventaris & Surat Peminjaman Kantor</p>
        </div>
        
        <!-- Body -->
        <div class="register-body">
            <?php if ($success): ?>
            <div class="alert alert-success alert-dismissible fade show">
                <i class="fas fa-check-circle me-2"></i>
                <?= htmlspecialchars($success) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <div class="text-center">
                <a href="login.php" class="btn btn-primary btn-lg">
                    <i class="fas fa-sign-in-alt me-2"></i>Login Sekarang
                </a>
            </div>
            <?php else: ?>
            
            <?php if ($error): ?>
            <div class="alert alert-danger alert-dismissible fade show">
                <i class="fas fa-exclamation-circle me-2"></i>
                <?= htmlspecialchars($error) ?>
                <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
            </div>
            <?php endif; ?>
            
            <form method="POST" action="">
                <!-- Role Selector -->
                <label class="form-label fw-bold mb-3">Daftar sebagai:</label>
                <div class="role-selector">
                    <label class="role-card kepala active" id="role-kepala">
                        <input type="radio" name="jenis_pengguna" value="kepala_departemen" checked>
                        <div class="role-icon">🏢</div>
                        <h6>Kepala Departemen</h6>
                        <small class="text-warning"><i class="fas fa-clock"></i> Butuh approval</small>
                    </label>
                    
                    <label class="role-card manager" id="role-manager">
                        <input type="radio" name="jenis_pengguna" value="inventory_manager">
                        <div class="role-icon">👨‍💼</div>
                        <h6>Inventory Manager</h6>
                        <small class="text-warning"><i class="fas fa-clock"></i> Butuh approval</small>
                    </label>
                </div>
                
                <!-- Info box -->
                <div class="info-box" id="info-box">
                    <i class="fas fa-exclamation-triangle text-warning"></i>
                    <strong>Perhatian:</strong> Semua pendaftaran memerlukan persetujuan Inventory Manager yang aktif sebelum dapat digunakan.
                </div>
                
                <div class="row">
                    <!-- Username -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Username <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="username" required placeholder="Contoh: kepala.hr">
                    </div>
                    
                    <!-- Nama Lengkap -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Nama Lengkap <span class="text-danger">*</span></label>
                        <input type="text" class="form-control" name="nama_lengkap" required placeholder="Contoh: Budi Hartono">
                    </div>
                </div>
                
                <div class="row">
                    <!-- Password -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" name="password" required placeholder="Min. 6 karakter">
                    </div>
                    
                    <!-- Confirm Password -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Konfirmasi Password <span class="text-danger">*</span></label>
                        <input type="password" class="form-control" name="confirm_password" required placeholder="Ulangi password">
                    </div>
                </div>
                
                <!-- Email -->
                <div class="mb-3">
                    <label class="form-label fw-bold">Email</label>
                    <input type="email" class="form-control" name="email" placeholder="contoh@email.com">
                </div>
                
                <div class="row">
                    <!-- No Telepon -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">No. Telepon</label>
                        <input type="text" class="form-control" name="no_telepon" placeholder="08123456789">
                    </div>
                    
                    <!-- Departemen -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label fw-bold">Departemen <span class="text-danger">*</span></label>
                        <select class="form-select" name="departemen" required>
                            <option value="">-- Pilih Departemen --</option>
                            <?php foreach ($departemen_list as $dept): ?>
                            <option value="<?= $dept ?>"><?= $dept ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
                
                <!-- Submit -->
                <button type="submit" class="btn btn-register">
                    <i class="fas fa-user-plus me-2"></i>DAFTAR SEKARANG
                </button>
            </form>
            
            <div class="text-center mt-4">
                <p class="text-muted mb-2">Sudah punya akun?</p>
                <a href="login.php" class="text-decoration-none fw-bold" style="color: #667eea;">
                    <i class="fas fa-sign-in-alt me-1"></i>Login Sekarang
                </a>
            </div>
            
            <?php endif; ?>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        document.querySelectorAll('.role-card').forEach(card => {
            card.addEventListener('click', function() {
                // Remove active from all
                document.querySelectorAll('.role-card').forEach(c => c.classList.remove('active'));
                // Add active to clicked
                this.classList.add('active');
                // Check the radio
                this.querySelector('input[type="radio"]').checked = true;
            });
        });
    </script>
</body>
</html>
