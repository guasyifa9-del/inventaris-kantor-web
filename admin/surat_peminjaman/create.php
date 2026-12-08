<?php
/**
 * ============================================================================
 * SURAT PEMINJAMAN - CREATE (Kepala Departemen membuat surat)
 * ============================================================================
 */

session_start();
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';
require_once __DIR__ . '/../../lib/auth.php';

requireAdmin();
$user = getCurrentUser();

// Check if user is kepala departemen or admin
if ($user['jenis_pengguna'] !== 'kepala_departemen' && $user['role'] !== 'admin') {
    setFlashMessage('error', 'Anda tidak memiliki akses untuk membuat surat peminjaman');
    header('Location: index.php');
    exit();
}

$error = '';
$success = '';

// Get kategori for filtering items
$kategori_query = "SELECT * FROM kategori ORDER BY nama_kategori";
$kategori_result = mysqli_query($connection, $kategori_query);
$kategori_list = [];
while ($row = mysqli_fetch_assoc($kategori_result)) {
    $kategori_list[] = $row;
}

// Get barang available
$barang_query = "
    SELECT b.* FROM barang b
    WHERE b.status = 'active' AND b.jumlah_tersedia > 0
    ORDER BY b.kategori_id, b.nama_barang
";
$barang_result = mysqli_query($connection, $barang_query);
$barang_list = [];
while ($row = mysqli_fetch_assoc($barang_result)) {
    $barang_list[] = $row;
}

// Process form
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    $tanggal_mulai = $_POST['tanggal_mulai_pinjam'] ?? '';
    $tanggal_selesai = $_POST['tanggal_selesai_pinjam'] ?? '';
    $jam_mulai = $_POST['jam_mulai_pinjam'] ?? '08:00';
    $jam_selesai = $_POST['jam_selesai_pinjam'] ?? '17:00';
    $keperluan = $_POST['keperluan'] ?? '';
    $keterangan = $_POST['keterangan_peminjaman'] ?? '';
    $action = $_POST['action'] ?? 'save_draft';
    
    // Validate dates
    if (empty($tanggal_mulai) || empty($tanggal_selesai)) {
        $error = 'Tanggal mulai dan tanggal selesai harus diisi';
    } elseif (strtotime($tanggal_mulai) > strtotime($tanggal_selesai)) {
        $error = 'Tanggal mulai harus sebelum tanggal selesai';
    } elseif (empty($keperluan)) {
        $error = 'Keperluan peminjaman harus diisi';
    } elseif (!isset($_POST['barang_id']) || empty($_POST['barang_id'])) {
        $error = 'Minimal harus ada 1 barang yang dipilih';
    } else {
        // Prepare data
        $data = [
            'kepala_departemen_id' => $user['user_id'],
            'departemen' => $user['departemen'],
            'tanggal_surat' => date('Y-m-d'),
            'tanggal_mulai_pinjam' => $tanggal_mulai,
            'tanggal_selesai_pinjam' => $tanggal_selesai,
            'jam_mulai_pinjam' => $jam_mulai,
            'jam_selesai_pinjam' => $jam_selesai,
            'keperluan' => $keperluan,
            'keterangan_peminjaman' => $keterangan,
            'items' => []
        ];
        
        // Collect items
        $barang_ids = $_POST['barang_id'];
        $jumlah_array = $_POST['jumlah'] ?? [];
        
        foreach ($barang_ids as $idx => $barang_id) {
            $barang_id = (int)$barang_id;
            $jumlah = (int)($jumlah_array[$idx] ?? 1);
            
            if ($jumlah > 0) {
                $data['items'][] = [
                    'barang_id' => $barang_id,
                    'jumlah' => $jumlah
                ];
            }
        }
        
        if (empty($data['items'])) {
            $error = 'Pilih minimal 1 barang dengan jumlah > 0';
        } else {
            // Create surat
            $result = createSuratPeminjaman($data);
            
            if ($result['success']) {
                if ($action === 'send') {
                    // Send to kepala inventaris
                    $send_result = sendSuratPeminjaman($result['surat_id']);
                    if ($send_result['success']) {
                        setFlashMessage('success', 'Surat berhasil dibuat dan dikirim ke Kepala Inventaris');
                        header('Location: detail.php?id=' . $result['surat_id']);
                        exit();
                    } else {
                        $error = $send_result['message'];
                    }
                } else {
                    setFlashMessage('success', 'Surat berhasil disimpan sebagai konsep. Anda bisa mengeditnya atau mengirimnya nanti.');
                    header('Location: detail.php?id=' . $result['surat_id']);
                    exit();
                }
            } else {
                $error = $result['message'];
            }
        }
    }
}
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Surat Peminjaman - Inventaris Kantor</title>
    <link href="../../assets/css/style.css" rel="stylesheet">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <style>
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif; background: #f0f2f5; }
        
        /* Sidebar styles are included from sidebar_admin.php */
        
        .main-content { margin-left: 260px; padding: 30px; min-height: 100vh; }

        .item-card {
            border: 1px solid #dee2e6;
            border-radius: 8px;
            padding: 12px;
            margin-bottom: 10px;
            transition: all 0.3s ease;
        }
        .item-card:hover {
            background-color: #f8f9fa;
            border-color: #0d6efd;
        }
        .item-card.selected {
            background-color: #e7f1ff;
            border-color: #0d6efd;
            border-width: 2px;
        }
        .item-list {
            max-height: 400px;
            overflow-y: auto;
        }
        .selected-items-list {
            background-color: #f8f9fa;
            border-radius: 8px;
            padding: 12px;
            min-height: 50px;
        }
        .selected-item-badge {
            display: inline-block;
            background-color: #e7f1ff;
            border: 1px solid #0d6efd;
            border-radius: 20px;
            padding: 8px 12px;
            margin: 4px;
            font-size: 13px;
        }
        .selected-item-badge .btn-remove {
            margin-left: 8px;
            cursor: pointer;
            color: #dc3545;
        }
        .selected-item-badge .btn-remove:hover {
            font-weight: bold;
        }
    </style>
