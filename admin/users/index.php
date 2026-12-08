<?php
session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';
requireAdmin();

$admin = getCurrentUser();
$user = $admin;

// Filter
$search = $_GET['search'] ?? '';
$role = $_GET['role'] ?? '';
$status = $_GET['status'] ?? '';
$departemen = $_GET['departemen'] ?? '';

$query = "SELECT * FROM users WHERE 1=1";

if (!empty($search)) {
    $search_safe = mysqli_real_escape_string($connection, $search);
    $query .= " AND (nama_lengkap LIKE '%$search_safe%' OR email LIKE '%$search_safe%' OR username LIKE '%$search_safe%')";
}

if (!empty($role)) {
    $role_safe = mysqli_real_escape_string($connection, $role);
    $query .= " AND role = '$role_safe'";
}

if (!empty($status)) {
    $status_safe = mysqli_real_escape_string($connection, $status);
    $query .= " AND status = '$status_safe'";
}

if (!empty($departemen)) {
    $departemen_safe = mysqli_real_escape_string($connection, $departemen);
    $query .= " AND departemen = '$departemen_safe'";
}

$query .= " ORDER BY created_at DESC";
$result = mysqli_query($connection, $query);

// Get departemen list for filter
$dept_query = mysqli_query($connection, "SELECT DISTINCT departemen FROM users WHERE departemen IS NOT NULL AND departemen != '' ORDER BY departemen");

