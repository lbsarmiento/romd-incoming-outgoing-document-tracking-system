<?php
require_once __DIR__ . '/includes/bootstrap.php';

// HTTP callers must be logged in; CLI callers (cron) are allowed.
if (PHP_SAPI !== 'cli') {
    Auth::requireLogin();
}

$month = isset($_GET['month']) ? (int) $_GET['month'] : (int) date('m');
$year  = isset($_GET['year'])  ? (int) $_GET['year']  : (int) date('Y');

if ($month < 1 || $month > 12) $month = (int) date('m');
if ($year  < 2020 || $year  > (int) date('Y')) $year = (int) date('Y');

$month = str_pad((string) $month, 2, '0', STR_PAD_LEFT);

$monthStart = $year . '-' . $month . '-01';
$monthEnd = date('Y-m-t', strtotime($monthStart));

try {
    // Create monthly_monitoring table if it doesn't exist
    $createTableQuery = "
        CREATE TABLE IF NOT EXISTS monthly_monitoring (
            id INT AUTO_INCREMENT PRIMARY KEY,
            year YEAR NOT NULL,
            month TINYINT NOT NULL,
            new_routeslips INT DEFAULT 0,
            out_routeslips INT DEFAULT 0,
            completed_routeslips INT DEFAULT 0,
            snapshot_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            UNIQUE KEY unique_month_year (year, month)
        )";
    $conn->query($createTableQuery);

    // Calculate monthly statistics
    // New Routeslips Created
    $newRouteslipsQuery = "SELECT COUNT(*) as total FROM main WHERE DATE(r_start_date) BETWEEN ? AND ?";
    $stmt = $conn->prepare($newRouteslipsQuery);
    $stmt->bind_param("ss", $monthStart, $monthEnd);
    $stmt->execute();
    $newRouteslipsCount = $stmt->get_result()->fetch_assoc()['total'];

    // Out Routeslips
    $outRouteslipsQuery = "SELECT COUNT(*) as total 
                          FROM main 
                          WHERE r_action_taken = 'Out' 
                          AND DATE(r_start_date) BETWEEN ? AND ?";
    $stmt = $conn->prepare($outRouteslipsQuery);
    $stmt->bind_param("ss", $monthStart, $monthEnd);
    $stmt->execute();
    $outRouteslipsCount = $stmt->get_result()->fetch_assoc()['total'];

    // Completed Routeslips
    $completedRouteslipsQuery = "SELECT COUNT(DISTINCT rh.routeslip_no) as total 
                               FROM routeslip_history rh 
                               WHERE rh.action LIKE '%Completed%' 
                               AND DATE(rh.created_at) BETWEEN ? AND ?";
    $stmt = $conn->prepare($completedRouteslipsQuery);
    $stmt->bind_param("ss", $monthStart, $monthEnd);
    $stmt->execute();
    $completedRouteslipsCount = $stmt->get_result()->fetch_assoc()['total'];

    // Insert or update monthly snapshot
    $insertQuery = "
        INSERT INTO monthly_monitoring (year, month, new_routeslips, out_routeslips, completed_routeslips)
        VALUES (?, ?, ?, ?, ?)
        ON DUPLICATE KEY UPDATE
        new_routeslips = VALUES(new_routeslips),
        out_routeslips = VALUES(out_routeslips),
        completed_routeslips = VALUES(completed_routeslips),
        snapshot_date = CURRENT_TIMESTAMP";
    
    $stmt = $conn->prepare($insertQuery);
    $stmt->bind_param("iiiii", $year, $month, $newRouteslipsCount, $outRouteslipsCount, $completedRouteslipsCount);
    
    if ($stmt->execute()) {
        $monthName = date('F Y', strtotime($monthStart));
        echo json_encode([
            'success' => true,
            'message' => "Monthly snapshot for $monthName stored successfully!",
            'data' => [
                'month' => $monthName,
                'new_routeslips' => $newRouteslipsCount,
                'out_routeslips' => $outRouteslipsCount,
                'completed_routeslips' => $completedRouteslipsCount
            ]
        ]);
    } else {
        throw new Exception("Failed to store monthly snapshot");
    }

} catch (Exception $e) {
    echo json_encode([
        'success' => false,
        'message' => 'Error: ' . $e->getMessage()
    ]);
}
?> 