<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();
header('Content-Type: application/json');

if (!isset($_POST['query'])) {
    echo json_encode([]);
    exit;
}

$search = '%' . trim((string) $_POST['query']) . '%';

$rows = Database::all(
    'SELECT DISTINCT r_subject FROM main WHERE r_subject LIKE ? LIMIT 10',
    's',
    [$search]
);

echo json_encode($rows);
