<?php
require_once __DIR__ . '/includes/bootstrap.php';
Auth::requireLogin();

$fullname     = $_SESSION['fullname'] ?? '';
$position     = $_SESSION['position'] ?? '';
$role         = (int) Auth::role();
$isSuperAdmin = ($role === ROLE_SUPERADMIN);

$isAssigned = false;

if (!isset($_GET['r_no']) || $_GET['r_no'] === '') {
    http_response_code(400);
    die('No Route Slip Number specified.');
}

$r_no = (string) $_GET['r_no'];

$routeslip = Database::first('SELECT * FROM main WHERE r_no = ?', 's', [$r_no]);
if (!$routeslip) {
    http_response_code(404);
    die('Routeslip not found.');
}

// Access check: Admin/Supervisor/SuperAdmin can view anything. Regular users
// may only view a routeslip where their fullname is in the comma-separated
// r_assigned_to column.
$assignedList = array_map('trim', explode(',', (string) ($routeslip['r_assigned_to'] ?? '')));
$isPrivileged = in_array($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN], true);
$isAssigned   = $isPrivileged || in_array($fullname, $assignedList, true);

if (!$isAssigned) {
    http_response_code(403);
    $_SESSION['error'] = 'You do not have access to this routeslip.';
    redirect('dashboard.php');
}

// Urgency <select> is not submitted (name=urgency_display); the hidden field posts
// name=urgency. If r_urgency is empty, the UI still shows Normal first — keep POST in sync.
$routeslipUrgencyDisplay = trim((string) ($routeslip['r_urgency'] ?? ''));
if ($routeslipUrgencyDisplay === '') {
    $routeslipUrgencyDisplay = 'Normal';
}

// Fetch user list for dropdown
$users = [];
$userQuery = "SELECT fullname FROM users";
try {
    $stmt = $conn->prepare($userQuery);
    $stmt->execute();
    $result = $stmt->get_result();
    while ($row = $result->fetch_assoc()) {
        $users[] = $row;
    }
} catch (Exception $e) {
    die("Error fetching users: " . $e->getMessage());
}

// Convert r_start_date into a DateTime object
$date_started = new DateTime($routeslip['r_start_date']); 
$now = new DateTime(); // Current date
$interval = $date_started->diff($now); // Difference between start date and now
$days_elapsed = $interval->days; // Get total days elapsed

// Define thresholds
$progress_threshold = 1; // Days
$warning_threshold = 2; // Days
$overdue_threshold = 4; // Days

// Determine status
if ($routeslip['r_action_taken'] === 'Completed') { 
    $status_label = "Completed";
    $badge_class = "bg-success";
    if ($days_elapsed >= 3) {
        $badge_class = "bg-danger"; // Mark completed as critical if >3 days
    }
    // Add completion details to the status label
    $status_label .= " • " . date("m/d/Y g:i A", strtotime($routeslip['r_action_completed']));
    $status_label .= " • " . htmlspecialchars($routeslip['r_timeleft']) . " days";
} elseif ($days_elapsed == 0) {
    $status_label = "New";
    $badge_class = "bg-primary";
} elseif ($days_elapsed <= $progress_threshold) {
    $status_label = "In Progress";
    $badge_class = "bg-primary";
} elseif ($days_elapsed < $overdue_threshold) {
    $status_label = "Warning";
    $badge_class = "bg-warning";
} else {
    $status_label = "Overdue";
    $badge_class = "bg-danger";
}

// Show day timer badge if instructions exist and start date is set
$show_day_timer = !empty($routeslip['r_instructions']) && !empty($routeslip['r_start_date']);

?>

<?php
function fetchTableData($conn, $tableName, $columnName) {
    $data = [];
    try {
        $query = "SELECT $columnName FROM $tableName";
        $stmt = $conn->prepare($query);
        $stmt->execute();
        $result = $stmt->get_result();
        while ($row = $result->fetch_assoc()) {
            $data[] = $row;
        }
    } catch (Exception $e) {
        echo "Error fetching data from $tableName: " . $e->getMessage();
    }
    return $data;
}

// Call the function for each table
$docTypes = fetchTableData($conn, 'doc_type', 'document_types');
$urgencyTypes = fetchTableData($conn, 'urgency_type', 'urgency');
$statusTypes = fetchTableData($conn, 'status_type', 'status');
$actionTakenTypes = fetchTableData($conn, 'action_taken_type', 'action_taken');
$papsTags = fetchTableData($conn, 'paps_tag', 'tag');

        // Assuming you have a connection $conn and $r_no (routeslip number) defined
              $history_query = "
                  SELECT h.action, h.created_at AS user_name
                  FROM routeslip_history h
                  JOIN users u ON h.user_id = u.id
                  WHERE h.routeslip_no = ?
                  ORDER BY h.created_at DESC
              ";
              $stmt = $conn->prepare($history_query);
              $stmt->bind_param("s", $r_no);
              $stmt->execute();
              $result = $stmt->get_result();

              // Fetch all the history records
              $history_entries = [];
              while ($row = $result->fetch_assoc()) {
                  $history_entries[] = $row;
              }

