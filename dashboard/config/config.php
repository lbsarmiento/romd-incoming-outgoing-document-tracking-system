<?php
/**
 * Application configuration.
 *
 * Values are loaded from a .env file when present, otherwise sensible defaults
 * are used. All code should read configuration through the constants defined
 * here rather than hardcoding values.
 */

if (!defined('ROMD_CONFIG_LOADED')) {
    define('ROMD_CONFIG_LOADED', true);

    // PHP 8+ provides these; shared hosts sometimes default to 7.4 until you change hPanel.
    if (!function_exists('str_starts_with')) {
        function str_starts_with($haystack, $needle)
        {
            return $needle === '' || strncmp($haystack, $needle, strlen($needle)) === 0;
        }
    }
    if (!function_exists('str_ends_with')) {
        function str_ends_with($haystack, $needle)
        {
            if ($needle === '') {
                return true;
            }
            $len = strlen($needle);

            return $len <= strlen($haystack) && substr_compare($haystack, $needle, -$len, $len) === 0;
        }
    }

    /**
     * Very small .env parser. Kept dependency-free on purpose.
     * Parses KEY=VALUE lines, ignores # comments and blank lines.
     * Values may optionally be wrapped in single or double quotes.
     */
    if (!function_exists('romd_load_env')) {
        function romd_load_env(string $path): void
        {
            if (!is_file($path) || !is_readable($path)) {
                return;
            }
            $lines = file($path, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES);
            foreach ($lines as $line) {
                $line = trim($line);
                if ($line === '' || strpos($line, '#') === 0) {
                    continue;
                }
                if (strpos($line, '=') === false) {
                    continue;
                }
                [$key, $value] = explode('=', $line, 2);
                $key = trim($key);
                $value = trim($value);
                if ((str_starts_with($value, '"') && str_ends_with($value, '"'))
                    || (str_starts_with($value, "'") && str_ends_with($value, "'"))
                ) {
                    $value = substr($value, 1, -1);
                }
                if ($key !== '' && getenv($key) === false) {
                    putenv("$key=$value");
                    $_ENV[$key] = $value;
                }
            }
        }
    }

    romd_load_env(__DIR__ . '/../.env');
    romd_load_env(__DIR__ . '/../../.env');

    if (!function_exists('env')) {
        function env(string $key, $default = null)
        {
            $value = getenv($key);
            if ($value === false) {
                return $default;
            }
            if ($value === 'true')  return true;
            if ($value === 'false') return false;
            if ($value === 'null')  return null;
            return $value;
        }
    }

    // Database
    define('DB_HOST', env('DB_HOST', 'localhost'));
    define('DB_NAME', env('DB_NAME', 'documents'));
    define('DB_USER', env('DB_USER', 'root'));
    define('DB_PASS', env('DB_PASS', ''));
    define('DB_CHARSET', env('DB_CHARSET', 'utf8mb4'));

    // Application
    define('APP_ENV',   env('APP_ENV', 'production'));
    define('APP_DEBUG', (bool) env('APP_DEBUG', false));
    define('APP_TZ',    env('APP_TZ', 'Asia/Manila'));
    define('APP_NAME',  env('APP_NAME', 'ROMD Document Portal'));

    // Session / security
    define('SESSION_NAME',           env('SESSION_NAME', 'ROMDSESSID'));
    define('SESSION_IDLE_TIMEOUT',   (int) env('SESSION_IDLE_TIMEOUT', 1800));   // 30 min
    define('LOGIN_MAX_ATTEMPTS',     (int) env('LOGIN_MAX_ATTEMPTS', 5));
    define('LOGIN_LOCKOUT_SECONDS',  (int) env('LOGIN_LOCKOUT_SECONDS', 900));   // 15 min
    define('CSRF_TOKEN_NAME',        '_csrf');

    // Uploads
    define('UPLOAD_MAX_BYTES',  (int) env('UPLOAD_MAX_BYTES', 2 * 1024 * 1024));

    // Role constants — canonical integer IDs used across the app.
    if (!defined('ROLE_USER'))       define('ROLE_USER',       0);
    if (!defined('ROLE_ADMIN'))      define('ROLE_ADMIN',      1);
    if (!defined('ROLE_SUPERVISOR')) define('ROLE_SUPERVISOR', 2);
    if (!defined('ROLE_SUPERADMIN')) define('ROLE_SUPERADMIN', 3);

    /**
     * Routeslip `main.r_status` value for the “endorsed to chief” queue.
     * Use the short label only (no person name). For legacy DB rows that still
     * store a longer string, use R_STATUS_ENDORSED_TO_CHIEF_LIKE in SQL (LIKE).
     */
    if (!defined('R_STATUS_ENDORSED_TO_CHIEF')) {
        define('R_STATUS_ENDORSED_TO_CHIEF', env('R_STATUS_ENDORSED_TO_CHIEF', 'Endorsed to Chief'));
    }
    if (!defined('R_STATUS_ENDORSED_TO_CHIEF_LIKE')) {
        define('R_STATUS_ENDORSED_TO_CHIEF_LIKE', R_STATUS_ENDORSED_TO_CHIEF . '%');
    }

    /** Small stamp on generated PDF (replaces a hardcoded surname). */
    if (!defined('ROMD_ROUTESLIP_PDF_CHIEF_STAMP')) {
        define('ROMD_ROUTESLIP_PDF_CHIEF_STAMP', env('ROMD_ROUTESLIP_PDF_CHIEF_STAMP', 'Chief'));
    }
}
