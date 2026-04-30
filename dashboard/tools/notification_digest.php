<?php
/**
 * Notification email digest (daily by default).
 *
 * Iterates every user whose preferences enable the email channel and sends
 * a summary of their unread notifications received in the digest window.
 *
 * Designed to run from a Windows Task Scheduler / cron job. To dry-run
 * without sending mail use --dry-run; to override the window use --hours=24.
 *
 * Usage:
 *   php c:\xampp\htdocs\docs\dashboard\tools\notification_digest.php
 *   php c:\xampp\htdocs\docs\dashboard\tools\notification_digest.php --hours=168 --dry-run
 *
 * Idempotency:
 *   The script writes its last successful per-user run timestamp into the
 *   notification_preferences.preferences JSON under `digest.last_sent`. If
 *   a user was emailed within the past `min_interval_hours`, they are
 *   skipped on this run (default 20h to allow daily cadence with drift).
 *
 * Email channel preference:
 *   In notification_preferences.preferences['types'][<type>]['email'] = true
 *   means "include this type in the digest". If no type has email=true the
 *   user is skipped. (The Phase 3 default has email omitted; users opt-in.)
 */

if (PHP_SAPI !== 'cli') {
    http_response_code(403);
    exit("This script is CLI-only.\n");
}

require_once __DIR__ . '/../includes/bootstrap.php';

$opts = getopt('', ['hours::', 'dry-run', 'min-interval::', 'force', 'user::']);
$windowHours = isset($opts['hours']) ? max(1, (int) $opts['hours']) : 24;
$minInterval = isset($opts['min-interval']) ? max(0, (int) $opts['min-interval']) : 20;
$dryRun      = array_key_exists('dry-run', $opts);
$force       = array_key_exists('force', $opts);
$onlyUserId  = isset($opts['user']) ? (int) $opts['user'] : 0;

$conn = Database::conn();

echo "[digest] window=$windowHours h, min-interval=$minInterval h"
    . ($dryRun ? ' (dry-run)' : '')
    . ($force ? ' (force)' : '')
    . ($onlyUserId ? " user=$onlyUserId" : '')
    . PHP_EOL;

$userSql = "SELECT id, email, fullname FROM users";
if ($onlyUserId) $userSql .= " WHERE id = " . $onlyUserId;
$users = $conn->query($userSql);
if (!$users) {
    fwrite(STDERR, "user query failed: " . $conn->error . "\n");
    exit(1);
}

$sentCount = 0;
$skipped   = 0;

while ($u = $users->fetch_assoc()) {
    $userId   = (int) $u['id'];
    $email    = trim((string) $u['email']);
    $fullname = trim((string) $u['fullname']);
    if ($email === '' || $fullname === '') { $skipped++; continue; }

    $prefs = NotificationMaintenance::loadPreferences($conn, $userId);

    // Build list of types this user wants in their email digest.
    $emailTypes = [];
    foreach ($prefs['types'] ?? [] as $t => $cfg) {
        if (!empty($cfg['email'])) $emailTypes[] = $t;
    }
    if (!$emailTypes) { $skipped++; continue; }

    // Honor min-interval unless --force.
    $lastSent = $prefs['digest']['last_sent'] ?? null;
    if (!$force && $lastSent) {
        $hoursSince = (time() - strtotime($lastSent)) / 3600;
        if ($hoursSince < $minInterval) {
            echo "  - $fullname <$email>: skipped (sent {$hoursSince}h ago)\n";
            $skipped++;
            continue;
        }
    }

    // Pull this user's matching notifications in the window.
    $placeholders = implode(',', array_fill(0, count($emailTypes), '?'));
    $sql = "SELECT id, message, type, status, created_at, routeslip_id
              FROM notifications
             WHERE assigned_focal = ?
               AND status         = 'unread'
               AND `type` IN ($placeholders)
               AND created_at >= (NOW() - INTERVAL ? HOUR)
          ORDER BY created_at DESC
             LIMIT 200";
    $stmt = $conn->prepare($sql);
    if (!$stmt) continue;
    $bindTypes = 's' . str_repeat('s', count($emailTypes)) . 'i';
    $bindArgs  = array_merge([$fullname], $emailTypes, [$windowHours]);
    $stmt->bind_param($bindTypes, ...$bindArgs);
    $stmt->execute();
    $rows = $stmt->get_result()->fetch_all(MYSQLI_ASSOC);

    if (!$rows) {
        echo "  - $fullname <$email>: no items in window\n";
        $skipped++;
        continue;
    }

    $subject = "ROMD-DMS: " . count($rows) . " new notification" . (count($rows) === 1 ? '' : 's');
    $body    = renderDigestHtml($fullname, $rows, $windowHours);

    if ($dryRun) {
        echo "  + $fullname <$email>: WOULD SEND " . count($rows) . " items\n";
        $sentCount++;
        continue;
    }

    $headers = [
        'MIME-Version: 1.0',
        'Content-Type: text/html; charset=UTF-8',
        'From: ROMD-DMS <noreply@romd-dms.local>',
        'X-Mailer: ROMD-DMS-Digest',
    ];

    $ok = @mail($email, $subject, $body, implode("\r\n", $headers));
    if ($ok) {
        $sentCount++;
        echo "  + $fullname <$email>: sent " . count($rows) . " items\n";

        $prefs['digest'] = ['last_sent' => date('c'), 'last_count' => count($rows)];
        NotificationMaintenance::savePreferences($conn, $userId, $prefs);
    } else {
        echo "  ! $fullname <$email>: mail() failed\n";
    }
}

