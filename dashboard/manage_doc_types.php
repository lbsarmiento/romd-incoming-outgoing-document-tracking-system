<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_post();
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);
Auth::csrfVerify();

try {
    if (isset($_POST['deleteId'])) {
        $id = (int) $_POST['deleteId'];
        Database::execute('DELETE FROM doc_type WHERE id = ?', 'i', [$id]);
    } else {
        $id   = isset($_POST['id']) ? (int) $_POST['id'] : 0;
        $name = trim((string) ($_POST['name'] ?? ''));

        if ($name === '') {
            echo 'error';
            exit;
        }

        if ($id > 0) {
            Database::execute('UPDATE doc_type SET document_types = ? WHERE id = ?', 'si', [$name, $id]);
        } else {
            Database::execute('INSERT INTO doc_type (document_types) VALUES (?)', 's', [$name]);
        }
    }
    echo 'success';
} catch (\Throwable $e) {
    error_log('manage_doc_types failed: ' . $e->getMessage());
    echo 'error';
}

