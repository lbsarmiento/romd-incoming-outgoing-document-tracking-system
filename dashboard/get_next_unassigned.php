<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();
header('Content-Type: application/json');

try {
    $row = Database::first(
        "SELECT r_no FROM main
          WHERE r_no LIKE 'ROMD-%'
          ORDER BY CAST(SUBSTRING(r_no, 6) AS UNSIGNED) DESC
          LIMIT 1"
    );

    $next = 1;
    if ($row && isset($row['r_no'])) {
        $next = ((int) substr($row['r_no'], 5)) + 1;
    }

    echo json_encode(['next_number' => $next]);
} catch (\Throwable $e) {
    error_log('get_next_unassigned failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Lookup failed']);
}
