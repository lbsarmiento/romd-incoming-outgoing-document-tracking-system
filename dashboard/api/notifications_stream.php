<?php
/**
 * Server-Sent Events stream for live notification delivery.
 *
 * Replaces 30s polling with sub-second push. Each connection lives at most
 * ~60 seconds before the server closes it; the browser's EventSource
 * automatically reconnects (and resumes from `Last-Event-ID`) so worker
 * processes never get pinned indefinitely.
 *
 * Designed to run in front of stock Apache + mod_php on XAMPP. Handles:
 *   - session_write_close()   : releases the user's session lock so other
 *                               tabs / requests don't block.
 *   - explicit buffer / gzip  : ensures every event is flushed immediately.
 *   - X-Accel-Buffering: no   : disables Nginx response buffering when
 *                               the app is later put behind a reverse proxy.
 *   - connection_aborted()    : exits early when the client navigates away.
 *
 * Event types emitted:
 *   - hello         : sent immediately on connect (last_id, ts).
 *   - notification  : a brand-new unread notification (id = SSE id).
 *   - heartbeat     : keepalive every 15s of silence.
 *   - bye           : graceful close when lifetime budget is reached.
 *
 * The endpoint never starts the maintenance window (NotificationMaintenance::run)
 * because it would touch $_SESSION after we already closed the session.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

if (!isset($_SESSION['user_id']) || empty($_SESSION['fullname'])) {
    http_response_code(401);
    header('Content-Type: text/event-stream');
    echo "event: error\n";
    echo "data: " . json_encode(['error' => 'unauthorized']) . "\n\n";
    exit;
}

$user_id        = (int) $_SESSION['user_id'];
$assigned_focal = (string) $_SESSION['fullname'];

// Release the session lock IMMEDIATELY so other tabs of the same user
// aren't blocked for the entire 60s lifetime of this stream.
session_write_close();

/* ------------------------------------------------------------------
 * Stream-friendly headers + buffer plumbing
 * -----------------------------------------------------------------*/

@ini_set('zlib.output_compression', '0');
@ini_set('output_buffering',        'off');
@ini_set('implicit_flush',          '1');

// Ensure every nested output buffer is flushed and turned off.
while (ob_get_level() > 0) {
    @ob_end_flush();
}
ob_implicit_flush(true);

header('Content-Type: text/event-stream; charset=utf-8');
header('Cache-Control: no-cache, no-store, must-revalidate, no-transform');
header('Pragma: no-cache');
header('Expires: 0');
header('X-Accel-Buffering: no');           // Nginx
header('Content-Encoding: identity');      // defeat mod_deflate
header('Connection: keep-alive');

@set_time_limit(0);
ignore_user_abort(false);

/* ------------------------------------------------------------------
 * Helpers
 * -----------------------------------------------------------------*/

function sse_emit(?int $id, string $event, array $data): bool
{
    if ($id !== null) {
        echo "id: {$id}\n";
    }
    if ($event !== '') {
        echo "event: {$event}\n";
    }
    echo 'data: ' . json_encode($data) . "\n\n";
    @flush();
    return !connection_aborted();
}

/* ------------------------------------------------------------------
 * Stream loop
 * -----------------------------------------------------------------*/

$conn = Database::conn();

$lastId = (int) ($_SERVER['HTTP_LAST_EVENT_ID'] ?? $_GET['last_id'] ?? 0);
if ($lastId < 0) {
    $lastId = 0;
}

$startedAt      = microtime(true);
$maxLifetime    = 60.0;   // seconds — browser will reconnect after
$pollInterval   = 1;      // seconds between DB polls
$heartbeatEvery = 15.0;   // seconds of silence before emitting heartbeat
$lastBeat       = $startedAt;

// Cache the in-app whitelist for the lifetime of this stream. Updates to
// preferences are picked up on the next reconnect (every 60s).
$whitelist = NotificationMaintenance::inAppTypeWhitelist($conn, $user_id);

if (!sse_emit(null, 'hello', [
    'ts'      => time(),
    'last_id' => $lastId,
    'maxlife' => $maxLifetime,
])) {
    exit;
}

// If the user has muted every type the SSE has nothing to deliver.
$muteAll = is_array($whitelist) && empty($whitelist);

while (!connection_aborted() && (microtime(true) - $startedAt) < $maxLifetime) {

    if (!$muteAll) {
        // Build query: new unread items since lastId, scoped to user + prefs
        $where  = "assigned_focal = ? AND status = 'unread' AND id > ?";
        $types  = "si";
        $params = [$assigned_focal, $lastId];
        if (is_array($whitelist)) {
            $placeholders = implode(',', array_fill(0, count($whitelist), '?'));
            $where  .= " AND `type` IN ($placeholders)";
            $types  .= str_repeat('s', count($whitelist));
            $params  = array_merge($params, $whitelist);
        }

        $sql  = "SELECT id, message, type, status, created_at, routeslip_id
                   FROM notifications
                  WHERE $where
               ORDER BY id ASC
                  LIMIT 25";

        try {
            $stmt = $conn->prepare($sql);
            if ($stmt) {
                $stmt->bind_param($types, ...$params);
                $stmt->execute();
                $res = $stmt->get_result();
                while ($row = $res->fetch_assoc()) {
                    $payload = NotificationMaintenance::shapeRow($row);
                    if (!sse_emit($payload['id'], 'notification', $payload)) {
                        // client gone
                        break 2;
                    }
                    if ($payload['id'] > $lastId) {
                        $lastId = $payload['id'];
                    }
                    $lastBeat = microtime(true);
                }
            }
        } catch (\Throwable $e) {
            error_log('[notifications_stream] query failed: ' . $e->getMessage());
            // continue the loop — transient errors shouldn't kill the stream
        }
    }

    // Heartbeat: keeps proxies / browsers from idling-out the connection.
    if ((microtime(true) - $lastBeat) >= $heartbeatEvery) {
        if (!sse_emit(null, 'heartbeat', ['ts' => time()])) {
            break;
        }
        $lastBeat = microtime(true);
    }

    sleep($pollInterval);
}

// Graceful close — client EventSource will reconnect immediately.
sse_emit(null, 'bye', ['ts' => time(), 'last_id' => $lastId]);
