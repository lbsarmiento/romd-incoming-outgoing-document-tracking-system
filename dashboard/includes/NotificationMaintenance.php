<?php
/**
 * NotificationMaintenance
 *
 * Lightweight, lazy maintenance for the `notifications` table:
 *   - Ensures the composite read index exists.
 *   - Migrates the legacy `type` enum to varchar(50).
 *   - Backfills empty `type` values by inferring from message content.
 *   - Purges stale notifications (read > 90 days, anything > 365 days).
 *
 * Designed to run at most once per session per hour, triggered from
 * the notifications API. No cron job required.
 *
 * Tunables overridable via constants in config.php:
 *   NOTIF_PURGE_READ_DAYS    (default 90)
 *   NOTIF_PURGE_MAX_DAYS     (default 365)
 *   NOTIF_MAINT_INTERVAL_SEC (default 3600 = 1 hour)
 */
final class NotificationMaintenance
{
    private const SESSION_KEY = '_notif_maint_last_run';
    private const INDEX_NAME  = 'idx_notif_focal_status_created';

    /** Known notification types used by the application. */
    public const TYPES = [
        'mention',
        'routeslip_assignment',
        'routeslip_update',
        'routeslip_completed',
        'routeslip_endorsed',
        'routeslip_warning',
        'routeslip_due',
        'routeslip_overdue',
        'system',
    ];

    /**
     * Run maintenance if it hasn't run recently in this session.
     * Errors are logged but never bubble up to the caller.
     */
    public static function run(mysqli $conn): void
    {
        $interval = defined('NOTIF_MAINT_INTERVAL_SEC') ? (int) NOTIF_MAINT_INTERVAL_SEC : 3600;
        $last     = (int) ($_SESSION[self::SESSION_KEY] ?? 0);
        if ($last && (time() - $last) < $interval) {
            return;
        }
        $_SESSION[self::SESSION_KEY] = time();

        foreach ([
            'ensureIndex',
            'ensureTypeColumn',
            'backfillTypes',
            'purgeOld',
        ] as $step) {
            try {
                self::{$step}($conn);
            } catch (\Throwable $e) {
                error_log("[NotificationMaintenance] $step failed: " . $e->getMessage());
            }
        }
    }

    /** Allow callers (cron / admin tools) to force a run. */
    public static function forceRun(mysqli $conn): void
    {
        unset($_SESSION[self::SESSION_KEY]);
        self::run($conn);
    }

    /* ------------------------------------------------------------------
     * Steps
     * -----------------------------------------------------------------*/

    private static function ensureIndex(mysqli $conn): void
    {
        $name = self::INDEX_NAME;
        $res  = $conn->query("SHOW INDEX FROM notifications WHERE Key_name = '$name'");
        if ($res && $res->num_rows > 0) {
            $res->free();
            return;
        }
        if ($res) {
            $res->free();
        }
        $conn->query("CREATE INDEX $name ON notifications (assigned_focal, status, created_at)");
    }

    /**
     * The legacy schema declared `type` as enum('new','warning','overdue').
     * Modern code writes 'mention', 'routeslip_assignment', etc. which the
     * enum silently coerces to ''. Widen the column once so values are
     * preserved.
     */
    private static function ensureTypeColumn(mysqli $conn): void
    {
        $stmt = $conn->prepare(
            "SELECT COLUMN_TYPE FROM INFORMATION_SCHEMA.COLUMNS
              WHERE TABLE_SCHEMA = DATABASE()
                AND TABLE_NAME   = 'notifications'
                AND COLUMN_NAME  = 'type'"
        );
        if (!$stmt) {
            return;
        }
        $stmt->execute();
        $row = $stmt->get_result()->fetch_assoc();
        if (!$row) {
            return;
        }
        $colType = strtolower((string) $row['COLUMN_TYPE']);
        if (str_starts_with($colType, 'enum(')) {
            $conn->query(
                "ALTER TABLE notifications
                 MODIFY COLUMN `type` VARCHAR(50) NOT NULL DEFAULT ''"
            );
        }
    }

