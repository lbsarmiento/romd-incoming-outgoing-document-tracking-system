<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_SUPERADMIN]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();
    if (isset($_POST['update_role'])) {
        $user_id  = (int) ($_POST['user_id']  ?? 0);
        $new_role = (int) ($_POST['new_role'] ?? 0);

        if (!in_array($new_role, [ROLE_USER, ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN], true)) {
            $_SESSION['alert'] = ['type' => 'danger', 'message' => 'Invalid role.'];
            redirect('role-management.php');
        }

        $update_query = "UPDATE users SET role = ? WHERE id = ?";
        $stmt = $conn->prepare($update_query);
        $stmt->bind_param("ii", $new_role, $user_id);
        
        if ($stmt->execute()) {
            $_SESSION['alert'] = [
                'type' => 'success',
                'message' => 'User role updated successfully!'
            ];
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error updating user role.'
            ];
        }
    }
}

// Fetch all users with their roles for the main display
$display_query = "SELECT id, fullname, email, role, position FROM users ORDER BY fullname";
$display_result = $conn->query($display_query);

if (!$display_result) {
    $_SESSION['alert'] = [
        'type' => 'danger',
        'message' => 'Error fetching users: ' . $conn->error
    ];
}

// Check if there are any users
if ($display_result->num_rows === 0) {
    $_SESSION['alert'] = [
        'type' => 'info',
        'message' => 'No users found in the database.'
    ];
}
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
                                    <h1>Role Management</h1>
                                    <p>Manage user roles and permissions</p>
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
                            <h5>User Roles</h5>
                        </div>
                        <div class="card-body">
                            <?php if (isset($_SESSION['alert'])): ?>
                                <div class="alert alert-<?= $_SESSION['alert']['type'] ?> alert-dismissible fade show" role="alert">
                                    <?= $_SESSION['alert']['message'] ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                                <?php unset($_SESSION['alert']); ?>
                            <?php endif; ?>

                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>User</th>
                                            <th>Email</th>
                                            <th>Position</th>
                                            <th>Current Role</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php while ($row = $display_result->fetch_assoc()): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($row['fullname']) ?></td>
                                                <td><?= htmlspecialchars($row['email']) ?></td>
                                                <td><?= htmlspecialchars($row['position']) ?></td>
                                                <td>
                                                    <span class="badge bg-<?= getRoleBadge($row['role']) ?>">
                                                        <?= getRoleName($row['role']) ?>
                                                    </span>
                                                </td>
                                                <td>
                                                    <button type="button" class="btn btn-primary btn-sm" 
                                                            data-bs-toggle="modal" 
                                                            data-bs-target="#editRoleModal<?= $row['id'] ?>">
                                                        Edit Role
                                                    </button>
                                                </td>
                                            </tr>
                                            
                                            <!-- Edit Role Modal -->
                                            <div class="modal fade" id="editRoleModal<?= $row['id'] ?>" tabindex="-1" aria-hidden="true">
                                                <div class="modal-dialog">
                                                    <div class="modal-content">
                                                        <div class="modal-header">
                                                            <h5 class="modal-title">Edit Role for <?= htmlspecialchars($row['fullname']) ?></h5>
                                                            <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                        </div>
                                                        <form method="POST">
                                                            <div class="modal-body">
                                                                <input type="hidden" name="user_id" value="<?= $row['id'] ?>">
                                                                <div class="mb-3">
                                                                    <label class="form-label">Select Role</label>
                                                                    <select class="form-control" name="new_role" required>
                                                                        <option value="0" <?= $row['role'] == 0 ? 'selected' : '' ?>>User</option>
                                                                        <option value="1" <?= $row['role'] == 1 ? 'selected' : '' ?>>Admin</option>
                                                                        <option value="2" <?= $row['role'] == 2 ? 'selected' : '' ?>>Supervisor</option>
                                                                        <option value="3" <?= $row['role'] == 3 ? 'selected' : '' ?>>Super Admin</option>
                                                                    </select>
                                                                </div>
                                                            </div>
                                                            <div class="modal-footer">
                                                                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                                <button type="submit" name="update_role" class="btn btn-primary">Update Role</button>
                                                            </div>
                                                        </form>
                                                    </div>
                                                </div>
                                            </div>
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