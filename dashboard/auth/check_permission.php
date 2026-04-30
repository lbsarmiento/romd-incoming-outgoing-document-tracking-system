<?php
/**
 * Legacy shim around Auth::requireRole().
 *
 * Old usage: `checkPermission(1);` (require role >= 1)
 * We keep the "role >= required" semantics for backwards compat, but also
 * accept an array of allowed roles for new code.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

if (!function_exists('checkPermission')) {
    function checkPermission($required_role): bool
    {
        // First, make sure the user is logged in.
        Auth::requireLogin();

        // Accept either a single minimum role id (legacy) or an array of allowed roles.
        if (is_array($required_role)) {
            Auth::requireRole($required_role);
            return true;
        }

        $min     = (int) $required_role;
        $allowed = [];
        foreach ([ROLE_USER, ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN] as $r) {
            if ($r >= $min) {
                $allowed[] = $r;
            }
        }
        Auth::requireRole($allowed);
        return true;
    }
}
