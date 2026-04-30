<?php
/**
 * Layout: document head.
 *
 * Thin shim around the legacy `dashboard/head.php` so new code can use a
 * cleaner API (`require __DIR__.'/includes/layout/head.php'`). As the
 * full refactor continues, the HTML will be migrated here directly.
 */

require_once __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../../head.php';