    /**
     * Older rows (and any future rows accidentally inserted with `type=''`)
     * get a best-effort classification based on the message text. Only
     * touches rows that have no usable type, so it's safe to re-run.
     */
    private static function backfillTypes(mysqli $conn): void
    {
        $rules = [
            // Order matters — first match wins.
            ['routeslip_completed',  ["%marked as completed%", "%has been completed%", "%marked the routeslip as completed%"]],
            ['routeslip_endorsed',   ["%endorsed%"]],
            ['mention',              ["%mentioned you%"]],
            ['routeslip_assignment', ["%has been assigned to you%"]],
            ['routeslip_update',     ["%has been updated%"]],
            ['routeslip_overdue',    ["%overdue%"]],
            ['routeslip_due',        ["%due today%"]],
            ['routeslip_warning',    ["%almost due%"]],
        ];

        foreach ($rules as [$type, $patterns]) {
            $where = [];
            foreach ($patterns as $i => $_p) {
                $where[] = "message LIKE ?";
            }
            $sql = "UPDATE notifications
                       SET `type` = ?
                     WHERE (`type` IS NULL OR `type` = '')
                       AND (" . implode(' OR ', $where) . ")";
            $stmt = $conn->prepare($sql);
            if (!$stmt) {
                continue;
            }
            $types  = 's' . str_repeat('s', count($patterns));
            $params = array_merge([$type], $patterns);
            $stmt->bind_param($types, ...$params);
            $stmt->execute();
        }

        // Final fallback: anything still empty becomes 'routeslip_update'
        // so the UI has a sensible icon to show.
        $conn->query(
            "UPDATE notifications
                SET `type` = 'routeslip_update'
              WHERE `type` IS NULL OR `type` = ''"
        );
    }

    private static function purgeOld(mysqli $conn): void
    {
        $readDays = defined('NOTIF_PURGE_READ_DAYS') ? (int) NOTIF_PURGE_READ_DAYS : 90;
        $maxDays  = defined('NOTIF_PURGE_MAX_DAYS')  ? (int) NOTIF_PURGE_MAX_DAYS  : 365;

        $conn->query(
            "DELETE FROM notifications
              WHERE status = 'read'
                AND created_at < DATE_SUB(NOW(), INTERVAL {$readDays} DAY)
              LIMIT 1000"
        );

        $conn->query(
            "DELETE FROM notifications
              WHERE created_at < DATE_SUB(NOW(), INTERVAL {$maxDays} DAY)
              LIMIT 1000"
        );
    }

    /* ------------------------------------------------------------------
     * Preferences
     * -----------------------------------------------------------------*/

    /** Channels supported on each notification type. */
    public const CHANNELS = ['inapp', 'sound', 'desktop', 'email'];

    /**
     * Default preferences blueprint — in-app/sound/desktop ON by default,
     * email OFF (opt-in to avoid surprising users with unsolicited mail).
     */
    public static function defaultPreferences(): array
    {
        $byType = [];
        foreach (self::TYPES as $t) {
            $byType[$t] = [
                'inapp'   => true,
                'sound'   => true,
                'desktop' => true,
                'email'   => false,
            ];
        }
        return [
            'types'   => $byType,
            'digest'  => ['last_sent' => null, 'last_count' => 0],
            'updated' => null,
        ];
    }

    /**
     * Load preferences for a given user, merged with defaults so missing
     * keys never break callers.
     */
    public static function loadPreferences(mysqli $conn, int $userId): array
    {
        $stmt = $conn->prepare(
            "SELECT preferences FROM notification_preferences WHERE user_id = ?"
        );
        if (!$stmt) {
            return self::defaultPreferences();
        }
        $stmt->bind_param('i', $userId);
        $stmt->execute();
        $raw  = $stmt->get_result()->fetch_assoc()['preferences'] ?? null;
        $prefs = self::defaultPreferences();
        if ($raw) {
            $decoded = json_decode($raw, true);
            if (is_array($decoded)) {
                if (isset($decoded['types']) && is_array($decoded['types'])) {
                    foreach ($decoded['types'] as $type => $cfg) {
                        if (!isset($prefs['types'][$type]) || !is_array($cfg)) {
                            continue;
                        }
                        foreach (self::CHANNELS as $ch) {
                            if (array_key_exists($ch, $cfg)) {
                                $prefs['types'][$type][$ch] = (bool) $cfg[$ch];
                            }
                        }
                    }
                }
                if (!empty($decoded['updated'])) {
                    $prefs['updated'] = $decoded['updated'];
                }
                if (isset($decoded['digest']) && is_array($decoded['digest'])) {
                    $prefs['digest'] = array_merge($prefs['digest'], $decoded['digest']);
                }
            }
        }
        return $prefs;
    }

