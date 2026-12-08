<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireUser();
$user = getCurrentUser();

$error_profile = '';
$error_password = '';

// Handle profile update
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $nama_lengkap = trim($_POST['nama_lengkap']);
    $email = trim($_POST['email']);
    $no_telepon = trim($_POST['no_telepon']);
    $departemen = trim($_POST['departemen']);
    $current_foto = trim($_POST['current_foto']);
    
    // Validation
    if (empty($nama_lengkap) || empty($email)) {
        $error_profile = 'Nama dan email harus diisi!';
    } elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error_profile = 'Format email tidak valid!';
    } else {
        // Check email uniqueness
        $check = mysqli_query($connection, "SELECT user_id FROM users WHERE email = '$email' AND user_id != {$user['user_id']}");
        if (mysqli_num_rows($check) > 0) {
            $error_profile = 'Email sudah digunakan user lain!';
        } else {
            // Handle photo upload
            $foto_profil = $current_foto;
            if (isset($_FILES['foto_profil']) && $_FILES['foto_profil']['error'] == 0) {
                $allowed_types = ['image/jpeg', 'image/png', 'image/gif'];
                $max_size = 2 * 1024 * 1024; // 2MB
                
                if (!in_array($_FILES['foto_profil']['type'], $allowed_types)) {
                    $error_profile = 'Hanya file gambar (JPEG, PNG, GIF) yang diperbolehkan!';
                } elseif ($_FILES['foto_profil']['size'] > $max_size) {
                    $error_profile = 'Ukuran file maksimal 2MB!';
                } else {
                    // Generate unique filename
                    $extension = pathinfo($_FILES['foto_profil']['name'], PATHINFO_EXTENSION);
                    $new_filename = 'profile_' . $user['user_id'] . '_' . time() . '.' . $extension;
                    $upload_dir = __DIR__ . '/../../uploads/profiles/';
                    
                    // Create directory if not exists
                    if (!is_dir($upload_dir)) {
                        mkdir($upload_dir, 0755, true);
                    }
                    
                    $upload_path = $upload_dir . $new_filename;
                    
                    // Delete old photo if exists
                    if (!empty($current_foto) && file_exists($upload_dir . $current_foto)) {
                        unlink($upload_dir . $current_foto);
                    }
                    
                    // Move uploaded file
                    if (move_uploaded_file($_FILES['foto_profil']['tmp_name'], $upload_path)) {
                        $foto_profil = $new_filename;
                    } else {
                        $error_profile = 'Gagal mengupload foto profil!';
                    }
                }
            }
            
            if (empty($error_profile)) {
                $stmt = mysqli_prepare($connection, "UPDATE users SET nama_lengkap = ?, email = ?, no_telepon = ?, departemen = ?, foto_profil = ? WHERE user_id = ?");
                mysqli_stmt_bind_param($stmt, "sssssi", $nama_lengkap, $email, $no_telepon, $departemen, $foto_profil, $user['user_id']);
                
                if (mysqli_stmt_execute($stmt)) {
                    // Update session data
                    $_SESSION['user']['nama_lengkap'] = $nama_lengkap;
                    $_SESSION['user']['email'] = $email;
                    $_SESSION['user']['no_telepon'] = $no_telepon;
                    $_SESSION['user']['departemen'] = $departemen;
                    $_SESSION['user']['foto_profil'] = $foto_profil;
                    
                    logActivity('UPDATE_PROFILE', "User updated profile");
                    setFlashMessage('success', 'Profil berhasil diupdate!');
                    header('Location: index.php');
                    exit;
                } else {
                    $error_profile = 'Gagal update profil!';
                }
            }
        }
    }
}