?>
<?php include "head.php"; ?>
<link rel="stylesheet" href="../assets/css/routeslip.css">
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
                                    <h1>Routeslip Control # <?= htmlspecialchars($r_no) ?> </h1>
                                    <!-- Display the subject with connected routeslips as badges -->
                                    <p>
                                        <?= htmlspecialchars($routeslip['r_subject']) ?>
                                        <?php
                                        if ($routeslip['r_group_id']) {
                                        // Fetch all routeslips in the same group
                                        $group_id = $routeslip['r_group_id'];
                                        $query = "SELECT r_no FROM main WHERE r_group_id = ? AND r_no != ?";
                                        $stmt = $conn->prepare($query);
                                        $stmt->bind_param("ss", $group_id, $r_no);
                                        $stmt->execute();
                                        $result = $stmt->get_result();

                                        if ($result->num_rows > 0) {
                                            while ($row = $result->fetch_assoc()) {
                                                $connected_r_no = htmlspecialchars($row['r_no']);
                                                echo "<span class='badge bg-primary mx-1 connected-routeslip' data-r-no='{$connected_r_no}'>
                                                        <a href='routeslip_info.php?r_no={$connected_r_no}' 
                                                           style='color: #fff; text-decoration: none;'>
                                                           Routeslip #{$connected_r_no}
                                                        </a>
                                                      </span>";
                                            }
                                            // Add disconnect button if routeslip is connected and user has permission
                                            if ($role != 0) {
                                                echo "<button type='button' class='btn btn-danger btn-sm ms-2' data-bs-toggle='modal' data-bs-target='#disconnectModal'>
                                                        <i class='fas fa-unlink'></i> Disconnect
                                                    </button>";
                                            }
                                        } else {
                                            echo "<span class='badge bg-primary'>No connected routeslips</span>";
                                        }

                                        $stmt->close();
                                    } else {
                                        echo "<span class='badge bg-primary'>No connected routeslips</span>";
                                    }
                                    ?>
                                    </p>
                                </div>
                                <div>
                                  <?php
                                  if (isset($_SESSION['alert'])) {
                                        $alert = $_SESSION['alert'];
                                        echo "<div class='alert alert-{$alert['type']} alert-dismissible fade show' role='alert'>
                                                {$alert['message']}
                                                <button type='button' class='btn-close' data-bs-dismiss='alert' aria-label='Close'></button>
                                              </div>";
                                        unset($_SESSION['alert']); // Clear the alert after displaying
                                    }
                                    ?>
                                </div>
                                <div>
                                    <?php if ($routeslip['r_status'] === 'Duplicate'): ?>
                                        <div class="alert alert-warning">
                                            <strong>Duplicate Routeslip!</strong> This routeslip was mark as Duplicate Routeslip
                                        </div>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
                <?php
                // Determine header class based on urgency
                $urgency = strtolower($routeslip['r_urgency']);
                $header_class = "../assets/images/dashboard/top-header.png"; // Default class

                switch ($urgency) {
                    case "urgent":
                        $header_class = "../assets/images/dashboard/top-header7.png"; // Red for urgent
                        break;
                    case "priority":
                        $header_class = "../assets/images/dashboard/top-header8.png"; // Yellow for priority
                        break;
                    case "normal":
                        $header_class = "../assets/images/dashboard/top-header.png"; // Blue for normal
                        break;
                    case "low":
                        $header_class = "../assets/images/dashboard/top-header6.png"; // Green for low
                        break;
                }
                ?>
                <div class="iq-header-img">
                    <img src="<?= htmlspecialchars($header_class); ?>" alt="header" class="theme-color-default-img img-fluid w-100 h-100 animated-scaleX">
                </div>
            </div>
        </div>
        <div class="conatiner-fluid content-inner mt-n5 py-0">
          <div class="row">
            <div class="col-lg-8">
                <div class="card">
                    <div class="card-header">
                      <h5>  
                          <?php
                          // Determine urgency badge class
                          $urgency_badge_class = "bg-secondary"; // Default class for undefined urgency
                          $urgency_label = "Undefined";

                          switch (strtolower($routeslip['r_urgency'])) {
                              case "urgent":
                                  $urgency_badge_class = "bg-danger"; // Red for urgent
                                  $urgency_label = "URGENT";
                                  break;
                              case "priority":
                                  $urgency_badge_class = "bg-secondary"; // Yellow for priority
                                  $urgency_label = "PRIORITY";
                                  break;
                              case "normal":
                                  $urgency_badge_class = "bg-primary"; // Blue for normal
                                  $urgency_label = "NORMAL";
                                  break;
                              case "low":
                                  $urgency_badge_class = "bg-success"; // Green for low
                                  $urgency_label = "LOW";
                                  break;
                              default:
                                  $urgency_badge_class = "bg-primary"; // Green for low
                                  $urgency_label = "NORMAL";
                          }
                          ?>
                          Routeslip Information 
                          <span class="badge <?= $badge_class; ?>">
                              <?= htmlspecialchars($status_label); ?>
                          </span>
                          <?php if($show_day_timer && $routeslip['r_action_taken'] !== 'Completed'): ?>
                              <span class="badge bg-info">
                                  <i class="fas fa-clock"></i> <?= $days_elapsed ?> day(s) started
                              </span>
                          <?php endif; ?>
                          <span class="badge <?= htmlspecialchars($urgency_badge_class); ?>">
                              <?= htmlspecialchars($urgency_label); ?>
                          </span>
                          <?php if($routeslip['r_status'] === "Duplicate"): ?>
                          <span class="badge bg-warning">
                              DUPLICATE ROUTESLIP
                          </span>
                      <?php endif; ?>
                          
                      </h5>
                        <div class="bd-example">
                          <div class="tab-content" id="pills-tabContent">
                              <div class="tab-pane fade show active" id="pills-home1" role="tabpanel"
                                  aria-labelledby="pills-home-tab1">    
                                  <div class="card-body">
                                      <form action="update_routeslip.php" method="POST" enctype="multipart/form-data">
                                    <?= Auth::csrfField() ?>
                                    <!-- Display Routeslip Details -->
                                        <input type="hidden" name="routeslip_no" value="<?= htmlspecialchars($r_no) ?>">

                                        <?php if ($isSuperAdmin): ?>
                                        <!-- =========================================================
                                             SUPERADMIN ADVANCED EDIT — fields not visible to regular
                                             roles. Posting any of these requires role 3. Renaming
                                             "New Routeslip Number" cascades atomically across
                                             main, routeslip_history, routeslip_assigned_focals,
                                             events, and notifications.
                                             ========================================================= -->
                                        <div class="alert alert-danger d-flex align-items-center mb-3" role="alert">
                                            <i class="fas fa-user-shield fa-lg me-2"></i>
                                            <div>
                                                <strong>SuperAdmin advanced edit is enabled.</strong>
                                                Fields below let you change the routeslip number and
                                                normally-locked metadata. Renaming the number updates
                                                all linked history, focal assignments, events, and
                                                notifications in one transaction.
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label fw-bold text-danger" for="sa_new_r_no">
                                                    New Routeslip Number
                                                    <small class="text-muted fw-normal">(cascades)</small>
                                                </label>
                                                <input type="text" class="form-control" id="sa_new_r_no"
                                                       name="sa_new_r_no" value="<?= htmlspecialchars($r_no) ?>" maxlength="100">
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="sa_r_division">Division</label>
                                                <input type="text" class="form-control" id="sa_r_division"
                                                       name="sa_r_division" value="<?= htmlspecialchars($routeslip['r_division'] ?? '') ?>">
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="sa_r_group_id">Group ID</label>
                                                <input type="text" class="form-control" id="sa_r_group_id"
                                                       name="sa_r_group_id" value="<?= htmlspecialchars($routeslip['r_group_id'] ?? '') ?>">
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="sa_r_subject">Subject</label>
                                                <textarea class="form-control" id="sa_r_subject" name="sa_r_subject" rows="2"><?= htmlspecialchars($routeslip['r_subject'] ?? '') ?></textarea>
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="sa_r_to_for">To / For</label>
                                                <textarea class="form-control" id="sa_r_to_for" name="sa_r_to_for" rows="2"><?= htmlspecialchars($routeslip['r_to_for'] ?? '') ?></textarea>
                                            </div>
                                        </div>
                                        <?php endif; ?>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <div class="multi-select-container">
                                                <label for="focalAssigned" class="form-label">Focal Assigned</label>
                                                <?php if ($role == 1 || $role == 2 || $isSuperAdmin): ?>
                                                <select id="focalAssigned" class="form-control" <?= (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed') ? 'disabled' : ''?> required>
                                                    <option value="" disabled selected>Select a focal</option>
                                                    <?php foreach ($users as $user): ?>
                                                        <option value="<?= htmlspecialchars($user['fullname']) ?>">
                                                            <?= htmlspecialchars($user['fullname']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php else: ?>
                                                <?php endif; ?>
                                                <div id="assignedFocals" class="tags-container mt-2">
                                                    <!-- Dynamically added focal tags will appear here -->
                                                </div>
                                            </div>

                                            <!-- Hidden input to store assigned focals -->
                                            <input type="hidden" name="focal_assigned" id="focalAssignedInput" value="">
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label for="received" class="form-label">
                                                    Received (Date and Time)
                                                    <?php if ($isSuperAdmin): ?>
                                                        <small class="text-danger">(editable as SuperAdmin)</small>
                                                    <?php endif; ?>
                                                </label>
                                                <?php if ($isSuperAdmin): ?>
                                                    <div class="d-flex gap-2">
                                                        <input type="text" class="form-control"
                                                               name="sa_r_document_received_date"
                                                               value="<?= htmlspecialchars($routeslip['r_document_received_date'] ?? '') ?>"
                                                               placeholder="e.g. 01/05/2026">
                                                        <input type="text" class="form-control"
                                                               name="sa_r_document_received_time"
                                                               value="<?= htmlspecialchars($routeslip['r_document_received_time'] ?? '') ?>"
                                                               placeholder="e.g. 10:10 AM">
                                                    </div>
                                                <?php else: ?>
                                                    <input
                                                        type="datetime-local"
                                                        class="form-control"
                                                        id="received"
                                                        name="received"
                                                        value="<?= date('Y-m-d\TH:i', strtotime(($routeslip['r_document_received_date'] ?? '') . ' ' . ($routeslip['r_document_received_time'] ?? ''))) ?>"
                                                        disabled>
                                                <?php endif; ?>
                                            </div>
                                            <div class="col">
                                                <label for="documentType" class="form-label">
                                                    Document Type
                                                    <?php if ($isSuperAdmin): ?><small class="text-danger">(editable)</small><?php endif; ?>
                                                </label>
                                                <select class="form-control" id="documentType"
                                                        name="<?= $isSuperAdmin ? 'sa_r_document_type' : 'document_type' ?>"
                                                        <?= $isSuperAdmin ? '' : 'disabled' ?>>
                                                    <?php
                                                    $currentDocType = (string) ($routeslip['r_document_type'] ?? '');
                                                    $docTypeValues = array_values(array_filter(array_column($docTypes, 'document_types')));
                                                    $hasCurrentDocType = $currentDocType !== '' && in_array($currentDocType, $docTypeValues, true);
                                                    ?>
                                                    <option value="" <?= $currentDocType === '' ? 'selected' : '' ?>>—</option>
                                                    <?php if ($currentDocType !== '' && !$hasCurrentDocType): ?>
                                                        <option value="<?= htmlspecialchars($currentDocType) ?>" selected><?= htmlspecialchars($currentDocType) ?></option>
                                                    <?php endif; ?>
                                                    <?php foreach ($docTypes as $dtRow):
                                                        $dtVal = (string) ($dtRow['document_types'] ?? '');
                                                        if ($dtVal === '') {
                                                            continue;
                                                        }
                                                        ?>
                                                        <option value="<?= htmlspecialchars($dtVal) ?>" <?= $currentDocType === $dtVal ? 'selected' : '' ?>><?= htmlspecialchars($dtVal) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col">
                                              <label for="urgency" class="form-label">Urgency</label>
                                              <select class="form-control" id="urgency" name="urgency_display" <?= $role != 0 ? '' : 'disabled'?> <?= (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed') ? 'disabled' : ''?>>
                                                  <option value="Normal" <?= $routeslipUrgencyDisplay === 'Normal' ? 'selected' : '' ?>>Normal</option>
                                                  <option value="Low" <?= $routeslipUrgencyDisplay === 'Low' ? 'selected' : '' ?>>Low</option>
                                                  <option value="Urgent" <?= $routeslipUrgencyDisplay === 'Urgent' ? 'selected' : '' ?>>Urgent</option>
                                                  <option value="Priority" <?= $routeslipUrgencyDisplay === 'Priority' ? 'selected' : '' ?>>Priority</option>
                                              </select> 
                                              <!-- Hidden input to store the actual urgency value -->
                                              <input type="hidden" name="urgency" id="urgency_hidden" value="<?= htmlspecialchars($routeslipUrgencyDisplay) ?>">
                                          </div>

                                          <script>
                                          document.addEventListener('DOMContentLoaded', function () {
                                              const urgencySelect = document.getElementById('urgency');
                                              const urgencyHidden = document.getElementById('urgency_hidden');
                                              urgencyHidden.value = urgencySelect.value;

                                              urgencySelect.addEventListener('change', function () {
                                                  urgencyHidden.value = urgencySelect.value;
                                              });
                                          });
                                          </script>
                                        </div>
                                        <div class="row mb-3">
                                          <div class="col">
                                                <label for="papsTag" class="form-label">
                                                    PAPs Tag
                                                    <?php if ($isSuperAdmin): ?><small class="text-danger">(editable)</small><?php endif; ?>
                                                </label>
                                                <select class="form-control" id="papsTag"
                                                        name="<?= $isSuperAdmin ? 'sa_r_paps_tag' : 'paps_tag' ?>"
                                                        <?= $isSuperAdmin ? '' : 'disabled' ?>>
                                                    <?php
                                                    $currentPapsTag = (string) ($routeslip['r_paps_tag'] ?? '');
                                                    $papsTagValues = array_values(array_filter(array_column($papsTags, 'tag')));
                                                    $hasCurrentPapsTag = $currentPapsTag !== '' && in_array($currentPapsTag, $papsTagValues, true);
                                                    ?>
                                                    <option value="" <?= $currentPapsTag === '' ? 'selected' : '' ?>>—</option>
                                                    <?php if ($currentPapsTag !== '' && !$hasCurrentPapsTag): ?>
                                                        <option value="<?= htmlspecialchars($currentPapsTag) ?>" selected><?= htmlspecialchars($currentPapsTag) ?></option>
                                                    <?php endif; ?>
                                                    <?php foreach ($papsTags as $ptRow):
                                                        $ptVal = (string) ($ptRow['tag'] ?? '');
                                                        if ($ptVal === '') {
                                                            continue;
                                                        }
                                                        ?>
                                                        <option value="<?= htmlspecialchars($ptVal) ?>" <?= $currentPapsTag === $ptVal ? 'selected' : '' ?>><?= htmlspecialchars($ptVal) ?></option>
                                                    <?php endforeach; ?>
                                                </select>
                                            </div>
                                            <div class="col">
                                                <label for="memoNo" class="form-label">
                                                    Memo No.
                                                    <?php if ($isSuperAdmin): ?><small class="text-danger">(editable)</small><?php endif; ?>
                                                </label>
                                                <input type="text" class="form-control" id="memoNo"
                                                       name="<?= $isSuperAdmin ? 'sa_r_memo_no' : 'memo_no' ?>"
                                                       value="<?= htmlspecialchars($routeslip['r_memo_no']) ?>"
                                                       <?= $isSuperAdmin ? '' : 'disabled' ?>>
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="from">
                                                    From
                                                    <?php if ($isSuperAdmin): ?><small class="text-danger">(editable)</small><?php endif; ?>
                                                </label>
                                              <input type="text" class="form-control" id="from"
                                                     name="<?= $isSuperAdmin ? 'sa_r_from' : 'from' ?>"
                                                     value="<?= htmlspecialchars($routeslip['r_from']) ?>"
                                                     <?= $isSuperAdmin ? '' : 'disabled' ?>>
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="signatory">
                                                    Signatory
                                                    <?php if ($isSuperAdmin): ?><small class="text-danger">(editable)</small><?php endif; ?>
                                                </label>
                                             <input type="text" class="form-control" id="signatory"
                                                    name="<?= $isSuperAdmin ? 'sa_r_signatory' : 'signatory' ?>"
                                                    value="<?= htmlspecialchars($routeslip['r_signatory']) ?>"
                                                    <?= $isSuperAdmin ? '' : 'disabled' ?>>
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="dateDocs">
                                                    Date of Documents
                                                    <?php if ($isSuperAdmin): ?><small class="text-danger">(editable)</small><?php endif; ?>
                                                </label>
                                                <?php if ($isSuperAdmin): ?>
                                                    <input type="text" class="form-control" id="dateDocs"
                                                           name="sa_r_date_documents"
                                                           value="<?= htmlspecialchars($routeslip['r_date_documents'] ?? '') ?>"
                                                           placeholder="YYYY-MM-DD or MM/DD/YYYY">
                                                <?php else: ?>
                                                    <input type="date" class="form-control" id="dateDocs"
                                                           name="date_documents"
                                                           value="<?= date('Y-m-d', strtotime($routeslip['r_date_documents'] ?? 'now')) ?>" disabled>
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="reference">Reference</label>
                                                <textarea style="height: auto;" class="form-control" id="reference" name="reference" height="100" <?= (!$isSuperAdmin && ($routeslip['r_action_taken'] == 'Completed' || $role == 0)) ? 'disabled' : ''?>><?= htmlspecialchars($routeslip['r_reference'] ?? '') ?></textarea>
                                                <div>
                                                <!-- Hidden input to retain value when disabled -->
                                                <?php if (!$isSuperAdmin && ($routeslip['r_action_taken'] == 'Completed' || $role == 0)): ?>
                                                    <input type="hidden" name="reference" value="<?= htmlspecialchars($routeslip['r_reference'] ?? '') ?>">
                                                <?php endif; ?>
                                                <?php
                                                        // Check if there are multiple reference links
                                                        if (!empty($routeslip['r_reference'])) {
                                                            // Find all links (Google Drive, Google Docs, or any external links)
                                                            preg_match_all('/https?:\/\/[^\s]+/', $routeslip['r_reference'], $matches);

                                                            if (!empty($matches[0])) {
                                                                echo '<div class="reference-links">';
                                                                foreach ($matches[0] as $link) {
                                                                    echo '<a href="' . htmlspecialchars($link) . '" class="btn btn-secondary btn-sm reference-btn d-flex align-items-center" target="_blank">
                                                                            <i class="fas fa-link me-1"></i> Open Reference
                                                                          </a>';
                                                                }
                                                                echo '</div>';
                                                            }
                                                        }
                                                ?>
                                                </div>

                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="drafts" <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : '' ?>>Drafts</label>
                                                <div class="file-preview-wrapper" style="position: relative;">
                                                    <textarea class="form-control expandable-textarea" id="drafts" name="drafts" 
                                                        <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : 'style="height: 100px; transition: height 0.3s ease;"' ?> 
                                                        <?= (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed') ? 'disabled' : ''?>><?= htmlspecialchars($routeslip['r_drafts'] ?? '') ?></textarea>
                                                    <?php if (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed'): ?>
                                                        <input type="hidden" name="drafts" value="<?= htmlspecialchars($routeslip['r_drafts'] ?? '') ?>">
                                                    <?php endif; ?>

                                                    <?php
                                                    // Check if there are multiple Google Docs links
                                                    if (!empty($routeslip['r_drafts'])) {
                                                        // Find all Google Docs links
                                                        preg_match_all('/https?:\/\/docs\.google\.com\/document\/d\/([a-zA-Z0-9-_]+)/', $routeslip['r_drafts'], $matches);

                                                        if (!empty($matches[1])) {
                                                            echo '<div class="google-docs-links mt-2">';
                                                            foreach ($matches[1] as $fileId) {
                                                                $embedLink = "https://docs.google.com/document/d/$fileId/edit";
                                                                echo '<a href="' . htmlspecialchars($embedLink) . '" class="btn btn-primary btn-sm google-docs-btn d-flex align-items-center" target="_blank">
                                                                        <i class="fas fa-file-alt me-1"></i> Click to View
                                                                      </a>';
                                                            }
                                                            echo '</div>';
                                                        }
                                                    }
                                                    ?>

                                                    <style>
                                                    .expandable-textarea {
                                                        resize: none;
                                                        transition: height 0.3s ease;
                                                    }
                                                    .expandable-textarea.expanded {
                                                        height: 300px !important;
                                                    }
                                                    .google-docs-links {
                                                        margin-top: 10px;
                                                    }
                                                    .google-docs-btn {
                                                        margin: 5px 0;
                                                    }
                                                    </style>

                                                    <script>
                                                    document.addEventListener('DOMContentLoaded', function() {
                                                        const textareas = document.querySelectorAll('.expandable-textarea');
                                                        
                                                        textareas.forEach(textarea => {
                                                            // Expand on click/focus
                                                            textarea.addEventListener('click', function() {
                                                                if (!this.disabled) {
                                                                    this.classList.add('expanded');
                                                                }
                                                            });
                                                            
                                                            textarea.addEventListener('focus', function() {
                                                                if (!this.disabled) {
                                                                    this.classList.add('expanded');
                                                                }
                                                            });

                                                            // Collapse when clicking outside
                                                            document.addEventListener('click', function(event) {
                                                                if (!textarea.contains(event.target) && !textarea.disabled) {
                                                                    // Only collapse if the textarea is not focused
                                                                    if (document.activeElement !== textarea) {
                                                                        textarea.classList.remove('expanded');
                                                                    }
                                                                }
                                                            });

                                                            // Prevent collapse when typing
                                                            textarea.addEventListener('input', function() {
                                                                if (!this.disabled) {
                                                                    this.classList.add('expanded');
                                                                }
                                                            });
                                                        });
                                                    });
                                                    </script>
                                                </div>
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="scannedCopy" <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : '' ?>>Scanned Copy</label>
                                                <div class="file-preview-wrapper" style="position: relative;">
                                                    <textarea class="form-control expandable-textarea" id="scannedCopy" name="scanned_copy" 
                                                        <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : 'style="height: 100px; transition: height 0.3s ease;"' ?> 
                                                        <?= (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed') ? 'disabled' : ''?>><?= htmlspecialchars($routeslip['r_scanned_copy'] ?? '') ?></textarea>
                                                    <?php if (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed'): ?>
                                                        <input type="hidden" name="scanned_copy" value="<?= htmlspecialchars($routeslip['r_scanned_copy'] ?? '') ?>">    
                                                    <?php endif; ?>
                                                    
                                                    <?php
                                                    // Check if there are multiple Google Drive links
                                                    if (!empty($routeslip['r_scanned_copy'])) {
                                                        // Find all Google Drive file links
                                                        preg_match_all('/https?:\/\/drive\.google\.com\/file\/d\/([a-zA-Z0-9-_]+)/', $routeslip['r_scanned_copy'], $matches);

                                                        if (!empty($matches[1])) {
                                                            echo '<div class="google-drive-links mt-2">';
                                                            foreach ($matches[1] as $fileId) {
                                                                $embedLink = "https://drive.google.com/file/d/$fileId/view";
                                                                echo '<a href="' . htmlspecialchars($embedLink) . '" class="btn btn-success btn-sm google-drive-btn d-flex align-items-center" target="_blank">
                                                                        <i class="fas fa-file-alt me-1"></i> View File
                                                                      </a>';
                                                            }
                                                            echo '</div>';
                                                        }
                                                    }
                                                    ?>
                                                </div>
                                            </div>
                                        </div>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="status" <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : '' ?>>Status</label>
                                                <select class="form-control" id="stats" name="status" <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : '' ?> <?= (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed') ? 'disabled' : ''?> required>
                                                        <option value=""></option>
                                                    <?php foreach ($statusTypes as $statusType): ?>
                                                        <option value="<?= htmlspecialchars($statusType['status']) ?>"
                                                            <?= $statusType['status'] == $routeslip['r_status'] ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($statusType['status']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed'): ?>
                                                    <input type="hidden" name="status" id="status_hidden" value="<?= htmlspecialchars($routeslip['r_status']) ?>">
                                                <?php endif; ?>
                                              </div>

                                              <script>
                                              document.addEventListener('DOMContentLoaded', function () {
                                                  const statusSelect = document.getElementById('status');
                                                  const ustatusHidden = document.getElementById('status_hidden');

                                                  // When user changes the select, update the hidden field
                                                  statusSelect.addEventListener('change', function () {
                                                      statusHidden.value = statusSelect.value;
                                                  });
                                              });
                                              </script>
                                            <div class="col">
                                                <label class="form-label" for="actionsTaken" <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : '' ?>>Action Taken</label>
                                                <select class="form-control" id="actionsTaken" name="actions_taken" <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : '' ?> <?= $routeslip['r_action_taken'] == 'Completed' && $role == 0 || $role == 0 ? 'disabled' : '' ?> required>
                                                        <option value=""></option>
                                                    <?php foreach ($actionTakenTypes as $actionTakenType): ?>
                                                        <option value="<?= htmlspecialchars($actionTakenType['action_taken']) ?>"
                                                            <?= $actionTakenType['action_taken'] == $routeslip['r_action_taken'] ? 'selected' : '' ?>>
                                                            <?= htmlspecialchars($actionTakenType['action_taken']) ?>
                                                        </option>
                                                    <?php endforeach; ?>
                                                </select>
                                                <?php if (!$isSuperAdmin && (($routeslip['r_action_taken'] == 'Completed' && $role == 0) || $role == 0)): ?>
                                                    <input type="hidden" name="actions_taken" value="<?= htmlspecialchars($routeslip['r_action_taken']) ?>">
                                                <?php endif; ?>
                                            </div>
                                        </div>

                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="instruction">Instruction</label>
                                                <textarea class="form-control" name="instruction" style="display: none;" required><?= htmlspecialchars($routeslip['r_instructions'])?></textarea>
                                                <textarea class="form-control" id="instruction" name="instruction" <?= $role == 0 ? 'disabled' : ''?> <?= (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed') ? 'disabled' : ''?> required><?= htmlspecialchars($routeslip['r_instructions'])?></textarea>
                                            </div>
                                        </div>

                                        <!-- Add Remarks Section -->
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label for="remarks" class="form-label">Remarks</label>
                                                <textarea class="form-control" id="remarks" name="remarks" rows="4" placeholder="Add any remarks... Use @ to mention users" 
                                                    <?= $routeslip['r_instructions'] == '' ? 'style="display:none;"' : '' ?> 
                                                    <?= (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed') ? 'disabled' : ''?>
                                                ><?= htmlspecialchars($routeslip['remarks'] ?? '') ?></textarea>
                                                
                                                <?php if (!$isSuperAdmin && $routeslip['r_action_taken'] == 'Completed'): ?>
                                                    <input type="hidden" name="remarks" value="<?= htmlspecialchars($routeslip['remarks'] ?? '') ?>">
                                                <?php endif; ?>
                                            </div>
                                        </div>
                                        <!-- Connect Routeslips Button -->
                                        <div class="row mb-3">
                                            <div class="col">
                                                <button type="button" class="btn btn-info" data-bs-toggle="modal" data-bs-target="#connectRouteslipsModal" <?= $role == 0 ? 'style="display:none;"' : '' ?>>
                                                    Connect Routeslips
                                                </button>
                                            </div>
                                        </div>

                                        <!-- Connect Routeslips Modal -->
                                        <div class="modal fade" id="connectRouteslipsModal" tabindex="-1" aria-labelledby="connectRouteslipsModalLabel" aria-hidden="true">
                                            <div class="modal-dialog modal-lg">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="connectRouteslipsModalLabel">Connect Routeslips</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="mb-3">
                                                            <label for="searchRouteslip" class="form-label">Search by Routeslip No. or Subject</label>
                                                            <input type="text" class="form-control" id="searchRouteslip" placeholder="Enter routeslip number or subject">
                                                        </div>
                                                        <div id="searchResults" class="list-group">
                                                            <!-- Search results will be displayed here -->
                                                        </div>
                                                        <div id="selectedRouteslips" class="mt-3">
                                                            <h6>Selected Routeslips:</h6>
                                                            <ul class="list-group" id="selectedRouteslipsList">
                                                            </ul>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                        <button type="button" class="btn btn-primary" id="connectButton">Connect</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <script>
                                        document.addEventListener('DOMContentLoaded', function() {
                                            const searchInput = document.getElementById('searchRouteslip');
                                            const searchResults = document.getElementById('searchResults');
                                            const selectedList = document.getElementById('selectedRouteslipsList');
                                            const connectButton = document.getElementById('connectButton');
                                            let selectedRouteslips = new Set();
                                            const currentRouteslip = '<?= $r_no ?>';

                                            // Search functionality with modified AJAX call
                                            searchInput.addEventListener('input', function() {
                                                const query = this.value.trim();
                                                if (query.length >= 2) {
                                                    $.ajax({
                                                        url: 'search_routeslips.php',
                                                        method: 'POST',
                                                        data: { search: query },
                                                        dataType: 'json',
                                                        success: function(data) {
                                                            searchResults.innerHTML = '';
                                                            if (data && data.length > 0) {
                                                                data.forEach(result => {
                                                                    if (result.r_no !== currentRouteslip && !selectedRouteslips.has(result.r_no)) {
                                                                        const item = document.createElement('a');
                                                                        item.href = '#';
                                                                        item.className = 'list-group-item list-group-item-action';
                                                                        item.innerHTML = `
                                                                            <div class="d-flex justify-content-between align-items-center">
                                                                                <div>
                                                                                    <strong>Routeslip #${result.r_no}</strong>
                                                                                    <span class="badge bg-${getStatusBadgeClass(result.r_status)}">${result.r_status}</span><br>
                                                                                    <small class="text-muted">From: ${result.r_from}</small><br>
                                                                                    <small>${result.r_subject}</small><br>
                                                                                    <small class="text-muted">Date: ${result.r_date}</small>
                                                                                </div>
                                                                                <button type="button" class="btn btn-sm btn-primary">Select</button>
                                                                            </div>
                                                                        `;
                                                                        item.onclick = function(e) {
                                                                            e.preventDefault();
                                                                            addToSelected(result);
                                                                        };
                                                                        searchResults.appendChild(item);
                                                                    }
                                                                });
                                                            } else {
                                                                searchResults.innerHTML = '<div class="list-group-item">No results found</div>';
                                                            }
                                                        },
                                                        error: function(xhr, status, error) {
                                                            console.error('Search error:', error);
                                                            searchResults.innerHTML = '<div class="list-group-item text-danger">Error performing search</div>';
                                                        }
                                                    });
                                                } else {
                                                    searchResults.innerHTML = '';
                                                }
                                            });

                                            // Helper function to determine badge class based on status
                                            function getStatusBadgeClass(status) {
                                                switch(status.toLowerCase()) {
                                                    case 'completed':
                                                        return 'success';
                                                    case 'in progress':
                                                        return 'primary';
                                                    case 'pending':
                                                        return 'warning';
                                                    case 'urgent':
                                                        return 'danger';
                                                    default:
                                                        return 'secondary';
                                                }
                                            }

                                            function addToSelected(result) {
                                                if (!selectedRouteslips.has(result.r_no)) {
                                                    selectedRouteslips.add(result.r_no);
                                                    const li = document.createElement('li');
                                                    li.className = 'list-group-item d-flex justify-content-between align-items-center';
                                                    li.innerHTML = `
                                                        <div>
                                                            <strong>Routeslip #${result.r_no}</strong><br>
                                                            <small>${result.r_subject}</small>
                                                        </div>
                                                        <button type="button" class="btn btn-sm btn-danger" onclick="removeSelected('${result.r_no}')">
                                                            Remove
                                                        </button>
                                                    `;
                                                    selectedList.appendChild(li);
                                                    searchResults.innerHTML = '';
                                                    searchInput.value = '';
                                                }
                                            }

                                            // Make removeSelected function globally accessible
                                            window.removeSelected = function(r_no) {
                                                selectedRouteslips.delete(r_no);
                                                const items = selectedList.getElementsByTagName('li');
                                                for (let item of items) {
                                                    if (item.textContent.includes(r_no)) {
                                                        item.remove();
                                                        break;
                                                    }
                                                }
                                            };

                                            // Connect button functionality
                                            connectButton.addEventListener('click', function() {
                                                if (selectedRouteslips.size === 0) {
                                                    alert('Please select at least one routeslip to connect');
                                                    return;
                                                }

                                                const csrfField = typeof window.CSRF_FIELD !== 'undefined' ? window.CSRF_FIELD : '_csrf';
                                                const data = {
                                                    current_routeslip: currentRouteslip,
                                                    selected_routeslips: Array.from(selectedRouteslips),
                                                    [csrfField]: typeof window.CSRF_TOKEN !== 'undefined' ? window.CSRF_TOKEN : ''
                                                };

                                                $.ajax({
                                                    url: 'connect_routeslips.php',
                                                    method: 'POST',
                                                    data: JSON.stringify(data),
                                                    contentType: 'application/json',
                                                    dataType: 'json',
                                                    headers: {
                                                        'X-CSRF-Token': typeof window.CSRF_TOKEN !== 'undefined' ? window.CSRF_TOKEN : ''
                                                    },
                                                    success: function(response) {
                                                        if (response.success) {
                                                            alert('Routeslips connected successfully!');
                                                            location.reload();
                                                        } else {
                                                            alert('Error: ' + response.message);
                                                        }
                                                    },
                                                    error: function(xhr, status, error) {
                                                        console.error('Connection error:', error);
                                                        alert('An error occurred while connecting routeslips');
                                                    }
                                                });
                                            });
                                        });
                                        </script>
                                        <?php if ($isSuperAdmin): ?>
                                        <!-- SuperAdmin: timing / completion fields -->
                                        <hr>
                                        <h6 class="text-danger"><i class="fas fa-user-shield me-1"></i> SuperAdmin: timing &amp; completion overrides</h6>
                                        <div class="row mb-3">
                                            <div class="col">
                                                <label class="form-label" for="sa_r_start_date">Start Date</label>
                                                <input type="text" class="form-control" id="sa_r_start_date"
                                                       name="sa_r_start_date"
                                                       value="<?= htmlspecialchars($routeslip['r_start_date'] ?? '') ?>"
                                                       placeholder="YYYY-MM-DD HH:MM:SS">
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="sa_r_action_taken_date">Action Taken Date</label>
                                                <input type="text" class="form-control" id="sa_r_action_taken_date"
                                                       name="sa_r_action_taken_date"
                                                       value="<?= htmlspecialchars($routeslip['r_action_taken_date'] ?? '') ?>"
                                                       placeholder="YYYY-MM-DD or MM/DD/YYYY">
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="sa_r_action_completed">Action Completed</label>
                                                <input type="text" class="form-control" id="sa_r_action_completed"
                                                       name="sa_r_action_completed"
                                                       value="<?= htmlspecialchars($routeslip['r_action_completed'] ?? '') ?>"
                                                       placeholder="YYYY-MM-DD HH:MM:SS">
                                            </div>
                                            <div class="col">
                                                <label class="form-label" for="sa_r_timeleft">Days Left</label>
                                                <input type="text" class="form-control" id="sa_r_timeleft"
                                                       name="sa_r_timeleft"
                                                       value="<?= htmlspecialchars($routeslip['r_timeleft'] ?? '') ?>">
                                            </div>
                                        </div>
                                        <?php endif; ?>

                                        <!-- Update Button - Disabled for Unassigned Users -->
                                        <div class="d-flex justify-content-end">
                                            <button type="button" class="btn btn-success" data-bs-toggle="modal" data-bs-target="#generateRouteslipModal" id="generateRouteslipBtn" <?= $routeslip['r_instructions'] != '' ? '' : 'style="display: none;"'; ?> <?= $role != 0 ? '' : 'style="display: none;"'; ?>>
                                                Generate Routeslip Form
                                            </button>
                                            <button type="button" class="btn btn-primary ms-3" id="updateButton" <?= $isAssigned ? '' : 'style="display: none;"'; ?>>Update Routeslip</button>
                                        </div>

                                        <!-- Generate Routeslip Modal -->
                                        <div class="modal fade" id="generateRouteslipModal" tabindex="-1" aria-labelledby="generateRouteslipModalLabel" aria-hidden="true">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="generateRouteslipModalLabel">Generate Routeslip</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <p>Choose how you want to generate the routeslip:</p>
                                                        <div class="d-grid gap-2">
                                                            <a href="generate_routeslip.php?r_no=<?= htmlspecialchars($r_no); ?>&print_only=1" target="_blank" class="btn btn-primary">
                                                                <i class="fas fa-print me-2"></i>Print Routeslip Form
                                                            </a>
                                                            <button type="button" class="btn btn-success" id="updateReferenceBtn">
                                                                <i class="fas fa-sync me-2"></i>Update File From Reference with Routeslips
                                                            </button>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Success Update Modal -->
                                        <div class="modal fade" id="successUpdateModal" tabindex="-1" aria-labelledby="successUpdateModalLabel" aria-hidden="true">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="successUpdateModalLabel">Success!</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        <div class="text-center mb-4">
                                                            <i class="fas fa-check-circle text-success" style="font-size: 48px;"></i>
                                                            <h4 class="mt-3">File Successfully Updated!</h4>
                                                        </div>
                                                        <div class="reference-links">
                                                            <?php
                                                            if (!empty($routeslip['r_reference'])) {
                                                                $links = explode(',', $routeslip['r_reference']);
                                                                foreach ($links as $link) {
                                                                    $link = trim($link);
                                                                    if (preg_match('/drive\.google\.com\/file\/d\/([a-zA-Z0-9_-]+)/', $link, $matches)) {
                                                                        $fileId = $matches[1];
                                                                        $viewLink = "https://drive.google.com/file/d/$fileId/view";
                                                                        echo '<a href="' . htmlspecialchars($viewLink) . '" class="btn btn-primary w-100 mb-2" target="_blank">
                                                                                <i class="fas fa-external-link-alt me-2"></i>View Updated File
                                                                              </a>';
                                                                    }
                                                                }
                                                            }
                                                            ?>
                                                        </div>
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Close</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <!-- Confirmation Modal for Update Button -->
                                        <div class="modal fade" id="confirmModal" tabindex="-1" aria-labelledby="confirmModalLabel" aria-hidden="true">
                                            <div class="modal-dialog">
                                                <div class="modal-content">
                                                    <div class="modal-header">
                                                        <h5 class="modal-title" id="confirmModalLabel">Confirm Update</h5>
                                                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                                                    </div>
                                                    <div class="modal-body">
                                                        Are you sure you want to update this routeslip?
                                                    </div>
                                                    <div class="modal-footer">
                                                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                                                        <button type="button" class="btn btn-primary" id="confirmSubmit">Yes, Update</button>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>

                                        <script>
                                        document.addEventListener('DOMContentLoaded', function() {
                                            // Update Button Modal Logic
                                            const updateButton = document.getElementById("updateButton");
                                            const confirmSubmit = document.getElementById("confirmSubmit");
                                            const confirmModal = new bootstrap.Modal(document.getElementById('confirmModal'));

                                            // Show confirmation modal when update button is clicked
                                            updateButton.addEventListener("click", function (event) {
                                                confirmModal.show();
                                            });

                                            // Handle form submission when confirmed
                                            confirmSubmit.addEventListener("click", function () {
                                                // Change button text and disable
                                                confirmSubmit.innerHTML = `
                                                    <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                                                    Updating...
                                                `;
                                                confirmSubmit.disabled = true;
                                                updateButton.disabled = true;

                                                // Hide modal and submit form after a short delay
                                                setTimeout(() => {
                                                    confirmModal.hide();
                                                    updateButton.innerHTML = `
                                                        <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                                                        Updating...
                                                    `;
                                                    updateButton.closest("form").submit();
                                                }, 1000);
                                            });

                                            // Generate Routeslip Modal Logic
                                            const updateReferenceBtn = document.getElementById('updateReferenceBtn');
                                            const generateRouteslipModal = new bootstrap.Modal(document.getElementById('generateRouteslipModal'));
                                            const successUpdateModal = new bootstrap.Modal(document.getElementById('successUpdateModal'));

                                            updateReferenceBtn.addEventListener('click', function() {
                                                // Show loading state
                                                updateReferenceBtn.innerHTML = `
                                                    <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
                                                    Updating...
                                                `;
                                                updateReferenceBtn.disabled = true;

                                                // Open the routeslip generation in a new tab
                                                const updateWindow = window.open(`generate_routeslip.php?r_no=<?= htmlspecialchars($r_no); ?>`, '_blank');

                                                // Check if the update was successful
                                                const checkUpdateStatus = setInterval(() => {
                                                    if (updateWindow.closed) {
                                                        clearInterval(checkUpdateStatus);
                                                        generateRouteslipModal.hide();
                                                        successUpdateModal.show();
                                                        // Reset button state
                                                        updateReferenceBtn.innerHTML = `
                                                            <i class="fas fa-sync me-2"></i>Update File From Reference with Routeslips
                                                        `;
                                                        updateReferenceBtn.disabled = false;
                                                    }
                                                }, 1000);
                                            });
                                        });
                                        </script>
                                      </form>
                                  </div>
                              </div>
                          </div>
                      </div>
                    </div>
                </div>
            </div>
            <?php
            // Function to wrap URLs in <a> tags
            function makeLinksClickable($text) {
                $urlPattern = '/\bhttps?:\/\/[^\s]+/i'; // Regex pattern for URLs
                return preg_replace_callback($urlPattern, function ($matches) {
                    $url = htmlspecialchars($matches[0]); // Escape the URL
                    return "<a href='{$url}' target='_blank' class='text-primary'>View this Link</a>";
                }, $text);
            }
            ?>
            <!-- Second Card (Activity Overview) -->

            <div class="col-lg-4">
                <div class="card">
                    <div class="flex-wrap card-header d-flex justify-content-between">
                        <div class="header-title">
                            <h4 class="mb-2 card-title">Routeslip Progress</h4>
                        </div>
                    </div>
                    <div class="card-body">
                        <div class="timeline">
                            <?php 
                            // Separate progress entries and remarks
                            $progress_entries = [];
                            $remarks_entries = [];
                            
                            foreach ($history_entries as $entry) {
                                // Check if the action contains a mention (starts with @)
                                if (strpos($entry['action'], '@') === 0) {
                                    $remarks_entries[] = $entry;
                                } else {
                                    $progress_entries[] = $entry;
                                }
                            }
                            ?>

                            <!-- Progress Entries -->
                            <?php foreach ($progress_entries as $entry): ?>
                                <div class="timeline-item">
                                    <div class="timeline-dot bg-primary"></div>
                                    <div class="timeline-content">
                                        <div class="timeline-header">
                                            <span class="timeline-date">
                                                <?= date('M d Y h:i A', strtotime($entry['user_name'])) ?>
                                            </span>
                                        </div>
                                        <div class="timeline-body">
                                            <?= makeLinksClickable($entry['action']) ?>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    </div>
                </div>
            </div>
          </div>
        </div>
        <!-- Confirmation Modal -->
        <div class="modal fade" id="confirmUpdateModal" tabindex="-1" aria-labelledby="confirmUpdateLabel" aria-hidden="true">
            <div class="modal-dialog">
                <div class="modal-content">
                    <div class="modal-header">
                        <h5 class="modal-title" id="confirmUpdateLabel">Confirm Update</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        Are you sure you want to update this routeslip?
                    </div>
                    <div class="modal-footer">
                        <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                        <button type="button" class="btn btn-primary" id="confirmUpdateBtn">Yes, Update</button>
                    </div>
                </div>
            </div>
        </div>

        <?php include "js_script.php"; ?>
    </main>
</body>
</html>
<?php
$role = $_SESSION['role'] ?? null; // Default to null if not set

// Existing assigned focals (comma-separated)
$assignedFocals = $routeslip['r_assigned_to'] ?? '';
$focalsArray = !empty($assignedFocals) ? explode(",", $assignedFocals) : []; // Convert to array
?>
<script type="text/javascript">
// User role from PHP
const role = <?= json_encode($role); ?>;

// Pre-fill assigned focals as tags
const assignedFocals = <?= json_encode($focalsArray); ?>;
const tagsContainer = document.getElementById("assignedFocals");
const focalAssignedInput = document.getElementById("focalAssignedInput");

if (assignedFocals.length > 0) {
    assignedFocals.forEach(focal => {
        const tag = document.createElement("span");
        tag.classList.add("tag", "badge", "bg-primary", "me-1");
        tag.dataset.value = focal;

        // Add "X" button only for role = 1
        if (role === 1 || role === 2 || role === 3) {
            tag.innerHTML = `
                ${focal}
                <button type="button" class="btn-close btn-close-white ms-2 remove-tag" aria-label="Remove"></button>
            `;

            // Add event listener for remove button
            tag.querySelector(".remove-tag").addEventListener("click", function () {
                tag.remove();
                updateAssignedFocals();
            });
        } else {
            // For non-admins, just display the focal's name
            tag.textContent = focal;
        }

        tagsContainer.appendChild(tag);
    });
}

// Add functionality for dropdown only if role = 1, 2, or SuperAdmin (3)
if (role === 1 || role === 2 || role === 3) {
    document.getElementById("focalAssigned").addEventListener("change", function () {
        const selectedFocal = this.value;

        // Prevent duplicate entries
        const existingTags = Array.from(document.querySelectorAll(".tag"));
        if (existingTags.some(tag => tag.dataset.value === selectedFocal)) {
            alert("This focal is already assigned!");
            return;
        }

        // Create a new tag
        const tag = document.createElement("span");
        tag.classList.add("tag", "badge", "bg-primary", "me-1");
        tag.dataset.value = selectedFocal;
        tag.innerHTML = `
            ${selectedFocal}
            <button type="button" class="btn-close btn-close-white ms-2 remove-tag" aria-label="Remove"></button>
        `;

        // Append the tag and update the hidden input
        tagsContainer.appendChild(tag);
        updateAssignedFocals();

        // Add remove functionality
        tag.querySelector(".remove-tag").addEventListener("click", function () {
            tag.remove();
            updateAssignedFocals();
        });
    });
}

// Ensure focalAssignedInput is updated on form submission
function updateAssignedFocals() {
    const assignedFocals = Array.from(document.querySelectorAll(".tag"))
        .map(tag => tag.dataset.value);
    focalAssignedInput.value = assignedFocals.join(","); // Comma-separated
}

// Always update the hidden input, even for non-admin roles
updateAssignedFocals();
</script>

<script type="text/javascript">

  $(document).ready(function () {
      $("#search").on("input", function () {
          let query = $(this).val().trim();
          if (query.length > 0) {
              $.ajax({
                  url: "search_autocomplete.php",
                  method: "GET",
                  data: { search: query },
                  success: function (data) {
                      $("#autocomplete-list").html(data);
                      $("#autocomplete-list").show();
                  }
              });
          } else {
              $("#autocomplete-list").hide();
          }
      });

      // Hide suggestions when clicking outside
      $(document).on("click", function (e) {
          if (!$(e.target).closest("#search, #autocomplete-list").length) {
              $("#autocomplete-list").hide();
          }
      });

      // Autofill the search box and hide the list when an item is clicked
      $(document).on("click", ".autocomplete-item", function () {
          let value = $(this).data("value");
          $("#search").val(value);
          $("#autocomplete-list").hide();
      });
  });
</script>

<!-- Disconnect Modal -->
<div class="modal fade" id="disconnectModal" tabindex="-1" aria-labelledby="disconnectModalLabel" aria-hidden="true">
    <div class="modal-dialog">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="disconnectModalLabel">Disconnect Routeslips</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <p>Select the routeslips you want to disconnect:</p>
                <div class="routeslip-list">
                    <?php
                    // Reset the result pointer
                    $stmt = $conn->prepare($query);
                    $stmt->bind_param("ss", $group_id, $r_no);
                    $stmt->execute();
                    $result = $stmt->get_result();
                    
                    while ($row = $result->fetch_assoc()) {
                        $r_no_to_disconnect = htmlspecialchars($row['r_no']);
                        echo "<div class='form-check mb-2'>
                                <input class='form-check-input routeslip-checkbox' type='checkbox' 
                                    value='{$r_no_to_disconnect}' id='routeslip_{$r_no_to_disconnect}'>
                                <label class='form-check-label' for='routeslip_{$r_no_to_disconnect}'>
                                    Routeslip #{$r_no_to_disconnect}
                                </label>
                            </div>";
                    }
                    ?>
                </div>
                <div class="alert alert-info mt-3">
                    <small>Note: You can select multiple routeslips to disconnect at once.</small>
                </div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-secondary" data-bs-dismiss="modal">Cancel</button>
                <button type="button" class="btn btn-danger" id="confirmDisconnect">Disconnect Selected</button>
            </div>
        </div>
    </div>
</div>

<script>
document.addEventListener('DOMContentLoaded', function() {
    const confirmDisconnectBtn = document.getElementById('confirmDisconnect');
    const disconnectModal = new bootstrap.Modal(document.getElementById('disconnectModal'));

    confirmDisconnectBtn.addEventListener('click', function() {
        const selectedRouteslips = Array.from(document.querySelectorAll('.routeslip-checkbox:checked'))
            .map(checkbox => checkbox.value);

        if (selectedRouteslips.length === 0) {
            alert('Please select at least one routeslip to disconnect.');
            return;
        }

        // Change button state
        confirmDisconnectBtn.innerHTML = `
            <span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span>
            Disconnecting...
        `;
        confirmDisconnectBtn.disabled = true;

        // Create and submit form
        const form = document.createElement('form');
        form.method = 'POST';
        form.action = 'disconnect_routeslip.php';

        // Add selected routeslips as hidden inputs
        selectedRouteslips.forEach(r_no => {
            const input = document.createElement('input');
            input.type = 'hidden';
            input.name = 'r_nos[]';
            input.value = r_no;
            form.appendChild(input);
        });

        document.body.appendChild(form);
        form.submit();
    });
});
</script>

<script>
/* =============================================================
 * @-mention autocomplete (Phase 4)
 * Inserts mentions as `@[Full Name] ` so that names with spaces
 * are unambiguously parsed by update_routeslip.php's regex.
 * ============================================================= */
(function () {
    const textarea = document.getElementById('remarks');
    if (!textarea) return;

    const dropdown = document.createElement('div');
    dropdown.className = 'mention-dropdown';
    dropdown.setAttribute('role', 'listbox');
    dropdown.hidden = true;
    document.body.appendChild(dropdown);

    let triggerStart = -1;   // index of the @ that opened the dropdown
    let activeIndex  = 0;
    let lastResults  = [];
    let fetchSeq     = 0;
    let debounceId   = null;

    function findTriggerStart(text, cursor) {
        // Walk back from cursor until we hit @ or a delimiter that aborts.
        for (let i = cursor - 1; i >= 0; i--) {
            const ch = text[i];
            if (ch === '@') {
                // @ is only a trigger when at start-of-text or after whitespace/punct.
                const prev = i > 0 ? text[i - 1] : '';
                if (i === 0 || /[\s,;:.()\[\]]/.test(prev)) {
                    return i;
                }
                return -1;
            }
            if (ch === '\n' || ch === ' ' || ch === '\t') return -1;
            if (cursor - i > 30) return -1; // give up on ridiculously long tokens
        }
        return -1;
    }

    function positionDropdown() {
        const rect = textarea.getBoundingClientRect();
        dropdown.style.top   = (window.scrollY + rect.bottom + 4) + 'px';
        dropdown.style.left  = (window.scrollX + rect.left) + 'px';
        dropdown.style.width = Math.max(240, rect.width / 2) + 'px';
    }

    function renderDropdown(items) {
        dropdown.innerHTML = '';
        if (!items.length) {
            const empty = document.createElement('div');
            empty.className = 'mention-empty';
            empty.textContent = 'No matching users';
            dropdown.appendChild(empty);
            dropdown.hidden = false;
            positionDropdown();
            return;
        }
        items.forEach((u, idx) => {
            const row = document.createElement('div');
            row.className = 'mention-item' + (idx === activeIndex ? ' is-active' : '');
            row.setAttribute('role', 'option');
            row.dataset.idx = String(idx);

            const name = document.createElement('div');
            name.className = 'mention-name';
            name.textContent = u.fullname;
            row.appendChild(name);

            if (u.position) {
                const pos = document.createElement('div');
                pos.className = 'mention-pos';
                pos.textContent = u.position;
                row.appendChild(pos);
            }

            row.addEventListener('mousedown', (e) => {
                e.preventDefault(); // keep textarea focused
                applyMention(idx);
            });
            row.addEventListener('mouseenter', () => {
                activeIndex = idx;
                refreshActive();
            });
            dropdown.appendChild(row);
        });
        dropdown.hidden = false;
        positionDropdown();
    }

    function refreshActive() {
        dropdown.querySelectorAll('.mention-item').forEach((el, idx) => {
            el.classList.toggle('is-active', idx === activeIndex);
        });
    }

    function hideDropdown() {
        dropdown.hidden = true;
        triggerStart = -1;
        lastResults  = [];
        activeIndex  = 0;
    }

    function fetchSuggestions(query) {
        const seq = ++fetchSeq;
        const url = 'api/users_search.php?q=' + encodeURIComponent(query);
        fetch(url, { cache: 'no-store', headers: { 'Accept': 'application/json' } })
            .then(r => r.json())
            .then(data => {
                if (seq !== fetchSeq) return; // stale response
                lastResults = (data && data.users) ? data.users : [];
                activeIndex = 0;
                renderDropdown(lastResults);
            })
            .catch(() => {
                if (seq !== fetchSeq) return;
                hideDropdown();
            });
    }

    function applyMention(idx) {
        if (idx < 0 || idx >= lastResults.length) return;
        const user = lastResults[idx];
        const value  = textarea.value;
        const cursor = textarea.selectionStart;
        const before = value.slice(0, triggerStart);
        const after  = value.slice(cursor);
        const insert = '@[' + user.fullname + '] ';
        textarea.value = before + insert + after;
        const newPos = before.length + insert.length;
        textarea.selectionStart = textarea.selectionEnd = newPos;
        textarea.focus();
        hideDropdown();
    }

    textarea.addEventListener('input', () => {
        const value  = textarea.value;
        const cursor = textarea.selectionStart;
        const start  = findTriggerStart(value, cursor);
        if (start === -1) {
            hideDropdown();
            return;
        }
        triggerStart = start;
        const query  = value.slice(start + 1, cursor).trim();
        if (query.length === 0) {
            // Show nothing until the user starts typing — avoids dumping the
            // full directory on every plain '@'.
            hideDropdown();
            return;
        }
        clearTimeout(debounceId);
        debounceId = setTimeout(() => fetchSuggestions(query), 120);
    });

    textarea.addEventListener('keydown', (e) => {
        if (dropdown.hidden || !lastResults.length) return;
        if (e.key === 'ArrowDown') {
            e.preventDefault();
            activeIndex = (activeIndex + 1) % lastResults.length;
            refreshActive();
        } else if (e.key === 'ArrowUp') {
            e.preventDefault();
            activeIndex = (activeIndex - 1 + lastResults.length) % lastResults.length;
            refreshActive();
        } else if (e.key === 'Enter' || e.key === 'Tab') {
            e.preventDefault();
            applyMention(activeIndex);
        } else if (e.key === 'Escape') {
            e.preventDefault();
            hideDropdown();
        }
    });

    textarea.addEventListener('blur', () => {
        // Small delay so click on dropdown row still fires.
        setTimeout(hideDropdown, 150);
    });

    window.addEventListener('scroll', () => {
        if (!dropdown.hidden) positionDropdown();
    }, { passive: true });

    window.addEventListener('resize', () => {
        if (!dropdown.hidden) positionDropdown();
    });
})();
</script>