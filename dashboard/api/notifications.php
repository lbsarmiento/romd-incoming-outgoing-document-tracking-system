<?php
/**
 * Notifications API endpoint.
 *
 * Phase 2 hardening:
 *   - CSRF token required for every POST action.
 *   - Returns plain-text `message` plus structured `routeslip_no` / `link`
 *     fields. Never embeds HTML in the payload — the client builds the
 *     DOM safely.
 *   - Lazy index + retention maintenance on read paths.
 *
 * Phase 3 UX & power features:
 *   - Type-aware list/count: `?type=...` filter, in-app preferences
 *     respected at both list and unread-count levels.
 *   - `poll` action: returns the latest unread items since `since_id`
 *     so the client can decide per-type whether to chime / desktop-notify.
 *   - `get_preferences` / `save_preferences` actions backed by the
 *     `notification_preferences` table (per-type x per-channel toggles).
 *   - `delete` accepts either a single `id` or an array of `ids` for
 *     batch operations; `mark_read` already supported batches.
 */

require_once __DIR__ . '/../auth/db.php';

if (!isset($_SERVER['HTTP_ACCEPT']) || stripos($_SERVER['HTTP_ACCEPT'], 'application/json') === false) {
    $_SERVER['HTTP_ACCEPT'] = 'application/json';
}

header('Content-Type: application/json');

if (!isset($conn)) {
    http_response_code(500);
    echo json_encode(['error' => 'Database connection not established']);
    exit;
}

if (!isset($_SESSION['user_id'])) {
    http_response_code(401);
    echo json_encode(['error' => 'User not logged in']);
    exit;
}

$user_id        = (int) $_SESSION['user_id'];
$assigned_focal = $_SESSION['fullname'] ?? null;

if (!$assigned_focal) {
    http_response_code(400);
    echo json_encode(['error' => 'User fullname not found in session']);
    exit;
}

$action = $_GET['action'] ?? $_POST['action'] ?? '';

// CSRF guard for state-changing actions.
$writeActions = ['mark_read', 'mark_unread', 'delete', 'mark_all_read', 'save_preferences'];
if (in_array($action, $writeActions, true)) {
    if ($_SERVER['REQUEST_METHOD'] !== 'POST') {
        http_response_code(405);
        echo json_encode(['success' => false, 'error' => 'Method not allowed']);
        exit;
    }
    Auth::csrfVerify();
}

NotificationMaintenance::run($conn);

/* ------------------------------------------------------------------
 * Helpers
 * -----------------------------------------------------------------*/

/**
 * Builds the WHERE clause + bind params for queries scoped to the
 * current user, honouring filter, type, and in-app preference.
 *
 * Returns: [string $where, string $types, array $params]
 */
function buildScope(string $statusFilter, ?string $typeFilter, ?array $whitelist): array
{
    global $assigned_focal;
    $where  = "assigned_focal = ?";
    $types  = "s";
    $params = [$assigned_focal];

    if ($statusFilter === 'unread') {
        $where .= " AND status = 'unread'";
    } elseif ($statusFilter === 'read') {
        $where .= " AND status = 'read'";
    }

    if ($typeFilter !== null && $typeFilter !== '' && $typeFilter !== 'all') {
        $where  .= " AND `type` = ?";
        $types  .= "s";
        $params[] = $typeFilter;
    } elseif (is_array($whitelist)) {
        if (empty($whitelist)) {
            $where .= " AND 1 = 0"; // user muted everything
        } else {
            $placeholders = implode(',', array_fill(0, count($whitelist), '?'));
            $where  .= " AND `type` IN ($placeholders)";
            $types  .= str_repeat('s', count($whitelist));
            $params  = array_merge($params, $whitelist);
        }
    }

    return [$where, $types, $params];
}

/* ------------------------------------------------------------------
 * Read API
 * -----------------------------------------------------------------*/

function getUnreadCount(string $assigned_focal): int
{
    global $conn, $user_id;
    try {
        $whitelist = NotificationMaintenance::inAppTypeWhitelist($conn, $user_id);
        [$where, $types, $params] = buildScope('unread', null, $whitelist);

        $stmt = $conn->prepare("SELECT COUNT(*) AS c FROM notifications WHERE $where");
        if (!$stmt) {
            throw new Exception("Error preparing unread count query: " . $conn->error);
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        return (int) $stmt->get_result()->fetch_assoc()['c'];
    } catch (Exception $e) {
        error_log("Error in getUnreadCount: " . $e->getMessage());
        return 0;
    }
}

function getCountsByType(string $assigned_focal): array
{
    global $conn, $user_id;
    $whitelist = NotificationMaintenance::inAppTypeWhitelist($conn, $user_id);
    [$where, $types, $params] = buildScope('unread', null, $whitelist);

    $sql = "SELECT `type`, COUNT(*) AS c
              FROM notifications
             WHERE $where
             GROUP BY `type`";

    $counts = ['all' => 0];
    foreach (NotificationMaintenance::TYPES as $t) {
        $counts[$t] = 0;
    }
    try {
        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            return $counts;
        }
        $stmt->bind_param($types, ...$params);
        $stmt->execute();
        $res = $stmt->get_result();
        while ($row = $res->fetch_assoc()) {
            $t = (string) $row['type'];
            $n = (int) $row['c'];
            $counts['all'] += $n;
            if (isset($counts[$t])) {
                $counts[$t] = $n;
            }
        }
    } catch (\Throwable $e) {
        error_log("Error in getCountsByType: " . $e->getMessage());
    }
    return $counts;
}