// Handle password change
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $old_password = $_POST['old_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];
    
    if (empty($old_password) || empty($new_password) || empty($confirm_password)) {
        $error_password = 'Semua field password harus diisi!';
    } elseif (!password_verify($old_password, $user['password'])) {
        $error_password = 'Password lama salah!';
    } elseif (strlen($new_password) < 6) {
        $error_password = 'Password baru minimal 6 karakter!';
    } elseif ($new_password !== $confirm_password) {
        $error_password = 'Password baru dan konfirmasi tidak cocok!';
    } else {
        $hashed = password_hash($new_password, PASSWORD_DEFAULT);
        mysqli_query($connection, "UPDATE users SET password = '$hashed' WHERE user_id = {$user['user_id']}");
        
        logActivity('CHANGE_PASSWORD', "User changed password");
        setFlashMessage('success', 'Password berhasil diubah!');
        header('Location: index.php');
        exit;
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Profil Saya - Inventaris</title>
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.0.0/css/all.min.css">
    <style>
        @import url('https://fonts.googleapis.com/css2?family=Inter:wght@300;400;500;600;700;800&display=swap');
        
        * {
            margin: 0;
            padding: 0;
            box-sizing: border-box;
        }
        
        body {
            font-family: 'Inter', 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            background: #f8fafc;
            min-height: 100vh;
            overflow-x: hidden;
        }
        
        /* Page Header */
        .page-header {
            background: white;
            border-radius: 16px;
            padding: 28px;
            margin-bottom: 25px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            display: flex;
            justify-content: space-between;
            align-items: center;
            flex-wrap: wrap;
            gap: 20px;
        }
        
        .page-header h2 {
            color: #1f2937;
            font-weight: 700;
            margin: 0;
            font-size: 1.6rem;
            display: flex;
            align-items: center;
            gap: 12px;
        }
        
        .page-header p {
            color: #6b7280;
            margin: 0;
            font-size: 0.95rem;
        }
        
        /* Alert */
        .alert {
            border-radius: 10px;
            border: none;
            padding: 12px 18px;
            margin-bottom: 20px;
            font-size: 0.9rem;
        }
        
        /* Card Styles */
        .card {
            background: white;
            border-radius: 14px;
            box-shadow: 0 2px 10px rgba(0,0,0,0.08);
            margin-bottom: 20px;
            overflow: hidden;
            transition: all 0.3s ease;
            border: 1px solid #e5e7eb;
        }
        
        .card:hover {
            box-shadow: 0 6px 20px rgba(59, 130, 246, 0.15);
            border-color: #3b82f6;
        }
        
        .card-header {
            background: linear-gradient(135deg, #1e40af, #3b82f6);
            color: white;
            border: none;
            padding: 18px 25px;
            font-size: 1.15rem;
            font-weight: 700;
        }
        
        .card-header.bg-warning {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }
        
        .card-body {
            padding: 25px;
        }
        
        /* Profile Photo Section */
        .profile-photo-section {
            text-align: center;
            padding: 25px;
            border-bottom: 1px solid #f3f4f6;
            margin-bottom: 25px;
        }
        
        .profile-photo {
            width: 100px;
            height: 100px;
            border-radius: 50%;
            object-fit: cover;
            border: 3px solid #3b82f6;
            margin: 0 auto 15px;
            background: #e5e7eb;
            display: flex;
            align-items: center;
            justify-content: center;
            color: #9ca3af;
            font-size: 2.5rem;
            box-shadow: 0 4px 12px rgba(59, 130, 246, 0.2);
        }
        
        .profile-name {
            font-weight: 700;
            color: #1f2937;
            font-size: 1.2rem;
            margin-bottom: 5px;
        }
        
        .profile-email {
            color: #6b7280;
            font-size: 0.9rem;
        }
        
        /* Form Styles */
        .form-label {
            font-weight: 600;
            color: #1f2937;
            margin-bottom: 8px;
            font-size: 0.9rem;
        }
        
        .form-control, .form-select {
            border: 1px solid #e5e7eb;
            border-radius: 8px;
            padding: 10px 15px;
            font-size: 0.9rem;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: #3b82f6;
            box-shadow: 0 0 0 3px rgba(59, 130, 246, 0.1);
        }
        
        .btn {
            padding: 10px 22px;
            border-radius: 8px;
            font-weight: 600;
            font-size: 0.9rem;
            border: none;
            transition: all 0.3s ease;
        }
        
        .btn-success {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(16, 185, 129, 0.3);
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
        }
        
        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 15px rgba(245, 158, 11, 0.3);
        }
        
        .btn-outline-secondary {
            border-color: #e5e7eb;
            color: #6b7280;
        }
        
        .input-group-text {
            background: #f9fafb;
            border-color: #e5e7eb;
            border-radius: 8px 0 0 8px;
        }
        
        /* Info Card */
        .info-card {
            background: #f9fafb;
            border-radius: 12px;
            padding: 20px;
            margin-top: 15px;
            border: 1px solid #e5e7eb;
        }
        
        .info-card h6 {
            color: #1f2937;
            font-weight: 600;
            font-size: 0.95rem;
            margin-bottom: 10px;
        }
        
        .info-row {
            display: flex;
            justify-content: space-between;
            padding: 8px 0;
            font-size: 0.85rem;
            border-bottom: 1px solid #f3f4f6;
        }
        
        .info-row:last-child {
            border-bottom: none;
        }
        
        .info-row strong {
            color: #1f2937;
        }
        
        .badge-sm {
            padding: 5px 10px;
            font-size: 0.75rem;
            border-radius: 6px;
            font-weight: 600;
        }
        
        /* Responsive */
        @media (max-width: 768px) {
            .profile-photo {
                width: 80px;
                height: 80px;
                font-size: 2rem;
            }
            
            .page-header {
                flex-direction: column;
                text-align: center;
            }
        }
    </style>
</head>
<body>

<!-- Sidebar -->
<?php include __DIR__ . '/../../views/default/sidebar_user.php'; ?>

<!-- Main Content -->
<div class="main-content">
    <?php 
    $navbar_path = $_SERVER['DOCUMENT_ROOT'] . '/inventaris/views/default/navbar_user.php';
    if (file_exists($navbar_path)) {
        include $navbar_path;
    }
    ?>
    <div class="container-fluid">
        <!-- Page Header -->
        <div class="page-header">
            <div>
                <h2><i class="fas fa-user-circle"></i> Profil Saya</h2>
                <p class="mb-0">Update informasi profil dan ganti password</p>
            </div>
        </div>

        <!-- Flash Message -->
        <?php $flash = getFlashMessage(); ?>
        <?php if ($flash): ?>
        <div class="alert alert-<?= $flash['type'] ?> alert-dismissible fade show">
            <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i>
            <span><?= htmlspecialchars($flash['message']) ?></span>
            <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
        </div>
        <?php endif; ?>

        <div class="row">
            <!-- Update Profil -->
            <div class="col-lg-6 mb-4">
                <div class="card">
                    <div class="card-header">
                        <i class="fas fa-user-edit me-2"></i> Update Profil
                    </div>
                    <div class="card-body">
                        <?php if ($error_profile): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error_profile) ?>
                        </div>
                        <?php endif; ?>

                        <form method="POST" enctype="multipart/form-data">
                            <!-- Profile Photo Section -->
                            <div class="profile-photo-section">
                                <?php 
                                $foto_path = !empty($user['foto_profil']) ? '/inventaris/uploads/profiles/' . $user['foto_profil'] : '';
                                $foto_exists = !empty($foto_path) && file_exists(__DIR__ . '/../../uploads/profiles/' . $user['foto_profil']);
                                ?>
                                <div class="profile-photo">
                                    <?php if ($foto_exists): ?>
                                        <img src="<?= $foto_path ?>" alt="Foto Profil" style="width:100%;height:100%;border-radius:50%;object-fit:cover;">
                                    <?php else: ?>
                                        <i class="fas fa-user"></i>
                                    <?php endif; ?>
                                </div>
                                <div class="profile-name"><?= htmlspecialchars($user['nama_lengkap']) ?></div>
                                <div class="profile-email"><?= htmlspecialchars($user['email']) ?></div>
                                
                                <div class="mt-3">
                                    <input type="file" class="form-control" name="foto_profil" accept="image/*">
                                    <small class="text-muted d-block mt-2">Max 2MB (JPEG, PNG, GIF)</small>
                                    <input type="hidden" name="current_foto" value="<?= htmlspecialchars($user['foto_profil']) ?>">
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Username</label>
                                <input type="text" class="form-control" value="<?= htmlspecialchars($user['username']) ?>" disabled>
                                <small class="text-muted">Username tidak dapat diubah</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                <input type="text" class="form-control" name="nama_lengkap" 
                                       value="<?= htmlspecialchars($user['nama_lengkap']) ?>" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Email <span class="text-danger">*</span></label>
                                <input type="email" class="form-control" name="email" 
                                       value="<?= htmlspecialchars($user['email']) ?>" required>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">No. Telepon</label>
                                <input type="text" class="form-control" name="no_telepon" 
                                       value="<?= htmlspecialchars($user['no_telepon']) ?>" 
                                       placeholder="08xx xxxx xxxx">
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Departemen</label>
                                <select class="form-select" name="departemen">
                                    <option value="IT" <?= $user['departemen'] == 'IT' ? 'selected' : '' ?>>IT</option>
                                    <option value="HR" <?= $user['departemen'] == 'HR' ? 'selected' : '' ?>>HR</option>
                                    <option value="Finance" <?= $user['departemen'] == 'Finance' ? 'selected' : '' ?>>Finance</option>
                                    <option value="Marketing" <?= $user['departemen'] == 'Marketing' ? 'selected' : '' ?>>Marketing</option>
                                    <option value="Operational" <?= $user['departemen'] == 'Operational' ? 'selected' : '' ?>>Operational</option>
                                    <option value="General Affairs" <?= $user['departemen'] == 'General Affairs' ? 'selected' : '' ?>>General Affairs</option>
                                    <option value="Management" <?= $user['departemen'] == 'Management' ? 'selected' : '' ?>>Management</option>
                                </select>
                                <small class="text-muted">Pilih departemen Anda</small>
                            </div>

                            <button type="submit" name="update_profile" class="btn btn-success w-100">
                                <i class="fas fa-save me-2"></i> Simpan Profil
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Ganti Password & Info -->
            <div class="col-lg-6 mb-4">
                <!-- Ganti Password -->
                <div class="card">
                    <div class="card-header bg-warning">
                        <i class="fas fa-key me-2"></i> Ganti Password
                    </div>
                    <div class="card-body">
                        <?php if ($error_password): ?>
                        <div class="alert alert-danger">
                            <i class="fas fa-exclamation-circle me-2"></i><?= htmlspecialchars($error_password) ?>
                        </div>
                        <?php endif; ?>

                        <form method="POST">
                            <div class="mb-3">
                                <label class="form-label">Password Lama <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="old_password" id="old_password" required>
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('old_password', 'icon_old')">
                                        <i class="fas fa-eye" id="icon_old"></i>
                                    </button>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Password Baru <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="new_password" id="new_password" required minlength="6">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('new_password', 'icon_new')">
                                        <i class="fas fa-eye" id="icon_new"></i>
                                    </button>
                                </div>
                                <small class="text-muted d-block mt-1">Minimal 6 karakter</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Konfirmasi Password Baru <span class="text-danger">*</span></label>
                                <div class="input-group">
                                    <input type="password" class="form-control" name="confirm_password" id="confirm_password" required minlength="6">
                                    <button class="btn btn-outline-secondary" type="button" onclick="togglePassword('confirm_password', 'icon_confirm')">
                                        <i class="fas fa-eye" id="icon_confirm"></i>
                                    </button>
                                </div>
                            </div>

                            <button type="submit" name="change_password" class="btn btn-warning w-100">
                                <i class="fas fa-lock me-2"></i> Ubah Password
                            </button>
                        </form>
                    </div>
                </div>

                <!-- Info Card -->
                <div class="card mt-4">
                    <div class="card-header">
                        <i class="fas fa-info-circle me-2"></i> Informasi Akun
                    </div>
                    <div class="card-body">
                        <div class="info-card">
                            <div class="info-row">
                                <strong>Role:</strong>
                                <span class="badge bg-success badge-sm">User</span>
                            </div>
                            <div class="info-row">
                                <strong>Status:</strong>
                                <span class="badge bg-success badge-sm">Active</span>
                            </div>
                            <div class="info-row">
                                <strong>Terdaftar:</strong>
                                <span><?= date('d M Y', strtotime($user['created_at'])) ?></span>
                            </div>
                            <div class="info-row">
                                <strong>Terakhir Login:</strong>
                                <span><?= $user['last_login'] ? date('d M Y H:i', strtotime($user['last_login'])) : '-' ?></span>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
function togglePassword(inputId, iconId) {
    const input = document.getElementById(inputId);
    const icon = document.getElementById(iconId);
    
    if (input.type === 'password') {
        input.type = 'text';
        icon.classList.remove('fa-eye');
        icon.classList.add('fa-eye-slash');
    } else {
        input.type = 'password';
        icon.classList.remove('fa-eye-slash');
        icon.classList.add('fa-eye');
    }
}
</script>

</body>
</html>