<?php
/**
 * Small helpers used everywhere.
 */

if (!function_exists('e')) {
    /** htmlspecialchars with sensible defaults. */
    function e($value): string
    {
        return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('redirect')) {
    function redirect(string $url): void
    {
        header("Location: $url");
        exit;
    }
}

if (!function_exists('json_response')) {
    function json_response($payload, int $status = 200): void
    {
        http_response_code($status);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload);
        exit;
    }
}

if (!function_exists('flash_set')) {
    function flash_set(string $key, $value): void
    {
        $_SESSION['_flash'][$key] = $value;
    }
}

if (!function_exists('flash_get')) {
    function flash_get(string $key, $default = null)
    {
        if (!isset($_SESSION['_flash'][$key])) {
            return $default;
        }
        $v = $_SESSION['_flash'][$key];
        unset($_SESSION['_flash'][$key]);
        return $v;
    }
}

if (!function_exists('current_user')) {
    /** Minimal session-backed user array. */
    function current_user(): array
    {
        return [
            'id'       => $_SESSION['user_id']   ?? null,
            'fullname' => $_SESSION['fullname']  ?? '',
            'position' => $_SESSION['position']  ?? '',
            'role'     => isset($_SESSION['role']) ? (int) $_SESSION['role'] : null,
        ];
    }
}

if (!function_exists('role_name')) {
    function role_name($role): string
    {
        switch ((int) $role) {
            case ROLE_ADMIN:      return 'Admin';
            case ROLE_SUPERVISOR: return 'Supervisor';
            case ROLE_SUPERADMIN: return 'Super Admin';
            case ROLE_USER:       return 'User';
            default:              return 'Unknown';
        }
    }
}

if (!function_exists('role_badge')) {
    function role_badge($role): string
    {
        switch ((int) $role) {
            case ROLE_USER:       return 'secondary';
            case ROLE_ADMIN:      return 'primary';
            case ROLE_SUPERVISOR: return 'info';
            case ROLE_SUPERADMIN: return 'danger';
            default:              return 'secondary';
        }
    }
}

if (!function_exists('client_ip')) {
    function client_ip(): string
    {
        return $_SERVER['REMOTE_ADDR'] ?? '0.0.0.0';
    }
}

if (!function_exists('require_post')) {
    /** Abort with 405 if the request method is not POST. */
    function require_post(): void
    {
        if (($_SERVER['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
            http_response_code(405);
            header('Allow: POST');
            if (stripos($_SERVER['HTTP_ACCEPT'] ?? '', 'json') !== false) {
                json_response(['success' => false, 'message' => 'Method Not Allowed'], 405);
            }
            die('Method Not Allowed');
        }
    }
}
