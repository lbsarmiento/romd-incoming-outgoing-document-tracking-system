<?php
session_start();
include 'auth/db.php';

// Check if user is logged in and has admin privileges
if (!isset($_SESSION['user_id']) || ($_SESSION['role'] != ROLE_SUPERADMIN && $_SESSION['role'] != ROLE_SUPERVISOR)) {
    header("Location: auth/sign-in.php");
    exit();
}

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['fullname'];
$role = $_SESSION['role'];
$position = $_SESSION['position'];

$message = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['store_snapshot'])) {
    $month = $_POST['month'];
    $year = $_POST['year'];
    
    // Validate input
    $month = str_pad($month, 2, '0', STR_PAD_LEFT);
    if ($month < 1 || $month > 12) $month = date('m');
    if ($year < 2020 || $year > date('Y')) $year = date('Y');

    $monthStart = $year . '-' . $month . '-01';
    $monthEnd = date('Y-m-t', strtotime($monthStart));

    try {
        // Create monthly_monitoring table if it doesn't exist
        $createTableQuery = "
            CREATE TABLE IF NOT EXISTS monthly_monitoring (
                id INT AUTO_INCREMENT PRIMARY KEY,
                year YEAR NOT NULL,
                month TINYINT NOT NULL,
                new_routeslips INT DEFAULT 0,
                out_routeslips INT DEFAULT 0,
                completed_routeslips INT DEFAULT 0,
                snapshot_date TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
                UNIQUE KEY unique_month_year (year, month)
            )";
        $conn->query($createTableQuery);

        // Calculate monthly statistics
        // New Routeslips Created
        $newRouteslipsQuery = "SELECT COUNT(*) as total FROM main WHERE DATE(r_start_date) BETWEEN ? AND ?";
        $stmt = $conn->prepare($newRouteslipsQuery);
        $stmt->bind_param("ss", $monthStart, $monthEnd);
        $stmt->execute();
        $newRouteslipsCount = $stmt->get_result()->fetch_assoc()['total'];

        // Out Routeslips
        $outRouteslipsQuery = "SELECT COUNT(*) as total 
                              FROM main 
                              WHERE r_action_taken = 'Out' 
                              AND DATE(r_start_date) BETWEEN ? AND ?";
        $stmt = $conn->prepare($outRouteslipsQuery);
        $stmt->bind_param("ss", $monthStart, $monthEnd);
        $stmt->execute();
        $outRouteslipsCount = $stmt->get_result()->fetch_assoc()['total'];

        // Completed Routeslips
        $completedRouteslipsQuery = "SELECT COUNT(DISTINCT rh.routeslip_no) as total 
                                   FROM routeslip_history rh 
                                   WHERE rh.action LIKE '%Completed%' 
                                   AND DATE(rh.created_at) BETWEEN ? AND ?";
        $stmt = $conn->prepare($completedRouteslipsQuery);
        $stmt->bind_param("ss", $monthStart, $monthEnd);
        $stmt->execute();
        $completedRouteslipsCount = $stmt->get_result()->fetch_assoc()['total'];

        // Insert or update monthly snapshot
        $insertQuery = "
            INSERT INTO monthly_monitoring (year, month, new_routeslips, out_routeslips, completed_routeslips)
            VALUES (?, ?, ?, ?, ?)
            ON DUPLICATE KEY UPDATE
            new_routeslips = VALUES(new_routeslips),
            out_routeslips = VALUES(out_routeslips),
            completed_routeslips = VALUES(completed_routeslips),
            snapshot_date = CURRENT_TIMESTAMP";
        
        $stmt = $conn->prepare($insertQuery);
        $stmt->bind_param("iiiii", $year, $month, $newRouteslipsCount, $outRouteslipsCount, $completedRouteslipsCount);
        
        if ($stmt->execute()) {
            $monthName = date('F Y', strtotime($monthStart));
            $message = '<div class="alert alert-success">
                <i class="fas fa-check-circle me-2"></i>
                Monthly snapshot for ' . $monthName . ' stored successfully!
                <br><small>New: ' . $newRouteslipsCount . ' | Out: ' . $outRouteslipsCount . ' | Completed: ' . $completedRouteslipsCount . '</small>
            </div>';
        } else {
            throw new Exception("Failed to store monthly snapshot");
        }

    } catch (Exception $e) {
        $message = '<div class="alert alert-danger">
            <i class="fas fa-exclamation-triangle me-2"></i>
            Error: ' . $e->getMessage() . '
        </div>';
    }
}

