<?php
/**
 * Layout: sidebar navigation.
 *
 * Thin shim around the legacy `dashboard/sidebar.php`. In the next pass,
 * the menu HTML will be generated from `config/menu.php` via render_menu().
 */

require_once __DIR__ . '/../bootstrap.php';
require __DIR__ . '/../../sidebar.php';