function getNotifications(int $page, int $limit, string $filter, ?string $type): array
{
    global $conn, $assigned_focal, $user_id;

    try {
        $page  = max(1, $page);
        $limit = max(1, min(50, $limit));
        $offset = ($page - 1) * $limit;

        $whitelist = NotificationMaintenance::inAppTypeWhitelist($conn, $user_id);
        [$where, $types, $params] = buildScope($filter, $type, $whitelist);

        $count_stmt = $conn->prepare("SELECT COUNT(*) AS total FROM notifications WHERE $where");
        if (!$count_stmt) {
            throw new Exception("Error preparing count query: " . $conn->error);
        }
        $count_stmt->bind_param($types, ...$params);
        $count_stmt->execute();
        $total = (int) $count_stmt->get_result()->fetch_assoc()['total'];

        $stmt = $conn->prepare(
            "SELECT * FROM notifications
              WHERE $where
              ORDER BY created_at DESC, id DESC
              LIMIT ? OFFSET ?"
        );
        if (!$stmt) {
            throw new Exception("Error preparing notifications query: " . $conn->error);
        }
        $bindTypes  = $types . 'ii';
        $bindParams = array_merge($params, [$limit, $offset]);
        $stmt->bind_param($bindTypes, ...$bindParams);
        $stmt->execute();
        $result = $stmt->get_result();

        $notifications = [];
        while ($row = $result->fetch_assoc()) {
            $notifications[] = NotificationMaintenance::shapeRow($row);
        }

        return [
            'notifications' => $notifications,
            'total'         => $total,
            'pages'         => (int) ceil($total / $limit),
            'unread_count'  => getUnreadCount($assigned_focal),
            'counts'        => getCountsByType($assigned_focal),
        ];
    } catch (Exception $e) {
        error_log("Error in getNotifications: " . $e->getMessage());
        return [
            'notifications' => [],
            'total'         => 0,
            'pages'         => 0,
            'unread_count'  => 0,
            'counts'        => [],
            'error'         => 'Failed to fetch notifications',
        ];
    }
}

/**
 * Returns the unread count plus the new notifications since `since_id`
 * (capped at 25). Used by the polling loop to drive type-aware
 * sound / desktop / toast delivery without exposing PII for older items.
 */
function pollNew(int $sinceId): array
{
    global $conn, $assigned_focal, $user_id;
    try {
        $whitelist = NotificationMaintenance::inAppTypeWhitelist($conn, $user_id);
        [$where, $types, $params] = buildScope('unread', null, $whitelist);

        // Filter to "newer than sinceId"
        $sql = "SELECT * FROM notifications
                 WHERE $where AND id > ?
                 ORDER BY id ASC
                 LIMIT 25";

        $stmt = $conn->prepare($sql);
        if (!$stmt) {
            throw new Exception("Error preparing poll query: " . $conn->error);
        }
        $bindTypes  = $types . 'i';
        $bindParams = array_merge($params, [$sinceId]);
        $stmt->bind_param($bindTypes, ...$bindParams);
        $stmt->execute();
        $res = $stmt->get_result();

        $items = [];
        $maxId = $sinceId;
        while ($row = $res->fetch_assoc()) {
            $items[] = NotificationMaintenance::shapeRow($row);
            if ((int) $row['id'] > $maxId) {
                $maxId = (int) $row['id'];
            }
        }

        return [
            'count'       => getUnreadCount($assigned_focal),
            'new'         => $items,
            'max_id'      => $maxId,
            'counts'      => getCountsByType($assigned_focal),
        ];
    } catch (\Throwable $e) {
        error_log("Error in pollNew: " . $e->getMessage());
        return [
            'count'  => 0,
            'new'    => [],
            'max_id' => $sinceId,
            'counts' => [],
        ];
    }
}

/* ------------------------------------------------------------------
 * Write API
 * -----------------------------------------------------------------*/

function markAsRead(array $ids): bool
{
    return setReadStatus($ids, 'read');
}

function markAsUnread(array $ids): bool
{
    return setReadStatus($ids, 'unread');
}

function setReadStatus(array $ids, string $status): bool
{
    global $conn, $assigned_focal;
    if (empty($ids) || !in_array($status, ['read', 'unread'], true)) {
        return false;
    }
    try {
        $placeholders = str_repeat('?,', count($ids) - 1) . '?';
        $stmt = $conn->prepare(
            "UPDATE notifications SET status = ?
              WHERE id IN ($placeholders) AND assigned_focal = ?"
        );
        if (!$stmt) {
            throw new Exception("Error preparing setReadStatus query: " . $conn->error);
        }
        $types  = 's' . str_repeat('i', count($ids)) . 's';
        $params = array_merge([$status], $ids, [$assigned_focal]);
        $stmt->bind_param($types, ...$params);
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Error in setReadStatus: " . $e->getMessage());
        return false;
    }
}

