<?php
/**
 * Daily routeslip aging notifier.
 *
 * Walks every routeslip and emits warning / due / overdue notifications
 * for each focal currently assigned to it, based on how many days have
 * elapsed since the original entry was logged in routeslip_history.
 *
 * Designed to be run from a Windows Task Scheduler / cron job once per day:
 *   php c:\xampp\htdocs\docs\dashboard\daily_notifications.php
 *
 * Idempotency comes from Notifications::send() — its 60-second dedupe
 * combined with our own "did we already emit a same-day overdue?" check
 * means re-running this script during the same day is a no-op.
 */

require_once __DIR__ . '/includes/bootstrap.php';

if (PHP_SAPI !== 'cli') {
    Auth::requireLogin();
}

$conn = Database::conn();
$today = (new DateTime())->format('Y-m-d');

$query = "
    SELECT
        m.r_no            AS routeslip_no,
        m.r_assigned_to   AS assigned_focals,
        MIN(rh.created_at) AS created_date
    FROM main m
    JOIN routeslip_history rh ON m.r_no = rh.routeslip_no
    WHERE rh.action LIKE '%added%'
    GROUP BY m.r_no, m.r_assigned_to";

$result = $conn->query($query);
if (!$result) {
    fwrite(STDERR, "Query failed: " . $conn->error . PHP_EOL);
    exit(1);
}

$nowDt   = new DateTime();
$totalEmits = 0;

while ($row = $result->fetch_assoc()) {
    $r_no    = (string) $row['routeslip_no'];
    $focals  = (string) $row['assigned_focals'];
    $created = $row['created_date'] ? new DateTime($row['created_date']) : null;
    if (!$created || $focals === '') {
        continue;
    }

    $days_elapsed = (int) $nowDt->diff($created)->days;

    if ($days_elapsed === 2) {
        $message = "Warning: routeslip #$r_no is almost due.";
        $type    = 'routeslip_warning';
    } elseif ($days_elapsed === 3) {
        $message = "Routeslip #$r_no is due today.";
        $type    = 'routeslip_due';
    } elseif ($days_elapsed > 3) {
        $message = "Routeslip #$r_no is " . ($days_elapsed - 3) . " day(s) overdue.";
        $type    = 'routeslip_overdue';
    } else {
        continue;
    }

    // Same-day idempotency guard: per focal, skip if we already emitted
    // *any* notification of this type for this routeslip today.
    $check = $conn->prepare(
        "SELECT id FROM notifications
          WHERE assigned_focal = ?
            AND routeslip_id   = ?
            AND `type`         = ?
            AND DATE(created_at) = ?
          LIMIT 1"
    );
    if (!$check) {
        continue;
    }

    foreach (array_filter(array_map('trim', explode(',', $focals))) as $focal) {
        $check->bind_param('ssss', $focal, $r_no, $type, $today);
        $check->execute();
        if ($check->get_result()->fetch_row()) {
            continue;
        }
        $totalEmits += Notifications::send(
            $focal,
            $type,
            $message,
            $r_no,
            null            // system-generated, no human sender
        );
    }
    $check->close();
}

if (PHP_SAPI === 'cli') {
    echo "[daily_notifications] emitted $totalEmits notification(s).\n";
}
