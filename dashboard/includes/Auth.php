<?php
/**
 * Authentication & authorization helpers.
 */

class Auth
{
    /** Is there a logged-in user? */
    public static function check(): bool
    {
        return isset($_SESSION['user_id']) && (int) $_SESSION['user_id'] > 0;
    }

    /** Current user's role id (integer) or null if guest. */
    public static function role(): ?int
    {
        return isset($_SESSION['role']) ? (int) $_SESSION['role'] : null;
    }

    /** Current user id or null. */
    public static function id(): ?int
    {
        return isset($_SESSION['user_id']) ? (int) $_SESSION['user_id'] : null;
    }

    /** Does the current user have any of the given role ids? */
    public static function hasRole(array $roles): bool
    {
        if (!self::check()) {
            return false;
        }
        return in_array(self::role(), array_map('intval', $roles), true);
    }

    /** Redirect to login if not authenticated. */
    public static function requireLogin(string $redirect = null): void
    {
        if (self::check()) {
            return;
        }
        $target = $redirect ?? self::loginUrl();
        if (self::wantsJson()) {
            http_response_code(401);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Unauthorized']);
            exit;
        }
        header("Location: $target");
        exit;
    }

    /**
     * Require the current user to have one of the allowed role ids.
     * On failure: JSON endpoints get 403 JSON, regular pages get redirected.
     */
    public static function requireRole(array $allowed, string $redirect = null): void
    {
        self::requireLogin();
        if (self::hasRole($allowed)) {
            return;
        }
        if (self::wantsJson()) {
            http_response_code(403);
            header('Content-Type: application/json');
            echo json_encode(['success' => false, 'message' => 'Forbidden']);
            exit;
        }
        $_SESSION['error'] = 'You do not have permission to access this page.';
        header('Location: ' . ($redirect ?? self::dashboardUrl()));
        exit;
    }

    /** Regenerate the session id (call after login / privilege change). */
    public static function regenerateId(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            session_regenerate_id(true);
        }
    }

    /** Clear session + cookie. */
    public static function logout(): void
    {
        $_SESSION = [];
        if (ini_get('session.use_cookies')) {
            $p = session_get_cookie_params();
            setcookie(
                session_name(),
                '',
                time() - 42000,
                $p['path'],
                $p['domain'],
                $p['secure'],
                $p['httponly']
            );
        }
        session_destroy();
    }

    /** Produce (and cache) a CSRF token for this session. */
    public static function csrfToken(): string
    {
        if (empty($_SESSION[CSRF_TOKEN_NAME])) {
            $_SESSION[CSRF_TOKEN_NAME] = bin2hex(random_bytes(32));
        }
        return $_SESSION[CSRF_TOKEN_NAME];
    }

    /** Hidden input for HTML forms. */
    public static function csrfField(): string
    {
        $t = self::csrfToken();
        $n = CSRF_TOKEN_NAME;
        return "<input type=\"hidden\" name=\"$n\" value=\"$t\">";
    }

    /** Verify a posted CSRF token; abort request on mismatch. */
    public static function csrfVerify(?string $token = null): void
    {
        $posted = $token
            ?? ($_POST[CSRF_TOKEN_NAME] ?? null)
            ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);

        $expected = $_SESSION[CSRF_TOKEN_NAME] ?? '';
        if (!$posted || !is_string($posted) || !hash_equals($expected, $posted)) {
            if (self::wantsJson()) {
                http_response_code(419);
                header('Content-Type: application/json');
                echo json_encode(['success' => false, 'message' => 'Invalid or missing CSRF token']);
                exit;
            }
            http_response_code(419);
            die('Invalid or missing CSRF token.');
        }
    }

    /** Idle-timeout enforcement. Called from bootstrap on each request. */
    public static function enforceIdleTimeout(): void
    {
        if (!self::check()) {
            return;
        }
        $now  = time();
        $last = $_SESSION['_last_activity'] ?? $now;
        if (($now - (int) $last) > SESSION_IDLE_TIMEOUT) {
            self::logout();
            header('Location: ' . self::loginUrl() . '?timeout=1');
            exit;
        }
        $_SESSION['_last_activity'] = $now;
    }

    // ---------- internals ----------

    private static function wantsJson(): bool
    {
        $accept = $_SERVER['HTTP_ACCEPT'] ?? '';
        $xrw    = $_SERVER['HTTP_X_REQUESTED_WITH'] ?? '';
        return stripos($accept, 'application/json') !== false
            || strcasecmp($xrw, 'XMLHttpRequest') === 0;
    }

    private static function baseDashboardPath(): string
    {
        // Works whether the page is in /dashboard/ or /dashboard/something/
        $script = $_SERVER['SCRIPT_NAME'] ?? '';
        $parts  = explode('/', trim($script, '/'));
        $idx    = array_search('dashboard', $parts, true);
        if ($idx === false) {
            return '/dashboard';
        }
        $prefix = implode('/', array_slice($parts, 0, $idx + 1));
        return '/' . $prefix;
    }

    public static function loginUrl(): string
    {
        return self::baseDashboardPath() . '/auth/sign-in.php';
    }

    public static function dashboardUrl(): string
    {
        return self::baseDashboardPath() . '/dashboard.php';
    }
}
