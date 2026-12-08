<?php
/**
 * ============================================================================
 * ADMIN USERS EDIT - Update Role/Jabatan untuk Kepala Departemen
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$user = getCurrentUser();

$user_id = (int)($_GET['id'] ?? 0);
if (!$user_id) {
    header('Location: index.php');
    exit();
}

// Get user data
$query = "SELECT * FROM users WHERE user_id = $user_id";
$result = mysqli_query($connection, $query);
$edit_user = mysqli_fetch_assoc($result);

if (!$edit_user) {
    header('Location: index.php');
    exit();
}

// Process form
$error = '';
$success = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $nama_lengkap = mysqli_real_escape_string($connection, $_POST['nama_lengkap']);
    $email = mysqli_real_escape_string($connection, $_POST['email']);
    $no_telepon = mysqli_real_escape_string($connection, $_POST['no_telepon']);
    $departemen = mysqli_real_escape_string($connection, $_POST['departemen']);
    $jabatan = mysqli_real_escape_string($connection, $_POST['jabatan']);
    $jenis_pengguna = mysqli_real_escape_string($connection, $_POST['jenis_pengguna']);
    
    // Validate
    if (empty($nama_lengkap) || empty($departemen)) {
        $error = 'Nama lengkap dan departemen tidak boleh kosong';
    } else {
        $update_query = "
            UPDATE users SET 
                nama_lengkap = '$nama_lengkap',
                email = '$email',
                no_telepon = '$no_telepon',
                departemen = '$departemen',
                jabatan = '$jabatan',
                jenis_pengguna = '$jenis_pengguna'
            WHERE user_id = $user_id
        ";
        
        if (mysqli_query($connection, $update_query)) {
            $success = 'User berhasil diperbarui';
            // Refresh data
            $result = mysqli_query($connection, "SELECT * FROM users WHERE user_id = $user_id");
            $edit_user = mysqli_fetch_assoc($result);
        } else {
            $error = 'Error: ' . mysqli_error($connection);
        }
    }
}

// Get all departments for reference
$dept_query = "SELECT DISTINCT departemen FROM users WHERE departemen IS NOT NULL ORDER BY departemen";
$dept_result = mysqli_query($connection, $dept_query);
$departments = [];
while ($row = mysqli_fetch_assoc($dept_result)) {
    $departments[] = $row['departemen'];
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Edit User - Inventaris Kantor</title>
    <link href="../../assets/css/style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        .role-badge {
            display: inline-block;
            padding: 5px 10px;
            border-radius: 20px;
            font-size: 12px;
            font-weight: 500;
        }
        .role-staff { background-color: #e3f2fd; color: #1976d2; }
        .role-kepala { background-color: #fff3e0; color: #f57c00; }
        .role-inventaris { background-color: #f3e5f5; color: #7b1fa2; }
        .role-admin { background-color: #ffebee; color: #c62828; }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include '../../views/default/sidebar_admin.php'; ?>
            
            <main class="col-md-9 ms-sm-auto px-md-4 py-4 main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="mb-1">Edit User</h2>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0">
                                <li class="breadcrumb-item"><a href="../../index.php">Home</a></li>
                                <li class="breadcrumb-item"><a href="index.php">Users</a></li>
                                <li class="breadcrumb-item active">Edit</li>
                            </ol>
                        </nav>
                    </div>
                </div>

                <?php if ($success): ?>
                    <div class="alert alert-success alert-dismissible fade show" role="alert">
                        <i class="fas fa-check-circle"></i> <?php echo $success; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle"></i> <?php echo $error; ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <div class="card mb-4">
                    <div class="card-header bg-primary text-white">
                        <h5 class="mb-0">Informasi User</h5>
                    </div>
                    <div class="card-body">
                        <form method="POST" class="needs-validation">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Username <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($edit_user['username']); ?>" disabled>
                                    <small class="text-muted">Username tidak dapat diubah</small>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Nama Lengkap <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="nama_lengkap" value="<?php echo htmlspecialchars($edit_user['nama_lengkap']); ?>" required>
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Email</label>
                                    <input type="email" class="form-control" name="email" value="<?php echo htmlspecialchars($edit_user['email'] ?? ''); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">No. Telepon</label>
                                    <input type="tel" class="form-control" name="no_telepon" value="<?php echo htmlspecialchars($edit_user['no_telepon'] ?? ''); ?>">
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Departemen <span class="text-danger">*</span></label>
                                    <input list="departments" class="form-control" name="departemen" value="<?php echo htmlspecialchars($edit_user['departemen']); ?>" required>
                                    <datalist id="departments">
                                        <?php foreach ($departments as $dept): ?>
                                            <option value="<?php echo htmlspecialchars($dept); ?>">
                                        <?php endforeach; ?>
                                    </datalist>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Jabatan <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" name="jabatan" value="<?php echo htmlspecialchars($edit_user['jabatan'] ?? ''); ?>" placeholder="misal: Kepala Departemen HR" required>
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Jenis Pengguna <span class="text-danger">*</span></label>
                                    <select class="form-select" name="jenis_pengguna" required>
                                        <option value="">-- Pilih Jenis Pengguna --</option>
                                        <option value="staff" <?php echo $edit_user['jenis_pengguna'] === 'staff' ? 'selected' : ''; ?>>
                                            Staff Biasa
                                        </option>
                                        <option value="kepala_departemen" <?php echo $edit_user['jenis_pengguna'] === 'kepala_departemen' ? 'selected' : ''; ?>>
                                            Kepala Departemen
                                        </option>
                                        <option value="kepala_inventaris" <?php echo $edit_user['jenis_pengguna'] === 'kepala_inventaris' ? 'selected' : ''; ?>>
                                            Kepala Inventaris
                                        </option>
                                        <option value="admin" <?php echo $edit_user['jenis_pengguna'] === 'admin' ? 'selected' : ''; ?>>
                                            Administrator
                                        </option>
                                    </select>
                                    <small class="text-muted d-block mt-2">
                                        <strong>Staff Biasa:</strong> Hanya bisa melihat barang<br>
                                        <strong>Kepala Departemen:</strong> Bisa membuat surat peminjaman<br>
                                        <strong>Kepala Inventaris:</strong> Bisa approve/reject surat peminjaman<br>
                                        <strong>Administrator:</strong> Akses penuh ke sistem
                                    </small>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Role (System)</label>
                                    <div class="form-control" style="background: #f8f9fa; border: 1px solid #dee2e6;">
                                        <?php 
                                        $role_class = 'role-' . ($edit_user['role'] === 'admin' ? 'admin' : 'staff');
                                        echo '<span class="role-badge ' . $role_class . '">' . ucfirst($edit_user['role']) . '</span>';
                                        ?>
                                    </div>
                                    <small class="text-muted">Role diatur terpisah oleh sistem</small>
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Status</label>
                                    <div class="form-control" style="background: #f8f9fa; border: 1px solid #dee2e6;">
                                        <span class="badge bg-<?php echo $edit_user['status'] === 'active' ? 'success' : 'danger'; ?>">
                                            <?php echo ucfirst($edit_user['status']); ?>
                                        </span>
                                    </div>
                                </div>
                            </div>

                            <div class="d-flex gap-2">
                                <button type="submit" class="btn btn-primary">
                                    <i class="fas fa-save"></i> Simpan Perubahan
                                </button>
                                <a href="index.php" class="btn btn-secondary">
                                    <i class="fas fa-arrow-left"></i> Kembali
                                </a>
                            </div>
                        </form>
                    </div>
                </div>

                <div class="alert alert-info">
                    <i class="fas fa-info-circle"></i> 
                    <strong>Info:</strong> Ubah "Jenis Pengguna" untuk menentukan role pengguna dalam sistem surat peminjaman.
                </div>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
</body>
</html>
