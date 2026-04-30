<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);

$simpleCrudConfig = [
    'self'     => 'a_status.php',
    'table'    => 'status_type',
    'column'   => 'status',
    'title'    => 'Status',
    'post_key' => 'name',
];
require __DIR__ . '/includes/admin_simple_lookup_crud.php';
