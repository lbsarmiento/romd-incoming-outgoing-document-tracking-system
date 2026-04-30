<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);
header('Content-Type: application/json');

$search = isset($_POST['search']) ? trim((string) $_POST['search']) : '';

if ($search === '') {
    echo json_encode([]);
    exit;
}

try {
    $like = "%$search%";
    $rows = Database::all(
        'SELECT r_no, r_subject, r_status, r_action_taken, r_from, r_date_documents
           FROM main
          WHERE (r_no LIKE ? OR r_subject LIKE ? OR r_from LIKE ?)
          ORDER BY r_no DESC
          LIMIT 10',
        'sss',
        [$like, $like, $like]
    );

    $out = [];
    foreach ($rows as $row) {
        $date = !empty($row['r_date_documents']) ? new DateTime($row['r_date_documents']) : null;
        $out[] = [
            'r_no'           => $row['r_no'],
            'r_subject'      => e($row['r_subject']),
            'r_from'         => e($row['r_from']),
            'r_status'       => $row['r_status'],
            'r_action_taken' => $row['r_action_taken'],
            'r_date'         => $date ? $date->format('M d, Y') : '',
        ];
    }

    echo json_encode($out);
} catch (\Throwable $e) {
    error_log('search_routeslips failed: ' . $e->getMessage());
    echo json_encode(['success' => false, 'message' => 'Search failed.']);
}
