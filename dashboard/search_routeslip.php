<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();
header('Content-Type: application/json');

$query = isset($_GET['query']) ? trim((string) $_GET['query']) : '';

if ($query === '') {
    echo json_encode([]);
    exit;
}

$like = "%$query%";
$rows = Database::all(
    'SELECT r_no, r_subject
       FROM main
      WHERE r_no LIKE ? OR r_subject LIKE ?
      LIMIT 10',
    'ss',
    [$like, $like]
);

echo json_encode($rows);
