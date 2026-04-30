<?php
session_start();
include 'auth/db.php';

if (!isset($_SESSION['user_id'])) {
    header("Location: auth/sign-in.php");
    exit();
}

$user_id  = $_SESSION['user_id'];
$fullname = $_SESSION['fullname'];
$role     = $_SESSION['role'];
$position = $_SESSION['position'];

/* =============================================================
 * MONTH / YEAR SELECTION
 * ============================================================= */
$selectedMonth = isset($_GET['month']) ? $_GET['month'] : date('m');
$selectedYear  = isset($_GET['year'])  ? $_GET['year']  : '2026';

$selectedMonth = str_pad($selectedMonth, 2, '0', STR_PAD_LEFT);
if ($selectedMonth < 1 || $selectedMonth > 12) $selectedMonth = date('m');

$allowedYears = ['2025', '2026'];
if (!in_array($selectedYear, $allowedYears, true)) $selectedYear = '2026';

$monthStart  = $selectedYear . '-' . $selectedMonth . '-01';
$monthEnd    = date('Y-m-t', strtotime($monthStart));
$daysInMonth = (int) date('t', strtotime($monthStart));
$monthName   = date('F Y', strtotime($monthStart));

/* =============================================================
 * DATE PARSING EXPRESSIONS
 *
 *   r_document_received_date is stored as TEXT in MM/DD/YYYY
 *   format (see save_routeslips.php → date('m/d/Y', ...)).
 *   r_action_taken_date may be stored as MM/DD/YYYY or YYYY-MM-DD
 *   (SuperAdmin can edit it manually). We use STR_TO_DATE to
 *   convert both into proper DATE values before comparing.
 *
 *   Rows with NULL/empty/malformed dates are silently excluded
 *   (STR_TO_DATE returns NULL on failure).
 * ============================================================= */
$RECEIVED_DT     = "STR_TO_DATE(r_document_received_date, '%m/%d/%Y')";
$ACTION_TAKEN_DT = "COALESCE(STR_TO_DATE(r_action_taken_date, '%m/%d/%Y'),"
                 . " STR_TO_DATE(r_action_taken_date, '%Y-%m-%d'),"
                 . " STR_TO_DATE(r_action_taken_date, '%Y-%m-%d %H:%i:%s'))";

/* =============================================================
 * REUSABLE QUERIES
 *  - NEW ROUTESLIPS based on r_document_received_date (parsed)
 * ============================================================= */
$newRouteslipsQuery = "SELECT COUNT(*) AS total FROM main 
                       WHERE $RECEIVED_DT BETWEEN ? AND ?";

/* OUT — count actual transitions to 'Out' from routeslip_history.
 *   regular path  -> "... updated action taken from 'X' to 'Out'"
 *   SuperAdmin    -> "... (SuperAdmin) changed r_action_taken from \"X\" to \"Out\""
 *
 *  Both LIKE patterns are needed to catch single-quoted and double-quoted
 *  log entries. We use COUNT(DISTINCT rh.routeslip_no) so a routeslip that
 *  was flipped Out -> not Out -> Out within the same month is counted once.
 */
$outRouteslipsQuery = "SELECT COUNT(DISTINCT rh.routeslip_no) AS total 
                       FROM routeslip_history rh 
                       WHERE (rh.action LIKE '%to ''Out''%' OR rh.action LIKE '%to \"Out\"%') 
                       AND DATE(rh.created_at) BETWEEN ? AND ?";

$completedRouteslipsQuery = "SELECT COUNT(DISTINCT rh.routeslip_no) AS total 
                             FROM routeslip_history rh 
                             WHERE rh.action LIKE '%Completed%' 
                             AND DATE(rh.created_at) BETWEEN ? AND ?";

/* =============================================================
 * 1. CORE KPIs FOR SELECTED MONTH
 * ============================================================= */
