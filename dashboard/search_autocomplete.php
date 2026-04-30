<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

if (!isset($_GET['search'])) {
    exit;
}

$search = '%' . trim((string) $_GET['search']) . '%';

$rows = Database::all(
    'SELECT r_no, r_subject
       FROM main
      WHERE r_no LIKE ? OR r_subject LIKE ?
      LIMIT 5',
    'ss',
    [$search, $search]
);

if (empty($rows)) {
    echo '<div class="list-group-item">No results found</div>';
    exit;
}

foreach ($rows as $row) {
    echo '<span style="font-size: 14px;">'
       . '<a href="routeslip_info.php?r_no=' . urlencode($row['r_no']) . '" '
       .    'class="list-group-item list-group-item-action autocomplete-item" '
       .    'data-value="' . e($row['r_no']) . '">'
       .    'Routeslip #' . e($row['r_no']) . ' - ' . e($row['r_subject'])
       . '</a>'
       . '</span>';
}
