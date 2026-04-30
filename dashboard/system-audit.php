<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_SUPERADMIN]);

// Get filter parameters
$start_date = isset($_GET['start_date']) ? $_GET['start_date'] : date('Y-m-d', strtotime('-30 days'));
$end_date = isset($_GET['end_date']) ? $_GET['end_date'] : date('Y-m-d');
$action_type = isset($_GET['action_type']) ? $_GET['action_type'] : '';
$user = isset($_GET['user']) ? $_GET['user'] : '';

// Build query
$query = "SELECT al.*, u.fullname 
          FROM audit_logs al 
          LEFT JOIN users u ON al.user_id = u.id 
          WHERE al.created_at BETWEEN ? AND ?";
$params = [$start_date . ' 00:00:00', $end_date . ' 23:59:59'];
$types = "ss";

if ($action_type) {
    $query .= " AND al.action_type = ?";
    $params[] = $action_type;
    $types .= "s";
}

if ($user) {
    $query .= " AND u.fullname LIKE ?";
    $params[] = "%$user%";
    $types .= "s";
}

$query .= " ORDER BY al.created_at DESC";

$stmt = $conn->prepare($query);
$stmt->bind_param($types, ...$params);
$stmt->execute();
$result = $stmt->get_result();

// Get unique action types for filter
$action_types_query = "SELECT DISTINCT action_type FROM audit_logs ORDER BY action_type";
$action_types_result = $conn->query($action_types_query);

// Get unique users for filter
$users_query = "SELECT DISTINCT u.fullname FROM audit_logs al JOIN users u ON al.user_id = u.id ORDER BY u.fullname";
$users_result = $conn->query($users_query);
?>

<?php include "head.php"; ?>
<body class="app-body">
    <aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all">
        <?php include "index_logo.php"; ?>
        <?php include "sidebar.php"; ?>
        <div class="sidebar-footer"></div>
    </aside>
    <main class="main-content">
        <div class="position-relative iq-banner">
            <?php include "header.php"; ?>
            <div class="iq-navbar-header" style="height: 215px;">
                <div class="container-fluid iq-container">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="d-flex justify-content-between align-items-center">
                                <div>
                                    <h1>System Audit Logs</h1>
                                    <p>Monitor and track system activities</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="iq-header-img">
                    <img src="../assets/images/dashboard/top-header.png" alt="header" class="theme-color-default-img img-fluid w-100 h-100 animated-scaleX">
                </div>
            </div>
        </div>
        <div class="conatiner-fluid content-inner mt-n5 py-0">
            <div class="row">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-header">
                            <h5>Filter Logs</h5>
                        </div>
                        <div class="card-body">
                            <form method="GET" class="row g-3">
                                <div class="col-md-3">
                                    <label class="form-label">Start Date</label>
                                    <input type="date" class="form-control" name="start_date" value="<?= htmlspecialchars($start_date) ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">End Date</label>
                                    <input type="date" class="form-control" name="end_date" value="<?= htmlspecialchars($end_date) ?>">
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">Action Type</label>
                                    <select class="form-control" name="action_type">
                                        <option value="">All Actions</option>
                                        <?php while ($type = $action_types_result->fetch_assoc()): ?>
                                            <option value="<?= htmlspecialchars($type['action_type']) ?>" 
                                                    <?= $action_type == $type['action_type'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($type['action_type']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-md-3">
                                    <label class="form-label">User</label>
                                    <select class="form-control" name="user">
                                        <option value="">All Users</option>
                                        <?php while ($user_row = $users_result->fetch_assoc()): ?>
                                            <option value="<?= htmlspecialchars($user_row['fullname']) ?>"
                                                    <?= $user == $user_row['fullname'] ? 'selected' : '' ?>>
                                                <?= htmlspecialchars($user_row['fullname']) ?>
                                            </option>
                                        <?php endwhile; ?>
                                    </select>
                                </div>
                                <div class="col-12">
                                    <button type="submit" class="btn btn-primary">Apply Filters</button>
                                    <a href="system-audit.php" class="btn btn-secondary">Reset</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
            <div class="row">
                <div class="col-lg-12">
                    <div class="card">
                        <div class="card-header">
                            <h5>Audit Logs</h5>
                        </div>
                        <div class="card-body">
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Timestamp</th>
                                            <th>User</th>
                                            <th>Action Type</th>
                                            <th>Details</th>
                                            <th>IP Address</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($row = $result->fetch_assoc()): ?>
                                            <tr>
                                                <td><?= date('Y-m-d H:i:s', strtotime($row['created_at'])) ?></td>
                                                <td><?= htmlspecialchars($row['fullname']) ?></td>
                                                <td>
                                                    <span class="badge bg-<?= getActionTypeBadge($row['action_type']) ?>">
                                                        <?= htmlspecialchars($row['action_type']) ?>
                                                    </span>
                                                </td>
                                                <td><?= htmlspecialchars($row['details']) ?></td>
                                                <td><?= htmlspecialchars($row['ip_address']) ?></td>
                                            </tr>
                                        <?php endwhile; ?>
                                    </tbody>
                                </table>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php include "js_script.php"; ?>
    </main>
</body>
</html>

<?php
function getActionTypeBadge($action_type) {
    switch (strtolower($action_type)) {
        case 'login':
            return 'success';
        case 'logout':
            return 'info';
        case 'create':
            return 'primary';
        case 'update':
            return 'warning';
        case 'delete':
            return 'danger';
        default:
            return 'secondary';
    }
}
?> 