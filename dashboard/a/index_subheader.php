<?php
$rootDir = realpath($_SERVER["DOCUMENT_ROOT"]);

include "$rootDir\docs\dashboard\auth\db.php";

// Initialize counts array
$actions = [
    'For Instruction' => 'fas fa-chalkboard-teacher',
    'Forwarded to Focal' => 'fas fa-share',
    'For Review' => 'fas fa-eye',
    'For Signature' => 'fas fa-pen',
    'For Revision' => 'fas fa-edit',
    'Out' => 'fas fa-sign-out-alt',
    'Completed' => 'fas fa-check-circle',
];

$totalTasks = 0;
$counts = [];

// Fetch total tasks
$queryTotal = "SELECT COUNT(*) as total FROM main";
$resultTotal = $conn->query($queryTotal);
if ($resultTotal) {
    $row = $resultTotal->fetch_assoc();
    $totalTasks = $row['total'];
}

// Fetch counts for each action dynamically
foreach (array_keys($actions) as $action) {
    $query = "SELECT COUNT(*) as total FROM main WHERE r_action_taken = ?";
    $stmt = $conn->prepare($query);
    $stmt->bind_param("s", $action);
    $stmt->execute();
    $result = $stmt->get_result();
    if ($result) {
        $row = $result->fetch_assoc();
        $counts[$action] = $row['total'];
    }
}
?>

<div class="container py-1">
    <div class="row">
        <!-- Total Tasks Card -->
        <div class="col-md-6 col-lg-3">
            <div class="card border-0 shadow-sm rounded-3 text-center" data-aos="fade-up" data-aos-delay="100">
                <div class="card-body">
                    <div class="icon-circle bg-primary text-white mb-3">
                        <i class="fas fa-tasks fa-2x"></i>
                    </div>
                    <h6 class="text-uppercase text-muted">Total Tasks</h6>
                    <h4 class="fw-bold"><?= $totalTasks ?></h4>
                    <a href="view_routeslips.php" class="btn btn-primary btn-sm mt-3 w-100">View Report</a>
                </div>
            </div>
        </div>

        <!-- Action Cards -->
        <?php foreach ($actions as $action => $icon): ?>
            <div class="col-md-6 col-lg-3">
                <div class="card border-0 shadow-sm rounded-3 text-center" data-aos="fade-up" data-aos-delay="200">
                    <div class="card-body">
                        <div class="icon-circle bg-secondary text-white mb-3">
                            <i class="<?= $icon ?> fa-2x"></i>
                        </div>
                        <h6 class="text-uppercase text-muted"><?= htmlspecialchars($action) ?></h6>
                        <h4 class="fw-bold"><?= $counts[$action] ?? 0 ?></h4>
                        <a href="view_routeslips.php?r_action_taken=<?= urlencode($action) ?>" class="btn btn-secondary btn-sm mt-3 w-100">View Report</a>
                    </div>
                </div>
            </div>
        <?php endforeach; ?>
    </div>
</div>

<style>
    .icon-circle {
        width: 60px;
        height: 60px;
        line-height: 60px;
        border-radius: 50%;
        display: inline-flex;
        justify-content: center;
        align-items: center;
        margin: 0 auto;
    }

    .card {
        transition: transform 0.3s ease, box-shadow 0.3s ease;
    }

    .card:hover {
        transform: translateY(-5px);
        box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1);
    }

    .btn {
        transition: background-color 0.3s ease, color 0.3s ease;
    }

    .btn:hover {
        background-color: #0056b3 !important;
        color: #fff !important;
    }
</style>
