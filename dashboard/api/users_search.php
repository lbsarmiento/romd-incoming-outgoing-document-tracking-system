<?php
/**
 * Lightweight user typeahead endpoint used by the @-mention autocomplete
 * in the routeslip remarks textarea.
 *
 * GET  ?q=<query>  - case-insensitive prefix/contains match against
 *                    users.fullname; returns up to 8 rows.
 *
 * Response: { success: true, users: [{ id, fullname, position }, ...] }
 *
 * Auth: requires a logged-in session. The endpoint never returns
 * passwords or emails.
 */

require_once __DIR__ . '/../includes/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['success' => false, 'error' => 'Unauthorized']);
    exit;
}

$q = trim((string) ($_GET['q'] ?? ''));
if ($q === '' || strlen($q) > 50) {
    echo json_encode(['success' => true, 'users' => []]);
    exit;
}

$conn = Database::conn();

// Prefer prefix matches (ranked first), fall back to substring matches.
$like = '%' . $q . '%';
$pref = $q . '%';

$sql = "SELECT id, fullname, position
          FROM users
         WHERE fullname LIKE ?
      ORDER BY (fullname LIKE ?) DESC, fullname ASC
         LIMIT 8";

$stmt = $conn->prepare($sql);
if (!$stmt) {
    echo json_encode(['success' => false, 'error' => 'Database error']);
    exit;
}
$stmt->bind_param('ss', $like, $pref);
$stmt->execute();
$res = $stmt->get_result();

$users = [];
while ($row = $res->fetch_assoc()) {
    $users[] = [
        'id'       => (int) $row['id'],
        'fullname' => (string) $row['fullname'],
        'position' => (string) $row['position'],
    ];
}

echo json_encode(['success' => true, 'users' => $users]);