    /**
     * Persist preferences (UPSERT). Returns true on success.
     */
    public static function savePreferences(mysqli $conn, int $userId, array $prefs): bool
    {
        $clean = self::defaultPreferences();

        // Preserve any existing digest metadata when callers don't supply it.
        $existing = self::loadPreferences($conn, $userId);
        $clean['digest'] = $existing['digest'] ?? $clean['digest'];

        if (isset($prefs['types']) && is_array($prefs['types'])) {
            foreach ($prefs['types'] as $type => $cfg) {
                if (!isset($clean['types'][$type]) || !is_array($cfg)) {
                    continue;
                }
                foreach (self::CHANNELS as $ch) {
                    if (array_key_exists($ch, $cfg)) {
                        $clean['types'][$type][$ch] = (bool) $cfg[$ch];
                    }
                }
            }
        }
        if (isset($prefs['digest']) && is_array($prefs['digest'])) {
            // Allow callers (e.g. the digest cron) to update digest metadata.
            $clean['digest'] = array_merge($clean['digest'], $prefs['digest']);
        }
        $clean['updated'] = date('c');
        $json = json_encode($clean);

        $stmt = $conn->prepare(
            "INSERT INTO notification_preferences (user_id, preferences, created_at, updated_at)
             VALUES (?, ?, NOW(), NOW())
             ON DUPLICATE KEY UPDATE preferences = VALUES(preferences), updated_at = NOW()"
        );
        if (!$stmt) {
            return false;
        }
        $stmt->bind_param('is', $userId, $json);
        return $stmt->execute();
    }

    /* ------------------------------------------------------------------
     * Payload shaping (shared between REST API + SSE stream)
     * -----------------------------------------------------------------*/

    /**
     * Extracts a routeslip number (e.g. "23-104", "04-1041", "ROMD04-009")
     * and a navigation link from a notification message. Used only as a
     * fallback when the row's `routeslip_id` column is empty.
     *
     * Accepted ID shapes:
     *   - "NN-NNN"     e.g. 23-104
     *   - "NN-NNNN"    e.g. 04-1041
     *   - "[A-Z]+NN-NNN[N]"  e.g. ROMD04-009, MEMO12-101
     */
    public static function extractRouteslipLink(string $message): array
    {
        $r_no = null;

        // Anchored on '#' or '(' so we don't accidentally pick up arbitrary
        // hyphenated tokens elsewhere in the sentence.
        $pattern = '/(?:#|\()\s*([A-Z]{0,8}\d{1,4}-\d{2,5})/i';
        if (preg_match($pattern, $message, $m)) {
            $r_no = $m[1];
        } elseif (preg_match('/routeslip\s+([A-Z]{0,8}\d{1,4}-\d{2,5})/i', $message, $m)) {
            $r_no = $m[1];
        }

        if (!$r_no) {
            return [null, null];
        }
        return [$r_no, 'routeslip_info.php?r_no=' . urlencode($r_no)];
    }

    /** Normalises a raw notifications row into the API/SSE wire shape. */
    public static function shapeRow(array $row): array
    {
        $message    = (string) ($row['message'] ?? '');
        $storedRsId = trim((string) ($row['routeslip_id'] ?? ''));

        // Prefer the routeslip_id column populated at INSERT time — it's
        // authoritative and handles every ID shape (numeric, ROMD-prefixed,
        // letters in the future, etc). Fall back to regex extraction only
        // for legacy rows where routeslip_id was never set.
        if ($storedRsId !== '') {
            $r_no = $storedRsId;
            $link = 'routeslip_info.php?r_no=' . urlencode($storedRsId);
        } else {
            [$r_no, $link] = self::extractRouteslipLink($message);
        }

        return [
            'id'           => (int) ($row['id'] ?? 0),
            'message'      => trim(strip_tags($message)),
            'type'         => (string) ($row['type'] ?? ''),
            'status'       => (string) ($row['status'] ?? 'unread'),
            'created_at'   => (string) ($row['created_at'] ?? ''),
            'routeslip_id' => $storedRsId,
            'routeslip_no' => $r_no,
            'link'         => $link,
            'has_html'     => false,
        ];
    }

    /**
     * Returns the list of types the given user wants delivered in-app.
     * Returns null if the user has no preferences (= default = all types).
     */
    public static function inAppTypeWhitelist(mysqli $conn, int $userId): ?array
    {
        $prefs   = self::loadPreferences($conn, $userId);
        $allowed = [];
        foreach ($prefs['types'] as $type => $cfg) {
            if (!empty($cfg['inapp'])) {
                $allowed[] = $type;
            }
        }
        // If user explicitly disabled all, return [] (no delivery).
        // If none disabled (allowed == all types), return null (no filter).
        if (count($allowed) === count(self::TYPES)) {
            return null;
        }
        return $allowed;
    }
}
