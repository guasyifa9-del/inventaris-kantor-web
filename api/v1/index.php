<?php
/**
 * RESTful API Controller
 * Base API untuk integrasi dengan mobile app dan sistem eksternal
 * 
 * ENDPOINT BASE: /api/v1/
 * 
 * AUTHENTICATION: JWT Token
 * Header: Authorization: Bearer <token>
 * 
 * USAGE:
 * POST /api/v1/auth/login - Login dan get JWT token
 * GET /api/v1/barang - List all barang
 * GET /api/v1/barang/{id} - Get barang detail
 * POST /api/v1/peminjaman - Create peminjaman
 * GET /api/v1/peminjaman - List user's peminjaman
 * PUT /api/v1/peminjaman/{id}/return - Return peminjaman
 */

require_once __DIR__ . '/../config/database.php';
require_once __DIR__ . '/auth.php';

class ApiController {
    private $connection;
    private $headers;
    
    public function __construct($connection) {
        $this->connection = $connection;
        $this->setHeaders();
    }
    
    private function setHeaders() {
        header('Content-Type: application/json; charset=UTF-8');
        header('Access-Control-Allow-Origin: *');
        header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
        header('Access-Control-Allow-Headers: Content-Type, Authorization, X-Requested-With');
        
        // Handle preflight
        if ($_SERVER['REQUEST_METHOD'] === 'OPTIONS') {
            http_response_code(200);
            exit();
        }
    }
    