$flash = getFlashMessage();
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Kelola User - Admin</title>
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
        
        /* Filter Card */
        .filter-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            border: 1px solid rgba(255,255,255,0.3);
            padding: 25px;
            margin-bottom: 30px;
        }
        
        /* Table Card */
        .table-card {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
            overflow: hidden;
            border: 1px solid rgba(255,255,255,0.3);
        }
        
        .table-card .card-header {
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            padding: 20px 25px;
            border: none;
            font-weight: 600;
        }
        
        .table thead th {
            background: #f8fafc;
            color: var(--dark);
            font-weight: 600;
            border: none;
            padding: 16px;
            font-size: 0.85rem;
            text-transform: uppercase;
            letter-spacing: 0.5px;
        }
        
        .table tbody tr {
            transition: all 0.3s;
            border-bottom: 1px solid #f1f5f9;
        }
        
        .table tbody tr:hover {
            background: linear-gradient(90deg, rgba(37, 99, 235, 0.04) 0%, transparent 100%);
            transform: scale(1.001);
        }
        
        .table tbody td {
            padding: 18px 16px;
            vertical-align: middle;
            border: none;
        }
        
        /* Badge */
        .badge {
            padding: 6px 14px;
            border-radius: 8px;
            font-weight: 500;
            font-size: 0.75rem;
            letter-spacing: 0.3px;
        }
        
        .badge-role-admin {
            background: linear-gradient(135deg, #2563eb, #1e40af);
            color: white;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.3);
        }
        
        .badge-role-user {
            background: linear-gradient(135deg, #059669, #047857);
            color: white;
            box-shadow: 0 2px 8px rgba(5, 150, 105, 0.3);
        }
        
        .badge-status-active {
            background: linear-gradient(135deg, #10b981, #059669);
            color: white;
            box-shadow: 0 2px 8px rgba(16, 185, 129, 0.3);
        }
        
        .badge-status-pending {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            box-shadow: 0 2px 8px rgba(245, 158, 11, 0.3);
        }
        
        .badge-status-blocked {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
            box-shadow: 0 2px 8px rgba(220, 38, 38, 0.3);
        }
        
        /* Buttons */
        .btn {
            border-radius: 10px;
            font-weight: 500;
            padding: 8px 16px;
            transition: all 0.3s;
            border: none;
        }
        
        .btn-sm {
            padding: 6px 12px;
            font-size: 0.85rem;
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
        
        .btn-success {
            background: linear-gradient(135deg, #059669, #047857);
            color: white;
            box-shadow: 0 2px 8px rgba(5, 150, 105, 0.3);
        }
        
        .btn-success:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(5, 150, 105, 0.4);
            color: white;
        }
        
        .btn-warning {
            background: linear-gradient(135deg, #f59e0b, #d97706);
            color: white;
            box-shadow: 0 2px 8px rgba(245, 158, 11, 0.3);
        }
        
        .btn-warning:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(245, 158, 11, 0.4);
            color: white;
        }
        
        .btn-danger {
            background: linear-gradient(135deg, #dc2626, #b91c1c);
            color: white;
            box-shadow: 0 2px 8px rgba(220, 38, 38, 0.3);
        }
        
        .btn-danger:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(220, 38, 38, 0.4);
            color: white;
        }
        
        .btn-info {
            background: linear-gradient(135deg, #0891b2, #0e7490);
            color: white;
            box-shadow: 0 2px 8px rgba(8, 145, 178, 0.3);
        }
        
        .btn-info:hover {
            transform: translateY(-2px);
            box-shadow: 0 4px 12px rgba(8, 145, 178, 0.4);
            color: white;
        }
        
        .form-control, .form-select {
            border-radius: 10px;
            border: 2px solid #e2e8f0;
            padding: 10px 15px;
            transition: all 0.3s;
        }
        
        .form-control:focus, .form-select:focus {
            border-color: var(--primary);
            box-shadow: 0 0 0 3px rgba(37, 99, 235, 0.1);
        }

        .user-card {
            background: linear-gradient(135deg, #eff6ff 0%, #dbeafe 100%);
            border-radius: 15px;
            padding: 20px;
            margin: 20px 15px;
            box-shadow: 0 4px 12px rgba(0,0,0,0.05);
            border: 1px solid rgba(37, 99, 235, 0.1);
        }
        
        /* User Avatar */
        .user-avatar {
            width: 45px;
            height: 45px;
            background: linear-gradient(135deg, #dbeafe, #bfdbfe);
            border-radius: 12px;
            display: flex;
            align-items: center;
            justify-content: center;
            font-weight: 700;
            font-size: 1.1rem;
            color: var(--primary);
            margin-right: 12px;
            box-shadow: 0 2px 8px rgba(37, 99, 235, 0.15);
        }
        
        
        /* Empty State */
        .empty-state {
            background: rgba(255, 255, 255, 0.95);
            backdrop-filter: blur(20px);
            border-radius: 20px;
            padding: 60px 20px;
            text-align: center;
            box-shadow: 0 4px 20px rgba(0,0,0,0.08);
        }
        
        .empty-state i {
            font-size: 4rem;
            color: #cbd5e1;
            margin-bottom: 20px;
        }
        
        .empty-state h5 {
            color: var(--dark);
            font-weight: 600;
            margin-bottom: 10px;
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
        <h2><i class="fas fa-users me-2" style="color: var(--primary);"></i>Kelola User</h2>
        <p class="text-muted mb-0" style="font-size: 0.95rem;">Manajemen user dan hak akses sistem</p>
    </div>
    
    <!-- Flash Message -->
    <?php if ($flash): ?>
    <div class="alert alert-<?= $flash['type'] ?> alert-modern alert-dismissible fade show mb-4">
        <i class="fas fa-<?= $flash['type'] == 'success' ? 'check-circle' : 'exclamation-circle' ?> me-2"></i>
        <?= htmlspecialchars($flash['message']) ?>
        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
    </div>
    <?php endif; ?>
    
    <!-- Filter -->
    <div class="filter-card">
        <form method="GET" class="row g-3">
            <div class="col-md-3">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-search me-1"></i>Cari User
                </label>
                <input type="text" class="form-control" name="search" placeholder="Nama, email, atau username..." value="<?= htmlspecialchars($search) ?>">
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-user-tag me-1"></i>Role
                </label>
                <select class="form-select" name="role">
                    <option value="">Semua Role</option>
                    <option value="admin" <?= $role == 'admin' ? 'selected' : '' ?>>Admin</option>
                    <option value="user" <?= $role == 'user' ? 'selected' : '' ?>>User</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-toggle-on me-1"></i>Status
                </label>
                <select class="form-select" name="status">
                    <option value="">Semua Status</option>
                    <option value="active" <?= $status == 'active' ? 'selected' : '' ?>>Active</option>
                    <option value="pending" <?= $status == 'pending' ? 'selected' : '' ?>>Pending</option>
                    <option value="blocked" <?= $status == 'blocked' ? 'selected' : '' ?>>Blocked</option>
                </select>
            </div>
            <div class="col-md-2">
                <label class="form-label small text-muted mb-1">
                    <i class="fas fa-building me-1"></i>Departemen
                </label>
                <select class="form-select" name="departemen">
                    <option value="">Semua Departemen</option>
                    <?php 
                    mysqli_data_seek($dept_query, 0);
                    while($dept = mysqli_fetch_assoc($dept_query)): 
                    ?>
                    <option value="<?= htmlspecialchars($dept['departemen']) ?>" <?= $departemen == $dept['departemen'] ? 'selected' : '' ?>>
                        <?= htmlspecialchars($dept['departemen']) ?>
                    </option>
                    <?php endwhile; ?>
                </select>
            </div>
            <div class="col-md-3 d-flex align-items-end gap-2">
                <button type="submit" class="btn btn-primary flex-fill">
                    <i class="fas fa-filter me-1"></i> Terapkan Filter
                </button>
                <a href="index.php" class="btn btn-secondary">
                    <i class="fas fa-redo"></i>
                </a>
            </div>
        </form>
    </div>
    
    <!-- User Table -->
    <div class="card table-card">
        <div class="card-header">
            <h5 class="mb-0"><i class="fas fa-list me-2"></i>Daftar User</h5>
        </div>
        <div class="card-body p-0">
            <?php if ($result && mysqli_num_rows($result) > 0): ?>
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>User</th>
                            <th>Email</th>
                            <th>No. Telepon</th>
                            <th>Departemen</th>
                            <th>Role</th>
                            <th>Status</th>
                            <th>Terdaftar</th>
                            <th>Aksi</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php while($u = mysqli_fetch_assoc($result)): 
                            $initials = strtoupper(substr($u['nama_lengkap'], 0, 2));
                        ?>
                        <tr>
                            <td>
                                <div class="d-flex align-items-center">
                                    <div class="user-avatar">
                                        <?= $initials ?>
                                    </div>
                                    <div>
                                        <strong style="color: var(--dark); display: block;">
                                            <?= htmlspecialchars($u['nama_lengkap']) ?>
                                        </strong>
                                        <small class="text-muted">
                                            <i class="fas fa-at" style="font-size: 0.7rem;"></i>
                                            <?= htmlspecialchars($u['username']) ?>
                                        </small>
                                    </div>
                                </div>
                            </td>
                            <td>
                                <i class="fas fa-envelope me-1 text-muted" style="font-size: 0.85rem;"></i>
                                <?= htmlspecialchars($u['email']) ?>
                            </td>
                            <td>
                                <i class="fas fa-phone me-1 text-muted" style="font-size: 0.85rem;"></i>
                                <?= htmlspecialchars($u['no_telepon']) ?>
                            </td>
                            <td>
                                <i class="fas fa-building me-1 text-muted" style="font-size: 0.85rem;"></i>
                                <?= htmlspecialchars($u['departemen']) ?>
                            </td>
                            <td>
                                <span class="badge badge-role-<?= $u['role'] ?>">
                                    <i class="fas fa-<?= $u['role'] == 'admin' ? 'user-shield' : 'user' ?> me-1"></i>
                                    <?= ucfirst($u['role']) ?>
                                </span>
                            </td>
                            <td>
                                <span class="badge badge-status-<?= $u['status'] ?>">
                                    <i class="fas fa-<?= $u['status'] == 'active' ? 'check-circle' : ($u['status'] == 'pending' ? 'clock' : 'ban') ?> me-1"></i>
                                    <?= ucfirst($u['status']) ?>
                                </span>
                            </td>
                            <td>
                                <small class="text-muted">
                                    <?= date('d/m/Y', strtotime($u['created_at'])) ?>
                                </small>
                            </td>
                            <td>
                                <div class="d-flex gap-1">
                                    <?php if($u['status'] == 'pending'): ?>
                                        <a href="approve.php?id=<?= $u['user_id'] ?>" 
                                           class="btn btn-sm btn-success" 
                                           title="Approve User">
                                            <i class="fas fa-check"></i>
                                        </a>
                                        <a href="reject.php?id=<?= $u['user_id'] ?>" 
                                           class="btn btn-sm btn-danger" 
                                           title="Reject User"
                                           onclick="return confirm('Yakin ingin menolak user ini?')">
                                            <i class="fas fa-times"></i>
                                        </a>
                                    <?php elseif($u['status'] == 'active'): ?>
                                        <a href="edit.php?id=<?= $u['user_id'] ?>" 
                                           class="btn btn-sm btn-info" 
                                           title="Edit User">
                                            <i class="fas fa-edit"></i>
                                        </a>
                                        <a href="block.php?id=<?= $u['user_id'] ?>" 
                                           class="btn btn-sm btn-warning" 
                                           title="Block User"
                                           onclick="return confirm('Yakin ingin memblokir user ini?')">
                                            <i class="fas fa-ban"></i>
                                        </a>
                                    <?php else: ?>
                                        <a href="unblock.php?id=<?= $u['user_id'] ?>" 
                                           class="btn btn-sm btn-success" 
                                           title="Unblock User">
                                            <i class="fas fa-check-circle"></i>
                                        </a>
                                    <?php endif; ?>
                                </div>
                            </td>
                        </tr>
                        <?php endwhile; ?>
                    </tbody>
                </table>
            </div>
            <?php else: ?>
            <div class="empty-state">
                <i class="fas fa-users-slash"></i>
                <h5>Tidak Ada User Ditemukan</h5>
                <p class="text-muted mb-3">
                    <?php if (!empty($search) || !empty($role) || !empty($status) || !empty($departemen)): ?>
                        Tidak ada user yang sesuai dengan filter Anda. <a href="index.php">Reset filter</a>
                    <?php else: ?>
                        Belum ada user yang terdaftar dalam sistem.
                    <?php endif; ?>
                </p>
            </div>
            <?php endif; ?>
        </div>
    </div>
</div>

<script src="https://cdn.jsdelivr.net/npm/bootstrap@5.1.3/dist/js/bootstrap.bundle.min.js"></script>
<script>
// Auto dismiss alerts after 5 seconds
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