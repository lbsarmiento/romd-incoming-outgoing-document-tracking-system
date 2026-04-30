<?php
/**
 * Layout: page scripts (end-of-body).
 *
 * Thin shim around the legacy `dashboard/js_script.php`.
 */

require_once __DIR__ . '/../bootstrap.php';
$scriptsPath = __DIR__ . '/../../js_script.php';
if (is_file($scriptsPath)) {
    require $scriptsPath;
}