</head>
<body>
    <div class="container-fluid">
        <div class="row">
            <!-- Sidebar -->
            <?php include __DIR__ . '/../../views/default/sidebar_admin.php'; ?>
            
            <main class="main-content">
                <div class="d-flex justify-content-between align-items-center mb-4">
                    <div>
                        <h2 class="mb-1">
                            <i class="fas fa-plus-circle"></i> Buat Surat Peminjaman Baru
                        </h2>
                        <nav aria-label="breadcrumb">
                            <ol class="breadcrumb mb-0">
                                <li class="breadcrumb-item"><a href="../../index.php">Home</a></li>
                                <li class="breadcrumb-item"><a href="index.php">Surat Peminjaman</a></li>
                                <li class="breadcrumb-item active">Buat Baru</li>
                            </ol>
                        </nav>
                    </div>
                </div>

                <?php if ($error): ?>
                    <div class="alert alert-danger alert-dismissible fade show" role="alert">
                        <i class="fas fa-exclamation-circle"></i> <?php echo htmlspecialchars($error); ?>
                        <button type="button" class="btn-close" data-bs-dismiss="alert"></button>
                    </div>
                <?php endif; ?>

                <form method="POST" id="form-surat" enctype="multipart/form-data">
                    <!-- Section 1: Info Dasar -->
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-info-circle"></i> Informasi Dasar</h5>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Kepala Departemen <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['nama_lengkap']); ?>" disabled>
                                    <small class="text-muted">Surat dikirim atas nama Anda sebagai Kepala Departemen</small>
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Departemen <span class="text-danger">*</span></label>
                                    <input type="text" class="form-control" value="<?php echo htmlspecialchars($user['departemen'] ?? 'N/A'); ?>" disabled>
                                </div>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Keperluan Peminjaman <span class="text-danger">*</span></label>
                                <textarea class="form-control" name="keperluan" rows="3" required 
                                    placeholder="Contoh: Rapat tahunan perusahaan, Acara training karyawan, dll">
