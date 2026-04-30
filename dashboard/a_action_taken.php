<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);

$simpleCrudConfig = [
    'self'     => 'a_action_taken.php',
    'table'    => 'action_taken_type',
    'column'   => 'action_taken',
    'title'    => 'Action taken',
    'post_key' => 'name',
];
require __DIR__ . '/includes/admin_simple_lookup_crud.php';
