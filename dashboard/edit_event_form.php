<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

$event_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;

if ($event_id <= 0) {
    echo '<p class="text-danger">No event ID provided!</p>';
    exit;
}

$event = Database::first(
    'SELECT e.id, e.title, e.start, e.end, e.routeslip_number, e.description,
            GROUP_CONCAT(u.id) AS attendee_ids
       FROM events e
       LEFT JOIN event_attendees ea ON e.id = ea.event_id
       LEFT JOIN users u ON ea.user_id = u.id
      WHERE e.id = ?
      GROUP BY e.id',
    'i',
    [$event_id]
);

if (!$event) {
    echo '<p class="text-danger">Event not found!</p>';
    exit;
}

$attendee_ids = !empty($event['attendee_ids']) ? explode(',', $event['attendee_ids']) : [];
$users = Database::all('SELECT id, fullname FROM users ORDER BY fullname ASC');
?>
<form id="editEventForm">
    <?= Auth::csrfField() ?>
    <input type="hidden" name="id" value="<?= e($event['id']) ?>">

    <div class="mb-3">
        <label for="editEventTitle" class="form-label">Title</label>
        <input type="text" class="form-control" id="editEventTitle" name="title"
               value="<?= e($event['title']) ?>" required>
    </div>

    <div class="mb-3">
        <label for="editStartDate" class="form-label">Start Date</label>
        <input type="datetime-local" class="form-control" id="editStartDate" name="start"
               value="<?= $event['start'] ? date('Y-m-d\TH:i', strtotime($event['start'])) : '' ?>" required>
    </div>

    <div class="mb-3">
        <label for="editEndDate" class="form-label">End Date</label>
        <input type="datetime-local" class="form-control" id="editEndDate" name="end"
               value="<?= $event['end'] ? date('Y-m-d\TH:i', strtotime($event['end'])) : '' ?>">
    </div>

    <div class="mb-3">
        <label for="editRouteslipNo" class="form-label">Routeslip No</label>
        <input type="text" class="form-control" id="editRouteslipNo" name="routeslip_no"
               value="<?= e($event['routeslip_number']) ?>">
    </div>

    <div class="mb-3">
        <label for="editLocation" class="form-label">Location</label>
        <textarea class="form-control" id="editLocation" name="location"><?= e($event['description']) ?></textarea>
    </div>

    <div class="mb-3">
        <label for="editNotes" class="form-label">Notes</label>
        <select class="form-control" id="editNotes" name="editNotes">
            <option value=""></option>
            <option value="Attended">Attended</option>
            <option value="Unattended">Unattended</option>
            <option value="Cancelled">Cancelled</option>
            <option value="Postponed">Postponed</option>
        </select>
    </div>

    <div class="mb-3">
        <label for="editRemarks" class="form-label">Remarks</label>
        <textarea class="form-control" id="editRemarks" name="remarks" placeholder="If Postponed/Reschedule"></textarea>
    </div>

    <div class="mb-3">
        <label class="form-label">Attendees</label>
        <div class="row">
            <?php if (empty($users)): ?>
                <p class="text-danger">No users found.</p>
            <?php else: ?>
                <?php foreach ($users as $user): ?>
                    <?php $checked = in_array((string) $user['id'], $attendee_ids, true) ? 'checked' : ''; ?>
                    <div class="col-md-4">
                        <div class="form-check">
                            <input class="form-check-input" type="checkbox"
                                   name="attendees[]" value="<?= (int) $user['id'] ?>"
                                   id="user_<?= (int) $user['id'] ?>" <?= $checked ?>>
                            <label class="form-check-label" for="user_<?= (int) $user['id'] ?>">
                                <?= e($user['fullname']) ?>
                            </label>
                        </div>
                    </div>
                <?php endforeach; ?>
            <?php endif; ?>
        </div>
    </div>
</form>
