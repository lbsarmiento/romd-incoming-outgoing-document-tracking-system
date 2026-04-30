<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_SUPERADMIN]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();
    if (isset($_POST['update_settings'])) {
        $settings = [
            'site_name' => $_POST['site_name'],
            'site_email' => $_POST['site_email'],
            'timezone' => $_POST['timezone'],
            'maintenance_mode' => isset($_POST['maintenance_mode']) ? 1 : 0,
            'session_timeout' => $_POST['session_timeout'],
            'max_login_attempts' => $_POST['max_login_attempts'],
            'password_expiry_days' => $_POST['password_expiry_days']
        ];

        $success = true;
        foreach ($settings as $key => $value) {
            $update_query = "UPDATE system_settings SET setting_value = ? WHERE setting_key = ?";
            $stmt = $conn->prepare($update_query);
            $stmt->bind_param("ss", $value, $key);
            
            if (!$stmt->execute()) {
                $success = false;
                break;
            }
        }

        if ($success) {
            $_SESSION['alert'] = [
                'type' => 'success',
                'message' => 'System settings updated successfully!'
            ];
        } else {
            $_SESSION['alert'] = [
                'type' => 'danger',
                'message' => 'Error updating system settings.'
            ];
        }
    }
}

// Fetch current settings
$query = "SELECT setting_key, setting_value FROM system_settings";
$result = $conn->query($query);
$settings = [];
while ($row = $result->fetch_assoc()) {
    $settings[$row['setting_key']] = $row['setting_value'];
}

// Get list of timezones
$timezones = DateTimeZone::listIdentifiers();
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
                                    <h1>System Settings</h1>
                                    <p>Configure system-wide settings</p>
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
                            <h5>General Settings</h5>
                        </div>
                        <div class="card-body">
                            <?php if (isset($_SESSION['alert'])): ?>
                                <div class="alert alert-<?= $_SESSION['alert']['type'] ?> alert-dismissible fade show" role="alert">
                                    <?= $_SESSION['alert']['message'] ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                                <?php unset($_SESSION['alert']); ?>
                            <?php endif; ?>

                            <form method="POST">
                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Site Name</label>
                                        <input type="text" class="form-control" name="site_name" 
                                               value="<?= htmlspecialchars($settings['site_name'] ?? '') ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Site Email</label>
                                        <input type="email" class="form-control" name="site_email" 
                                               value="<?= htmlspecialchars($settings['site_email'] ?? '') ?>" required>
                                    </div>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Timezone</label>
                                        <select class="form-control" name="timezone" required>
                                            <?php foreach ($timezones as $timezone): ?>
                                                <option value="<?= $timezone ?>" 
                                                        <?= ($settings['timezone'] ?? '') == $timezone ? 'selected' : '' ?>>
                                                    <?= $timezone ?>
                                                </option>
                                            <?php endforeach; ?>
                                        </select>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Session Timeout (minutes)</label>
                                        <input type="number" class="form-control" name="session_timeout" 
                                               value="<?= htmlspecialchars($settings['session_timeout'] ?? '30') ?>" required>
                                    </div>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <label class="form-label">Max Login Attempts</label>
                                        <input type="number" class="form-control" name="max_login_attempts" 
                                               value="<?= htmlspecialchars($settings['max_login_attempts'] ?? '3') ?>" required>
                                    </div>
                                    <div class="col-md-6">
                                        <label class="form-label">Password Expiry (days)</label>
                                        <input type="number" class="form-control" name="password_expiry_days" 
                                               value="<?= htmlspecialchars($settings['password_expiry_days'] ?? '90') ?>" required>
                                    </div>
                                </div>

                                <div class="row mb-3">
                                    <div class="col-md-6">
                                        <div class="form-check form-switch">
                                            <input class="form-check-input" type="checkbox" name="maintenance_mode" 
                                                   <?= ($settings['maintenance_mode'] ?? '0') == '1' ? 'checked' : '' ?>>
                                            <label class="form-check-label">Maintenance Mode</label>
                                        </div>
                                    </div>
                                </div>

                                <div class="row">
                                    <div class="col-12">
                                        <button type="submit" name="update_settings" class="btn btn-primary">
                                            Save Settings
                                        </button>
                                    </div>
                                </div>
                            </form>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php include "js_script.php"; ?>
    </main>
</body>
</html> 