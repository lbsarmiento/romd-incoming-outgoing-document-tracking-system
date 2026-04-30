<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);

$simpleCrudConfig = [
    'self'     => 'a_doc_type.php',
    'table'    => 'doc_type',
    'column'   => 'document_types',
    'title'    => 'Document type',
    'post_key' => 'document_type',
];
require __DIR__ . '/includes/admin_simple_lookup_crud.php';
