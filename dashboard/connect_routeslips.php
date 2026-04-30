<?php
require_once __DIR__ . '/includes/bootstrap.php';

header('Content-Type: application/json');

Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);

$data = json_decode(file_get_contents('php://input'), true);

if (!is_array($data)) {
    json_response(['success' => false, 'message' => 'Invalid JSON body'], 400);
}

// CSRF for JSON requests: token in X-CSRF-Token header or body (must match CSRF_TOKEN_NAME).
$csrfKey = CSRF_TOKEN_NAME;
Auth::csrfVerify($data[$csrfKey] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null));

if (empty($data['current_routeslip']) || empty($data['selected_routeslips']) || !is_array($data['selected_routeslips'])) {
    json_response(['success' => false, 'message' => 'Missing required data'], 400);
}

$current_routeslip   = (string) $data['current_routeslip'];
$selected_routeslips = $data['selected_routeslips'];
$user_id             = (int) Auth::id();
$timestamp           = date('Y-m-d H:i:s');

$conn = Database::conn();

try {
    $conn->begin_transaction();

    $row = Database::first('SELECT r_group_id FROM main WHERE r_no = ?', 's', [$current_routeslip]);
    $group_id = $row['r_group_id'] ?? '';

    if ($group_id === '' || $group_id === null) {
        $group_id = uniqid('GRP_', true);
        Database::execute(
            'UPDATE main SET r_group_id = ? WHERE r_no = ?',
            'ss',
            [$group_id, $current_routeslip]
        );
    }

    foreach ($selected_routeslips as $routeslip) {
        $routeslip = (string) $routeslip;

        Database::execute(
            'UPDATE main SET r_group_id = ? WHERE r_no = ?',
            'ss',
            [$group_id, $routeslip]
        );

        Database::execute(
            'INSERT INTO routeslip_history (routeslip_no, user_id, action, created_at) VALUES (?, ?, ?, ?)',
            'siss',
            [$routeslip, $user_id, "Connected to Routeslip #$current_routeslip", $timestamp]
        );

        Database::execute(
            'INSERT INTO routeslip_history (routeslip_no, user_id, action, created_at) VALUES (?, ?, ?, ?)',
            'siss',
            [$current_routeslip, $user_id, "Connected to Routeslip #$routeslip", $timestamp]
        );
    }

    $conn->commit();
    json_response(['success' => true, 'message' => 'Routeslips connected successfully']);
} catch (\Throwable $e) {
    $conn->rollback();
    error_log('connect_routeslips failed: ' . $e->getMessage());
    json_response(['success' => false, 'message' => 'Error connecting routeslips.'], 500);
}
