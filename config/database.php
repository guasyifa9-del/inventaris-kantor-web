<?php
// config/database.php
// Simple database configuration without Composer dependencies

// Timezone
date_default_timezone_set('Asia/Jakarta');

// Load .env file manually (tanpa Composer)
$envFile = __DIR__ . '/../.env';
if (file_exists($envFile)) {
    $lines = file($envFile, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
    foreach ($lines as $line) {
        // Skip comments
        if (strpos(trim($line), '#') === 0) {
            continue;
        }
        
        // Parse key=value
        if (strpos($line, '=') !== false) {
            list($key, $value) = explode('=', $line, 2);
            $key = trim($key);
            $value = trim($value);
            
            // Set as environment variable
            if (!empty($key)) {
                putenv("$key=$value");
                $_ENV[$key] = $value;
                $_SERVER[$key] = $value;
            }
        }
    }
}

// Database Configuration from .env
$DB_HOST = getenv('DB_HOST') ?: 'localhost';
$DB_PORT = getenv('DB_PORT') ?: 3306;
$DB_NAME = getenv('DB_NAME') ?: 'inventaris_kantor';
$DB_USER = getenv('DB_USER') ?: 'root';
$DB_PASS = getenv('DB_PASSWORD') ?: '';

// Other configs from .env
$BASE_PATH = getenv('BASE_PATH') ?: '/inventaris';
$THEME = getenv('THEME') ?: 'default';

// Create MySQLi connection
try {
    $connection = mysqli_connect($DB_HOST, $DB_USER, $DB_PASS, $DB_NAME, $DB_PORT);
    
    if (!$connection) {
        die("Connection failed: " . mysqli_connect_error() . "<br><br>
             <strong>Troubleshooting:</strong><br>
             1. Pastikan MySQL running di XAMPP<br>
             2. Pastikan database 'inventaris_kantor' sudah dibuat<br>
             3. Cek username/password di file .env<br>
             4. Import file database.sql");
    }
    
    mysqli_set_charset($connection, 'utf8mb4');
    
} catch (Exception $e) {
    die("Database Error: " . $e->getMessage() . "<br><br>
         <strong>Troubleshooting:</strong><br>
         1. Pastikan MySQL running di XAMPP<br>
         2. Pastikan database 'inventaris_kantor' sudah dibuat<br>
         3. Cek username/password di file .env<br>
         4. Import file database.sql");
}

// PDO Connection (optional, jika butuh PDO)
try {
    $dsn = "mysql:host=$DB_HOST;port=$DB_PORT;dbname=$DB_NAME;charset=utf8mb4";
    $pdo = new PDO($dsn, $DB_USER, $DB_PASS, [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $e) {
    // PDO optional, jika error skip saja
    $pdo = null;
}

// Define constants
if (!defined('BASE_PATH')) {
    define('BASE_PATH', $BASE_PATH);
}
if (!defined('THEME')) {
    define('THEME', $THEME);
}
