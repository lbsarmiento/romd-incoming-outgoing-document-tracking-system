<?php
/**
 * Layout: page footer.
 *
 * Thin shim around the legacy `dashboard/footer.php`.
 */

require_once __DIR__ . '/../bootstrap.php';
$footerPath = __DIR__ . '/../../footer.php';
if (is_file($footerPath)) {
    require $footerPath;
}