echo "[digest] done. sent=$sentCount, skipped=$skipped\n";

/* ------------------------------------------------------------------ */

function renderDigestHtml(string $name, array $rows, int $windowHours): string
{
    $byType = [];
    foreach ($rows as $r) {
        $t = $r['type'] ?: 'system';
        $byType[$t][] = $r;
    }

    $h = '<!doctype html><html><body style="font-family:Segoe UI,Arial,sans-serif;color:#1f2937;background:#f9fafb;padding:24px">';
    $h .= '<div style="max-width:560px;margin:0 auto;background:#fff;border:1px solid #e5e7eb;border-radius:8px;padding:24px">';
    $h .= '<h2 style="margin:0 0 4px;color:#111827">Hello, ' . htmlspecialchars($name) . '</h2>';
    $h .= '<p style="margin:0 0 16px;color:#6b7280">Here is your activity summary for the last '
        . $windowHours . ' hour' . ($windowHours === 1 ? '' : 's') . '.</p>';

    foreach ($byType as $type => $items) {
        $h .= '<h3 style="margin:18px 0 6px;font-size:14px;color:#374151;border-bottom:1px solid #e5e7eb;padding-bottom:4px">'
            . htmlspecialchars(humanizeType($type)) . ' (' . count($items) . ')</h3>';
        $h .= '<ul style="margin:0;padding-left:18px">';
        foreach ($items as $r) {
            $when = htmlspecialchars(date('M j, g:i A', strtotime($r['created_at'])));
            $msg  = htmlspecialchars((string) $r['message']);
            $h   .= '<li style="margin:6px 0;font-size:13px;line-height:1.5">'
                  . $msg . ' <span style="color:#9ca3af">— ' . $when . '</span></li>';
        }
        $h .= '</ul>';
    }

    $h .= '<p style="margin:24px 0 0;font-size:12px;color:#9ca3af">'
        . 'You can change your digest preferences inside the notification panel of ROMD-DMS.</p>';
    $h .= '</div></body></html>';
    return $h;
}

function humanizeType(string $type): string
{
    $map = [
        'mention'              => 'Mentions',
        'routeslip_assignment' => 'New Assignments',
        'routeslip_update'     => 'Routeslip Updates',
        'routeslip_completed'  => 'Completed Routeslips',
        'routeslip_endorsed'   => 'Endorsed Routeslips',
        'routeslip_warning'    => 'Approaching Deadlines',
        'routeslip_due'        => 'Due Today',
        'routeslip_overdue'    => 'Overdue',
        'system'               => 'System',
    ];
    return $map[$type] ?? ucwords(str_replace('_', ' ', $type));
}
