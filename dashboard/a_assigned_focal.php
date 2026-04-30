<?php
session_start();
include "auth/db.php";
include "auth/check_permission.php";

// Check if user has at least Admin role (1)
checkPermission(1);

$user_id = isset($_GET['id']) ? $_GET['id'] : null;

if (!isset($conn)) {
    die("Database connection not established.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../dashboard/auth/sign-in.php");
    exit;
}

$fullname = $_SESSION['fullname'];
$position = $_SESSION['position'];

$isUnassignedView = isset($_GET['unassigned'])
    && in_array(strtolower(trim((string) $_GET['unassigned'])), ['1', 'true', 'yes'], true);

$orderByUrgency = "
        ORDER BY 
            CASE 
                WHEN r_urgency = 'Urgent' THEN 1
                WHEN r_urgency = 'Priority' THEN 2
                WHEN r_urgency = 'Normal' THEN 3
                WHEN r_urgency = 'Low' THEN 4
                ELSE 5
            END, 
            r_date_documents DESC";

if ($isUnassignedView) {
    $r_assigned_to = '';

    $pendingQuery = $conn->prepare(
        "SELECT * FROM main 
         WHERE (r_assigned_to IS NULL OR TRIM(r_assigned_to) = '')
         AND (r_action_taken IS NULL OR r_action_taken != 'Completed')
         $orderByUrgency"
    );
    $pendingQuery->execute();
    $pendingResult = $pendingQuery->get_result();

    $completedQuery = $conn->prepare(
        "SELECT * FROM main 
         WHERE (r_assigned_to IS NULL OR TRIM(r_assigned_to) = '')
         AND r_action_taken = 'Completed'
         $orderByUrgency"
    );
    $completedQuery->execute();
    $completedResult = $completedQuery->get_result();

    $profilepic = '../assets/images/avatars/avtar_1.png';
    $fullname1 = 'Unassigned routeslips';
    $position1 = 'No focal in r_assigned_to — assign from routeslip details';
    $userData = ['profilepic' => $profilepic, 'fullname' => $fullname1, 'position' => $position1];
} elseif (isset($_GET['r_assigned_to']) && trim((string) $_GET['r_assigned_to']) !== '') {
    $r_assigned_to = trim((string) $_GET['r_assigned_to']);

    $pendingQuery = $conn->prepare(
        "SELECT * FROM main 
         WHERE FIND_IN_SET(?, r_assigned_to) 
         AND (r_action_taken IS NULL OR r_action_taken != 'Completed')
         $orderByUrgency"
    );
    $pendingQuery->bind_param('s', $r_assigned_to);
    $pendingQuery->execute();
    $pendingResult = $pendingQuery->get_result();

    $completedQuery = $conn->prepare(
        "SELECT * FROM main 
         WHERE FIND_IN_SET(?, r_assigned_to) AND r_action_taken = 'Completed'
         $orderByUrgency"
    );
    $completedQuery->bind_param('s', $r_assigned_to);
    $completedQuery->execute();
    $completedResult = $completedQuery->get_result();

    $userQuery = $conn->prepare('SELECT fullname, position, profilepic FROM users WHERE fullname = ?');
    $userQuery->bind_param('s', $r_assigned_to);
    $userQuery->execute();
    $userData = $userQuery->get_result()->fetch_assoc() ?: [];

    $profilepic = !empty($userData['profilepic']) ? $userData['profilepic'] : '../assets/images/avatars/avtar_1.png';
    $fullname1 = $userData['fullname'] ?? $r_assigned_to;
    $position1 = $userData['position'] ?? 'N/A';
} else {
    header('Location: dashboard.php');
    exit;
}

?>
<?php include "head.php"; ?>
<style type="text/css">
  .subject-truncate {
    display: -webkit-box; /* Enables flexbox for the text block */
    -webkit-box-orient: vertical; /* Specifies vertical orientation */
    -webkit-line-clamp: 2; /* Limits text to 2 lines */
    overflow: hidden; /* Hides the overflow text */
    text-overflow: ellipsis; /* Adds an ellipsis (...) to indicate truncation */
    max-width: 500px; /* Ensure the text truncates within the specified width */
    min-height: 3em; /* Ensures all subjects take up at least 2 lines (approx 3em) */
}
/* Make the card zoom out or pop up on hover */
.clickable-card {
    transition: transform 0.3s ease, box-shadow 0.3s ease;
    cursor: pointer; /* Indicate interactivity */
}

.clickable-card:hover {
    transform: scale(1.05); /* Zoom out slightly */
    box-shadow: 0 10px 20px rgba(0, 0, 0, 0.2); /* Add shadow for popup effect */
}

.nav-tabs .nav-link {
    color: #666;
    font-weight: 500;
    padding: 10px 20px;
    border-radius: 0;
    position: relative;
}

