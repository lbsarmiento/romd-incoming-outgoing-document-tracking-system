<?php
require_once __DIR__ . '/includes/bootstrap.php';

require_post();
Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);
Auth::csrfVerify();

$referer = $_SERVER['HTTP_REFERER'] ?? 'routeslip.php';

if (!isset($_POST['r_nos']) || !is_array($_POST['r_nos']) || empty($_POST['r_nos'])) {
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Invalid request: No routeslips selected'];
    redirect($referer);
}

$user_id = (int) Auth::id();
$success = 0;
$failed  = 0;

$conn = Database::conn();

try {
    $conn->begin_transaction();

    foreach ($_POST['r_nos'] as $r_no) {
        $r_no = (string) $r_no;

        Database::execute('UPDATE main SET r_group_id = NULL WHERE r_no = ?', 's', [$r_no]);
        Database::execute(
            'INSERT INTO routeslip_history (user_id, routeslip_no, action, created_at) VALUES (?, ?, ?, ?)',
            'isss',
            [$user_id, $r_no, "Disconnected Routeslip #$r_no from connected group", date('Y-m-d H:i:s')]
        );
        $success++;
    }

    $conn->commit();

    $_SESSION['alert'] = [
        'type'    => 'success',
        'message' => "Successfully disconnected $success routeslip(s)."
            . ($failed > 0 ? " Failed: $failed." : ''),
    ];
} catch (\Throwable $e) {
    $conn->rollback();
    error_log('disconnect_routeslip failed: ' . $e->getMessage());
    $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Error disconnecting routeslips.'];
}

redirect($referer);
