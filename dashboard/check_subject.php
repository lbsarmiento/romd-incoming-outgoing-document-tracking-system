<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();
header('Content-Type: application/json');

if (!isset($_POST['subject'])) {
    echo json_encode(['exists' => false]);
    exit;
}

$subject = trim((string) $_POST['subject']);

$rows = Database::all(
    'SELECT r_no FROM main WHERE r_subject = ?',
    's',
    [$subject]
);

$routeslips = array_column($rows, 'r_no');

echo json_encode(
    !empty($routeslips)
        ? ['exists' => true, 'routeslips' => $routeslips]
        : ['exists' => false]
);
