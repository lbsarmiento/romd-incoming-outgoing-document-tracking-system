<?php
/**
 * Application bootstrap. Included by every request entry point (directly or
 * via the `auth/db.php` shim). Safe to include multiple times.
 */

if (!defined('ROMD_BOOTSTRAPPED')) {
    define('ROMD_BOOTSTRAPPED', true);

    require_once __DIR__ . '/../config/config.php';

    // Error reporting based on environment.
    if (APP_DEBUG) {
        ini_set('display_errors', '1');
        error_reporting(E_ALL);
    } else {
        ini_set('display_errors', '0');
        error_reporting(E_ALL & ~E_NOTICE & ~E_DEPRECATED);
    }

    date_default_timezone_set(APP_TZ);

    // Harden session settings BEFORE session_start.
    //
    // Note: we deliberately do NOT call session_name() here. Many legacy
    // pages still do `session_start();` before including auth/db.php, which
    // means the session is often started under PHP's default name (PHPSESSID)
    // before bootstrap gets a chance to run. Overriding the name here would
    // cause two parallel sessions (one per name) and produce a redirect loop
    // between sign-in.php and dashboard.php. Using the default name keeps
    // every entry point in lock-step.
    if (session_status() === PHP_SESSION_NONE) {
        ini_set('session.use_strict_mode',  '1');
        ini_set('session.use_only_cookies', '1');

        $secure = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
        session_set_cookie_params([
            'lifetime' => 0,
            'path'     => '/',
            'domain'   => '',
            'secure'   => $secure,
            'httponly' => true,
            'samesite' => 'Lax',
        ]);
        session_start();
    }

    require_once __DIR__ . '/Database.php';
    require_once __DIR__ . '/Auth.php';
    require_once __DIR__ . '/Helpers.php';
    require_once __DIR__ . '/MenuRenderer.php';
    require_once __DIR__ . '/NotificationMaintenance.php';
    require_once __DIR__ . '/Notifications.php';

    // Make the mysqli instance available to legacy pages as $GLOBALS['conn'].
    $GLOBALS['conn'] = Database::conn();

    // Idle timeout sweep (no-op for guests).
    Auth::enforceIdleTimeout();
}
