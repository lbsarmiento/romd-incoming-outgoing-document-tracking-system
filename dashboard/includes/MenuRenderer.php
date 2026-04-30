<?php
/**
 * MenuRenderer
 *
 * Consumes the data-driven menu defined in `config/menu.php` and emits
 * Hope UI compatible sidebar markup. Role-based filtering uses Auth::hasRole()
 * so each user only sees items they're allowed to open.
 *
 * Usage:
 *     require_once __DIR__ . '/includes/bootstrap.php';
 *     MenuRenderer::render();
 *
 * This is provided as the modern alternative to the legacy `dashboard/sidebar.php`
 * (which is kept in place for backward compatibility).
 */

class MenuRenderer
{
    /** Render the full menu to stdout. */
    public static function render(?string $menuConfigPath = null): void
    {
        $menuConfigPath = $menuConfigPath ?? __DIR__ . '/../config/menu.php';
        if (!is_file($menuConfigPath)) {
            return;
        }
        /** @var array $menu */
        $menu = require $menuConfigPath;
        if (!is_array($menu)) {
            return;
        }

        echo '<ul class="navbar-nav iq-main-menu" id="sidebar-menu">';
        foreach ($menu as $item) {
            if (!self::canSee($item)) {
                continue;
            }
            if (!empty($item['section'])) {
                self::renderSection($item);
                continue;
            }
            self::renderItem($item);
        }
        echo '</ul>';
    }

    private static function canSee(array $item): bool
    {
        if (empty($item['roles'])) {
            return Auth::check();
        }
        return Auth::hasRole($item['roles']);
    }

    private static function renderSection(array $item): void
    {
        $label = e($item['label'] ?? '');
        echo '<li class="nav-item static-item">'
            . '<a class="nav-link static-item disabled" href="#" tabindex="-1">'
            . '<span class="default-icon">' . $label . '</span>'
            . '<span class="mini-icon">-</span>'
            . '</a></li>';
    }

    private static function renderItem(array $item): void
    {
        $label    = e($item['label'] ?? '');
        $url      = $item['url'] ?? null;
        $icon     = $item['icon'] ?? '';
        $children = $item['children'] ?? [];

        $hasChildren = is_array($children) && !empty($children);
        $visibleChildren = [];
        if ($hasChildren) {
            foreach ($children as $child) {
                if (self::canSee($child)) {
                    $visibleChildren[] = $child;
                }
            }
            $hasChildren = !empty($visibleChildren);
        }

        if ($hasChildren) {
            $collapseId = 'menu-' . substr(md5($label), 0, 8);
            echo '<li class="nav-item">'
                . '<a class="nav-link" data-bs-toggle="collapse" href="#' . $collapseId . '" role="button" aria-expanded="false" aria-controls="' . $collapseId . '">'
                . ($icon ? '<i class="icon">' . $icon . '</i>' : '')
                . '<span class="item-name">' . $label . '</span>'
                . '</a>'
                . '<ul class="sub-nav collapse" id="' . $collapseId . '" data-bs-parent="#sidebar-menu">';
            foreach ($visibleChildren as $child) {
                self::renderItem($child);
            }
            echo '</ul></li>';
            return;
        }

        if (!$url) {
            return;
        }
        echo '<li class="nav-item">'
            . '<a class="nav-link" href="' . e($url) . '">'
            . ($icon ? '<i class="icon">' . $icon . '</i>' : '')
            . '<span class="item-name">' . $label . '</span>'
            . '</a></li>';
    }
}
