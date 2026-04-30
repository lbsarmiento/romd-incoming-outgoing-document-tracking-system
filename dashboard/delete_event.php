<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_post();
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);
Auth::csrfVerify();

$id = isset($_POST['id']) ? (int) $_POST['id'] : 0;

if ($id <= 0) {
    json_response(['success' => false, 'message' => 'Invalid event id.'], 400);
}

try {
    Database::execute('DELETE FROM events WHERE id = ?', 'i', [$id]);
    json_response(['success' => true]);
} catch (\Throwable $e) {
    error_log('delete_event failed: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to delete event.'], 500);
}
