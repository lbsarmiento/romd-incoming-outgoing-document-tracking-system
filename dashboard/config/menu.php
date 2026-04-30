<?php
/**
 * Sidebar menu configuration.
 *
 * Data-driven menu definition. Each item may contain:
 *   - label      : visible text
 *   - url        : relative URL from dashboard/ (or null for section headers)
 *   - icon       : optional font-awesome / inline svg string
 *   - roles      : array of role ints allowed to see the item (null = everyone logged in)
 *   - children   : nested array of items
 *   - section    : true to render as a static section divider
 *
 * Role constants (from config/config.php):
 *   ROLE_USER = 0, ROLE_ADMIN = 1, ROLE_SUPERVISOR = 2, ROLE_SUPERADMIN = 3
 *
 * Intended to be consumed by a future renderer in includes/layout/sidebar.php
 * that loops over this array and emits Hope UI <li class="nav-item">… markup,
 * filtering by Auth::hasRole(). For now it documents the menu topology.
 */

return [
    ['section' => true, 'label' => 'Home'],
    [
        'label' => 'Dashboard',
        'url'   => 'dashboard.php',
        'roles' => null,
    ],

    [
        'label'    => 'Routeslips Menu',
        'url'      => null,
        'roles'    => null,
        'children' => [
            ['label' => 'View Routeslips',        'url' => 'view_routeslips.php'],
            ['label' => 'Create Routeslip',      'url' => 'create_routeslip.php', 'roles' => [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]],
            ['label' => 'Monthly Monitoring',    'url' => 'monthly_monitoring_admin.php', 'roles' => [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]],
        ],
    ],

    ['section' => true, 'label' => 'Administration', 'roles' => [ROLE_SUPERADMIN]],
    [
        'label' => 'User Management',
        'url'   => 'user_management.php',
        'roles' => [ROLE_SUPERADMIN],
    ],
    [
        'label' => 'Role Management',
        'url'   => 'role-management.php',
        'roles' => [ROLE_SUPERADMIN],
    ],
    [
        'label' => 'System Settings',
        'url'   => 'system-settings.php',
        'roles' => [ROLE_SUPERADMIN],
    ],
    [
        'label' => 'System Audit',
        'url'   => 'system-audit.php',
        'roles' => [ROLE_SUPERADMIN],
    ],
    [
        'label' => 'Backup / Restore',
        'url'   => 'backup-restore.php',
        'roles' => [ROLE_SUPERADMIN],
    ],

    ['section' => true, 'label' => 'Reference Data', 'roles' => [ROLE_ADMIN, ROLE_SUPERADMIN]],
    [
        'label' => 'Document Types',
        'url'   => 'a_doc_type.php',
        'roles' => [ROLE_ADMIN, ROLE_SUPERADMIN],
    ],
    [
        'label' => 'Statuses',
        'url'   => 'a_status.php',
        'roles' => [ROLE_ADMIN, ROLE_SUPERADMIN],
    ],
    [
        'label' => 'PAPs / Tags',
        'url'   => 'a_paps_tag.php',
        'roles' => [ROLE_ADMIN, ROLE_SUPERADMIN],
    ],
    [
        'label' => 'Actions Taken',
        'url'   => 'a_action_taken.php',
        'roles' => [ROLE_ADMIN, ROLE_SUPERADMIN],
    ],
];
