<?php
/**
 * Notification health & admin tools (SuperAdmin only).
 *
 * Provides:
 *   - Live counters (total, unread, oldest unread, by type, top recipients)
 *   - Manual broadcast: send a system notification to one or all users
 *   - Manual maintenance: force the lazy index/backfill/purge routine
 *   - Manual digest trigger: run the email digest dry-run from the browser
 */

session_start();
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

$role = (int) ($_SESSION['role'] ?? 0);
if ($role !== ROLE_SUPERADMIN) {
    http_response_code(403);
    echo "<h1>403 Forbidden</h1><p>This page is reserved for SuperAdmin.</p>";
    exit;
}

$conn        = Database::conn();
$fullname    = (string) ($_SESSION['fullname'] ?? '');
$flash       = null;

/* ----- POST handlers --------------------------------------------------- */
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();
    $op = $_POST['op'] ?? '';

    if ($op === 'broadcast') {
        $message = trim((string) ($_POST['message'] ?? ''));
        $target  = (string) ($_POST['target'] ?? '');
        if ($message === '') {
            $flash = ['type' => 'danger', 'msg' => 'Message cannot be empty.'];
        } else {
            $recipients = [];
            if ($target === '__all__') {
                $r = $conn->query("SELECT fullname FROM users");
                while ($row = $r->fetch_assoc()) {
                    if ($row['fullname']) $recipients[] = $row['fullname'];
                }
            } else {
                $recipients = [$target];
            }
            $sent  = Notifications::broadcast($recipients, $message, $fullname);
            $flash = ['type' => 'success', 'msg' => "Broadcast sent to $sent user(s)."];
        }
    } elseif ($op === 'maintenance') {
        NotificationMaintenance::forceRun($conn);
        $flash = ['type' => 'success', 'msg' => 'Maintenance run triggered (index, backfill, purge).'];
    } elseif ($op === 'purge_read') {
        // One-shot manual purge of read items older than N days.
        $days = max(1, (int) ($_POST['days'] ?? 30));
        $stmt = $conn->prepare(
            "DELETE FROM notifications
              WHERE status = 'read'
                AND created_at < (NOW() - INTERVAL ? DAY)"
        );
        $stmt->bind_param('i', $days);
        $stmt->execute();
        $flash = ['type' => 'success', 'msg' => "Deleted {$stmt->affected_rows} read notification(s) older than {$days} day(s)."];
    }
}

/* ----- Stats ----------------------------------------------------------- */
function single(mysqli $c, string $sql) {
    $r = $c->query($sql);
    if (!$r) return 0;
    return (int) ($r->fetch_row()[0] ?? 0);
}

$total       = single($conn, "SELECT COUNT(*) FROM notifications");
$unread      = single($conn, "SELECT COUNT(*) FROM notifications WHERE status = 'unread'");
$last24h     = single($conn, "SELECT COUNT(*) FROM notifications WHERE created_at >= NOW() - INTERVAL 24 HOUR");
$last7d      = single($conn, "SELECT COUNT(*) FROM notifications WHERE created_at >= NOW() - INTERVAL 7 DAY");

$oldestRow  = $conn->query("SELECT created_at FROM notifications WHERE status = 'unread' ORDER BY created_at ASC LIMIT 1")->fetch_row();
$oldestUnread = $oldestRow ? $oldestRow[0] : null;

$byType = [];
$r = $conn->query("SELECT COALESCE(NULLIF(`type`,''), '(unset)') AS t, COUNT(*) AS n FROM notifications GROUP BY t ORDER BY n DESC");
while ($row = $r->fetch_assoc()) { $byType[$row['t']] = (int) $row['n']; }

