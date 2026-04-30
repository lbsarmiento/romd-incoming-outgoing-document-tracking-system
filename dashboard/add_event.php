<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_post();
Auth::requireLogin();
Auth::csrfVerify();
header('Content-Type: application/json');

$title        = trim((string) ($_POST['title']        ?? ''));
$start_date   = trim((string) ($_POST['start_date']   ?? ''));
$end_date     = trim((string) ($_POST['end_date']     ?? ''));
$routeslip_no = trim((string) ($_POST['routeslip_no'] ?? ''));
$location     = trim((string) ($_POST['location']     ?? ''));
$attendees    = $_POST['attendees'] ?? [];

if ($title === '' || $start_date === '' || $end_date === '') {
    json_response(['success' => false, 'message' => 'Title, start and end are required.'], 400);
}

$description = 'Location: ' . $location;

$conn = Database::conn();

try {
    $conn->begin_transaction();

    Database::execute(
        'INSERT INTO events (title, start, end, routeslip_number, description) VALUES (?, ?, ?, ?, ?)',
        'sssss',
        [$title, $start_date, $end_date, $routeslip_no, $description]
    );

    $event_id = Database::lastId();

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
    json_response(['success' => true, 'event_id' => $event_id]);
} catch (\Throwable $e) {
    $conn->rollback();
    error_log('add_event failed: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Failed to create event.'], 500);
}
