<?php
/**
 * Tiny mysqli wrapper.
 *
 * - Singleton: one mysqli connection per request.
 * - Prepared-statement helper that accepts a type string + params array,
 *   so callers can't accidentally interpolate user data.
 */

class Database
{
    private static ?mysqli $conn = null;

    public static function conn(): mysqli
    {
        if (self::$conn instanceof mysqli) {
            return self::$conn;
        }

        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        try {
            $conn = new mysqli(DB_HOST, DB_USER, DB_PASS, DB_NAME);
            $conn->set_charset(DB_CHARSET);
            // Match MySQL NOW() / CURRENT_TIMESTAMP to PHP's default timezone (fixes ~8h drift when
            // MariaDB/MySQL default is UTC while APP_TZ is Asia/Manila).
            if (defined('APP_TZ') && APP_TZ !== '') {
                try {
                    $tz  = new \DateTimeZone(APP_TZ);
                    $off = (new \DateTimeImmutable('now', $tz))->format('P'); // e.g. +08:00
                    $conn->query('SET SESSION time_zone = \'' . $conn->real_escape_string($off) . '\'');
                } catch (\Throwable $e) {
                    // If offset cannot be derived, leave server default; writes should still use PHP dates.
                }
            }
        } catch (\Throwable $e) {
            if (APP_DEBUG) {
                die('Database connection failed: ' . $e->getMessage());
            }
            error_log('DB connection failed: ' . $e->getMessage());
            http_response_code(500);
            die('Service temporarily unavailable.');
        }

        self::$conn = $conn;
        return self::$conn;
    }

    /**
     * Run a prepared statement and return the mysqli_stmt.
     *
     * @param string $sql    SQL with ? placeholders
     * @param string $types  bind_param type string, e.g. "si", "" for no params
     * @param array  $params Values for placeholders
     */
    public static function run(string $sql, string $types = '', array $params = []): mysqli_stmt
    {
        $conn = self::conn();
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new RuntimeException('Failed to prepare statement: ' . $conn->error);
        }
        if ($types !== '' && count($params) > 0) {
            $stmt->bind_param($types, ...$params);
        }
        $stmt->execute();
        return $stmt;
    }

    /** Fetch a single row as assoc array, or null. */
    public static function first(string $sql, string $types = '', array $params = []): ?array
    {
        $stmt = self::run($sql, $types, $params);
        $res  = $stmt->get_result();
        $row  = $res ? $res->fetch_assoc() : null;
        $stmt->close();
        return $row ?: null;
    }

    /** Fetch all rows as assoc array. */
    public static function all(string $sql, string $types = '', array $params = []): array
    {
        $stmt = self::run($sql, $types, $params);
        $res  = $stmt->get_result();
        $rows = $res ? $res->fetch_all(MYSQLI_ASSOC) : [];
        $stmt->close();
        return $rows;
    }

    /** Execute and return affected rows. */
    public static function execute(string $sql, string $types = '', array $params = []): int
    {
        $stmt     = self::run($sql, $types, $params);
        $affected = $stmt->affected_rows;
        $stmt->close();
        return $affected;
    }

    /** Last inserted ID for current connection. */
    public static function lastId(): int
    {
        return (int) self::conn()->insert_id;
    }
}