.nav-tabs .nav-link.active {
    color: #1e40af;
    background: transparent;
    border-bottom: 3px solid #1e40af;
}

.nav-tabs .nav-link .badge {
    margin-left: 5px;
}

.routeslip-count {
    position: absolute;
    top: -8px;
    right: -8px;
    font-size: 12px;
}

.tab-content {
    padding-top: 20px;
}

.empty-state {
    text-align: center;
    padding: 40px 20px;
    background: #f9fafb;
    border-radius: 8px;
    margin: 20px 0;
}

.empty-state i {
    font-size: 48px;
    color: #9ca3af;
    margin-bottom: 16px;
}
</style>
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
                            <div class="flex-wrap d-flex justify-content-between align-items-center">
                                <div>
                                    <h1><?= $isUnassignedView ? 'Unassigned routeslips' : 'Assigned Routeslips' ?></h1>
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
        <div class="container-fluid content-inner">
          <div>
            <div class="card d-flex">
              <div class="card-body">
                <div class="d-flex align-items-center">
                    <!-- Profile Image -->
                    <div class="profile-img me-3 mb-3 position-relative">
                        <img src="<?= $userData['profilepic'] ?? '../assets/images/avatars/01.png' ?>" alt="Profile" class="img-fluid rounded-circle avatar-100">
                    </div>
                    <!-- Name & Position -->
                    <div>
                        <h4 class="me-2 h4"><?= htmlspecialchars($fullname1); ?></h4>
                        <span><?= htmlspecialchars($position1); ?></span>
                    </div>
                </div>
              </div>
            </div>
          </div>

          <!-- Tabs Navigation -->
          <ul class="nav nav-tabs mb-4" id="routeslipTabs" role="tablist">
              <li class="nav-item" role="presentation">
                  <button class="nav-link active" id="pending-tab" data-bs-toggle="tab" data-bs-target="#pending" type="button" role="tab">
                      Pending Routeslips
                      <span class="badge bg-warning routeslip-count"><?php echo $pendingResult->num_rows; ?></span>
                  </button>
              </li>
              <li class="nav-item" role="presentation">
                  <button class="nav-link" id="completed-tab" data-bs-toggle="tab" data-bs-target="#completed" type="button" role="tab">
                      Completed Routeslips
                      <span class="badge bg-success routeslip-count"><?php echo $completedResult->num_rows; ?></span>
                  </button>
              </li>
          </ul>

          <!-- Tabs Content -->
          <div class="tab-content" id="routeslipTabsContent">
              <!-- Pending Routeslips Tab -->
              <div class="tab-pane fade show active" id="pending" role="tabpanel">
                  <?php if ($pendingResult->num_rows > 0): ?>
                      <div class="row row-cols-1 row-cols-md-3 g-4">
                          <?php while ($row = $pendingResult->fetch_assoc()): ?>
                              <div class="col">
                                  <a href="routeslip_info.php?r_no=<?= urlencode($row['r_no']); ?>" class="text-decoration-none">
                                      <div class="card clickable-card h-100">
                                          <div class="card-body">
                                              <div class="d-flex justify-content-between align-items-start mb-2">
                                                  <h5 class="card-title mb-0">Routeslip #<?= htmlspecialchars($row['r_no']); ?></h5>
                                                  <h6 class="badge <?= $row['r_urgency'] === 'Urgent' ? 'bg-danger' : 
                                                      ($row['r_urgency'] === 'Priority' ? 'bg-secondary' : 
                                                      ($row['r_urgency'] === 'Normal' ? 'bg-primary' :
                                                      ($row['r_urgency'] === 'Low' ? 'bg-success' :
                                                      ($row['r_urgency'] === '' || $row['r_urgency'] === null ? 'bg-danger' : 'bg-danger')))); ?>">
                                                      <?= htmlspecialchars($row['r_urgency']); ?>
                                                  </h6>
                                              </div>
                                              <h6 class="badge <?= $row['r_status'] === 'In Progress' ? 'bg-warning' : 
                                                  ($row['r_status'] === 'Cancelled' ? 'bg-gray' : 
                                                  ($row['r_status'] === 'Pending Review' ? 'bg-info' :
                                                  ($row['r_status'] === 'Duplicate' ? 'bg-warning' : 
                                                  ($row['r_status'] === 'Done' ? 'bg-success' : 'bg-danger')))); ?> mb-3">
                                                  <?= htmlspecialchars($row['r_status']); ?>
                                              </h6>
                                              <p class="card-text subject-truncate">
                                                  <?= htmlspecialchars($row['r_subject']); ?>
                                              </p>
                                              <?php
                                              $routeslip_no = $row['r_no'];
                                              $dateQuery = "SELECT MIN(created_at) AS date_created, MAX(created_at) AS last_updated FROM routeslip_history WHERE routeslip_no = ?";
                                              $dateStmt = $conn->prepare($dateQuery);
                                              $dateStmt->bind_param("s", $routeslip_no);
                                              $dateStmt->execute();
                                              $dateResult = $dateStmt->get_result();
                                              $dateRow = $dateResult->fetch_assoc();
                                              $date_created = $dateRow['date_created'] ? date("F j, Y", strtotime($dateRow['date_created'])) : 'N/A';
                                              $last_updated = $dateRow['last_updated'] ? date("F j, Y", strtotime($dateRow['last_updated'])) : 'N/A';
                                              ?>
                                              <div class="mt-3 text-muted">
                                                  <small>Created: <?= htmlspecialchars($date_created); ?></small><br>
                                                  <small>Updated: <?= htmlspecialchars($last_updated); ?></small>
                                              </div>
                                          </div>
                                      </div>
                                  </a>
                              </div>
                          <?php endwhile; ?>
                      </div>
                  <?php else: ?>
                      <div class="empty-state">
                          <i class="bi bi-inbox"></i>
                          <h4>No Pending Routeslips</h4>
                          <p class="text-muted"><?= $isUnassignedView
                              ? 'All pending routeslips already have a focal assigned.'
                              : 'There are no pending routeslips assigned to ' . htmlspecialchars($r_assigned_to) . ' at the moment.' ?></p>
                      </div>
                  <?php endif; ?>
              </div>

              <!-- Completed Routeslips Tab -->
              <div class="tab-pane fade" id="completed" role="tabpanel">
                  <?php if ($completedResult->num_rows > 0): ?>
                      <div class="row row-cols-1 row-cols-md-3 g-4">
                          <?php while ($row = $completedResult->fetch_assoc()): ?>
                              <div class="col">
                                  <a href="routeslip_info.php?r_no=<?= urlencode($row['r_no']); ?>" class="text-decoration-none">
                                      <div class="card clickable-card h-100">
                                          <div class="card-body">
                                              <div class="d-flex justify-content-between align-items-start mb-2">
                                                  <h5 class="card-title mb-0">Routeslip #<?= htmlspecialchars($row['r_no']); ?></h5>
                                                  <h6 class="badge bg-success">Completed</h6>
                                              </div>
                                              <p class="card-text subject-truncate">
                                                  <?= htmlspecialchars($row['r_subject']); ?>
                                              </p>
                                              <?php
                                              $routeslip_no = $row['r_no'];
                                              $dateQuery = "SELECT MIN(created_at) AS date_created, MAX(created_at) AS last_updated FROM routeslip_history WHERE routeslip_no = ?";
                                              $dateStmt = $conn->prepare($dateQuery);
                                              $dateStmt->bind_param("s", $routeslip_no);
                                              $dateStmt->execute();
                                              $dateResult = $dateStmt->get_result();
                                              $dateRow = $dateResult->fetch_assoc();
                                              $date_created = $dateRow['date_created'] ? date("F j, Y", strtotime($dateRow['date_created'])) : 'N/A';
                                              $last_updated = $dateRow['last_updated'] ? date("F j, Y", strtotime($dateRow['last_updated'])) : 'N/A';
                                              ?>
                                              <div class="mt-3 text-muted">
                                                  <small>Created: <?= htmlspecialchars($date_created); ?></small><br>
                                                  <small>Updated: <?= htmlspecialchars($last_updated); ?></small>
                                              </div>
                                          </div>
                                      </div>
                                  </a>
                              </div>
                          <?php endwhile; ?>
                      </div>
                  <?php else: ?>
                      <div class="empty-state">
                          <i class="bi bi-check2-circle"></i>
                          <h4>No Completed Routeslips</h4>
                          <p class="text-muted"><?= $isUnassignedView
                              ? 'No completed routeslips without a focal.'
                              : htmlspecialchars($r_assigned_to) . ' hasn\'t completed any routeslips yet.' ?></p>
                      </div>
                  <?php endif; ?>
              </div>
          </div>
        </div>
        <?php include "js_script.php"; ?>
    </main>
</body>
</html>
<!-- jQuery (Ensure jQuery is included) -->
<script src="https://code.jquery.com/jquery-3.6.0.min.js"></script>

<script type="text/javascript">
$(document).ready(function () {
    // Initialize tooltips
    var tooltipTriggerList = [].slice.call(document.querySelectorAll('[data-bs-toggle="tooltip"]'))
    var tooltipList = tooltipTriggerList.map(function (tooltipTriggerEl) {
        return new bootstrap.Tooltip(tooltipTriggerEl)
    });

    // Store active tab in localStorage
    $('button[data-bs-toggle="tab"]').on('shown.bs.tab', function (e) {
        localStorage.setItem('activeRouteslipTab', $(e.target).attr('id'));
    });

    // Check for stored active tab and show it
    let activeTab = localStorage.getItem('activeRouteslipTab');
    if (activeTab) {
        $('#routeslipTabs button[id="' + activeTab + '"]').tab('show');
    }
});
</script>