function deleteNotifications(array $ids): bool
{
    global $conn, $assigned_focal;
    if (empty($ids)) {
        return false;
    }
    try {
        $placeholders = str_repeat('?,', count($ids) - 1) . '?';
        $stmt = $conn->prepare(
            "DELETE FROM notifications
              WHERE id IN ($placeholders) AND assigned_focal = ?"
        );
        if (!$stmt) {
            throw new Exception("Error preparing delete query: " . $conn->error);
        }
        $types  = str_repeat('i', count($ids)) . 's';
        $params = array_merge($ids, [$assigned_focal]);
        $stmt->bind_param($types, ...$params);
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Error in deleteNotifications: " . $e->getMessage());
        return false;
    }
}

function markAllAsRead(string $assigned_focal): bool
{
    global $conn;
    try {
        $stmt = $conn->prepare(
            "UPDATE notifications SET status = 'read'
              WHERE assigned_focal = ? AND status = 'unread'"
        );
        if (!$stmt) {
            throw new Exception("Error preparing mark all as read query: " . $conn->error);
        }
        $stmt->bind_param("s", $assigned_focal);
        return $stmt->execute();
    } catch (Exception $e) {
        error_log("Error in markAllAsRead: " . $e->getMessage());
        return false;
    }
}

/** Parse a list of IDs from `ids` (JSON array) or a single `id`. */
function readIdList(): array
{
    $raw = $_POST['ids'] ?? null;
    if ($raw !== null) {
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (is_array($decoded)) {
            return array_values(array_filter(array_map('intval', $decoded), fn($v) => $v > 0));
        }
    }
    if (isset($_POST['id'])) {
        $id = (int) $_POST['id'];
        return $id > 0 ? [$id] : [];
    }
    return [];
}

/* ------------------------------------------------------------------
 * Dispatch
 * -----------------------------------------------------------------*/

switch ($action) {
    case 'get':
        $page   = isset($_GET['page'])   ? (int) $_GET['page']   : 1;
        $limit  = isset($_GET['limit'])  ? (int) $_GET['limit']  : 10;
        $filter = isset($_GET['filter']) ? (string) $_GET['filter'] : 'unread';
        $type   = isset($_GET['type'])   ? (string) $_GET['type']   : null;
        if (!in_array($filter, ['unread', 'read', 'all'], true)) {
            $filter = 'unread';
        }
        if ($type !== null && $type !== 'all' && !in_array($type, NotificationMaintenance::TYPES, true)) {
            $type = null;
        }
        $response = getNotifications($page, $limit, $filter, $type);
        if (isset($response['error'])) {
            http_response_code(500);
        }
        echo json_encode($response);
        break;

    case 'mark_read':
        $ids = readIdList();
        if (empty($ids)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid IDs provided']);
            break;
        }
        $success = markAsRead($ids);
        if (!$success) {
            http_response_code(500);
        }
        echo json_encode(['success' => $success]);
        break;

    case 'mark_unread':
        $ids = readIdList();
        if (empty($ids)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid IDs provided']);
            break;
        }
        $success = markAsUnread($ids);
        if (!$success) {
            http_response_code(500);
        }
        echo json_encode(['success' => $success]);
        break;

    case 'delete':
        $ids = readIdList();
        if (empty($ids)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid IDs provided']);
            break;
        }
        $success = deleteNotifications($ids);
        if (!$success) {
            http_response_code(500);
        }
        echo json_encode(['success' => $success]);
        break;

    case 'get_unread_count':
        echo json_encode([
            'count'  => getUnreadCount($assigned_focal),
            'counts' => getCountsByType($assigned_focal),
        ]);
        break;

    case 'mark_all_read':
        $success = markAllAsRead($assigned_focal);
        if (!$success) {
            http_response_code(500);
        }
        echo json_encode(['success' => $success]);
        break;

    case 'poll':
        $sinceId = isset($_GET['since_id']) ? (int) $_GET['since_id'] : 0;
        echo json_encode(pollNew($sinceId));
        break;

    case 'get_preferences':
        echo json_encode([
            'success'     => true,
            'preferences' => NotificationMaintenance::loadPreferences($conn, $user_id),
            'types'       => NotificationMaintenance::TYPES,
        ]);
        break;

    case 'save_preferences':
        $raw = $_POST['preferences'] ?? '';
        $decoded = is_string($raw) ? json_decode($raw, true) : (is_array($raw) ? $raw : null);
        if (!is_array($decoded)) {
            http_response_code(400);
            echo json_encode(['success' => false, 'error' => 'Invalid preferences payload']);
            break;
        }
        $success = NotificationMaintenance::savePreferences($conn, $user_id, $decoded);
        if (!$success) {
            http_response_code(500);
        }
        echo json_encode([
            'success'     => $success,
            'preferences' => NotificationMaintenance::loadPreferences($conn, $user_id),
        ]);
        break;

    default:
        http_response_code(400);
        echo json_encode(['error' => 'Invalid action']);
        break;
}
