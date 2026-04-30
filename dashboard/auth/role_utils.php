<?php
/**
 * Legacy shim.
 * The real implementation now lives in includes/Helpers.php as role_name()
 * and role_badge(). These wrappers are kept so existing calls keep working.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

if (!function_exists('getRoleName')) {
    function getRoleName($role): string { return role_name($role); }
}

if (!function_exists('getRoleBadge')) {
    function getRoleBadge($role): string { return role_badge($role); }
}
