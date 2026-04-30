<?php
/**
 * Legacy shim. Every page in the app does `include "auth/db.php";`.
 * We keep that working but now boot the whole application through it,
 * so pages automatically get session, config, helpers, and a mysqli
 * connection in $conn.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

// Most legacy pages use $conn directly, so expose it in the including scope.
$conn = Database::conn();