$topRecipients = [];
$r = $conn->query("SELECT assigned_focal, COUNT(*) AS n
                     FROM notifications
                    GROUP BY assigned_focal
                    ORDER BY n DESC
                    LIMIT 10");
while ($row = $r->fetch_assoc()) { $topRecipients[$row['assigned_focal']] = (int) $row['n']; }

$users = [];
$r = $conn->query("SELECT id, fullname, email FROM users ORDER BY fullname");
while ($row = $r->fetch_assoc()) { $users[] = $row; }

$csrfTok    = Auth::csrfToken();
$csrfField  = defined('CSRF_TOKEN_NAME') ? CSRF_TOKEN_NAME : '_csrf';
?>
<?php include __DIR__ . '/head.php'; ?>
<body>
<aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all">
    <?php include __DIR__ . '/index_logo.php'; ?>
    <?php include __DIR__ . '/sidebar.php'; ?>
    <div class="sidebar-footer"></div>
</aside>
<main class="main-content">
    <?php include __DIR__ . '/header.php'; ?>
    <div class="conatiner-fluid content-inner pb-0" style="padding: 24px">
        <h2 class="mb-1">Notification Health</h2>
        <p class="text-muted">Live operational view of the notification system. SuperAdmin only.</p>

        <?php if ($flash): ?>
            <div class="alert alert-<?= htmlspecialchars($flash['type']) ?>"><?= htmlspecialchars($flash['msg']) ?></div>
        <?php endif; ?>

        <!-- Counters -->
        <div class="row g-3 mb-4">
            <?php foreach ([
                ['Total', $total, 'fas fa-database'],
                ['Unread', $unread, 'fas fa-envelope'],
                ['Last 24h', $last24h, 'fas fa-clock'],
                ['Last 7 days', $last7d, 'fas fa-calendar-week'],
            ] as [$label, $value, $icon]): ?>
                <div class="col-md-3">
                    <div class="card shadow-sm">
                        <div class="card-body d-flex justify-content-between align-items-center">
                            <div>
                                <div class="text-muted small text-uppercase"><?= $label ?></div>
                                <div class="h3 mb-0"><?= number_format($value) ?></div>
                            </div>
                            <i class="<?= $icon ?> fa-2x text-primary opacity-50"></i>
                        </div>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <?php if ($oldestUnread): ?>
            <div class="alert alert-info">
                <i class="fas fa-history me-2"></i>
                Oldest unread notification dates back to <strong><?= htmlspecialchars($oldestUnread) ?></strong>.
            </div>
        <?php endif; ?>

        <div class="row g-3">
            <!-- Breakdown by type -->
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>Breakdown by type</strong></div>
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Type</th><th class="text-end">Count</th></tr></thead>
                            <tbody>
                            <?php foreach ($byType as $type => $count): ?>
                                <tr>
                                    <td><code><?= htmlspecialchars($type) ?></code></td>
                                    <td class="text-end"><?= number_format($count) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Top recipients -->
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>Top recipients</strong></div>
                    <div class="card-body p-0">
                        <table class="table table-sm mb-0">
                            <thead><tr><th>Focal</th><th class="text-end">Count</th></tr></thead>
                            <tbody>
                            <?php foreach ($topRecipients as $focal => $count): ?>
                                <tr>
                                    <td><?= htmlspecialchars($focal ?: '(blank)') ?></td>
                                    <td class="text-end"><?= number_format($count) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>

            <!-- Manual broadcast -->
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>Manual broadcast</strong></div>
                    <div class="card-body">
                        <p class="text-muted small">
                            Sends a <code>system</code>-typed notification to a specific user or to everyone.
                            Subject to the same dedupe / type rules as regular emits.
                        </p>
                        <form method="post">
                            <input type="hidden" name="<?= htmlspecialchars($csrfField) ?>" value="<?= htmlspecialchars($csrfTok) ?>">
                            <input type="hidden" name="op" value="broadcast">
                            <div class="mb-2">
                                <label class="form-label">Recipient</label>
                                <select name="target" class="form-select form-select-sm" required>
                                    <option value="__all__">[ All users ]</option>
                                    <?php foreach ($users as $u): ?>
                                        <option value="<?= htmlspecialchars($u['fullname']) ?>"><?= htmlspecialchars($u['fullname']) ?></option>
                                    <?php endforeach; ?>
                                </select>
                            </div>
                            <div class="mb-2">
                                <label class="form-label">Message</label>
                                <textarea name="message" class="form-control form-control-sm" rows="3" maxlength="500" required></textarea>
                            </div>
                            <button class="btn btn-primary btn-sm" type="submit">
                                <i class="fas fa-bullhorn me-1"></i> Send
                            </button>
                        </form>
                    </div>
                </div>
            </div>

            <!-- Maintenance / cleanup -->
            <div class="col-md-6">
                <div class="card shadow-sm h-100">
                    <div class="card-header"><strong>Maintenance</strong></div>
                    <div class="card-body">
                        <p class="text-muted small mb-2">
                            Force the lazy maintenance routine (ensures the composite index,
                            re-runs the type column migration + backfill, purges read items
                            &gt; 90 days and any items &gt; 365 days).
                        </p>
                        <form method="post" class="mb-3">
                            <input type="hidden" name="<?= htmlspecialchars($csrfField) ?>" value="<?= htmlspecialchars($csrfTok) ?>">
                            <input type="hidden" name="op" value="maintenance">
                            <button class="btn btn-outline-primary btn-sm" type="submit">
                                <i class="fas fa-tools me-1"></i> Run maintenance now
                            </button>
                        </form>

                        <hr>

                        <p class="text-muted small mb-2">One-shot purge of read items older than:</p>
                        <form method="post" class="d-flex gap-2 align-items-end">
                            <input type="hidden" name="<?= htmlspecialchars($csrfField) ?>" value="<?= htmlspecialchars($csrfTok) ?>">
                            <input type="hidden" name="op" value="purge_read">
                            <div>
                                <label class="form-label small mb-0">Days</label>
                                <input name="days" type="number" min="1" max="3650" value="30" class="form-control form-control-sm" style="width: 100px">
                            </div>
                            <button class="btn btn-outline-danger btn-sm" type="submit"
                                onclick="return confirm('Purge read notifications older than this threshold?');">
                                <i class="fas fa-trash me-1"></i> Purge
                            </button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <?php include __DIR__ . '/footer.php'; ?>
    <?php include __DIR__ . '/js_script.php'; ?>
</main>
</body>
</html>
