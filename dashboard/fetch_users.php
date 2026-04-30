<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

// Returns a block of checkbox HTML for the event form.
$users = Database::all('SELECT id, fullname FROM users ORDER BY fullname ASC');

$out = '';
foreach ($users as $row) {
    $out .= '<div class="col-md-4">'
          .   '<div class="form-check">'
          .     '<input class="form-check-input" type="checkbox" name="attendees[]" '
          .          'value="' . (int) $row['id'] . '" id="user_' . (int) $row['id'] . '">'
          .     '<label class="form-check-label" for="user_' . (int) $row['id'] . '">'
          .       e($row['fullname'])
          .     '</label>'
          .   '</div>'
          . '</div>';
}

echo $out;
