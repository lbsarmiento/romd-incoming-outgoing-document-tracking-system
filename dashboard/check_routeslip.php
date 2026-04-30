<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST' || !isset($_POST['routeslip_no'])) {
    echo 'error';
    exit;
}

$routeslip_no = trim((string) $_POST['routeslip_no']);

$row = Database::first(
    'SELECT r_no FROM main WHERE r_no = ? LIMIT 1',
    's',
    [$routeslip_no]
);

echo $row ? 'exists' : 'available';
