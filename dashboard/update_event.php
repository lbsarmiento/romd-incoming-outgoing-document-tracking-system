<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_post();
Auth::requireLogin();
Auth::csrfVerify();
header('Content-Type: application/json');

$required = ['id', 'title', 'start', 'end', 'routeslip_no', 'location'];
foreach ($required as $k) {
    if (!isset($_POST[$k])) {
        json_response(['status' => 'error', 'message' => 'Incomplete data provided.'], 400);
    }
}

$event_id     = (int) $_POST['id'];
$title        = trim((string) $_POST['title']);
$start        = trim((string) $_POST['start']);
$end          = trim((string) $_POST['end']);
$routeslip_no = trim((string) $_POST['routeslip_no']);
$location     = trim((string) $_POST['location']);
$attendees    = $_POST['attendees'] ?? [];

if ($event_id <= 0) {
    json_response(['status' => 'error', 'message' => 'Invalid event id.'], 400);
}

$conn = Database::conn();

try {
    $conn->begin_transaction();

    Database::execute(
        'UPDATE events SET title = ?, start = ?, end = ?, routeslip_number = ?, description = ? WHERE id = ?',
        'sssssi',
        [$title, $start, $end, $routeslip_no, $location, $event_id]
    );

    Database::execute('DELETE FROM event_attendees WHERE event_id = ?', 'i', [$event_id]);

    if (is_array($attendees)) {
        foreach ($attendees as $uid) {
            $uid = (int) $uid;
            if ($uid > 0) {
                Database::execute(
                    'INSERT INTO event_attendees (event_id, user_id) VALUES (?, ?)',
                    'ii',
                    [$event_id, $uid]
                );
            }
        }
    }

    $conn->commit();
    json_response(['status' => 'success', 'message' => 'Event updated successfully!']);
} catch (\Throwable $e) {
    $conn->rollback();
    error_log('update_event failed: ' . $e->getMessage());
    json_response(['status' => 'error', 'message' => 'Failed to update event.'], 500);
}
