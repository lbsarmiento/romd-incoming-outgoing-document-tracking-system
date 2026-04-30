<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

$event_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($event_id <= 0) {
    echo '<p class="text-danger">Error: invalid event id.</p>';
    exit;
}

$event = Database::first(
    "SELECT e.id, e.title, e.start, e.end, e.description, e.routeslip_number,
            GROUP_CONCAT(u.fullname SEPARATOR ', ') AS attendees
       FROM events e
       LEFT JOIN event_attendees ea ON e.id = ea.event_id
       LEFT JOIN users u ON ea.user_id = u.id
      WHERE e.id = ?
      GROUP BY e.id",
    'i',
    [$event_id]
);

if (!$event) {
    echo '<p class="text-danger">Error: No event found.</p>';
    exit;
}

$startDate = !empty($event['start']) ? new DateTime($event['start']) : null;
$endDate   = !empty($event['end'])   ? new DateTime($event['end'])   : null;

echo '<h4>' . e($event['title']) . '</h4><br>';
echo '<p><strong>Start:</strong> '       . ($startDate ? $startDate->format('F j, Y g:i A') : '') . '</p>';
echo '<p><strong>End:</strong> '         . ($endDate   ? $endDate->format('F j, Y g:i A')   : '') . '</p>';
echo '<p><strong>Description:</strong> ' . e($event['description'])      . '</p>';
echo '<p><strong>Routeslip No:</strong> '. e($event['routeslip_number']) . '</p>';
echo '<p><strong>Attendees:</strong> '   . e($event['attendees'])        . '</p>';
