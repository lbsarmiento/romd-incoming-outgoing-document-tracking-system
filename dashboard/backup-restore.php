<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireRole([ROLE_SUPERADMIN]);

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    Auth::csrfVerify();
}

// Handle backup creation
if (isset($_POST['create_backup'])) {
    $backup_dir = __DIR__ . '/../backups/';
    if (!file_exists($backup_dir)) {
        mkdir($backup_dir, 0775, true);
    }

    $timestamp   = date('Y-m-d_H-i-s');
    $backup_file = $backup_dir . 'backup_' . $timestamp . '.sql';

    $db_host = DB_HOST;
    $db_user = DB_USER;
    $db_pass = DB_PASS;
    $db_name = DB_NAME;

    // Create backup using mysqldump
    $command = sprintf(
        'mysqldump --host=%s --user=%s --password=%s %s > %s',
        escapeshellarg($db_host),
        escapeshellarg($db_user),
        escapeshellarg($db_pass),
        escapeshellarg($db_name),
        escapeshellarg($backup_file)
    );

    exec($command, $output, $return_var);

    if ($return_var === 0) {
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'Database backup created successfully!'
        ];
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error creating database backup.'
        ];
    }
}

// Handle backup restoration
if (isset($_POST['restore_backup']) && isset($_FILES['backup_file'])) {
    $backup_file = $_FILES['backup_file']['tmp_name'];

    $db_host = DB_HOST;
    $db_user = DB_USER;
    $db_pass = DB_PASS;
    $db_name = DB_NAME;

    // Restore backup using mysql
    $command = sprintf(
        'mysql --host=%s --user=%s --password=%s %s < %s',
        escapeshellarg($db_host),
        escapeshellarg($db_user),
        escapeshellarg($db_pass),
        escapeshellarg($db_name),
        escapeshellarg($backup_file)
    );

    exec($command, $output, $return_var);

    if ($return_var === 0) {
        $_SESSION['alert'] = [
            'type' => 'success',
            'message' => 'Database restored successfully!'
        ];
    } else {
        $_SESSION['alert'] = [
            'type' => 'danger',
            'message' => 'Error restoring database backup.'
        ];
    }
}

// Get list of existing backups
$backup_dir = "../backups/";
$backups = [];
if (file_exists($backup_dir)) {
    $files = glob($backup_dir . "*.sql");
    foreach ($files as $file) {
        $backups[] = [
            'name' => basename($file),
            'size' => filesize($file),
            'date' => date('Y-m-d H:i:s', filemtime($file))
        ];
    }
    usort($backups, function($a, $b) {
        return strtotime($b['date']) - strtotime($a['date']);
    });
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
                                    <h1>Backup & Restore</h1>
                                    <p>Manage database backups</p>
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
                            <h5>Database Backup</h5>
                        </div>
                        <div class="card-body">
                            <?php if (isset($_SESSION['alert'])): ?>
                                <div class="alert alert-<?= $_SESSION['alert']['type'] ?> alert-dismissible fade show" role="alert">
                                    <?= $_SESSION['alert']['message'] ?>
                                    <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Close"></button>
                                </div>
                                <?php unset($_SESSION['alert']); ?>
                            <?php endif; ?>

                            <form method="POST" class="mb-4">
                                <?= Auth::csrfField() ?>
                                <button type="submit" name="create_backup" class="btn btn-primary">
                                    <i class="fas fa-download me-2"></i>Create New Backup
                                </button>
                            </form>

                            <h6 class="mb-3">Restore from Backup</h6>
                            <form method="POST" enctype="multipart/form-data" class="mb-4">
                                <?= Auth::csrfField() ?>
                                <div class="row">
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">Select Backup File</label>
                                            <input type="file" class="form-control" name="backup_file" accept=".sql" required>
                                        </div>
                                    </div>
                                    <div class="col-md-6">
                                        <div class="mb-3">
                                            <label class="form-label">&nbsp;</label>
                                            <button type="submit" name="restore_backup" class="btn btn-warning d-block">
                                                <i class="fas fa-upload me-2"></i>Restore Backup
                                            </button>
                                        </div>
                                    </div>
                                </div>
                            </form>

                            <h6 class="mb-3">Existing Backups</h6>
                            <div class="table-responsive">
                                <table class="table table-hover">
                                    <thead>
                                        <tr>
                                            <th>Backup File</th>
                                            <th>Size</th>
                                            <th>Date Created</th>
                                            <th>Actions</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($backups as $backup): ?>
                                            <tr>
                                                <td><?= htmlspecialchars($backup['name']) ?></td>
                                                <td><?= formatFileSize($backup['size']) ?></td>
                                                <td><?= $backup['date'] ?></td>
                                                <td>
                                                    <a href="../backups/<?= urlencode($backup['name']) ?>" 
                                                       class="btn btn-sm btn-primary" download>
                                                        <i class="fas fa-download"></i> Download
                                                    </a>
                                                </td>
                                            </tr>
                                        <?php endforeach; ?>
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
function formatFileSize($bytes) {
    $units = ['B', 'KB', 'MB', 'GB'];
    $bytes = max($bytes, 0);
    $pow = floor(($bytes ? log($bytes) : 0) / log(1024));
    $pow = min($pow, count($units) - 1);
    $bytes /= pow(1024, $pow);
    return round($bytes, 2) . ' ' . $units[$pow];
}
?> 