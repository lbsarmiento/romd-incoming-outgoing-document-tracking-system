<?php
require_once __DIR__ . '/includes/bootstrap.php';

Auth::requireRole([ROLE_SUPERADMIN]);

$user_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($user_id <= 0) {
    flash_set('error', 'Invalid user id.');
    redirect('user-list.php');
}

if ($user_id === (int) Auth::id()) {
    flash_set('error', 'You cannot delete your own account.');
    redirect('user-list.php');
}

try {
    $affected = Database::execute('DELETE FROM users WHERE id = ?', 'i', [$user_id]);
    if ($affected > 0) {
        flash_set('success', 'User deleted successfully.');
    } else {
        flash_set('error', 'User not found.');
    }
} catch (\Throwable $e) {
    error_log('delete_user failed: ' . $e->getMessage());
    flash_set('error', 'Error deleting user.');
}

redirect('user-list.php');