// Get existing snapshots
$snapshotsQuery = "SELECT * FROM monthly_monitoring ORDER BY year DESC, month DESC LIMIT 12";
$snapshotsResult = $conn->query($snapshotsQuery);
$snapshots = [];
if ($snapshotsResult) {
    while ($row = $snapshotsResult->fetch_assoc()) {
        $snapshots[] = $row;
    }
}
?>

<?php include "head.php";?>
<body class="app-body"> 
    <aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all ">
        <?php include "index_logo.php"; ?>
        <?php include "sidebar.php";?>
        <div class="sidebar-footer"></div>
    </aside>    <main class="main-content">
        <div class="position-relative iq-banner">
            <?php include "header.php";?>
            
            <!-- Nav Header Component Start -->
            <div class="iq-navbar-header" style="height: 215px;">
                <div class="container-fluid iq-container">
                    <div class="row">
                        <div class="col-md-12">
                            <div class="flex-wrap d-flex justify-content-between align-items-center">
                                <div>
                                    <h1>Regional Operations Management Division</h1>
                                    <p>Documents Data Summary</p>
                                </div>
                                <?php if ($role == 1 || $role == 2): ?>
                                <div>
                                    <!-- Button to trigger the modal -->
                                    <button type="button" class="btn btn-primary" data-bs-toggle="modal" data-bs-target="#createRouteslipModal">
                                        Create New Routeslip
                                    </button>
                                    <?php include "create_routeslip_modal.php"; ?>
                                </div>
                               <?php endif; ?>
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
            </div>          <!-- Nav Header Component End -->
          <!--Nav End-->
        </div>
        
        <div class="conatiner-fluid content-inner mt-n5 py-0">
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm border-0 rounded-lg">
                        <div class="card-header bg-primary text-white">
                            <div class="d-flex justify-content-between align-items-center">
                                <h4 class="mb-0"><i class="fas fa-cog me-2"></i>Monthly Monitoring Administration</h4>
                                <div class="d-flex gap-2">
                                    <a href="view_monthly_monitoring.php" class="btn btn-light btn-sm">
                                        <i class="fas fa-chart-line me-1"></i>View Data
                                    </a>
                                    <a href="dashboard.php" class="btn btn-light btn-sm">
                                        <i class="fas fa-arrow-left me-1"></i>Dashboard
                                    </a>
                                </div>
                            </div>
                        </div>
                        
                        <div class="card-body">
                            <?= $message ?>
                            
                            <!-- Store New Snapshot -->
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="card border-0 shadow-sm rounded-3">
                                        <div class="card-header bg-light">
                                            <h5 class="mb-0"><i class="fas fa-camera me-2"></i>Store Monthly Snapshot</h5>
                                        </div>
                                        <div class="card-body">
                                            <form method="POST">
                                                <div class="row">
                                                    <div class="col-md-6">
                                                        <label for="month" class="form-label">Month:</label>
                                                        <select name="month" id="month" class="form-select" required>
                                                            <?php for ($m = 1; $m <= 12; $m++): ?>
                                                                <option value="<?= str_pad($m, 2, '0', STR_PAD_LEFT) ?>" 
                                                                    <?= ($m == date('n')) ? 'selected' : '' ?>>
                                                                    <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                                                </option>
                                                            <?php endfor; ?>
                                                        </select>
                                                    </div>
                                                    <div class="col-md-6">
                                                        <label for="year" class="form-label">Year:</label>
                                                        <select name="year" id="year" class="form-select" required>
                                                            <?php for ($y = date('Y'); $y >= 2020; $y--): ?>
                                                                <option value="<?= $y ?>" <?= ($y == date('Y')) ? 'selected' : '' ?>>
                                                                    <?= $y ?>
                                                                </option>
                                                            <?php endfor; ?>
                                                        </select>
                                                    </div>
                                                </div>
                                                <button type="submit" name="store_snapshot" class="btn btn-primary mt-3">
                                                    <i class="fas fa-save me-1"></i>Store Snapshot
                                                </button>
                                            </form>
                                            
                                            <div class="mt-3">
                                                <small class="text-muted">
                                                    <i class="fas fa-info-circle me-1"></i>
                                                    This will calculate and store the monthly statistics for the selected month.
                                                    If a snapshot already exists for this month, it will be updated.
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                                
                                <!-- Quick Actions -->
                                <div class="col-md-6">
                                    <div class="card border-0 shadow-sm rounded-3">
                                        <div class="card-header bg-light">
                                            <h5 class="mb-0"><i class="fas fa-bolt me-2"></i>Quick Actions</h5>
                                        </div>
                                        <div class="card-body">
                                            <div class="d-grid gap-2">
                                                <button onclick="storeCurrentMonth()" class="btn btn-success">
                                                    <i class="fas fa-calendar-check me-1"></i>Store Current Month
                                                </button>
                                                <button onclick="storeLastMonth()" class="btn btn-warning">
                                                    <i class="fas fa-calendar-minus me-1"></i>Store Last Month
                                                </button>
                                                <a href="view_monthly_monitoring.php" class="btn btn-info">
                                                    <i class="fas fa-chart-line me-1"></i>View Historical Data
                                                </a>
                                            </div>
                                            
                                            <div class="mt-3">
                                                <small class="text-muted">
                                                    <strong>Tip:</strong> Store snapshots at the end of each month to preserve historical data.
                                                </small>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- Existing Snapshots -->
                            <div class="row mt-4">
                                <div class="col-12">
                                    <div class="card border-0 shadow-sm rounded-3">
                                        <div class="card-header bg-light">
                                            <h5 class="mb-0"><i class="fas fa-database me-2"></i>Stored Snapshots (Last 12)</h5>
                                        </div>
                                        <div class="card-body">
                                            <?php if (!empty($snapshots)): ?>
                                                <div class="table-responsive">
                                                    <table class="table table-hover">
                                                        <thead>
                                                            <tr>
                                                                <th>Month/Year</th>
                                                                <th>New Routeslips</th>
                                                                <th>Out Routeslips</th>
                                                                <th>Completed Routeslips</th>
                                                                <th>Snapshot Date</th>
                                                                <th>Action</th>
                                                            </tr>
                                                        </thead>
                                                        <tbody>
                                                            <?php foreach ($snapshots as $snapshot): ?>
                                                                <tr>
                                                                    <td>
                                                                        <strong><?= date('F Y', mktime(0, 0, 0, $snapshot['month'], 1, $snapshot['year'])) ?></strong>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-primary"><?= $snapshot['new_routeslips'] ?></span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-warning"><?= $snapshot['out_routeslips'] ?></span>
                                                                    </td>
                                                                    <td>
                                                                        <span class="badge bg-success"><?= $snapshot['completed_routeslips'] ?></span>
                                                                    </td>
                                                                    <td>
                                                                        <small class="text-muted"><?= date('M j, Y g:i A', strtotime($snapshot['snapshot_date'])) ?></small>
                                                                    </td>
                                                                    <td>
                                                                        <a href="view_monthly_monitoring.php?month=<?= str_pad($snapshot['month'], 2, '0', STR_PAD_LEFT) ?>&year=<?= $snapshot['year'] ?>" 
                                                                           class="btn btn-sm btn-outline-primary">
                                                                            <i class="fas fa-eye"></i> View
                                                                        </a>
                                                                    </td>
                                                                </tr>
                                                            <?php endforeach; ?>
                                                        </tbody>
                                                    </table>
                                                </div>
                                            <?php else: ?>
                                                <div class="text-center py-4">
                                                    <i class="fas fa-database fa-3x text-muted mb-3"></i>
                                                    <h5 class="text-muted">No snapshots stored yet</h5>
                                                    <p class="text-muted">Use the form above to start storing monthly monitoring data.</p>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>

    <?php include "footer.php"; ?>
    <?php include "js_script.php"; ?>
    
    <script>
        function storeCurrentMonth() {
            const form = document.querySelector('form');
            document.getElementById('month').value = '<?= str_pad(date('n'), 2, '0', STR_PAD_LEFT) ?>';
            document.getElementById('year').value = '<?= date('Y') ?>';
            form.submit();
        }
        
        function storeLastMonth() {
            const form = document.querySelector('form');
            const lastMonth = new Date();
            lastMonth.setMonth(lastMonth.getMonth() - 1);
            
            document.getElementById('month').value = String(lastMonth.getMonth() + 1).padStart(2, '0');
            document.getElementById('year').value = lastMonth.getFullYear();
            form.submit();
        }
    </script>
</body>
</html> 