    /**
     * Send JSON response
     */
    private function respond($data, $status = 200) {
        http_response_code($status);
        echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT);
        exit();
    }
    
    /**
     * Get JWT token from header
     */
    private function getAuthToken() {
        $headers = getallheaders();
        if (isset($headers['Authorization'])) {
            $auth = $headers['Authorization'];
            if (preg_match('/Bearer\s(\S+)/', $auth, $matches)) {
                return $matches[1];
            }
        }
        return null;
    }
    
    /**
     * Verify JWT token and get user
     */
    private function verifyToken($token) {
        // Simple token verification (in production use proper JWT library)
        // Token format: base64(user_id:role:timestamp:signature)
        
        if (!$token) {
            return null;
        }
        
        $decoded = base64_decode($token);
        $parts = explode(':', $decoded);
        
        if (count($parts) !== 4) {
            return null;
        }
        
        list($user_id, $role, $timestamp, $signature) = $parts;
        
        // Verify signature
        $secret = getenv('JWT_SECRET') ?: 'your-secret-key';
        $expected_sig = hash_hmac('sha256', "$user_id:$role:$timestamp", $secret);
        
        if (!hash_equals($expected_sig, $signature)) {
            return null;
        }
        
        // Check expiration (24 hours)
        if (time() - $timestamp > 86400) {
            return null;
        }
        
        // Get user from database
        $stmt = mysqli_prepare($this->connection, "SELECT * FROM users WHERE user_id = ? AND status = 'active'");
        mysqli_stmt_bind_param($stmt, "i", $user_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);
        
        return $user;
    }
    
    /**
     * Generate JWT token
     */
    private function generateToken($user_id, $role) {
        $timestamp = time();
        $secret = getenv('JWT_SECRET') ?: 'your-secret-key';
        $signature = hash_hmac('sha256', "$user_id:$role:$timestamp", $secret);
        
        $token_data = "$user_id:$role:$timestamp:$signature";
        return base64_encode($token_data);
    }
    
    /**
     * Require authentication
     */
    private function requireAuth() {
        $token = $this->getAuthToken();
        $user = $this->verifyToken($token);
        
        if (!$user) {
            $this->respond([
                'success' => false,
                'message' => 'Unauthorized. Invalid or expired token.'
            ], 401);
        }
        
        return $user;
    }
    
    /**
     * POST /api/v1/auth/login
     */
    public function login() {
        $input = json_decode(file_get_contents('php://input'), true);
        
        if (!isset($input['username']) || !isset($input['password'])) {
            $this->respond([
                'success' => false,
                'message' => 'Username and password required'
            ], 400);
        }
        
        $username = $input['username'];
        $password = $input['password'];
        
        $stmt = mysqli_prepare($this->connection, 
            "SELECT * FROM users WHERE username = ? AND status = 'active'");
        mysqli_stmt_bind_param($stmt, "s", $username);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $user = mysqli_fetch_assoc($result);
        
        if (!$user || !password_verify($password, $user['password'])) {
            $this->respond([
                'success' => false,
                'message' => 'Invalid credentials'
            ], 401);
        }
        
        // Generate token
        $token = $this->generateToken($user['user_id'], $user['role']);
        
        // Update last login
        $stmt = mysqli_prepare($this->connection, 
            "UPDATE users SET last_login = NOW() WHERE user_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $user['user_id']);
        mysqli_stmt_execute($stmt);
        
        $this->respond([
            'success' => true,
            'message' => 'Login successful',
            'data' => [
                'token' => $token,
                'user' => [
                    'user_id' => $user['user_id'],
                    'username' => $user['username'],
                    'nama_lengkap' => $user['nama_lengkap'],
                    'email' => $user['email'],
                    'role' => $user['role'],
                    'departemen' => $user['departemen']
                ]
            ]
        ], 200);
    }
    
    /**
     * GET /api/v1/barang
     */
    public function getBarang() {
        $this->requireAuth();
        
        $search = $_GET['search'] ?? '';
        $kategori = $_GET['kategori'] ?? '';
        $status = $_GET['status'] ?? 'active';
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        
        $query = "SELECT b.*, k.nama_kategori, k.icon
                  FROM barang b
                  LEFT JOIN kategori k ON b.kategori_id = k.kategori_id
                  WHERE b.status = ?";
        
        $params = [$status];
        $types = "s";
        
        if ($search) {
            $query .= " AND (b.nama_barang LIKE ? OR b.kode_barang LIKE ?)";
            $search_param = "%$search%";
            $params[] = $search_param;
            $params[] = $search_param;
            $types .= "ss";
        }
        
        if ($kategori) {
            $query .= " AND b.kategori_id = ?";
            $params[] = (int)$kategori;
            $types .= "i";
        }
        
        // Get total count
        $count_stmt = mysqli_prepare($this->connection, str_replace("SELECT b.*, k.nama_kategori, k.icon", "SELECT COUNT(*)", $query));
        mysqli_stmt_bind_param($count_stmt, $types, ...$params);
        mysqli_stmt_execute($count_stmt);
        $count_result = mysqli_stmt_get_result($count_stmt);
        $total = mysqli_fetch_row($count_result)[0];
        
        // Get data with pagination
        $query .= " ORDER BY b.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";
        
        $stmt = mysqli_prepare($this->connection, $query);
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $barang = [];
        while ($row = mysqli_fetch_assoc($result)) {
            // Add full image URL
            if ($row['gambar']) {
                $row['gambar_url'] = getenv('APP_URL') . '/uploads/barang/' . $row['gambar'];
            }
            $barang[] = $row;
        }
        
        $this->respond([
            'success' => true,
            'data' => $barang,
            'pagination' => [
                'page' => $page,
                'limit' => $limit,
                'total' => (int)$total,
                'total_pages' => ceil($total / $limit)
            ]
        ], 200);
    }
    
    /**
     * GET /api/v1/barang/{id}
     */
    public function getBarangById($barang_id) {
        $this->requireAuth();
        
        $stmt = mysqli_prepare($this->connection,
            "SELECT b.*, k.nama_kategori, k.icon, k.is_berbayar_default
             FROM barang b
             LEFT JOIN kategori k ON b.kategori_id = k.kategori_id
             WHERE b.barang_id = ?");
        mysqli_stmt_bind_param($stmt, "i", $barang_id);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        $barang = mysqli_fetch_assoc($result);
        
        if (!$barang) {
            $this->respond([
                'success' => false,
                'message' => 'Barang not found'
            ], 404);
        }
        
        // Add full image URL
        if ($barang['gambar']) {
            $barang['gambar_url'] = getenv('APP_URL') . '/uploads/barang/' . $barang['gambar'];
        }
        
        $this->respond([
            'success' => true,
            'data' => $barang
        ], 200);
    }
    
    /**
     * GET /api/v1/peminjaman
     */
    public function getPeminjaman() {
        $user = $this->requireAuth();
        
        $status = $_GET['status'] ?? '';
        $page = (int)($_GET['page'] ?? 1);
        $limit = (int)($_GET['limit'] ?? 20);
        $offset = ($page - 1) * $limit;
        
        $query = "SELECT p.*, u.nama_lengkap, u.departemen
                  FROM peminjaman p
                  JOIN users u ON p.user_id = u.user_id
                  WHERE p.user_id = ?";
        
        $params = [$user['user_id']];
        $types = "i";
        
        if ($status) {
            $query .= " AND p.status = ?";
            $params[] = $status;
            $types .= "s";
        }
        
        $query .= " ORDER BY p.created_at DESC LIMIT ? OFFSET ?";
        $params[] = $limit;
        $params[] = $offset;
        $types .= "ii";
        
        $stmt = mysqli_prepare($this->connection, $query);
        mysqli_stmt_bind_param($stmt, $types, ...$params);
        mysqli_stmt_execute($stmt);
        $result = mysqli_stmt_get_result($stmt);
        
        $peminjaman = [];
        while ($row = mysqli_fetch_assoc($result)) {
            // Get detail barang
            $detail_stmt = mysqli_prepare($this->connection,
                "SELECT pd.*, b.nama_barang, b.kode_barang
                 FROM peminjaman_detail pd
                 JOIN barang b ON pd.barang_id = b.barang_id
                 WHERE pd.peminjaman_id = ?");
            mysqli_stmt_bind_param($detail_stmt, "i", $row['peminjaman_id']);
            mysqli_stmt_execute($detail_stmt);
            $detail_result = mysqli_stmt_get_result($detail_stmt);
            $row['items'] = mysqli_fetch_all($detail_result, MYSQLI_ASSOC);
            
            $peminjaman[] = $row;
        }
        
        $this->respond([
            'success' => true,
            'data' => $peminjaman
        ], 200);
    }
    
    /**
     * POST /api/v1/peminjaman
     */
    public function createPeminjaman() {
        $user = $this->requireAuth();
        $input = json_decode(file_get_contents('php://input'), true);
        
        // Validation
        if (!isset($input['tanggal_pinjam']) || !isset($input['tanggal_kembali_rencana']) || !isset($input['items'])) {
            $this->respond([
                'success' => false,
                'message' => 'Required fields: tanggal_pinjam, tanggal_kembali_rencana, items'
            ], 400);
        }
        
        // Start transaction
        mysqli_begin_transaction($this->connection);
        
        try {
            // Generate kode peminjaman
            $kode = 'PJM-' . date('Ymd') . '-' . str_pad(rand(1, 9999), 4, '0', STR_PAD_LEFT);
            
            // Calculate duration
            $date1 = new DateTime($input['tanggal_pinjam']);
            $date2 = new DateTime($input['tanggal_kembali_rencana']);
            $durasi = max(1, $date2->diff($date1)->days);
            
            // Insert peminjaman header
            $stmt = mysqli_prepare($this->connection,
                "INSERT INTO peminjaman (kode_peminjaman, user_id, tanggal_pinjam, jam_pinjam, 
                tanggal_kembali_rencana, jam_kembali_rencana, keperluan, durasi_hari, status)
                VALUES (?, ?, ?, ?, ?, ?, ?, ?, 'pending')");
            
            $jam_pinjam = $input['jam_pinjam'] ?? '08:00:00';
            $jam_kembali = $input['jam_kembali_rencana'] ?? '17:00:00';
            $keperluan = $input['keperluan'] ?? '';
            
            mysqli_stmt_bind_param($stmt, "sisssssi", 
                $kode, $user['user_id'], $input['tanggal_pinjam'], $jam_pinjam,
                $input['tanggal_kembali_rencana'], $jam_kembali, $keperluan, $durasi);
            
            mysqli_stmt_execute($stmt);
            $peminjaman_id = mysqli_insert_id($this->connection);
            
            // Insert items and calculate total
            $total_sewa = 0;
            $total_deposit = 0;
            
            foreach ($input['items'] as $item) {
                // Get barang info
                $barang_stmt = mysqli_prepare($this->connection,
                    "SELECT * FROM barang WHERE barang_id = ? AND jumlah_tersedia >= ?");
                mysqli_stmt_bind_param($barang_stmt, "ii", $item['barang_id'], $item['jumlah']);
                mysqli_stmt_execute($barang_stmt);
                $barang_result = mysqli_stmt_get_result($barang_stmt);
                $barang = mysqli_fetch_assoc($barang_result);
                
                if (!$barang) {
                    throw new Exception("Barang ID {$item['barang_id']} tidak tersedia");
                }
                
                $subtotal_sewa = $barang['harga_sewa_per_hari'] * $item['jumlah'] * $durasi;
                $subtotal_deposit = $barang['deposit'] * $item['jumlah'];
                
                $total_sewa += $subtotal_sewa;
                $total_deposit += $subtotal_deposit;
                
                // Insert detail
                $detail_stmt = mysqli_prepare($this->connection,
                    "INSERT INTO peminjaman_detail 
                    (peminjaman_id, barang_id, jumlah, harga_sewa_per_hari, deposit_per_item, 
                    durasi_hari, subtotal_sewa, subtotal_deposit)
                    VALUES (?, ?, ?, ?, ?, ?, ?, ?)");
                
                mysqli_stmt_bind_param($detail_stmt, "iiiddidd",
                    $peminjaman_id, $item['barang_id'], $item['jumlah'],
                    $barang['harga_sewa_per_hari'], $barang['deposit'],
                    $durasi, $subtotal_sewa, $subtotal_deposit);
                
                mysqli_stmt_execute($detail_stmt);
            }
            
            // Update peminjaman with totals
            $total_bayar = $total_sewa + $total_deposit;
            $status_bayar = $total_bayar > 0 ? 'belum_bayar' : 'gratis';
            
            $update_stmt = mysqli_prepare($this->connection,
                "UPDATE peminjaman SET biaya_sewa = ?, biaya_deposit = ?, 
                total_bayar = ?, status_pembayaran = ? WHERE peminjaman_id = ?");
            
            mysqli_stmt_bind_param($update_stmt, "dddsi",
                $total_sewa, $total_deposit, $total_bayar, $status_bayar, $peminjaman_id);
            
            mysqli_stmt_execute($update_stmt);
            
            mysqli_commit($this->connection);
            
            $this->respond([
                'success' => true,
                'message' => 'Peminjaman created successfully',
                'data' => [
                    'peminjaman_id' => $peminjaman_id,
                    'kode_peminjaman' => $kode,
                    'total_bayar' => $total_bayar,
                    'status' => 'pending'
                ]
            ], 201);
            
        } catch (Exception $e) {
            mysqli_rollback($this->connection);
            $this->respond([
                'success' => false,
                'message' => 'Failed to create peminjaman: ' . $e->getMessage()
            ], 500);
        }
    }
    
    /**
     * GET /api/v1/kategori
     */
    public function getKategori() {
        $this->requireAuth();
        
        $result = mysqli_query($this->connection, 
            "SELECT * FROM kategori ORDER BY nama_kategori");
        
        $kategori = mysqli_fetch_all($result, MYSQLI_ASSOC);
        
        $this->respond([
            'success' => true,
            'data' => $kategori
        ], 200);
    }
}

// Router
$request_uri = $_SERVER['REQUEST_URI'];
$request_method = $_SERVER['REQUEST_METHOD'];

// Remove query string
$uri_parts = explode('?', $request_uri);
$path = $uri_parts[0];

// Remove base path
$base_path = '/api/v1';
$path = str_replace($base_path, '', $path);

$api = new ApiController($connection);

// Route handling
if ($request_method === 'POST' && $path === '/auth/login') {
    $api->login();
} elseif ($request_method === 'GET' && $path === '/barang') {
    $api->getBarang();
} elseif ($request_method === 'GET' && preg_match('/^\/barang\/(\d+)$/', $path, $matches)) {
    $api->getBarangById($matches[1]);
} elseif ($request_method === 'GET' && $path === '/peminjaman') {
    $api->getPeminjaman();
} elseif ($request_method === 'POST' && $path === '/peminjaman') {
    $api->createPeminjaman();
} elseif ($request_method === 'GET' && $path === '/kategori') {
    $api->getKategori();
} else {
    http_response_code(404);
    echo json_encode([
        'success' => false,
        'message' => 'Endpoint not found'
    ]);
}