$stmt = $conn->prepare($newRouteslipsQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$newRouteslipsCount = (int) $stmt->get_result()->fetch_assoc()['total'];

$stmt = $conn->prepare($outRouteslipsQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$outRouteslipsCount = (int) $stmt->get_result()->fetch_assoc()['total'];

$stmt = $conn->prepare($completedRouteslipsQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$completedRouteslipsCount = (int) $stmt->get_result()->fetch_assoc()['total'];

// PENDING — received this month but not yet completed
$pendingQuery = "SELECT COUNT(*) AS total FROM main 
                 WHERE (r_action_taken IS NULL OR r_action_taken != 'Completed') 
                 AND $RECEIVED_DT BETWEEN ? AND ?";
$stmt = $conn->prepare($pendingQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$pendingRouteslipsCount = (int) $stmt->get_result()->fetch_assoc()['total'];

// AVG TURNAROUND (days) — both date columns are text, parse before subtraction
$avgTurnaroundQuery = "SELECT ROUND(AVG(DATEDIFF($ACTION_TAKEN_DT, $RECEIVED_DT)), 1) AS avg_days 
                       FROM main 
                       WHERE r_action_taken = 'Completed' 
                       AND $RECEIVED_DT IS NOT NULL 
                       AND $ACTION_TAKEN_DT IS NOT NULL 
                       AND $RECEIVED_DT BETWEEN ? AND ?";
$stmt = $conn->prepare($avgTurnaroundQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$avgTurnaroundRow = $stmt->get_result()->fetch_assoc();
$avgTurnaround = $avgTurnaroundRow['avg_days'] !== null ? (float) $avgTurnaroundRow['avg_days'] : 0;

// COMPLETION RATE (%)
$completionRate = $newRouteslipsCount > 0
    ? round(($completedRouteslipsCount / $newRouteslipsCount) * 100, 1)
    : 0;

/* =============================================================
 * 2. 12-MONTH TREND (selected year)
 * ============================================================= */
$monthlyData = [];
for ($i = 1; $i <= 12; $i++) {
    $chartMonthStart = $selectedYear . '-' . str_pad($i, 2, '0', STR_PAD_LEFT) . '-01';
    $chartMonthEnd   = date('Y-m-t', strtotime($chartMonthStart));

    $stmt = $conn->prepare($newRouteslipsQuery);
    $stmt->bind_param("ss", $chartMonthStart, $chartMonthEnd);
    $stmt->execute();
    $chartNewCount = (int) $stmt->get_result()->fetch_assoc()['total'];

    $stmt = $conn->prepare($outRouteslipsQuery);
    $stmt->bind_param("ss", $chartMonthStart, $chartMonthEnd);
    $stmt->execute();
    $chartOutCount = (int) $stmt->get_result()->fetch_assoc()['total'];

    $stmt = $conn->prepare($completedRouteslipsQuery);
    $stmt->bind_param("ss", $chartMonthStart, $chartMonthEnd);
    $stmt->execute();
    $chartCompletedCount = (int) $stmt->get_result()->fetch_assoc()['total'];

    $monthlyData[] = [
        'month'     => date('M', strtotime($chartMonthStart)),
        'new'       => $chartNewCount,
        'out'       => $chartOutCount,
        'completed' => $chartCompletedCount
    ];
}

/* =============================================================
 * 3. DAILY ACTIVITY for selected month
 * ============================================================= */
$dailyData  = array_fill(1, $daysInMonth, 0);
$dailyQuery = "SELECT DAY($RECEIVED_DT) AS d, COUNT(*) AS total 
               FROM main 
               WHERE $RECEIVED_DT BETWEEN ? AND ? 
               GROUP BY DAY($RECEIVED_DT)";
$stmt = $conn->prepare($dailyQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$dailyResult = $stmt->get_result();
while ($row = $dailyResult->fetch_assoc()) {
    $dailyData[(int) $row['d']] = (int) $row['total'];
}
$dailyLabels = array_keys($dailyData);
$dailyValues = array_values($dailyData);

/* =============================================================
 * 4. URGENCY BREAKDOWN (all time, `main` only — case-insensitive labels)
 * ============================================================= */
$urgencyData  = ['Urgent' => 0, 'Priority' => 0, 'Normal' => 0, 'Low' => 0];
$urgencyOther = 0;
$urgencyQuery = "SELECT
    SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'urgent' THEN 1 ELSE 0 END)    AS c_urgent,
    SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'priority' THEN 1 ELSE 0 END) AS c_priority,
    SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'normal' THEN 1 ELSE 0 END)  AS c_normal,
    SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'low' THEN 1 ELSE 0 END)     AS c_low,
    SUM(CASE WHEN r_urgency IS NOT NULL AND TRIM(r_urgency) != ''
              AND LOWER(TRIM(r_urgency)) NOT IN ('urgent', 'priority', 'normal', 'low') THEN 1 ELSE 0 END) AS c_other
    FROM main";
$stmt = $conn->prepare($urgencyQuery);
$stmt->execute();
$urow = $stmt->get_result()->fetch_assoc() ?: [];
$urgencyData['Urgent']   = (int) ($urow['c_urgent'] ?? 0);
$urgencyData['Priority'] = (int) ($urow['c_priority'] ?? 0);
$urgencyData['Normal']   = (int) ($urow['c_normal'] ?? 0);
$urgencyData['Low']      = (int) ($urow['c_low'] ?? 0);
$urgencyOther            = (int) ($urow['c_other'] ?? 0);
$urgencyTotal = array_sum($urgencyData) + $urgencyOther;

/* =============================================================
 * 5. ACTION TAKEN BREAKDOWN
 * ============================================================= */
$actionData  = [];
$actionQuery = "SELECT r_action_taken, COUNT(*) AS total FROM main 
                WHERE $RECEIVED_DT BETWEEN ? AND ? 
                AND r_action_taken IS NOT NULL AND r_action_taken != ''
                GROUP BY r_action_taken 
                ORDER BY total DESC";
$stmt = $conn->prepare($actionQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$actionResult = $stmt->get_result();
while ($row = $actionResult->fetch_assoc()) {
    $actionData[$row['r_action_taken']] = (int) $row['total'];
}

/* =============================================================
 * 6. DOCUMENT TYPE BREAKDOWN
 * ============================================================= */
$docTypeData  = [];
$docTypeQuery = "SELECT r_document_type, COUNT(*) AS total FROM main 
                 WHERE $RECEIVED_DT BETWEEN ? AND ? 
                 AND r_document_type IS NOT NULL AND r_document_type != ''
                 GROUP BY r_document_type 
                 ORDER BY total DESC";
$stmt = $conn->prepare($docTypeQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$docTypeResult = $stmt->get_result();
while ($row = $docTypeResult->fetch_assoc()) {
    $docTypeData[$row['r_document_type']] = (int) $row['total'];
}

/* =============================================================
 * 7. TOP 10 SOURCES (r_from)
 * ============================================================= */
$topSources  = [];
$sourceQuery = "SELECT r_from, COUNT(*) AS total FROM main 
                WHERE $RECEIVED_DT BETWEEN ? AND ? 
                AND r_from IS NOT NULL AND r_from != ''
                GROUP BY r_from 
                ORDER BY total DESC LIMIT 10";
$stmt = $conn->prepare($sourceQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$sourceResult = $stmt->get_result();
while ($row = $sourceResult->fetch_assoc()) {
    $topSources[$row['r_from']] = (int) $row['total'];
}

/* =============================================================
 * 8. TOP FOCALS (r_assigned_to is comma-separated)
 * ============================================================= */
$focalCount = [];
$focalQuery = "SELECT r_assigned_to FROM main 
               WHERE $RECEIVED_DT BETWEEN ? AND ?
               AND r_assigned_to IS NOT NULL AND r_assigned_to != ''";
$stmt = $conn->prepare($focalQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$focalResult = $stmt->get_result();
while ($row = $focalResult->fetch_assoc()) {
    $focals = explode(',', $row['r_assigned_to']);
    foreach ($focals as $f) {
        $f = trim($f);
        if ($f === '') continue;
        $focalCount[$f] = ($focalCount[$f] ?? 0) + 1;
    }
}
arsort($focalCount);
$focalCount = array_slice($focalCount, 0, 10, true);

/* =============================================================
 * 9. QUICK INSIGHTS — extra stats for presentation
 * ============================================================= */

// 9a. Average daily intake
$avgDailyIntake = $daysInMonth > 0 ? round($newRouteslipsCount / $daysInMonth, 1) : 0;

// 9b. Peak day (busiest day of selected month)
$peakDay      = 0;
$peakDayCount = 0;
foreach ($dailyData as $day => $count) {
    if ($count > $peakDayCount) {
        $peakDayCount = $count;
        $peakDay      = $day;
    }
}
$peakDayLabel = $peakDay > 0
    ? date('M j', strtotime($selectedYear . '-' . $selectedMonth . '-' . str_pad($peakDay, 2, '0', STR_PAD_LEFT)))
    : 'N/A';

// 9c. Currently overdue (active routeslips > 4 days since start, not yet completed)
$overdueQuery = "SELECT COUNT(*) AS total FROM main 
                 WHERE (r_action_taken IS NULL OR r_action_taken != 'Completed')
                 AND r_start_date IS NOT NULL
                 AND DATEDIFF(NOW(), r_start_date) > 4";
$stmt = $conn->prepare($overdueQuery);
$stmt->execute();
$overdueCount = (int) $stmt->get_result()->fetch_assoc()['total'];

// 9d. Previous month comparison (% change in NEW routeslips)
$prevMonthStart = date('Y-m-01', strtotime($monthStart . ' -1 month'));
$prevMonthEnd   = date('Y-m-t',  strtotime($prevMonthStart));
$stmt = $conn->prepare($newRouteslipsQuery);
$stmt->bind_param("ss", $prevMonthStart, $prevMonthEnd);
$stmt->execute();
$prevMonthNew = (int) $stmt->get_result()->fetch_assoc()['total'];
$monthOverMonthChange = $prevMonthNew > 0
    ? round((($newRouteslipsCount - $prevMonthNew) / $prevMonthNew) * 100, 1)
    : ($newRouteslipsCount > 0 ? 100 : 0);

// 9e. On-time completion rate (completed within 4 days threshold)
$onTimeThreshold = 4;
$onTimeQuery = "SELECT 
                COUNT(CASE WHEN DATEDIFF($ACTION_TAKEN_DT, $RECEIVED_DT) <= ? THEN 1 END) AS on_time,
                COUNT(*) AS total 
                FROM main 
                WHERE r_action_taken = 'Completed' 
                AND $RECEIVED_DT IS NOT NULL 
                AND $ACTION_TAKEN_DT IS NOT NULL 
                AND $RECEIVED_DT BETWEEN ? AND ?";
$stmt = $conn->prepare($onTimeQuery);
$stmt->bind_param("iss", $onTimeThreshold, $monthStart, $monthEnd);
$stmt->execute();
$onTimeRow      = $stmt->get_result()->fetch_assoc();
$onTimeCount    = (int) ($onTimeRow['on_time'] ?? 0);
$completedTotal = (int) ($onTimeRow['total']   ?? 0);
$onTimeRate     = $completedTotal > 0 ? round(($onTimeCount / $completedTotal) * 100, 1) : 0;
$lateCount      = max($completedTotal - $onTimeCount, 0);
$lateRate       = $completedTotal > 0 ? round(($lateCount / $completedTotal) * 100, 1) : 0;

// 9f. Backlog from previous months (received before this month, still pending)
$backlogQuery = "SELECT COUNT(*) AS total FROM main 
                 WHERE (r_action_taken IS NULL OR r_action_taken != 'Completed')
                 AND $RECEIVED_DT IS NOT NULL
                 AND $RECEIVED_DT < ?";
$stmt = $conn->prepare($backlogQuery);
$stmt->bind_param("s", $monthStart);
$stmt->execute();
$backlogCount = (int) $stmt->get_result()->fetch_assoc()['total'];

/* =============================================================
 * 10. YEAR-OVER-YEAR COMPARISON (current year vs previous year)
 * ============================================================= */
$prevYear = (string) ((int) $selectedYear - 1);
$yoyData  = [];
for ($i = 1; $i <= 12; $i++) {
    $cMonthStart = $selectedYear . '-' . str_pad($i, 2, '0', STR_PAD_LEFT) . '-01';
    $cMonthEnd   = date('Y-m-t', strtotime($cMonthStart));
    $pMonthStart = $prevYear     . '-' . str_pad($i, 2, '0', STR_PAD_LEFT) . '-01';
    $pMonthEnd   = date('Y-m-t', strtotime($pMonthStart));

    $stmt = $conn->prepare($newRouteslipsQuery);
    $stmt->bind_param("ss", $cMonthStart, $cMonthEnd);
    $stmt->execute();
    $cur = (int) $stmt->get_result()->fetch_assoc()['total'];

    $stmt = $conn->prepare($newRouteslipsQuery);
    $stmt->bind_param("ss", $pMonthStart, $pMonthEnd);
    $stmt->execute();
    $prev = (int) $stmt->get_result()->fetch_assoc()['total'];

    $yoyData[] = [
        'month'    => date('M', strtotime($cMonthStart)),
        'current'  => $cur,
        'previous' => $prev
    ];
}

/* =============================================================
 * 11. DAY-OF-WEEK PATTERN (when do docs usually arrive?)
 *      MySQL DAYOFWEEK: 1=Sun, 2=Mon, ..., 7=Sat
 * ============================================================= */
$dowData  = [0, 0, 0, 0, 0, 0, 0];
$dowQuery = "SELECT DAYOFWEEK($RECEIVED_DT) AS dow, COUNT(*) AS total 
             FROM main 
             WHERE $RECEIVED_DT BETWEEN ? AND ? 
             GROUP BY DAYOFWEEK($RECEIVED_DT)";
$stmt = $conn->prepare($dowQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$dowResult = $stmt->get_result();
while ($row = $dowResult->fetch_assoc()) {
    $idx = (int) $row['dow'] - 1;
    if ($idx >= 0 && $idx <= 6) $dowData[$idx] = (int) $row['total'];
}
$dowLabels    = ['Sun', 'Mon', 'Tue', 'Wed', 'Thu', 'Fri', 'Sat'];
$dowFullNames = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
$dowMax       = max($dowData) ?: 1;

/* =============================================================
 * 12. STATUS BREAKDOWN (r_status — different from action_taken)
 * ============================================================= */
$statusData  = [];
$statusQuery = "SELECT r_status, COUNT(*) AS total FROM main 
                WHERE $RECEIVED_DT BETWEEN ? AND ? 
                AND r_status IS NOT NULL AND r_status != ''
                GROUP BY r_status 
                ORDER BY total DESC";
$stmt = $conn->prepare($statusQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$statusResult = $stmt->get_result();
while ($row = $statusResult->fetch_assoc()) {
    $statusData[$row['r_status']] = (int) $row['total'];
}

/* =============================================================
 * 13. TOP PAPS TAGS (program / activity tagging)
 * ============================================================= */
$papsData  = [];
$papsQuery = "SELECT r_paps_tag, COUNT(*) AS total FROM main 
              WHERE $RECEIVED_DT BETWEEN ? AND ? 
              AND r_paps_tag IS NOT NULL AND r_paps_tag != ''
              GROUP BY r_paps_tag 
              ORDER BY total DESC LIMIT 10";
$stmt = $conn->prepare($papsQuery);
$stmt->bind_param("ss", $monthStart, $monthEnd);
$stmt->execute();
$papsResult = $stmt->get_result();
while ($row = $papsResult->fetch_assoc()) {
    $papsData[$row['r_paps_tag']] = (int) $row['total'];
}

/* =============================================================
 * RANKED LIST RENDERER (used by all top-N cards)
 * ============================================================= */
function render_ranked_list(array $data, string $color = 'primary', string $emptyText = 'No data'): void
{
    if (empty($data)) {
        echo '<div class="text-center py-5 text-muted">
                <i class="fas fa-inbox fa-3x mb-2"></i>
                <p class="mb-0">' . htmlspecialchars($emptyText) . '</p>
              </div>';
        return;
    }
    $max   = max($data) ?: 1;
    $total = array_sum($data) ?: 1;
    $rank  = 0;
    echo '<ul class="ranked-list list-unstyled mb-0">';
    foreach ($data as $name => $count) {
        $rank++;
        $pctOfMax   = ($count / $max) * 100;
        $pctOfTotal = round(($count / $total) * 100, 1);
        $rankColor  = $rank === 1 ? 'gold' : ($rank === 2 ? 'silver' : ($rank === 3 ? 'bronze' : 'plain'));
        echo '<li class="ranked-item">
                <span class="ranked-rank ranked-rank-' . $rankColor . '">' . $rank . '</span>
                <div class="ranked-body">
                    <div class="ranked-line">
                        <span class="ranked-name" title="' . htmlspecialchars($name) . '">' . htmlspecialchars($name) . '</span>
                        <span class="ranked-count">
                            <strong>' . number_format($count) . '</strong>
                            <small class="text-muted">(' . $pctOfTotal . '%)</small>
                        </span>
                    </div>
                    <div class="ranked-bar-track">
                        <div class="ranked-bar-fill bg-' . htmlspecialchars($color) . '" style="width:' . $pctOfMax . '%"></div>
                    </div>
                </div>
              </li>';
    }
    echo '</ul>';
}
?>

<?php include "head.php"; ?>
  <body class="app-body">
    <aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all ">
        <?php include "index_logo.php"; ?>
        <?php include "sidebar.php"; ?>
        <div class="sidebar-footer"></div>
    </aside>
    <main class="main-content">
      <div class="position-relative iq-banner">
        <?php include "header.php"; ?>
          <!-- Nav Header Component Start -->
          <div class="iq-navbar-header" style="height: 215px;">
              <div class="container-fluid iq-container">
                  <div class="row">
                      <div class="col-md-12">
                          <div class="flex-wrap d-flex justify-content-between align-items-center">
                              <div>
                                  <h1><?= $selectedYear ?> Monthly Monitoring</h1>
                                  <p>View Monthly Data for <?= $monthName ?></p>
                              </div>
                          </div>
                      </div>
                  </div>
              </div>
              <div class="iq-header-img">
                  <img src="../assets/images/dashboard/top-header.png"  alt="header" class="theme-color-default-img img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header1.png" alt="header" class="theme-color-purple-img  img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header2.png" alt="header" class="theme-color-blue-img    img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header3.png" alt="header" class="theme-color-green-img   img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header4.png" alt="header" class="theme-color-yellow-img  img-fluid w-100 h-100 animated-scaleX">
                  <img src="../assets/images/dashboard/top-header5.png" alt="header" class="theme-color-pink-img    img-fluid w-100 h-100 animated-scaleX">
              </div>
          </div>
          <!-- Nav Header Component End -->
      </div>

        <div class="conatiner-fluid content-inner mt-n5 py-0">
            <div class="row">
                <div class="col-12">
                    <div class="card shadow-sm border-0 rounded-lg">
                        <div class="card-header">
                            <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                                <h4 class="mb-0"><i class="fas fa-chart-line me-2"></i>Monthly Monitoring Data</h4>
                                <div class="d-flex gap-2">
                                    <button type="button" class="btn btn-outline-secondary btn-sm" onclick="window.print()">
                                        <i class="fas fa-print me-1"></i>Print
                                    </button>
                                    <?php if ($role == 3): ?>
                                    <a href="monthly_monitoring_admin.php" class="btn btn-light btn-sm">
                                        <i class="fas fa-cog me-1"></i>Admin Panel
                                    </a>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>

                        <div class="card-body">
                            <!-- Month/Year Selection -->
                            <div class="row mb-4">
                                <div class="col-md-6">
                                    <form method="GET" class="d-flex gap-2 align-items-end">
                                        <div class="flex-grow-1">
                                            <label for="month" class="form-label small">Select Month:</label>
                                            <select name="month" id="month" class="form-select">
                                                <?php for ($m = 1; $m <= 12; $m++): ?>
                                                    <option value="<?= str_pad($m, 2, '0', STR_PAD_LEFT) ?>"
                                                        <?= ($m == intval($selectedMonth)) ? 'selected' : '' ?>>
                                                        <?= date('F', mktime(0, 0, 0, $m, 1)) ?>
                                                    </option>
                                                <?php endfor; ?>
                                            </select>
                                        </div>
                                        <div class="flex-grow-1">
                                            <label for="year" class="form-label small">Select Year:</label>
                                            <select name="year" id="year" class="form-select">
                                                <option value="2025" <?= ($selectedYear == '2025') ? 'selected' : '' ?>>2025</option>
                                                <option value="2026" <?= ($selectedYear == '2026') ? 'selected' : '' ?>>2026</option>
                                            </select>
                                        </div>
                                        <button type="submit" class="btn btn-primary">
                                            <i class="fas fa-search me-1"></i>View
                                        </button>
                                    </form>
                                </div>
                                <div class="col-md-6 text-end">
                                    <h5 class="text-primary mb-0">Viewing: <?= $monthName ?></h5>
                                    <small class="text-muted">Based on Document Received Date</small>
                                </div>
                            </div>

                            <!-- ============================================================
                                 QUICK INSIGHTS STRIP — fast read for presentations
                                 ============================================================ -->
                            <div class="row g-2 mb-3">
                                <div class="col-6 col-md-4 col-xl-2">
                                    <div class="insight-card insight-blue">
                                        <i class="fas fa-tachometer-alt"></i>
                                        <div>
                                            <small>Avg Per Day</small>
                                            <strong><?= $avgDailyIntake ?></strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4 col-xl-2">
                                    <div class="insight-card insight-purple">
                                        <i class="fas fa-mountain"></i>
                                        <div>
                                            <small>Peak Day</small>
                                            <strong><?= $peakDayLabel ?> <span class="text-muted small">(<?= $peakDayCount ?>)</span></strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4 col-xl-2">
                                    <div class="insight-card insight-red">
                                        <i class="fas fa-exclamation-circle"></i>
                                        <div>
                                            <small>Currently Overdue</small>
                                            <strong><?= number_format($overdueCount) ?></strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4 col-xl-2">
                                    <div class="insight-card <?= $monthOverMonthChange >= 0 ? 'insight-green' : 'insight-orange' ?>">
                                        <i class="fas fa-<?= $monthOverMonthChange >= 0 ? 'arrow-trend-up' : 'arrow-trend-down' ?>"></i>
                                        <div>
                                            <small>vs Last Month</small>
                                            <strong><?= ($monthOverMonthChange >= 0 ? '+' : '') . $monthOverMonthChange ?>%</strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4 col-xl-2">
                                    <div class="insight-card insight-teal">
                                        <i class="fas fa-clock"></i>
                                        <div>
                                            <small>On-Time Rate</small>
                                            <strong><?= $onTimeRate ?>%</strong>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-6 col-md-4 col-xl-2">
                                    <div class="insight-card insight-gray">
                                        <i class="fas fa-archive"></i>
                                        <div>
                                            <small>Backlog (carry-over)</small>
                                            <strong><?= number_format($backlogCount) ?></strong>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ============================================================
                                 KPI CARDS
                                 ============================================================ -->
                            <div class="row g-3 mb-4">
                                <div class="col-xl-2 col-md-4 col-sm-6">
                                    <div class="card kpi-card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <div class="icon-circle bg-primary text-white me-2">
                                                    <i class="fas fa-file-alt"></i>
                                                </div>
                                                <h6 class="mb-0 text-primary small fw-bold">NEW ROUTESLIPS</h6>
                                            </div>
                                            <h3 class="mb-1 fw-bold text-primary"><?= number_format($newRouteslipsCount) ?></h3>
                                            <small class="text-muted">Received in <?= date('M Y', strtotime($monthStart)) ?></small>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-xl-2 col-md-4 col-sm-6">
                                    <div class="card kpi-card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <div class="icon-circle bg-warning text-white me-2">
                                                    <i class="fas fa-sign-out-alt"></i>
                                                </div>
                                                <h6 class="mb-0 text-warning small fw-bold">OUT ROUTESLIPS</h6>
                                            </div>
                                            <h3 class="mb-1 fw-bold text-warning"><?= number_format($outRouteslipsCount) ?></h3>
                                            <small class="text-muted">Marked as Out</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-xl-2 col-md-4 col-sm-6">
                                    <div class="card kpi-card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <div class="icon-circle bg-success text-white me-2">
                                                    <i class="fas fa-check-circle"></i>
                                                </div>
                                                <h6 class="mb-0 text-success small fw-bold">COMPLETED</h6>
                                            </div>
                                            <h3 class="mb-1 fw-bold text-success"><?= number_format($completedRouteslipsCount) ?></h3>
                                            <small class="text-muted">Closed this month</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-xl-2 col-md-4 col-sm-6">
                                    <div class="card kpi-card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <div class="icon-circle bg-danger text-white me-2">
                                                    <i class="fas fa-hourglass-half"></i>
                                                </div>
                                                <h6 class="mb-0 text-danger small fw-bold">PENDING</h6>
                                            </div>
                                            <h3 class="mb-1 fw-bold text-danger"><?= number_format($pendingRouteslipsCount) ?></h3>
                                            <small class="text-muted">Not yet completed</small>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-xl-2 col-md-4 col-sm-6">
                                    <div class="card kpi-card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <div class="icon-circle bg-info text-white me-2">
                                                    <i class="fas fa-percentage"></i>
                                                </div>
                                                <h6 class="mb-0 text-info small fw-bold">COMPLETION RATE</h6>
                                            </div>
                                            <h3 class="mb-1 fw-bold text-info"><?= $completionRate ?>%</h3>
                                            <div class="progress" style="height: 5px;">
                                                <div class="progress-bar bg-info" role="progressbar"
                                                     style="width: <?= min($completionRate, 100) ?>%"></div>
                                            </div>
                                        </div>
                                    </div>
                                </div>

                                <div class="col-xl-2 col-md-4 col-sm-6">
                                    <div class="card kpi-card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-body">
                                            <div class="d-flex align-items-center mb-2">
                                                <div class="icon-circle bg-secondary text-white me-2">
                                                    <i class="fas fa-stopwatch"></i>
                                                </div>
                                                <h6 class="mb-0 text-secondary small fw-bold">AVG TURNAROUND</h6>
                                            </div>
                                            <h3 class="mb-1 fw-bold text-secondary"><?= $avgTurnaround ?> <small class="text-muted fs-6">days</small></h3>
                                            <small class="text-muted">Received → Completed</small>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: 12-MONTH TREND CHART (kept – best as a chart) -->
                            <div class="row g-3 mb-3">
                                <div class="col-12">
                                    <div class="card border-0 shadow-sm rounded-3">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-chart-bar me-2 text-primary"></i><?= $selectedYear ?> Monthly Trend</h5>
                                            <small class="text-muted">Document flow across all months</small>
                                        </div>
                                        <div class="card-body">
                                            <canvas id="monthlyTrendChart" height="90"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: YEAR-OVER-YEAR COMPARISON (kept as compact cards table) -->
                            <div class="row g-3 mb-3">
                                <div class="col-12">
                                    <div class="card border-0 shadow-sm rounded-3">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-balance-scale me-2 text-primary"></i>Year-over-Year Comparison</h5>
                                            <small class="text-muted"><?= $selectedYear ?> vs <?= $prevYear ?> — by Document Received Date</small>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <?php foreach ($yoyData as $m):
                                                    $cur  = (int) $m['current'];
                                                    $prev = (int) $m['previous'];
                                                    $diff = $prev > 0 ? round((($cur - $prev) / $prev) * 100, 1) : ($cur > 0 ? 100 : 0);
                                                    $diffClass = $diff > 0 ? 'text-success' : ($diff < 0 ? 'text-danger' : 'text-muted');
                                                    $diffIcon  = $diff > 0 ? 'arrow-up' : ($diff < 0 ? 'arrow-down' : 'minus');
                                                ?>
                                                <div class="col-6 col-md-3 col-lg-2">
                                                    <div class="yoy-card">
                                                        <div class="yoy-month"><?= $m['month'] ?></div>
                                                        <div class="yoy-row">
                                                            <span class="yoy-tag tag-current"><?= $selectedYear ?></span>
                                                            <strong><?= number_format($cur) ?></strong>
                                                        </div>
                                                        <div class="yoy-row">
                                                            <span class="yoy-tag tag-prev"><?= $prevYear ?></span>
                                                            <strong><?= number_format($prev) ?></strong>
                                                        </div>
                                                        <div class="yoy-diff <?= $diffClass ?>">
                                                            <i class="fas fa-<?= $diffIcon ?>"></i>
                                                            <?= ($diff > 0 ? '+' : '') . $diff ?>%
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: DAILY ACTIVITY (kept as chart – essential daily view) -->
                            <div class="row g-3 mb-3">
                                <div class="col-12">
                                    <div class="card border-0 shadow-sm rounded-3">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-calendar-day me-2 text-success"></i>Daily Activity — <?= $monthName ?></h5>
                                            <small class="text-muted">Number of documents received per day</small>
                                        </div>
                                        <div class="card-body">
                                            <canvas id="dailyChart" height="80"></canvas>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: URGENCY BREAKDOWN (4 mini cards) + ON-TIME vs LATE (2 mini cards) -->
                            <div class="row g-3 mb-3">
                                <div class="col-lg-7">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-exclamation-triangle me-2 text-danger"></i>Urgency Breakdown</h5>
                                            <small class="text-muted">All time (entire database) · Total: <?= number_format($urgencyTotal) ?> document(s) with urgency set</small>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <?php
                                                $urgencyMap = [
                                                    'Urgent'   => ['danger',    'fa-bolt'],
                                                    'Priority' => ['warning',   'fa-flag'],
                                                    'Normal'   => ['info',      'fa-circle'],
                                                    'Low'      => ['success',   'fa-leaf'],
                                                ];
                                                foreach ($urgencyMap as $level => [$color, $icon]):
                                                    $count = $urgencyData[$level];
                                                    $pct   = $urgencyTotal > 0 ? round(($count / $urgencyTotal) * 100, 1) : 0;
                                                ?>
                                                <div class="col-6 col-md-3">
                                                    <div class="urgency-card border-<?= $color ?>">
                                                        <div class="urgency-icon bg-<?= $color ?>">
                                                            <i class="fas <?= $icon ?>"></i>
                                                        </div>
                                                        <div class="urgency-label text-<?= $color ?>"><?= strtoupper($level) ?></div>
                                                        <div class="urgency-count"><?= number_format($count) ?></div>
                                                        <div class="progress" style="height: 4px;">
                                                            <div class="progress-bar bg-<?= $color ?>" style="width: <?= $pct ?>%"></div>
                                                        </div>
                                                        <small class="text-muted"><?= $pct ?>%</small>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                            <?php if ($urgencyOther > 0): ?>
                                                <p class="text-muted small mb-0 mt-2">
                                                    <strong><?= number_format($urgencyOther) ?></strong> additional row(s) in <code>main</code> with a non-standard <code>r_urgency</code> value (included in total above).
                                                </p>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-5">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-stopwatch-20 me-2 text-success"></i>On-Time vs Late</h5>
                                            <small class="text-muted">Threshold: <?= $onTimeThreshold ?> days · Total: <?= number_format($completedTotal) ?> completed</small>
                                        </div>
                                        <div class="card-body">
                                            <?php if ($completedTotal > 0): ?>
                                            <div class="row g-2">
                                                <div class="col-6">
                                                    <div class="ontime-card ontime-good">
                                                        <i class="fas fa-check-circle"></i>
                                                        <div class="ontime-label">ON-TIME</div>
                                                        <div class="ontime-count"><?= number_format($onTimeCount) ?></div>
                                                        <div class="ontime-pct"><?= $onTimeRate ?>%</div>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="ontime-card ontime-bad">
                                                        <i class="fas fa-clock"></i>
                                                        <div class="ontime-label">LATE</div>
                                                        <div class="ontime-count"><?= number_format($lateCount) ?></div>
                                                        <div class="ontime-pct"><?= $lateRate ?>%</div>
                                                    </div>
                                                </div>
                                            </div>
                                            <?php else: ?>
                                                <div class="text-center py-5 text-muted">
                                                    <i class="fas fa-inbox fa-3x mb-2"></i>
                                                    <p class="mb-0">No completed routeslips for <?= $monthName ?></p>
                                                </div>
                                            <?php endif; ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: DAY-OF-WEEK PATTERN (7 mini cards) -->
                            <div class="row g-3 mb-3">
                                <div class="col-12">
                                    <div class="card border-0 shadow-sm rounded-3">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-calendar-week me-2 text-primary"></i>Day-of-Week Pattern</h5>
                                            <small class="text-muted">When documents are typically received</small>
                                        </div>
                                        <div class="card-body">
                                            <div class="row g-2">
                                                <?php foreach ($dowLabels as $i => $label):
                                                    $count   = $dowData[$i];
                                                    $pct     = round(($count / $dowMax) * 100);
                                                    $isWknd  = ($i === 0 || $i === 6);
                                                    $colorBg = $isWknd ? '#6c757d' : '#0d6efd';
                                                ?>
                                                <div class="col">
                                                    <div class="dow-card" title="<?= $dowFullNames[$i] ?>">
                                                        <div class="dow-day"><?= strtoupper($label) ?></div>
                                                        <div class="dow-count"><?= number_format($count) ?></div>
                                                        <div class="dow-bar-track">
                                                            <div class="dow-bar-fill" style="width: <?= $pct ?>%; background: <?= $colorBg ?>;"></div>
                                                        </div>
                                                    </div>
                                                </div>
                                                <?php endforeach; ?>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: ACTION TAKEN + DOCUMENT TYPE (ranked lists) -->
                            <div class="row g-3 mb-3">
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-tasks me-2 text-warning"></i>Action Taken Breakdown</h5>
                                            <small class="text-muted">Current state of routeslips received this month</small>
                                        </div>
                                        <div class="card-body">
                                            <?php render_ranked_list($actionData, 'warning', 'No data for ' . $monthName); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-folder-open me-2 text-info"></i>Document Type Distribution</h5>
                                            <small class="text-muted">Categories of received documents</small>
                                        </div>
                                        <div class="card-body">
                                            <?php render_ranked_list($docTypeData, 'info', 'No data for ' . $monthName); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: STATUS + PAPS TAGS (ranked lists) -->
                            <div class="row g-3 mb-3">
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-flag me-2 text-secondary"></i>Status Distribution</h5>
                                            <small class="text-muted">Workflow status of received documents</small>
                                        </div>
                                        <div class="card-body">
                                            <?php render_ranked_list($statusData, 'secondary', 'No data for ' . $monthName); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-tags me-2 text-warning"></i>Top 10 PAPs Tags</h5>
                                            <small class="text-muted">Most-used program / activity tags</small>
                                        </div>
                                        <div class="card-body">
                                            <?php render_ranked_list($papsData, 'warning', 'No PAPs tags for ' . $monthName); ?>
                                        </div>
                                    </div>
                                </div>
                            </div>

                            <!-- ROW: TOP SOURCES + TOP FOCALS (ranked lists) -->
                            <div class="row g-3 mb-3">
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-building me-2 text-primary"></i>Top 10 Sources / Originators</h5>
                                            <small class="text-muted">Where documents are coming from</small>
                                        </div>
                                        <div class="card-body">
                                            <?php render_ranked_list($topSources, 'primary', 'No data for ' . $monthName); ?>
                                        </div>
                                    </div>
                                </div>
                                <div class="col-lg-6">
                                    <div class="card border-0 shadow-sm rounded-3 h-100">
                                        <div class="card-header bg-white">
                                            <h5 class="mb-0"><i class="fas fa-users me-2 text-success"></i>Top 10 Focals / Assignees</h5>
                                            <small class="text-muted">Most active personnel for the month</small>
                                        </div>
                                        <div class="card-body">
                                            <?php render_ranked_list($focalCount, 'success', 'No data for ' . $monthName); ?>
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

    <script src="https://cdn.jsdelivr.net/npm/chart.js"></script>

    <script>
    /* ------------------------------------------------------------------
     *  Shared chart settings — only 2 charts kept now
     * ------------------------------------------------------------------ */
    Chart.defaults.font.family = "'Segoe UI', 'Helvetica Neue', Arial, sans-serif";
    Chart.defaults.color = '#495057';

    /* 1. 12-MONTH TREND ------------------------------------------------ */
    const monthlyData = <?= json_encode($monthlyData) ?>;
    new Chart(document.getElementById('monthlyTrendChart').getContext('2d'), {
        type: 'line',
        data: {
            labels: monthlyData.map(d => d.month),
            datasets: [
                { label: 'New Routeslips', data: monthlyData.map(d => d.new),
                  borderColor: '#0d6efd', backgroundColor: 'rgba(13,110,253,0.12)', tension: 0.4, fill: true, pointRadius: 4 },
                { label: 'Out Routeslips', data: monthlyData.map(d => d.out),
                  borderColor: '#ffc107', backgroundColor: 'rgba(255,193,7,0.12)', tension: 0.4, fill: true, pointRadius: 4 },
                { label: 'Completed',      data: monthlyData.map(d => d.completed),
                  borderColor: '#198754', backgroundColor: 'rgba(25,135,84,0.12)', tension: 0.4, fill: true, pointRadius: 4 }
            ]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { position: 'top' } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } },
            interaction: { intersect: false, mode: 'index' }
        }
    });

    /* 2. DAILY ACTIVITY ------------------------------------------------ */
    const dailyLabels = <?= json_encode($dailyLabels) ?>;
    const dailyValues = <?= json_encode($dailyValues) ?>;
    new Chart(document.getElementById('dailyChart').getContext('2d'), {
        type: 'bar',
        data: {
            labels: dailyLabels.map(d => 'Day ' + d),
            datasets: [{
                label: 'Documents Received',
                data: dailyValues,
                backgroundColor: 'rgba(25,135,84,0.7)',
                borderColor: '#198754', borderWidth: 1, borderRadius: 4
            }]
        },
        options: {
            responsive: true, maintainAspectRatio: false,
            plugins: { legend: { display: false } },
            scales: { y: { beginAtZero: true, ticks: { stepSize: 1 } } }
        }
    });

    /* Auto-submit on month/year change ------------------------------- */
    document.getElementById('month').addEventListener('change', function () { this.form.submit(); });
    document.getElementById('year').addEventListener('change',  function () { this.form.submit(); });
    </script>

    <style>
        .icon-circle {
            width: 38px;
            height: 38px;
            border-radius: 50%;
            display: flex;
            justify-content: center;
            align-items: center;
            font-size: 1rem;
            flex-shrink: 0;
        }

        .kpi-card {
            transition: transform 0.25s ease, box-shadow 0.25s ease;
        }
        .kpi-card:hover {
            transform: translateY(-4px);
            box-shadow: 0 10px 22px rgba(0, 0, 0, 0.10);
        }

        .card-header h5 { font-size: 1rem; font-weight: 600; }

        /* ------- Quick Insights strip ------- */
        .insight-card {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 12px 14px;
            background: #fff;
            border-radius: 10px;
            border-left: 4px solid #0d6efd;
            box-shadow: 0 2px 6px rgba(0,0,0,0.04);
            height: 100%;
        }
        .insight-card i {
            font-size: 1.4rem;
            width: 38px; height: 38px;
            display: flex; align-items: center; justify-content: center;
            border-radius: 8px;
            color: #fff;
            flex-shrink: 0;
        }
        .insight-card small {
            display: block;
            color: #6c757d;
            font-size: 0.72rem;
            text-transform: uppercase;
            letter-spacing: 0.4px;
        }
        .insight-card strong {
            display: block;
            font-size: 1.05rem;
            color: #212529;
        }
        .insight-blue   { border-left-color:#0d6efd; } .insight-blue i   { background:#0d6efd; }
        .insight-purple { border-left-color:#6610f2; } .insight-purple i { background:#6610f2; }
        .insight-red    { border-left-color:#dc3545; } .insight-red i    { background:#dc3545; }
        .insight-green  { border-left-color:#198754; } .insight-green i  { background:#198754; }
        .insight-orange { border-left-color:#fd7e14; } .insight-orange i { background:#fd7e14; }
        .insight-teal   { border-left-color:#20c997; } .insight-teal i   { background:#20c997; }
        .insight-gray   { border-left-color:#6c757d; } .insight-gray i   { background:#6c757d; }

        /* ------- Year-over-Year mini cards ------- */
        .yoy-card {
            background: #fff;
            border: 1px solid #f0f0f0;
            border-radius: 8px;
            padding: 10px 12px;
            text-align: left;
            transition: transform 0.15s ease, box-shadow 0.15s ease;
        }
        .yoy-card:hover {
            transform: translateY(-2px);
            box-shadow: 0 6px 14px rgba(0,0,0,0.08);
        }
        .yoy-month {
            font-weight: 700;
            font-size: 0.85rem;
            color: #212529;
            margin-bottom: 6px;
            border-bottom: 1px solid #f0f0f0;
            padding-bottom: 4px;
        }
        .yoy-row {
            display: flex;
            justify-content: space-between;
            align-items: center;
            font-size: 0.85rem;
            margin-bottom: 2px;
        }
        .yoy-tag {
            font-size: 0.65rem;
            padding: 2px 6px;
            border-radius: 4px;
            color: #fff;
            font-weight: 600;
        }
        .yoy-tag.tag-current { background: #0d6efd; }
        .yoy-tag.tag-prev    { background: #adb5bd; }
        .yoy-diff {
            font-size: 0.78rem;
            font-weight: 600;
            margin-top: 4px;
            padding-top: 4px;
            border-top: 1px dashed #f0f0f0;
        }

        /* ------- Urgency mini cards ------- */
        .urgency-card {
            background: #fff;
            border: 1px solid #eee;
            border-top: 3px solid;
            border-radius: 8px;
            padding: 12px 10px;
            text-align: center;
            height: 100%;
        }
        .urgency-icon {
            width: 36px; height: 36px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            color: #fff;
            margin-bottom: 6px;
        }
        .urgency-label {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.6px;
            margin-bottom: 4px;
        }
        .urgency-count {
            font-size: 1.55rem;
            font-weight: 700;
            line-height: 1;
            margin-bottom: 6px;
        }

        /* ------- On-Time vs Late cards ------- */
        .ontime-card {
            text-align: center;
            padding: 18px 10px;
            border-radius: 10px;
            color: #fff;
            height: 100%;
            position: relative;
            overflow: hidden;
        }
        .ontime-card i {
            font-size: 1.6rem;
            opacity: 0.85;
            margin-bottom: 4px;
        }
        .ontime-card .ontime-label {
            font-size: 0.7rem;
            font-weight: 700;
            letter-spacing: 0.6px;
            opacity: 0.95;
            margin-bottom: 4px;
        }
        .ontime-card .ontime-count {
            font-size: 1.85rem;
            font-weight: 700;
            line-height: 1;
        }
        .ontime-card .ontime-pct {
            font-size: 0.85rem;
            opacity: 0.9;
            margin-top: 4px;
        }
        .ontime-good {
            background: linear-gradient(135deg, #198754 0%, #20c997 100%);
        }
        .ontime-bad {
            background: linear-gradient(135deg, #dc3545 0%, #fd7e14 100%);
        }

        /* ------- Day-of-Week mini cards ------- */
        .dow-card {
            background: #f8f9fa;
            border-radius: 8px;
            padding: 10px 6px;
            text-align: center;
            border: 1px solid #f0f0f0;
        }
        .dow-day {
            font-size: 0.7rem;
            font-weight: 700;
            color: #6c757d;
            letter-spacing: 0.6px;
        }
        .dow-count {
            font-size: 1.4rem;
            font-weight: 700;
            color: #212529;
            margin: 2px 0 6px 0;
        }
        .dow-bar-track {
            background: #e9ecef;
            border-radius: 999px;
            height: 6px;
            overflow: hidden;
        }
        .dow-bar-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.3s ease;
        }

        /* ------- Ranked list (Top-N cards) ------- */
        .ranked-list { margin: 0; padding: 0; }
        .ranked-item {
            display: flex;
            align-items: center;
            gap: 10px;
            padding: 8px 0;
            border-bottom: 1px solid #f4f4f4;
        }
        .ranked-item:last-child { border-bottom: none; }
        .ranked-rank {
            min-width: 28px;
            height: 28px;
            border-radius: 50%;
            display: inline-flex;
            align-items: center;
            justify-content: center;
            font-size: 0.8rem;
            font-weight: 700;
            color: #fff;
            background: #adb5bd;
            flex-shrink: 0;
        }
        .ranked-rank-gold   { background: linear-gradient(135deg,#f1c40f,#e67e22); color:#fff; }
        .ranked-rank-silver { background: linear-gradient(135deg,#bdc3c7,#7f8c8d); }
        .ranked-rank-bronze { background: linear-gradient(135deg,#cd7f32,#a0522d); }
        .ranked-body { flex: 1; min-width: 0; }
        .ranked-line {
            display: flex;
            justify-content: space-between;
            align-items: center;
            gap: 10px;
            font-size: 0.88rem;
            margin-bottom: 4px;
        }
        .ranked-name {
            white-space: nowrap;
            overflow: hidden;
            text-overflow: ellipsis;
            color: #212529;
            font-weight: 500;
        }
        .ranked-count strong { color: #212529; }
        .ranked-bar-track {
            background: #f1f3f5;
            border-radius: 999px;
            height: 6px;
            overflow: hidden;
        }
        .ranked-bar-fill {
            height: 100%;
            border-radius: 999px;
            transition: width 0.3s ease;
        }

        @media print {
            .btn, .sidebar, .iq-navbar-header, header, .iq-banner > nav,
            form, .card-header .btn, .card-header .d-flex .gap-2 { display: none !important; }
            .main-content { margin: 0 !important; }
            .card { break-inside: avoid; page-break-inside: avoid; }
            canvas { max-height: 320px !important; }
        }
    </style>
</body>
</html>
