<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);

$simpleCrudConfig = [
    'self'     => 'a_paps_tag.php',
    'table'    => 'paps_tag',
    'column'   => 'tag',
    'title'    => 'PAPs tag',
    'post_key' => 'name',
];
require __DIR__ . '/includes/admin_simple_lookup_crud.php';
