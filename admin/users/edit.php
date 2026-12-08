<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();

$user = getCurrentUser();

// Get user ID from URL
$user_id = isset($_GET['id']) ? (int)$_GET['id'] : 0;

if ($user_id == 0) {
    setFlashMessage('error', 'ID user tidak valid!');
    header('Location: index.php');
    exit();
}

// Get user data
$query = "SELECT * FROM users WHERE user_id = $user_id";
$result = mysqli_query($connection, $query);

if (mysqli_num_rows($result) == 0) {
    setFlashMessage('error', 'User tidak ditemukan!');
    header('Location: index.php');
    exit();
}

$edit_user = mysqli_fetch_assoc($result);

// Get departemen list
$dept_query = mysqli_query($connection, "SELECT * FROM users ORDER BY departemen ASC");

// Handle form submission
if ($_SERVER['REQUEST_METHOD'] == 'POST') {
    $nama_lengkap = mysqli_real_escape_string($connection, trim($_POST['nama_lengkap']));
    $username = mysqli_real_escape_string($connection, trim($_POST['username']));
    $email = mysqli_real_escape_string($connection, trim($_POST['email']));
    $no_telepon = mysqli_real_escape_string($connection, trim($_POST['no_telepon']));
    $user_id = isset($_POST['user_id']) ? (int)$_POST['user_id'] : null;
    $role = mysqli_real_escape_string($connection, $_POST['role']);
    $status = mysqli_real_escape_string($connection, $_POST['status']);
    $password = trim($_POST['password']);
    
    // Validasi
    if (empty($nama_lengkap) || empty($username) || empty($email) || empty($role)) {
        setFlashMessage('error', 'Semua field wajib diisi!');
    } else {
        // Cek username duplikat (kecuali user ini sendiri)
        $check_username = mysqli_query($connection, "SELECT * FROM users WHERE username = '$username' AND user_id != $user_id");
        if (mysqli_num_rows($check_username) > 0) {
            setFlashMessage('error', 'Username sudah digunakan!');
        } else {
            // Cek email duplikat (kecuali user ini sendiri)
            $check_email = mysqli_query($connection, "SELECT * FROM users WHERE email = '$email' AND user_id != $user_id");
            if (mysqli_num_rows($check_email) > 0) {
                setFlashMessage('error', 'Email sudah digunakan!');
            } else {
                // Prepare update query
                $update_query = "UPDATE users SET 
                    nama_lengkap = '$nama_lengkap',
                    username = '$username',
                    email = '$email',
                    no_telepon = '$no_telepon',
                    user_id = " . ($user_id ? $user_id : 'NULL') . ",
                    role = '$role',
                    status = '$status',
                    updated_at = NOW()";
                
                // Update password jika diisi
                if (!empty($password)) {
                    $hashed_password = password_hash($password, PASSWORD_DEFAULT);
                    $update_query .= ", password = '$hashed_password'";
                }
                
                $update_query .= " WHERE user_id = $user_id";
                
                if (mysqli_query($connection, $update_query)) {
                    setFlashMessage('success', '✅ Data user berhasil diperbarui!');
                    header('Location: index.php');
                    exit();
                } else {
                    setFlashMessage('error', '❌ Gagal memperbarui user: ' . mysqli_error($connection));
                }
            }
        }
    }
}

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - Admin</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Poppins:wght@300;400;500;600;700&display=swap');
        
        :root {
            --primary: #2563eb;
            --primary-dark: #1e40af;
            --secondary: #3b82f6;
            --success: #059669;
            --warning: #d97706;
            --danger: #dc2626;
            --info: #0891b2;
            --dark: #1e293b;
            --light: #f8fafc;
        }
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Poppins', sans-serif;
            background: #f1f5f9;
            min-height: 100vh;
            position: relative;
            overflow-x: hidden;
        }
        
        body::before {
            content: '';
            position: fixed;
            top: 0;
            left: 0;
            width: 100%;
            height: 100%;
            background: linear-gradient(135deg, #e0f2fe 0%, #dbeafe 50%, #e0e7ff 100%);
            z-index: 0;
            pointer-events: none;
        }
        
        /* Sidebar styles are included from sidebar_admin.php */
        
        /* Content */
        .content {
            margin-left: 260px;
            padding: 40px;
            position: relative;
            z-index: 1;
        }
        
        .page-header {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 25px 30px;
            margin-bottom: 30px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
            display: flex;
            justify-content: space-between;
            align-items: center;
        }
        
        .page-header h2 {
            color: var(--dark);
            font-weight: 700;
            margin: 0;
            font-size: 1.75rem;
        }
        
        /* Alert */
        .alert-modern {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 15px;
            border: none;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            padding: 20px;
        }
        
        /* Form Card */
        .form-card {
            background: rgba(255, 255, 255, 0.98);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            border: 1px solid rgba(255,255,255,0.3);
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            overflow: hidden;
        }
        
        .form-card .card-header {
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            padding: 20px 30px;
            border: none;
        }
        
        .form-card .card-body {
            padding: 30px;
        }
        
        .form-label {
            font-weight: 600;
            color: var(--dark);
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .form-label i {
            color: var(--primary);
            margin-right: 5px;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e2e8f0;
            padding: 12px 15px;
            transition: all 0.3s;
            font-size: 0.95rem;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }
        
        .form-text {
            color: #64748b;
            font-size: 0.8rem;
            margin-top: 5px;
        }
        
        /* Buttons */
        .btn {
            border-radius: 10px;
            font-weight: 500;
            padding: 12px 24px;
            transition: all 0.3s;
            border: none;
        }
        
        .btn-primary {
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.3);
        }
        
        .btn-primary:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 20px rgba(37, 99, 235, 0.4);
            color: white;
        }
        
        .btn-secondary {
            background: #64748b;
            color: white;
        }
        
        .btn-secondary:hover {
            background: #475569;
            color: white;
            transform: translateY(-2px);
        }
        
        .avatar-preview {
            width: 120px;
            height: 120px;
            border-radius: 50%;
            background: linear-gradient(135deg, #eff6ff, #dbeafe);
            border: 3px solid var(--primary);
            display: flex;
            align-items: center;
            justify-content: center;
            font-size: 3rem;
            color: var(--primary);
            margin: 0 auto 20px;
            box-shadow: 0 4px 12px rgba(37, 99, 235, 0.2);
        }
        
        .required {
            color: var(--danger);
        }
        
        @media (max-width: 768px) {
            .sidebar {
                transform: translateX(-100%);
            }
            .content {
                margin-left: 0;
                padding: 20px;
            }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>

<!-- Content -->
<div class="content">
    <!-- Header -->
    <div class="page-header">
        <div>
            <h2><i class="fas fa-user-edit me-2" style="color: var(--primary);"></i>Edit User</h2>
            <p class="text-muted mb-0" style="font-size: 0.95rem;">Perbarui informasi user</p>
        </div>
        <a href="index.php" class="btn btn-secondary">
            <i class="fas fa-arrow-left me-2"></i>Kembali
        </a>
    </div>

    <!-- Flash Message -->
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-modern alert-dismissible fade show mb-4">
        <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i>
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <!-- Form -->
    <div class="form-card">
        <div class="card-header">
            <h5 class="mb-0">
                <i class="fas fa-edit me-2"></i>Form Edit User
            </h5>
        </div>
        <div class="card-body">
            <!-- Avatar Preview -->
            <div class="avatar-preview">
                <?= strtoupper(substr($edit_user['nama_lengkap'], 0, 2)) ?>
            </div>
            
            <form method="POST" action="">
                <div class="row">
                    <!-- Nama Lengkap -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-user"></i>Nama Lengkap <span class="required">*</span>
                        </label>
                        <input type="text" class="form-control" name="nama_lengkap" 
                               value="<?= htmlspecialchars($edit_user['nama_lengkap']) ?>" 
                               placeholder="Masukkan nama lengkap" required>
                    </div>
                    
                    <!-- Username -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-at"></i>Username <span class="required">*</span>
                        </label>
                        <input type="text" class="form-control" name="username" 
                               value="<?= htmlspecialchars($edit_user['username']) ?>" 
                               placeholder="Masukkan username" required>
                        <div class="form-text">Username harus unik</div>
                    </div>
                    
                    <!-- Email -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-envelope"></i>Email <span class="required">*</span>
                        </label>
                        <input type="email" class="form-control" name="email" 
                               value="<?= htmlspecialchars($edit_user['email']) ?>" 
                               placeholder="user@example.com" required>
                    </div>
                    
                    <!-- No Telepon -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-phone"></i>No. Telepon
                        </label>
                        <input type="text" class="form-control" name="no_telepon" 
                               value="<?= htmlspecialchars($edit_user['no_telepon']) ?>" 
                               placeholder="08123456789">
                    </div>
                    
                    <!-- Departemen -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-building"></i>Departemen
                        </label>
                        <select class="form-select" name="user_id">
                            <option value="">-- Pilih Departemen --</option>
                            <?php while($dept = mysqli_fetch_assoc($dept_query)): ?>
                            <option value="<?= $dept['user_id'] ?>" 
                                <?= $edit_user['user_id'] == $dept['user_id'] ? 'selected' : '' ?>>
                                <?= htmlspecialchars($dept['departemen']) ?>
                            </option>
                            <?php endwhile; ?>
                        </select>
                    </div>
                    
                    <!-- Role -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-user-tag"></i>Role <span class="required">*</span>
                        </label>
                        <select class="form-select" name="role" required>
                            <option value="">-- Pilih Role --</option>
                            <option value="Admin" <?= $edit_user['role'] == 'Admin' ? 'selected' : '' ?>>Admin</option>
                            <option value="User" <?= $edit_user['role'] == 'User' ? 'selected' : '' ?>>User</option>
                        </select>
                    </div>
                    
                    <!-- Status -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-toggle-on"></i>Status <span class="required">*</span>
                        </label>
                        <select class="form-select" name="status" required>
                            <option value="Active" <?= $edit_user['status'] == 'Active' ? 'selected' : '' ?>>Active</option>
                            <option value="Inactive" <?= $edit_user['status'] == 'Inactive' ? 'selected' : '' ?>>Inactive</option>
                            <option value="Suspended" <?= $edit_user['status'] == 'Suspended' ? 'selected' : '' ?>>Suspended</option>
                        </select>
                    </div>
                    
                    <!-- Password -->
                    <div class="col-md-6 mb-3">
                        <label class="form-label">
                            <i class="fas fa-lock"></i>Password Baru
                        </label>
                        <input type="password" class="form-control" name="password" 
                               placeholder="Kosongkan jika tidak ingin mengubah password">
                        <div class="form-text">Minimal 6 karakter. Kosongkan jika tidak ingin mengubah.</div>
                    </div>
                </div>
                
                <hr class="my-4">
                
                <div class="d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-fill">
                        <i class="fas fa-save me-2"></i>Simpan Perubahan
                    </button>
                    <a href="index.php" class="btn btn-secondary">
                        <i class="fas fa-times me-2"></i>Batal
                    </a>
                </div>
            </form>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto dismiss alerts
document.addEventListener('DOMContentLoaded', function() {
    const alerts = document.querySelectorAll('.alert');
    alerts.forEach(alert => {
        setTimeout(() => {
            const bsAlert = new bootstrap.Alert(alert);
            bsAlert.close();
        }, 5000);
    });
});
</script>

</body>
</html>