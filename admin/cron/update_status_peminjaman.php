<?php

if (php_sapi_name() !== 'cli' && !isset($_GET['manual_run'])) {
    http_response_code(403);
    die('Access denied. This script can only be run from command line or with ?manual_run parameter');
}

// Set timezone
date_default_timezone_set('Asia/Jakarta');

// Include required files
require_once __DIR__ . '/../../config/database.php';
require_once __DIR__ . '/../../lib/functions.php';

// Log configuration
$log_dir = __DIR__ . '/../../logs';
$log_file = $log_dir . '/cron_update_status.log';

// Create logs directory if not exists
if (!is_dir($log_dir)) {
    mkdir($log_dir, 0755, true);
}

/**
 * Write to log file
 */
function writeLog($message) {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    $log_message = "[$timestamp] $message\n";
    file_put_contents($log_file, $log_message, FILE_APPEND);
    
    // Also output to console/browser
    echo $log_message;
}

/**
 * Main execution
 */
try {
    writeLog("========================================");
    writeLog("START: Auto Update Status Peminjaman");
    writeLog("========================================");
    
    // Check database connection
    if (!$connection || !mysqli_ping($connection)) {
        writeLog("ERROR: Database connection failed");
        exit(1);
    }
    
    writeLog("Database connection OK");
    
    // Get setting denda per hari
    $denda_per_hari = (float)getSetting($connection, 'denda_per_hari', 10000);
    writeLog("Denda per hari: Rp " . number_format($denda_per_hari, 0, ',', '.'));
    
    // ========================================================================
    // STEP 1: Update APPROVED → ONGOING
    // ========================================================================
    writeLog("\n--- STEP 1: Update APPROVED to ONGOING ---");
    
    $query_approved_to_ongoing = "
        UPDATE peminjaman 
        SET status = 'ongoing',
            updated_at = NOW()
        WHERE status = 'approved' 
        AND CONCAT(tanggal_pinjam, ' ', jam_pinjam) <= NOW()
    ";
    
    if (mysqli_query($connection, $query_approved_to_ongoing)) {
        $affected = mysqli_affected_rows($connection);
        writeLog("✓ Updated APPROVED → ONGOING: $affected record(s)");
        
        // Log detail peminjaman yang diupdate
        if ($affected > 0) {
            $detail_query = "
                SELECT kode_peminjaman, nama_lengkap, tanggal_pinjam 
                FROM peminjaman p
                LEFT JOIN users u ON p.user_id = u.user_id
                WHERE p.status = 'ongoing' 
                AND p.updated_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
                LIMIT 10
            ";
            $detail_result = mysqli_query($connection, $detail_query);
            while ($row = mysqli_fetch_assoc($detail_result)) {
                writeLog("  - {$row['kode_peminjaman']} | {$row['nama_lengkap']} | {$row['tanggal_pinjam']}");
            }
        }
    } else {
        writeLog("✗ ERROR updating APPROVED → ONGOING: " . mysqli_error($connection));
    }
    
    // ========================================================================
    // STEP 2: Update ONGOING → LATE
    // ========================================================================
    writeLog("\n--- STEP 2: Update ONGOING to LATE ---");
    
    $query_ongoing_to_late = "
        UPDATE peminjaman 
        SET status = 'late',
            hari_terlambat = GREATEST(0, DATEDIFF(NOW(), CONCAT(tanggal_kembali_rencana, ' ', jam_kembali_rencana))),
            updated_at = NOW()
        WHERE status = 'ongoing' 
        AND CONCAT(tanggal_kembali_rencana, ' ', jam_kembali_rencana) < NOW()
    ";
    
    if (mysqli_query($connection, $query_ongoing_to_late)) {
        $affected = mysqli_affected_rows($connection);
        writeLog("✓ Updated ONGOING → LATE: $affected record(s)");
        
        // Log detail peminjaman yang late
        if ($affected > 0) {
            $detail_query = "
                SELECT kode_peminjaman, nama_lengkap, tanggal_kembali_rencana, hari_terlambat
                FROM peminjaman p
                LEFT JOIN users u ON p.user_id = u.user_id
                WHERE p.status = 'late' 
                AND p.updated_at >= DATE_SUB(NOW(), INTERVAL 1 MINUTE)
                LIMIT 10
            ";
            $detail_result = mysqli_query($connection, $detail_query);
            while ($row = mysqli_fetch_assoc($detail_result)) {
                writeLog("  - {$row['kode_peminjaman']} | {$row['nama_lengkap']} | Due: {$row['tanggal_kembali_rencana']} | Late: {$row['hari_terlambat']} days");
            }
        }
    } else {
        writeLog("✗ ERROR updating ONGOING → LATE: " . mysqli_error($connection));
    }
    
    // ========================================================================
    // STEP 3: Calculate DENDA for LATE status
    // ========================================================================
    writeLog("\n--- STEP 3: Calculate Penalty (Denda) ---");
    
    $query_hitung_denda = "
        UPDATE peminjaman 
        SET denda_keterlambatan = hari_terlambat * ?,
            total_bayar = biaya_sewa + biaya_deposit + (hari_terlambat * ?),
            updated_at = NOW()
        WHERE status = 'late' 
        AND hari_terlambat > 0
        AND (denda_keterlambatan IS NULL OR denda_keterlambatan != hari_terlambat * ?)
    ";
    
    $stmt = mysqli_prepare($connection, $query_hitung_denda);
    mysqli_stmt_bind_param($stmt, "ddd", $denda_per_hari, $denda_per_hari, $denda_per_hari);
    
    if (mysqli_stmt_execute($stmt)) {
        $affected = mysqli_affected_rows($connection);
        writeLog("✓ Calculated penalty for: $affected record(s)");
        
        // Get total denda statistics
        $stats_query = "
            SELECT 
                COUNT(*) as total_late,
                SUM(denda_keterlambatan) as total_denda,
                SUM(hari_terlambat) as total_hari,
                AVG(hari_terlambat) as avg_hari
            FROM peminjaman 
            WHERE status = 'late'
        ";
        
        $stats_result = mysqli_query($connection, $stats_query);
        if ($stats = mysqli_fetch_assoc($stats_result)) {
            writeLog("  Statistics:");
            writeLog("  - Total late loans: {$stats['total_late']}");
            writeLog("  - Total late days: {$stats['total_hari']}");
            writeLog("  - Average late days: " . round($stats['avg_hari'], 1));
            writeLog("  - Total penalty: Rp " . number_format($stats['total_denda'], 0, ',', '.'));
        }
    } else {
        writeLog("✗ ERROR calculating penalty: " . mysqli_error($connection));
    }
    
    mysqli_stmt_close($stmt);
    
    // ========================================================================
    // STEP 4: Update hari_terlambat counter (untuk yang sudah LATE)
    // ========================================================================
    writeLog("\n--- STEP 4: Update Late Days Counter ---");
    
    $query_update_hari = "
        UPDATE peminjaman 
        SET hari_terlambat = GREATEST(0, DATEDIFF(NOW(), CONCAT(tanggal_kembali_rencana, ' ', jam_kembali_rencana))),
            updated_at = NOW()
        WHERE status = 'late'
    ";
    
    if (mysqli_query($connection, $query_update_hari)) {
        $affected = mysqli_affected_rows($connection);
        writeLog("✓ Updated late days counter: $affected record(s)");
    } else {
        writeLog("✗ ERROR updating late days: " . mysqli_error($connection));
    }
    
    // ========================================================================
    // STEP 5: Status Summary
    // ========================================================================
    writeLog("\n--- STATUS SUMMARY ---");
    
    $summary_query = "
        SELECT 
            status,
            COUNT(*) as jumlah,
            SUM(denda_keterlambatan) as total_denda
        FROM peminjaman 
        WHERE status IN ('pending', 'approved', 'ongoing', 'late', 'returned')
        GROUP BY status
        ORDER BY FIELD(status, 'pending', 'approved', 'ongoing', 'late', 'returned')
    ";
    
    $summary_result = mysqli_query($connection, $summary_query);
    
    $total_all = 0;
    $total_denda_all = 0;
    
    while ($row = mysqli_fetch_assoc($summary_result)) {
        $status = strtoupper($row['status']);
        $jumlah = $row['jumlah'];
        $denda = $row['total_denda'] ?? 0;
        
        $denda_info = $denda > 0 ? " (Denda: Rp " . number_format($denda, 0, ',', '.') . ")" : "";
        writeLog("  {$status}: {$jumlah}{$denda_info}");
        
        $total_all += $jumlah;
        $total_denda_all += $denda;
    }
    
    writeLog("  ---");
    writeLog("  TOTAL: {$total_all} peminjaman");
    writeLog("  TOTAL DENDA: Rp " . number_format($total_denda_all, 0, ',', '.'));
    
    // ========================================================================
    // Check for Critical Alerts
    // ========================================================================
    writeLog("\n--- CRITICAL ALERTS ---");
    
    // Check for peminjaman terlambat lebih dari 7 hari
    $critical_query = "
        SELECT COUNT(*) as critical_count 
        FROM peminjaman 
        WHERE status = 'late' 
        AND hari_terlambat > 7
    ";
    $critical_result = mysqli_query($connection, $critical_query);
    $critical = mysqli_fetch_assoc($critical_result);
    
    if ($critical['critical_count'] > 0) {
        writeLog("  ⚠ WARNING: {$critical['critical_count']} peminjaman terlambat lebih dari 7 hari!");
        
        // Log detail yang critical
        $detail_critical = "
            SELECT kode_peminjaman, nama_lengkap, hari_terlambat, denda_keterlambatan
            FROM peminjaman p
            LEFT JOIN users u ON p.user_id = u.user_id
            WHERE p.status = 'late' 
            AND p.hari_terlambat > 7
            ORDER BY p.hari_terlambat DESC
            LIMIT 5
        ";
        $detail_result = mysqli_query($connection, $detail_critical);
        while ($row = mysqli_fetch_assoc($detail_result)) {
            writeLog("    - {$row['kode_peminjaman']} | {$row['nama_lengkap']} | {$row['hari_terlambat']} days | Rp " . number_format($row['denda_keterlambatan'], 0, ',', '.'));
        }
    } else {
        writeLog("  ✓ No critical late loans (>7 days)");
    }
    
    // ========================================================================
    // Finish
    // ========================================================================
    writeLog("\n========================================");
    writeLog("END: Cron job completed successfully");
    writeLog("========================================\n");
    
    // Close database connection
    mysqli_close($connection);
    
    // Return success
    exit(0);
    
} catch (Exception $e) {
    writeLog("FATAL ERROR: " . $e->getMessage());
    writeLog("Stack trace: " . $e->getTraceAsString());
    exit(1);
}