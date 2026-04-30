<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_SUPERADMIN]);

$user_id = isset($_GET['id']) ? (int) $_GET['id'] : 0;
if ($user_id <= 0) {
    redirect('user-list.php');
}

$error = '';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();

    $fullname                = trim((string) ($_POST['fullname'] ?? ''));
    $email                   = strtolower(trim((string) ($_POST['email']    ?? '')));
    $position                = trim((string) ($_POST['position'] ?? ''));
    $role                    = (int) ($_POST['role'] ?? ROLE_USER);
    $default_password_status = isset($_POST['default_password_status']) ? 1 : 0;

    $new_password     = (string) ($_POST['new_password']     ?? '');
    $confirm_password = (string) ($_POST['confirm_password'] ?? '');

    if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
        $error = 'Invalid email address.';
    } elseif (!in_array($role, [ROLE_USER, ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN], true)) {
        $error = 'Invalid role selected.';
    } elseif ($new_password !== '' || $confirm_password !== '') {
        if ($new_password !== $confirm_password) {
            $error = 'New passwords do not match.';
        } elseif (strlen($new_password) < 8) {
            $error = 'Password must be at least 8 characters long.';
        }
    }

    if ($error === '') {
        try {
            if ($new_password !== '') {
                $hashed = password_hash($new_password, PASSWORD_DEFAULT);
                Database::execute(
                    'UPDATE users
                        SET fullname = ?, email = ?, position = ?, role = ?,
                            password = ?, default_password_status = ?, updated_at = NOW()
                      WHERE id = ?',
                    'ssssiii',
                    [$fullname, $email, $position, $role, $hashed, $default_password_status, $user_id]
                );
            } else {
                Database::execute(
                    'UPDATE users
                        SET fullname = ?, email = ?, position = ?, role = ?,
                            default_password_status = ?, updated_at = NOW()
                      WHERE id = ?',
                    'sssiii',
                    [$fullname, $email, $position, $role, $default_password_status, $user_id]
                );
            }
            redirect('user-list.php');
        } catch (\Throwable $e) {
            error_log('edit_user update failed: ' . $e->getMessage());
            $error = 'Error updating user.';
        }
    }
}

$user = Database::first('SELECT * FROM users WHERE id = ?', 'i', [$user_id]);
if (!$user) {
    redirect('user-list.php');
}
?>

