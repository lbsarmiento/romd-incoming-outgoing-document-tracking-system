<?php
/**
 * Notifications — centralized creation helper.
 *
 * Replaces ad-hoc INSERTs scattered across the codebase. Every emit goes
 * through Notifications::send() so we get:
 *   - Type validation against the canonical TYPES whitelist.
 *   - Self-notify guard (won't send "X mentioned you" to X).
 *   - 60-second dedupe (no identical notification fired twice in a row,
 *     e.g. when an action is double-submitted).
 *   - Consistent timestamp + status defaults.
 *   - Auto-fan-out across comma-separated focal lists.
 *   - Audit logging via error_log() when something is rejected.
 *
 * The helper uses prepared statements via the existing mysqli connection
 * so it's safe to call from any HTTP entrypoint.
 */

final class Notifications
{
    /** Dedupe window in seconds — collapses near-duplicate emits. */
    private const DEDUPE_WINDOW = 60;

    /**
     * Send a notification to one or more focals.
     *
     * @param string|array $focals    Single fullname OR comma-separated list OR array.
     * @param string       $type      One of NotificationMaintenance::TYPES.
     * @param string       $message   Plain text. HTML will be stripped before storage.
     * @param string|null  $routeslip Optional routeslip number for context.
     * @param string|null  $sender    Fullname of who triggered the notification
     *                                (used to skip self-notifies). Defaults to
     *                                the current $_SESSION['fullname'].
     * @return int  Number of notifications successfully created.
     */
    public static function send(
        $focals,
        string $type,
        string $message,
        ?string $routeslip = null,
        ?string $sender = null
    ): int {
        if (!in_array($type, NotificationMaintenance::TYPES, true)) {
            error_log("[Notifications] Rejected unknown type: '$type'");
            return 0;
        }

        $message = trim(strip_tags($message));
        if ($message === '') {
            return 0;
        }

        $sender = $sender ?? (string) ($_SESSION['fullname'] ?? '');

        $list = self::normalizeFocals($focals);
        if (!$list) {
            return 0;
        }

        $conn = Database::conn();

        $sent = 0;
        $now  = date('Y-m-d H:i:s');

        foreach ($list as $focal) {
            // Self-notify guard.
            if ($sender !== '' && strcasecmp($focal, $sender) === 0) {
                continue;
            }

            // Dedupe: skip if an identical notification was sent within the window.
            if (self::isRecentDuplicate($conn, $focal, $type, $message, $routeslip)) {
                continue;
            }

            $stmt = $conn->prepare(
                "INSERT INTO notifications
                    (assigned_focal, routeslip_id, message, type, status, created_at)
                 VALUES (?, ?, ?, ?, 'unread', ?)"
            );
            if (!$stmt) {
                error_log('[Notifications] prepare failed: ' . $conn->error);
                continue;
            }
            $rs = $routeslip ?? '';
            $stmt->bind_param('sssss', $focal, $rs, $message, $type, $now);
            if ($stmt->execute()) {
                $sent++;
            } else {
                error_log('[Notifications] execute failed: ' . $stmt->error);
            }
            $stmt->close();
        }

        return $sent;
    }

    /**
     * Convenience for system-wide announcements (admin → all users).
     * Pass an array of fullnames; type is forced to 'system'.
     */
    public static function broadcast(array $focals, string $message, ?string $sender = null): int
    {
        return self::send($focals, 'system', $message, null, $sender);
    }

    /* ---------------------------------------------------------------- */

    /**
     * Accepts a string ("A, B, C"), an array of strings, or a single name
     * and returns a clean unique list of focals. Values are trimmed; empty
     * strings are dropped.
     */
    private static function normalizeFocals($focals): array
    {
        if (is_array($focals)) {
            $list = $focals;
        } elseif (is_string($focals)) {
            // Split on commas to support legacy comma-joined focal columns.
            $list = explode(',', $focals);
        } else {
            return [];
        }

        $clean = [];
        foreach ($list as $f) {
            if (!is_string($f)) continue;
            $f = trim($f);
            if ($f === '') continue;
            $clean[$f] = true; // de-duplicate by key
        }
        return array_keys($clean);
    }

    private static function isRecentDuplicate(
        \mysqli $conn,
        string $focal,
        string $type,
        string $message,
        ?string $routeslip
    ): bool {
        $sql = "SELECT id
                  FROM notifications
                 WHERE assigned_focal = ?
                   AND `type`         = ?
                   AND message        = ?
                   AND " . (
                       $routeslip === null || $routeslip === ''
                           ? "(routeslip_id IS NULL OR routeslip_id = '')"
                           : "routeslip_id = ?"
                   ) . "
                   AND created_at >= (NOW() - INTERVAL " . (int) self::DEDUPE_WINDOW . " SECOND)
                 LIMIT 1";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return false; // fail-open: still create the notification
        }
        if ($routeslip === null || $routeslip === '') {
            $stmt->bind_param('sss', $focal, $type, $message);
        } else {
            $stmt->bind_param('ssss', $focal, $type, $message, $routeslip);
        }
        $stmt->execute();
        $exists = (bool) $stmt->get_result()->fetch_row();
        $stmt->close();
        return $exists;
    }
}
