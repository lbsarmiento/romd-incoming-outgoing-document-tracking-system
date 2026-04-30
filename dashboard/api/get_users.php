<?php
require_once __DIR__ . '/../includes/bootstrap.php';
Auth::requireLogin();
header('Content-Type: application/json');

try {
    $users = Database::all(
        'SELECT id, fullname FROM users WHERE id != ? ORDER BY fullname',
        'i',
        [(int) Auth::id()]
    );
    echo json_encode($users);
} catch (\Throwable $e) {
    error_log('api/get_users failed: ' . $e->getMessage());
    http_response_code(500);
    echo json_encode(['error' => 'Failed to fetch users']);
}
