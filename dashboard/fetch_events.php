<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

$rows = Database::all(
    'SELECT e.id, e.title, e.start, e.end, t.color
       FROM events e
       LEFT JOIN event_types t ON e.type_id = t.id'
);

json_response($rows);