<?php include "head.php";?>
<body>
    <aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all ">
        <?php include "index_logo.php"; ?>
        <?php include "sidebar.php";?>
        <div class="sidebar-footer"></div>
    </aside>
    <main class="main-content">
        <div class="position-relative iq-banner">
            <?php include "header.php";?>
            <div class="iq-navbar-header" style="height: 215px;">
                <div class="container-fluid iq-container">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="flex-wrap d-flex justify-content-between align-items-center">
                                <div>
                                    <h1>Edit User</h1>
                                    <p>Update user information</p>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <div class="iq-header-img">
                  <img src="../assets/images/dashboard/top-header.png" alt="header" class="theme-color-default-img img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header1.png" alt="header" class="theme-color-purple-img img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header2.png" alt="header" class="theme-color-blue-img img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header3.png" alt="header" class="theme-color-green-img img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header4.png" alt="header" class="theme-color-yellow-img img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header5.png" alt="header" class="theme-color-pink-img img-fluid w-100 h-100 animated-scaleX">
              </div>
            </div>
        </div>
        <div class="conatiner-fluid content-inner mt-n5 py-0">
            <div class="row">
                <div class="col-sm-12 col-lg-12">
                    <div class="card">
                        <div class="card-header d-flex justify-content-between">
                            <div class="header-title">
                                <h4 class="card-title">Edit User Information</h4>
                            </div>
                        </div>
                        <div class="card-body">
                            <?php if (!empty($error)): ?>
                                <div class="alert alert-danger"><?= e($error) ?></div>
                            <?php endif; ?>
                            <form method="POST">
                                <?= Auth::csrfField() ?>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="fullname">Full Name</label>
                                            <input type="text" class="form-control" id="fullname" name="fullname" value="<?= e($user['fullname']) ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="email">Email</label>
                                            <input type="email" class="form-control" id="email" name="email" value="<?= e($user['email']) ?>" required>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="position">Position</label>
                                            <input type="text" class="form-control" id="position" name="position" value="<?= e($user['position']) ?>" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="role">Role</label>
                                            <select class="form-control" id="role" name="role" required>
                                                <option value="<?= ROLE_USER ?>"       <?= (int) $user['role'] === ROLE_USER       ? 'selected' : '' ?>>User</option>
                                                <option value="<?= ROLE_ADMIN ?>"      <?= (int) $user['role'] === ROLE_ADMIN      ? 'selected' : '' ?>>Admin</option>
                                                <option value="<?= ROLE_SUPERVISOR ?>" <?= (int) $user['role'] === ROLE_SUPERVISOR ? 'selected' : '' ?>>Supervisor</option>
                                                <option value="<?= ROLE_SUPERADMIN ?>" <?= (int) $user['role'] === ROLE_SUPERADMIN ? 'selected' : '' ?>>Super Admin</option>
                                            </select>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Password Change Section -->
                                <div class="row">
                                    <div class="col-12">
                                        <h5 class="mt-4 mb-3">Change Password (Optional)</h5>
                                        <p class="text-muted small">Leave password fields empty if you don't want to change the password.</p>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="new_password">New Password</label>
                                            <input type="password" class="form-control" id="new_password" name="new_password" placeholder="Enter new password (min 8 characters)">
                                            <small class="form-text text-muted">Minimum 8 characters required</small>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="form-group">
                                            <label for="confirm_password">Confirm New Password</label>
                                            <input type="password" class="form-control" id="confirm_password" name="confirm_password" placeholder="Confirm new password">
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Default Password Status -->
                                <div class="row">
                                    <div class="col-12">
                                        <div class="form-group">
                                            <div class="form-check form-switch">
                                                <input class="form-check-input" type="checkbox" id="default_password_status" name="default_password_status" <?php echo $user['default_password_status'] == 1 ? 'checked' : ''; ?>>
                                                <label class="form-check-label" for="default_password_status">
                                                    User has changed default password
                                                </label>
                                                <small class="form-text text-muted d-block">
                                                    When unchecked (0), user will be forced to change password on next login. When checked (1), user can login normally.
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <div class="form-group mt-4">
                                    <button type="submit" class="btn btn-primary">Update User</button>
                                    <a href="user-list.php" class="btn btn-danger">Cancel</a>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <?php include "js_script.php"; ?>
    
    <script>
    // Add client-side password validation
    document.addEventListener('DOMContentLoaded', function() {
        const newPassword = document.getElementById('new_password');
        const confirmPassword = document.getElementById('confirm_password');
        const form = document.querySelector('form');
        
        function validatePasswords() {
            const newPwd = newPassword.value;
            const confirmPwd = confirmPassword.value;
            
            // Remove previous error styling
            newPassword.classList.remove('is-invalid');
            confirmPassword.classList.remove('is-invalid');
            
            // Remove existing error messages
            const existingErrors = document.querySelectorAll('.password-error');
            existingErrors.forEach(error => error.remove());
            
            let hasError = false;
            
            // Check if both fields have content
            if ((newPwd.length > 0 || confirmPwd.length > 0)) {
                // Check minimum length
                if (newPwd.length < 8) {
                    showPasswordError(newPassword, 'Password must be at least 8 characters long');
                    hasError = true;
                }
                
                // Check if passwords match
                if (newPwd !== confirmPwd) {
                    showPasswordError(confirmPassword, 'Passwords do not match');
                    hasError = true;
                }
            }
            
            return !hasError;
        }
        
        function showPasswordError(element, message) {
            element.classList.add('is-invalid');
            const errorDiv = document.createElement('div');
            errorDiv.className = 'invalid-feedback password-error';
            errorDiv.textContent = message;
            element.parentNode.appendChild(errorDiv);
        }
        
        newPassword.addEventListener('input', validatePasswords);
        confirmPassword.addEventListener('input', validatePasswords);
        
        form.addEventListener('submit', function(e) {
            if (!validatePasswords()) {
                e.preventDefault();
            }
        });
    });
    </script>
</body>
</html> 