<?php echo isset($_POST['keperluan']) ? htmlspecialchars($_POST['keperluan']) : ''; ?></textarea>
                                <small class="text-muted">Jelaskan tujuan/keperluan peminjaman barang/ruang</small>
                            </div>

                            <div class="mb-3">
                                <label class="form-label">Keterangan Tambahan</label>
                                <textarea class="form-control" name="keterangan_peminjaman" rows="2" 
                                    placeholder="Informasi tambahan jika diperlukan">
<?php echo isset($_POST['keterangan_peminjaman']) ? htmlspecialchars($_POST['keterangan_peminjaman']) : ''; ?></textarea>
                            </div>
                        </div>
                    </div>

                    <!-- Section 2: Tanggal & Waktu -->
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-calendar-alt"></i> Periode Peminjaman</h5>
                        </div>
                        <div class="card-body">
                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Tanggal Mulai <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" name="tanggal_mulai_pinjam" required
                                        value="<?php echo isset($_POST['tanggal_mulai_pinjam']) ? htmlspecialchars($_POST['tanggal_mulai_pinjam']) : ''; ?>"
                                        min="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Jam Mulai</label>
                                    <input type="time" class="form-control" name="jam_mulai_pinjam"
                                        value="<?php echo isset($_POST['jam_mulai_pinjam']) ? htmlspecialchars($_POST['jam_mulai_pinjam']) : '08:00'; ?>">
                                </div>
                            </div>

                            <div class="row mb-3">
                                <div class="col-md-6">
                                    <label class="form-label">Tanggal Selesai <span class="text-danger">*</span></label>
                                    <input type="date" class="form-control" name="tanggal_selesai_pinjam" required
                                        value="<?php echo isset($_POST['tanggal_selesai_pinjam']) ? htmlspecialchars($_POST['tanggal_selesai_pinjam']) : ''; ?>"
                                        min="<?php echo date('Y-m-d'); ?>">
                                </div>
                                <div class="col-md-6">
                                    <label class="form-label">Jam Selesai</label>
                                    <input type="time" class="form-control" name="jam_selesai_pinjam"
                                        value="<?php echo isset($_POST['jam_selesai_pinjam']) ? htmlspecialchars($_POST['jam_selesai_pinjam']) : '17:00'; ?>">
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section 3: Pilih Barang/Ruang -->
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-box"></i> Barang/Ruang Yang Diminjam <span class="text-danger">*</span></h5>
                        </div>
                        <div class="card-body">
                            <div class="row">
                                <div class="col-md-6">
                                    <label class="form-label">Filter Kategori</label>
                                    <select class="form-select" id="kategori-filter">
                                        <option value="">-- Semua Kategori --</option>
                                        <?php foreach ($kategori_list as $cat): ?>
                                            <option value="<?php echo $cat['kategori_id']; ?>">
                                                <?php echo htmlspecialchars($cat['nama_kategori']); ?>
                                            </option>
                                        <?php endforeach; ?>
                                    </select>
                                </div>
                            </div>

                            <div class="row mt-3">
                                <div class="col-md-6">
                                    <label class="form-label mb-2">Daftar Barang Tersedia:</label>
                                    <div class="item-list" id="barang-list">
                                        <?php foreach ($barang_list as $barang): ?>
                                            <div class="item-card" data-kategori="<?php echo $barang['kategori_id']; ?>" 
                                                data-barang-id="<?php echo $barang['barang_id']; ?>">
                                                <div class="d-flex justify-content-between align-items-start">
                                                    <div class="flex-grow-1">
                                                        <strong><?php echo htmlspecialchars($barang['nama_barang']); ?></strong>
                                                        <br>
                                                        <small class="text-muted">
                                                            Kode: <?php echo htmlspecialchars($barang['kode_barang']); ?>
                                                        </small>
                                                        <br>
                                                        <small class="text-muted">
                                                            Tersedia: <span class="text-success"><?php echo $barang['jumlah_tersedia']; ?> unit</span>
                                                        </small>
                                                        <?php if ($barang['is_berbayar']): ?>
                                                            <br>
                                                            <small class="text-danger">
                                                                💰 <?php echo formatRupiah($barang['harga_sewa_per_hari']); ?>/hari
                                                            </small>
                                                        <?php endif; ?>
                                                    </div>
                                                    <input type="checkbox" class="barang-checkbox" 
                                                        value="<?php echo $barang['barang_id']; ?>"
                                                        onclick="toggleItemCard(this)">
                                                </div>
                                            </div>
                                        <?php endforeach; ?>
                                    </div>
                                </div>

                                <div class="col-md-6">
                                    <label class="form-label mb-2">Barang Dipilih:</label>
                                    <div class="selected-items-list" id="selected-items">
                                        <span class="text-muted">Belum ada barang dipilih</span>
                                    </div>
                                    <div id="hidden-inputs"></div>

                                    <div class="mt-3">
                                        <label class="form-label">Total Perkiraan Biaya:</label>
                                        <div class="alert alert-info mb-0">
                                            <h5 class="mb-0"><span id="total-biaya">Rp 0</span></h5>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Section 4: Upload Dokumen -->
                    <div class="card mb-4">
                        <div class="card-header bg-primary text-white">
                            <h5 class="mb-0"><i class="fas fa-file-upload"></i> Dokumen Pendukung</h5>
                        </div>
                        <div class="card-body">
                            <div class="mb-3">
                                <label class="form-label">Upload Surat Peminjaman (PDF/DOC/JPG)</label>
                                <input type="file" class="form-control" name="file_surat" accept=".pdf,.doc,.docx,.jpg,.jpeg,.png">
                                <small class="text-muted">Ukuran maksimal 5MB. Format: PDF, Word, atau Image</small>
                            </div>
                        </div>
                    </div>

                    <!-- Tombol Action -->
                    <div class="d-flex gap-2 mb-4">
                        <button type="submit" name="action" value="save_draft" class="btn btn-secondary">
                            <i class="fas fa-save"></i> Simpan Sebagai Konsep
                        </button>
                        <button type="submit" name="action" value="send" class="btn btn-success">
                            <i class="fas fa-paper-plane"></i> Kirim ke Kepala Inventaris
                        </button>
                        <a href="index.php" class="btn btn-outline-secondary">
                            <i class="fas fa-times"></i> Batal
                        </a>
                    </div>
                </form>
            </main>
        </div>
    </div>

    <script src="https://cdn.jsdelivr.net/npm/bootstrap@5.3.0/dist/js/bootstrap.bundle.min.js"></script>
    <script>
        let selectedItems = {};
        let barangData = <?php echo json_encode($barang_list); ?>;

        function toggleItemCard(checkbox) {
            const barangId = parseInt(checkbox.value);
            const card = checkbox.closest('.item-card');
            
            if (checkbox.checked) {
                selectedItems[barangId] = {
                    barang_id: barangId,
                    jumlah: 1,
                    nama: card.querySelector('strong').textContent,
                    harga: barangData.find(b => b.barang_id == barangId).harga_sewa_per_hari
                };
                card.classList.add('selected');
            } else {
                delete selectedItems[barangId];
                card.classList.remove('selected');
            }
            
            updateSelectedItems();
        }

        function updateSelectedItems() {
            const container = document.getElementById('selected-items');
            const hiddenInputs = document.getElementById('hidden-inputs');
            
            if (Object.keys(selectedItems).length === 0) {
                container.innerHTML = '<span class="text-muted">Belum ada barang dipilih</span>';
                hiddenInputs.innerHTML = '';
                document.getElementById('total-biaya').textContent = 'Rp 0';
                return;
            }
            
            let html = '';
            let totalBiaya = 0;
            let hiddenHtml = '';
            let index = 0;
            
            for (const barangId in selectedItems) {
                const item = selectedItems[barangId];
                const barang = barangData.find(b => b.barang_id == barangId);
                
                html += `
                    <span class="selected-item-badge">
                        ${item.nama} x 
                        <input type="number" min="1" max="${barang.jumlah_tersedia}" value="${item.jumlah}" 
                            style="width: 40px;" onchange="updateItemQuantity(${barangId}, this.value)">
                        <span class="btn-remove" onclick="removeItem(${barangId})">✕</span>
                    </span>
                `;
                
                totalBiaya += (item.harga * item.jumlah);
                
                hiddenHtml += `<input type="hidden" name="barang_id[]" value="${barangId}">`;
                hiddenHtml += `<input type="hidden" name="jumlah[]" value="${item.jumlah}">`;
            }
            
            container.innerHTML = html;
            hiddenInputs.innerHTML = hiddenHtml;
            
            // Format currency
            let tanggalMulai = document.querySelector('input[name="tanggal_mulai_pinjam"]').value;
            let tanggalSelesai = document.querySelector('input[name="tanggal_selesai_pinjam"]').value;
            
            if (tanggalMulai && tanggalSelesai) {
                const start = new Date(tanggalMulai);
                const end = new Date(tanggalSelesai);
                const durasi = Math.max(1, Math.ceil((end - start) / (1000 * 60 * 60 * 24)));
                totalBiaya *= durasi;
            }
            
            document.getElementById('total-biaya').textContent = formatRupiah(totalBiaya);
        }

        function updateItemQuantity(barangId, value) {
            const jumlah = parseInt(value) || 1;
            if (selectedItems[barangId]) {
                selectedItems[barangId].jumlah = jumlah;
                updateSelectedItems();
            }
        }

        function removeItem(barangId) {
            delete selectedItems[barangId];
            document.querySelector(`.barang-checkbox[value="${barangId}"]`).checked = false;
            document.querySelector(`.barang-checkbox[value="${barangId}"]`).closest('.item-card').classList.remove('selected');
            updateSelectedItems();
        }

        // Filter by kategori
        document.getElementById('kategori-filter').addEventListener('change', function() {
            const kategoriId = this.value;
            const items = document.querySelectorAll('.item-card');
            
            items.forEach(item => {
                if (!kategoriId || item.dataset.kategori == kategoriId) {
                    item.style.display = 'block';
                } else {
                    item.style.display = 'none';
                }
            });
        });

        function formatRupiah(value) {
            return new Intl.NumberFormat('id-ID', {
                style: 'currency',
                currency: 'IDR',
                minimumFractionDigits: 0
            }).format(value);
        }

        // Form validation
        document.getElementById('form-surat').addEventListener('submit', function(e) {
            if (Object.keys(selectedItems).length === 0) {
                e.preventDefault();
                alert('Pilih minimal 1 barang untuk dipinjam!');
                return false;
            }
            
            const tanggalMulai = document.querySelector('input[name="tanggal_mulai_pinjam"]').value;
            const tanggalSelesai = document.querySelector('input[name="tanggal_selesai_pinjam"]').value;
            
            if (!tanggalMulai || !tanggalSelesai) {
                e.preventDefault();
                alert('Tanggal mulai dan tanggal selesai harus diisi!');
                return false;
            }
            
            if (new Date(tanggalMulai) > new Date(tanggalSelesai)) {
                e.preventDefault();
                alert('Tanggal mulai harus sebelum tanggal selesai!');
                return false;
            }
        });
    </script>
</body>
</html>
