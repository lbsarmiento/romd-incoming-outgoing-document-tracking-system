<?php
/* ============================================================
 * Dashboard subheader. Included from dashboard.php where
 * $role, $fullname and $position are already set from the
 * session and ROLE_* constants are defined.
 * ============================================================ */

$role     = (int) ($role     ?? ($_SESSION['role']     ?? ROLE_USER));
$fullname =        $fullname ?? ($_SESSION['fullname'] ?? '');

/**
 * Org-wide data (all routeslips): Admin, Supervisor, Super Admin.
 * Regular users (0) only see their assigned work.
 */
$hasOrgDataScope = in_array($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN], true);
$isSuperAdmin    = ($role === ROLE_SUPERADMIN);

/**
 * Per-role dashboard panels (ROMD policy).
 * Task Overview + Urgency: Admin, Supervisor, Super Admin (urgency = all-time DB totals, not monthly).
 * Monthly “quick insights” strip (avg/day, MoM, on-time, overdue, backlog, turnaround): Admin & Super Admin only.
 */
$showUrgencyMonitoring   = in_array($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN], true);
$showTaskOverviewBlock   = in_array($role, [ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN], true);
$showMonthlyQuickInsights = in_array($role, [ROLE_ADMIN, ROLE_SUPERADMIN], true);
$showForPrintingSection   = in_array($role, [ROLE_ADMIN, ROLE_SUPERADMIN], true);
$showRecentActivity      = in_array($role, [ROLE_ADMIN, ROLE_SUPERADMIN], true);

$assigned_focal = $fullname; // bound parameter for non-admin scope

/* ---------- Date parsing helpers (text → DATE) ----------
 * r_document_received_date is stored as MM/DD/YYYY text.
 * r_action_taken_date may be MM/DD/YYYY, YYYY-MM-DD or
 * YYYY-MM-DD HH:MM:SS depending on who saved the row.
 * STR_TO_DATE returns NULL on failure so malformed rows are
 * silently excluded from comparisons.
 * -------------------------------------------------------- */
$RECEIVED_DT     = "STR_TO_DATE(r_document_received_date, '%m/%d/%Y')";
$ACTION_TAKEN_DT = "COALESCE("
                 . "STR_TO_DATE(r_action_taken_date, '%m/%d/%Y'),"
                 . "STR_TO_DATE(r_action_taken_date, '%Y-%m-%d'),"
                 . "STR_TO_DATE(r_action_taken_date, '%Y-%m-%d %H:%i:%s'))";

/* ---------- Current / previous month range ---------- */
$monthStart  = date('Y-m-01');
$monthEnd    = date('Y-m-t');
$daysInMonth = (int) date('t');
$daysSoFar   = max((int) date('j'), 1);
$monthLabel  = date('F Y');

$prevMonthSt  = date('Y-m-01', strtotime('first day of last month'));
$prevMonthEnd = date('Y-m-t',  strtotime('last day of last month'));

$onTimeThreshold = 4; // working days considered on-time

/* ============================================================
 * 1. FOCAL PERFORMANCE OVERVIEW (admin / supervisor / superadmin)
 * ============================================================ */
$focalProgress = [];
if ($hasOrgDataScope) {
    $focalQuery = "SELECT DISTINCT u.fullname, u.profilepic
                   FROM users u
                   JOIN main m ON FIND_IN_SET(u.fullname, m.r_assigned_to) > 0";
    $stmt = $conn->prepare($focalQuery);
    $stmt->execute();
    $focalResult = $stmt->get_result();

    while ($row = $focalResult->fetch_assoc()) {
        $name = $row['fullname'];

        $stmt2 = $conn->prepare(
            "SELECT COUNT(*) AS c FROM main
             WHERE (r_action_taken IS NULL OR r_action_taken != 'Completed')
             AND FIND_IN_SET(?, r_assigned_to)"
        );
        $stmt2->bind_param("s", $name);
        $stmt2->execute();
        $pending = (int) $stmt2->get_result()->fetch_assoc()['c'];

        $stmt2 = $conn->prepare(
            "SELECT COUNT(*) AS c FROM main
             WHERE r_action_taken = 'Completed'
             AND FIND_IN_SET(?, r_assigned_to)"
        );
        $stmt2->bind_param("s", $name);
        $stmt2->execute();
        $completed = (int) $stmt2->get_result()->fetch_assoc()['c'];

        $total = $pending + $completed;
        $pct   = $total > 0 ? round(($completed / $total) * 100) : 0;

        $focalProgress[] = [
            'name'                => $name,
            'profilepic'          => $row['profilepic'] ?? '../assets/images/avatars/01.png',
            'pending'             => $pending,
            'completed'           => $completed,
            'total'               => $total,
            'completedPercentage' => $pct,
        ];
    }

    // Sort by total workload (busiest focal first) for a fairer overview
    usort($focalProgress, function ($a, $b) {
        return $b['total'] <=> $a['total'];
    });

    $unassignedOverview = [
        'pending'             => 0,
        'completed'           => 0,
        'total'               => 0,
        'completedPercentage' => 0,
    ];
    $unassignedSql = "SELECT 
        COALESCE(SUM(CASE WHEN r_action_taken = 'Completed' THEN 1 ELSE 0 END), 0) AS completed,
        COALESCE(SUM(CASE WHEN (r_action_taken IS NULL OR r_action_taken != 'Completed') THEN 1 ELSE 0 END), 0) AS pending
        FROM main
        WHERE (r_assigned_to IS NULL OR TRIM(r_assigned_to) = '')";
    if ($unStmt = $conn->query($unassignedSql)) {
        $ur = $unStmt->fetch_assoc();
        if ($ur) {
            $unassignedOverview['completed'] = (int) ($ur['completed'] ?? 0);
            $unassignedOverview['pending']   = (int) ($ur['pending'] ?? 0);
            $unassignedOverview['total']     = $unassignedOverview['completed'] + $unassignedOverview['pending'];
            $unassignedOverview['completedPercentage'] = $unassignedOverview['total'] > 0
                ? round(($unassignedOverview['completed'] / $unassignedOverview['total']) * 100)
                : 0;
        }
    }
}

/* ============================================================
 * 2. MONTHLY METRICS (current month, parsed received date)
 * ============================================================ */

// Helper: COUNT(*) over `main` with optional user scope
$monthCount = function (string $where) use ($conn, $hasOrgDataScope, $monthStart, $monthEnd, $fullname) {
    $sql = "SELECT COUNT(*) AS total FROM main WHERE $where"
         . ($hasOrgDataScope ? "" : " AND FIND_IN_SET(?, r_assigned_to)");
    $stmt = $conn->prepare($sql);
    if ($hasOrgDataScope) {
        $stmt->bind_param("ss", $monthStart, $monthEnd);
    } else {
        $stmt->bind_param("sss", $monthStart, $monthEnd, $fullname);
    }
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_assoc()['total'];
};

// 2a. NEW Routeslips received this month
$newRouteslipsCount = $monthCount("$RECEIVED_DT BETWEEN ? AND ?");

// 2b. OUT this month — from history (captures actual transition to 'Out',
//     same approach as Completed). Matches both regular updates ("... to 'Out'")
//     and SuperAdmin edits ("... to \"Out\"").
$historyCount = function (string $likeOr) use ($conn, $hasOrgDataScope, $monthStart, $monthEnd, $fullname) {
    $sql = "SELECT COUNT(DISTINCT rh.routeslip_no) AS total
            FROM routeslip_history rh ";
    if (!$hasOrgDataScope) {
        $sql .= "JOIN main m ON rh.routeslip_no = m.r_no ";
    }
    $sql .= "WHERE ($likeOr) AND DATE(rh.created_at) BETWEEN ? AND ?";
    if (!$hasOrgDataScope) {
        $sql .= " AND FIND_IN_SET(?, m.r_assigned_to)";
    }
    $stmt = $conn->prepare($sql);
    if ($hasOrgDataScope) {
        $stmt->bind_param("ss", $monthStart, $monthEnd);
    } else {
        $stmt->bind_param("sss", $monthStart, $monthEnd, $fullname);
    }
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_assoc()['total'];
};

$outRouteslipsCount       = $historyCount("rh.action LIKE '%to ''Out''%' OR rh.action LIKE '%to \"Out\"%'");

// 2c. PENDING from this month
$pendingMonthCount = $monthCount("(r_action_taken IS NULL OR r_action_taken != 'Completed') AND $RECEIVED_DT BETWEEN ? AND ?");

// 2d. COMPLETED this month (from history → captures actual close events)
$completedRouteslipsCount = $historyCount("rh.action LIKE '%Completed%'");

// Completion rate
$completionRate = $newRouteslipsCount > 0
    ? round(($completedRouteslipsCount / $newRouteslipsCount) * 100, 1)
    : 0;

// 2e. AVG TURNAROUND for routeslips received this month
$turnaroundSql = "SELECT ROUND(AVG(DATEDIFF($ACTION_TAKEN_DT, $RECEIVED_DT)), 1) AS avg_days
                  FROM main
                  WHERE r_action_taken = 'Completed'
                  AND $RECEIVED_DT IS NOT NULL
                  AND $ACTION_TAKEN_DT IS NOT NULL
                  AND $RECEIVED_DT BETWEEN ? AND ?";
if (!$hasOrgDataScope) {
    $turnaroundSql .= " AND FIND_IN_SET(?, r_assigned_to)";
}
$stmt = $conn->prepare($turnaroundSql);
if ($hasOrgDataScope) {
    $stmt->bind_param("ss", $monthStart, $monthEnd);
} else {
    $stmt->bind_param("sss", $monthStart, $monthEnd, $fullname);
}
$stmt->execute();
$avgTurnaround = (float) ($stmt->get_result()->fetch_assoc()['avg_days'] ?? 0);

/* ---------- Quick Insights ---------- */
$avgPerDay = round($newRouteslipsCount / $daysSoFar, 1);

// vs Last Month
$prevSql = "SELECT COUNT(*) AS total FROM main WHERE $RECEIVED_DT BETWEEN ? AND ?";
if (!$hasOrgDataScope) $prevSql .= " AND FIND_IN_SET(?, r_assigned_to)";
$stmt = $conn->prepare($prevSql);
if ($hasOrgDataScope) {
    $stmt->bind_param("ss", $prevMonthSt, $prevMonthEnd);
} else {
    $stmt->bind_param("sss", $prevMonthSt, $prevMonthEnd, $fullname);
}
$stmt->execute();
$prevNewCount = (int) $stmt->get_result()->fetch_assoc()['total'];
$momChange = $prevNewCount > 0
    ? round((($newRouteslipsCount - $prevNewCount) / $prevNewCount) * 100, 1)
    : ($newRouteslipsCount > 0 ? 100 : 0);

// Currently overdue (active routeslips older than threshold)
$overdueSql = "SELECT COUNT(*) AS total FROM main
               WHERE (r_action_taken IS NULL OR r_action_taken != 'Completed')
               AND $RECEIVED_DT IS NOT NULL
               AND DATEDIFF(NOW(), $RECEIVED_DT) > ?";
if (!$hasOrgDataScope) $overdueSql .= " AND FIND_IN_SET(?, r_assigned_to)";
$stmt = $conn->prepare($overdueSql);
if ($hasOrgDataScope) {
    $stmt->bind_param("i", $onTimeThreshold);
} else {
    $stmt->bind_param("is", $onTimeThreshold, $fullname);
}
$stmt->execute();
$overdueCount = (int) $stmt->get_result()->fetch_assoc()['total'];

// Backlog: received before this month and still pending
$backlogSql = "SELECT COUNT(*) AS total FROM main
               WHERE (r_action_taken IS NULL OR r_action_taken != 'Completed')
               AND $RECEIVED_DT IS NOT NULL
               AND $RECEIVED_DT < ?";
if (!$hasOrgDataScope) $backlogSql .= " AND FIND_IN_SET(?, r_assigned_to)";
$stmt = $conn->prepare($backlogSql);
if ($hasOrgDataScope) {
    $stmt->bind_param("s", $monthStart);
} else {
    $stmt->bind_param("ss", $monthStart, $fullname);
}
$stmt->execute();
$backlogCount = (int) $stmt->get_result()->fetch_assoc()['total'];

// On-time rate this month
$ontimeSql = "SELECT
              COUNT(CASE WHEN DATEDIFF($ACTION_TAKEN_DT, $RECEIVED_DT) <= ? THEN 1 END) AS on_time,
              COUNT(*) AS total
              FROM main
              WHERE r_action_taken = 'Completed'
              AND $RECEIVED_DT IS NOT NULL
              AND $ACTION_TAKEN_DT IS NOT NULL
              AND $RECEIVED_DT BETWEEN ? AND ?";
if (!$hasOrgDataScope) $ontimeSql .= " AND FIND_IN_SET(?, r_assigned_to)";
$stmt = $conn->prepare($ontimeSql);
if ($hasOrgDataScope) {
    $stmt->bind_param("iss", $onTimeThreshold, $monthStart, $monthEnd);
} else {
    $stmt->bind_param("isss", $onTimeThreshold, $monthStart, $monthEnd, $fullname);
}
$stmt->execute();
$ontimeRow = $stmt->get_result()->fetch_assoc();
$onTimeRate = ((int) $ontimeRow['total'] > 0)
    ? round(((int) $ontimeRow['on_time'] / (int) $ontimeRow['total']) * 100, 1)
    : 0;

/* ============================================================
 * 3. ACTION TAKEN COUNTS (overall, scoped by role)
 * ============================================================ */
$actions = [
    'Forwarded to Focal' => 'fas fa-share',
    'For Review'         => 'fas fa-eye',
    'For Signature'      => 'fas fa-pen',
    'For Revision'       => 'fas fa-edit',
    'Out'                => 'fas fa-sign-out-alt',
    'Completed'          => 'fas fa-check-circle',
];
$counts = [];
foreach (array_keys($actions) as $action) {
    $sql = "SELECT COUNT(*) AS total FROM main WHERE r_action_taken = ?";
    if (!$hasOrgDataScope) $sql .= " AND FIND_IN_SET(?, r_assigned_to)";
    $stmt = $conn->prepare($sql);
    if ($hasOrgDataScope) {
        $stmt->bind_param("s", $action);
    } else {
        $stmt->bind_param("ss", $action, $fullname);
    }
    $stmt->execute();
    $counts[$action] = (int) $stmt->get_result()->fetch_assoc()['total'];
}

/* ============================================================
 * 4. PERSONAL TOTALS / TOTAL TASKS
 * ============================================================ */
$sql = "SELECT COUNT(*) AS total FROM main";
if (!$hasOrgDataScope) $sql .= " WHERE FIND_IN_SET(?, r_assigned_to)";
$stmt = $conn->prepare($sql);
if (!$hasOrgDataScope) $stmt->bind_param("s", $fullname);
$stmt->execute();
$totalTasks = (int) $stmt->get_result()->fetch_assoc()['total'];

$stmt = $conn->prepare(
    "SELECT
       SUM(CASE WHEN (r_action_taken IS NULL OR r_action_taken != 'Completed') THEN 1 ELSE 0 END) AS pending,
       SUM(CASE WHEN r_action_taken = 'Completed' THEN 1 ELSE 0 END) AS completed
     FROM main
     WHERE FIND_IN_SET(?, r_assigned_to)"
);
$stmt->bind_param("s", $fullname);
$stmt->execute();
$myStats = $stmt->get_result()->fetch_assoc();
$pendingCount   = (int) ($myStats['pending']   ?? 0);
$completedCount = (int) ($myStats['completed'] ?? 0);

/* ============================================================
 * 5. STATUS / WORKLIST COUNTS
 * ============================================================ */
$statusCount = function (string $col, string $value) use ($conn, $hasOrgDataScope, $fullname) {
    $sql = "SELECT COUNT(*) AS total FROM main WHERE $col = ?";
    if (!$hasOrgDataScope) $sql .= " AND FIND_IN_SET(?, r_assigned_to)";
    $stmt = $conn->prepare($sql);
    if ($hasOrgDataScope) {
        $stmt->bind_param("s", $value);
    } else {
        $stmt->bind_param("ss", $value, $fullname);
    }
    $stmt->execute();
    return (int) $stmt->get_result()->fetch_assoc()['total'];
};
$forInstructionTimeCounts = ['total' => $statusCount('r_action_taken', 'For Instruction')];
$forPrintingTimeCounts    = ['total' => $showForPrintingSection ? $statusCount('r_status', 'For Printing Routeslip') : 0];
/** Endorsed queue: short label; LIKE matches legacy longer values */
$endorsedStatusPattern = R_STATUS_ENDORSED_TO_CHIEF_LIKE;
$endorsedCountSql = 'SELECT COUNT(*) AS total FROM main WHERE r_status LIKE ?';
if (!$hasOrgDataScope) {
    $endorsedCountSql .= ' AND FIND_IN_SET(?, r_assigned_to)';
}
$stmt = $conn->prepare($endorsedCountSql);
if ($hasOrgDataScope) {
    $stmt->bind_param('s', $endorsedStatusPattern);
} else {
    $stmt->bind_param('ss', $endorsedStatusPattern, $fullname);
}
$stmt->execute();
$endorsedTimeCounts = ['total' => (int) $stmt->get_result()->fetch_assoc()['total']];

/* Worklists (org roles — panel visibility still filtered in markup) */
$forInstructionResult     = null;
$forforEndorsedCEPResult  = null;
$forRouteslipResult       = null;
if ($hasOrgDataScope) {
    $stmt = $conn->prepare(
        "SELECT * FROM main WHERE r_action_taken = 'For Instruction'
         ORDER BY $RECEIVED_DT DESC, r_document_received_date DESC"
    );
    $stmt->execute();
    $forInstructionResult = $stmt->get_result();

    $stmt = $conn->prepare(
        "SELECT * FROM main WHERE r_status LIKE ?
         ORDER BY $RECEIVED_DT DESC, r_document_received_time DESC"
    );
    $stmt->bind_param('s', $endorsedStatusPattern);
    $stmt->execute();
    $forforEndorsedCEPResult = $stmt->get_result();
}
if ($hasOrgDataScope && $showForPrintingSection && $role !== ROLE_SUPERVISOR) {
    $stmt = $conn->prepare(
        "SELECT * FROM main WHERE r_status = 'For Printing Routeslip'
         ORDER BY $RECEIVED_DT DESC, r_document_received_date DESC"
    );
    $stmt->execute();
    $forRouteslipResult = $stmt->get_result();
}

/* ============================================================
 * 6. URGENCY / TASK OVERVIEW / DIVISION CHIEF SUMMARY
 * ============================================================ */
$urgencyCounts = ['Urgent' => 0, 'Priority' => 0, 'Normal' => 0, 'Low' => 0];
$urgencyOtherCount = 0;
$urgencyRowsWithValue = 0;
if ($showUrgencyMonitoring || !$hasOrgDataScope) {
    // All-time, `main` only — no month filter. Normalize with LOWER(TRIM) so casing/whitespace still counts.
    $sql = "SELECT
        SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'urgent' THEN 1 ELSE 0 END)    AS c_urgent,
        SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'priority' THEN 1 ELSE 0 END) AS c_priority,
        SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'normal' THEN 1 ELSE 0 END)  AS c_normal,
        SUM(CASE WHEN LOWER(TRIM(COALESCE(r_urgency, ''))) = 'low' THEN 1 ELSE 0 END)     AS c_low,
        SUM(CASE WHEN r_urgency IS NOT NULL AND TRIM(r_urgency) != ''
                  AND LOWER(TRIM(r_urgency)) NOT IN ('urgent', 'priority', 'normal', 'low') THEN 1 ELSE 0 END) AS c_other,
        SUM(CASE WHEN r_urgency IS NOT NULL AND TRIM(r_urgency) != '' THEN 1 ELSE 0 END)   AS c_any
        FROM main";
    if (!$hasOrgDataScope) {
        $sql .= " WHERE FIND_IN_SET(?, r_assigned_to)";
    }
    $stmt = $conn->prepare($sql);
    if (!$hasOrgDataScope) {
        $stmt->bind_param('s', $fullname);
    }
    $stmt->execute();
    $urow = $stmt->get_result()->fetch_assoc() ?: [];
    $urgencyCounts['Urgent']   = (int) ($urow['c_urgent'] ?? 0);
    $urgencyCounts['Priority'] = (int) ($urow['c_priority'] ?? 0);
    $urgencyCounts['Normal']   = (int) ($urow['c_normal'] ?? 0);
    $urgencyCounts['Low']      = (int) ($urow['c_low'] ?? 0);
    $urgencyOtherCount         = (int) ($urow['c_other'] ?? 0);
    $urgencyRowsWithValue      = (int) ($urow['c_any'] ?? 0);
}
$urgencyAllTimeTotal = array_sum($urgencyCounts);

$taskCounts = ['total' => 0, 'pending' => 0, 'completed' => 0];
if ($showTaskOverviewBlock || !$hasOrgDataScope) {
    $sql = "SELECT
            COUNT(*) AS total,
            SUM(CASE WHEN (r_action_taken IS NULL OR r_action_taken != 'Completed') THEN 1 ELSE 0 END) AS pending,
            SUM(CASE WHEN r_action_taken = 'Completed' THEN 1 ELSE 0 END) AS completed
            FROM main";
    if (!$hasOrgDataScope) {
        $sql .= " WHERE FIND_IN_SET(?, r_assigned_to)";
    }
    $stmt = $conn->prepare($sql);
    if (!$hasOrgDataScope) {
        $stmt->bind_param("s", $fullname);
    }
    $stmt->execute();
    $tc = $stmt->get_result()->fetch_assoc();
    $taskCounts = [
        'total'     => (int) ($tc['total']     ?? 0),
        'pending'   => (int) ($tc['pending']   ?? 0),
        'completed' => (int) ($tc['completed'] ?? 0),
    ];
}

$divisionActions = ['For Instruction' => 0, 'For Review' => 0, 'Endorsed' => 0];
if ($hasOrgDataScope) {
    $stmt = $conn->prepare(
        "SELECT r_action_taken, COUNT(*) AS count
         FROM main
         WHERE r_action_taken IN ('For Instruction', 'For Review')
         GROUP BY r_action_taken"
    );
    $stmt->execute();
    $res = $stmt->get_result();
    while ($row = $res->fetch_assoc()) {
        $divisionActions[$row['r_action_taken']] = (int) $row['count'];
    }
    $stDiv = R_STATUS_ENDORSED_TO_CHIEF_LIKE;
    $stmt = $conn->prepare('SELECT COUNT(*) AS count FROM main WHERE r_status LIKE ?');
    $stmt->bind_param('s', $stDiv);
    $stmt->execute();
    $divisionActions['Endorsed'] = (int) ($stmt->get_result()->fetch_assoc()['count'] ?? 0);
}
?>

<!-- Dashboard Content -->
<div class="container-fluid p-0 dh-dashboard">

    <?php if ($hasOrgDataScope): ?>
    <!-- ====== Monthly Monitoring (this month) ====== -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-white border-bottom">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-chart-line text-primary me-2"></i>
                            Monthly Monitoring &mdash; <?= htmlspecialchars($monthLabel) ?>
                        </h5>
                        <a href="view_monthly_monitoring.php" class="btn btn-primary btn-sm">
                            <i class="fas fa-history me-1"></i>View Detailed Report
                        </a>
                    </div>
                </div>
                <div class="card-body">

                    <?php if ($showMonthlyQuickInsights): ?>
                    <!-- Quick Insights Strip (month-scoped; hidden for Supervisor) -->
                    <div class="row g-2 mb-4">
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="dh-insight dh-insight-blue">
                                <i class="fas fa-tachometer-alt"></i>
                                <div>
                                    <small>Avg Per Day</small>
                                    <strong><?= $avgPerDay ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="dh-insight <?= $momChange >= 0 ? 'dh-insight-green' : 'dh-insight-orange' ?>">
                                <i class="fas <?= $momChange >= 0 ? 'fa-arrow-trend-up' : 'fa-arrow-trend-down' ?>"></i>
                                <div>
                                    <small>vs Last Month</small>
                                    <strong><?= ($momChange >= 0 ? '+' : '') . $momChange ?>%</strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="dh-insight dh-insight-teal">
                                <i class="fas fa-clock"></i>
                                <div>
                                    <small>On-Time Rate</small>
                                    <strong><?= $onTimeRate ?>%</strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="dh-insight dh-insight-red">
                                <i class="fas fa-exclamation-circle"></i>
                                <div>
                                    <small>Currently Overdue</small>
                                    <strong><?= number_format($overdueCount) ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="dh-insight dh-insight-gray">
                                <i class="fas fa-archive"></i>
                                <div>
                                    <small>Backlog</small>
                                    <strong><?= number_format($backlogCount) ?></strong>
                                </div>
                            </div>
                        </div>
                        <div class="col-6 col-md-4 col-xl-2">
                            <div class="dh-insight dh-insight-purple">
                                <i class="fas fa-stopwatch"></i>
                                <div>
                                    <small>Avg Turnaround</small>
                                    <strong><?= $avgTurnaround ?>d</strong>
                                </div>
                            </div>
                        </div>
                    </div>
                    <?php endif; ?>

                    <!-- Main KPI cards -->
                    <div class="row g-3">
                        <div class="col-lg-3 col-md-6">
                            <div class="card border-0 dh-kpi dh-kpi-blue h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="dh-kpi-icon bg-primary text-white">
                                            <i class="fas fa-file-alt"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="text-primary fw-bold mb-0">NEW ROUTESLIPS</h6>
                                            <small class="text-muted">Received this month</small>
                                        </div>
                                    </div>
                                    <h2 class="text-primary mb-0 fw-bold"><?= number_format($newRouteslipsCount) ?></h2>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <div class="card border-0 dh-kpi dh-kpi-yellow h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="dh-kpi-icon bg-warning text-white">
                                            <i class="fas fa-sign-out-alt"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="text-warning fw-bold mb-0">OUT ROUTESLIPS</h6>
                                            <small class="text-muted">Marked Out this month</small>
                                        </div>
                                    </div>
                                    <h2 class="text-warning mb-0 fw-bold"><?= number_format($outRouteslipsCount) ?></h2>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <div class="card border-0 dh-kpi dh-kpi-green h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="dh-kpi-icon bg-success text-white">
                                            <i class="fas fa-check-circle"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="text-success fw-bold mb-0">COMPLETED</h6>
                                            <small class="text-muted">Closed this month</small>
                                        </div>
                                    </div>
                                    <h2 class="text-success mb-0 fw-bold"><?= number_format($completedRouteslipsCount) ?></h2>
                                </div>
                            </div>
                        </div>
                        <div class="col-lg-3 col-md-6">
                            <div class="card border-0 dh-kpi dh-kpi-red h-100">
                                <div class="card-body">
                                    <div class="d-flex align-items-center mb-2">
                                        <div class="dh-kpi-icon bg-danger text-white">
                                            <i class="fas fa-hourglass-half"></i>
                                        </div>
                                        <div class="ms-3">
                                            <h6 class="text-danger fw-bold mb-0">PENDING</h6>
                                            <small class="text-muted">From this month</small>
                                        </div>
                                    </div>
                                    <h2 class="text-danger mb-0 fw-bold"><?= number_format($pendingMonthCount) ?></h2>
                                </div>
                            </div>
                        </div>
                    </div>

                    <!-- Completion progress bar -->
                    <div class="mt-4 px-1">
                        <div class="d-flex justify-content-between mb-1">
                            <small class="text-muted fw-semibold">Completion Rate (this month)</small>
                            <small class="text-info fw-bold"><?= $completionRate ?>%</small>
                        </div>
                        <div class="progress" style="height: 10px;">
                            <div class="progress-bar bg-info" role="progressbar"
                                 style="width: <?= max(0, min($completionRate, 100)) ?>%"></div>
                        </div>
                    </div>

                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($hasOrgDataScope): ?>
    <!-- ====== Statistics Cards Row ====== -->
    <div class="row mb-4">
        <?php if ($showUrgencyMonitoring): ?>
        <div class="col-lg-4 col-md-6 mb-3">
            <div class="card h-100">
                <div class="card-header bg-white border-bottom">
                    <h6 class="card-title mb-0">
                        <i class="fas fa-exclamation-triangle text-danger me-2"></i>
                        Urgency Monitoring
                        <small class="text-muted fw-normal d-block mt-1">All time — counts from the <code>main</code> table only (no month filter)</small>
                    </h6>
                </div>
                <div class="card-body">
                    <?php
                    $urgencyDenom = $urgencyRowsWithValue > 0 ? $urgencyRowsWithValue : max(1, $urgencyAllTimeTotal);
                    $urgencyMeta = [
                        'Urgent'   => ['color' => 'danger',  'badge' => 'danger'],
                        'Priority' => ['color' => 'warning', 'badge' => 'warning'],
                        'Normal'   => ['color' => 'info',    'badge' => 'info'],
                        'Low'      => ['color' => 'success', 'badge' => 'success'],
                    ];
                    foreach ($urgencyMeta as $level => $meta):
                        $count = $urgencyCounts[$level];
                        $pct = round(($count / $urgencyDenom) * 100);
                    ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-<?= $meta['color'] ?> fw-semibold"><?= $level ?></span>
                                <span class="badge bg-<?= $meta['badge'] ?>"><?= number_format($count) ?></span>
                            </div>
                            <div class="progress" style="height: 5px;">
                                <div class="progress-bar bg-<?= $meta['badge'] ?>"
                                     role="progressbar" style="width: <?= $pct ?>%"></div>
                            </div>
                        </div>
                    <?php endforeach; ?>
                    <?php if ($urgencyOtherCount > 0): ?>
                        <div class="mb-3">
                            <div class="d-flex justify-content-between align-items-center mb-1">
                                <span class="text-secondary fw-semibold">Other label</span>
                                <span class="badge bg-secondary"><?= number_format($urgencyOtherCount) ?></span>
                            </div>
                            <div class="progress" style="height: 5px;">
                                <div class="progress-bar bg-secondary"
                                     role="progressbar" style="width: <?= round(($urgencyOtherCount / $urgencyDenom) * 100) ?>%"></div>
                            </div>
                        </div>
                    <?php endif; ?>
                    <p class="text-muted small mb-0 pt-2 border-top mt-2">
                        <strong><?= number_format($urgencyRowsWithValue) ?></strong> row(s) in <code>main</code> with <code>r_urgency</code> set (all time).
                        <?php if ($urgencyOtherCount === 0): ?>
                            Urgent + Priority + Normal + Low = <strong><?= number_format($urgencyAllTimeTotal) ?></strong> (matches).
                        <?php else: ?>
                            Standard four levels = <?= number_format($urgencyAllTimeTotal) ?> · other labels = <?= number_format($urgencyOtherCount) ?>.
                        <?php endif; ?>
                    </p>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <?php if ($showTaskOverviewBlock): ?>
        <div class="col-lg-4 col-md-6 mb-3">
            <div class="card h-100">
                <div class="card-header bg-white border-bottom">
                    <h6 class="card-title mb-0">
                        <i class="fas fa-tasks text-primary me-2"></i>
                        Task Overview
                    </h6>
                </div>
                <div class="card-body">
                    <?php
                    $totalTaskCount = $taskCounts['total'];
                    $pendingShare   = $totalTaskCount > 0 ? round(($taskCounts['pending']   / $totalTaskCount) * 100) : 0;
                    $completedShare = $totalTaskCount > 0 ? round(($taskCounts['completed'] / $totalTaskCount) * 100) : 0;
                    ?>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="text-secondary fw-semibold">Total Tasks</span>
                        <span class="badge bg-secondary"><?= number_format($taskCounts['total']) ?></span>
                    </div>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-warning fw-semibold">Pending</span>
                            <span class="badge bg-warning"><?= number_format($taskCounts['pending']) ?></span>
                        </div>
                        <div class="progress" style="height: 5px;">
                            <div class="progress-bar bg-warning" role="progressbar"
                                 style="width: <?= $pendingShare ?>%"></div>
                        </div>
                    </div>
                    <div>
                        <div class="d-flex justify-content-between align-items-center mb-1">
                            <span class="text-success fw-semibold">Completed</span>
                            <span class="badge bg-success"><?= number_format($taskCounts['completed']) ?></span>
                        </div>
                        <div class="progress" style="height: 5px;">
                            <div class="progress-bar bg-success" role="progressbar"
                                 style="width: <?= $completedShare ?>%"></div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <?php endif; ?>

        <div class="col-lg-4 col-md-6 mb-3">
            <div class="card h-100">
                <div class="card-header bg-white border-bottom">
                    <h6 class="card-title mb-0">
                        <i class="fas fa-user-tie text-primary me-2"></i>
                        Division Chief Actions
                    </h6>
                </div>
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="text-warning fw-semibold">For Instruction</span>
                        <span class="badge bg-warning"><?= number_format($divisionActions['For Instruction']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center mb-3">
                        <span class="text-info fw-semibold">For Review</span>
                        <span class="badge bg-info"><?= number_format($divisionActions['For Review']) ?></span>
                    </div>
                    <div class="d-flex justify-content-between align-items-center">
                        <span class="text-success fw-semibold">Endorsed</span>
                        <span class="badge bg-success"><?= number_format($divisionActions['Endorsed']) ?></span>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($hasOrgDataScope): ?>
    <!-- For Instruction Routeslips -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-white border-bottom">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-clipboard-list text-warning me-2"></i>
                            For Instruction Routeslips
                            <span class="badge bg-warning ms-2"><?= number_format($forInstructionTimeCounts['total']) ?></span>
                        </h5>
                    </div>
                </div>
                <div class="card-body">
                    <?php if ($forInstructionResult && $forInstructionResult->num_rows > 0): ?>
                        <div class="row g-3">
                            <?php while ($row = $forInstructionResult->fetch_assoc()):
                                $subj = (string) ($row['r_subject'] ?? '');
                                $subjShort = mb_strlen($subj) > 80 ? mb_substr($subj, 0, 80) . '…' : $subj;
                            ?>
                                <div class="col-lg-4 col-md-6">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h6 class="card-title mb-0">Routeslip #<?= htmlspecialchars($row['r_no']) ?></h6>
                                                <span class="badge bg-warning">For Instruction</span>
                                            </div>
                                            <p class="card-text text-muted small mb-3"><?= htmlspecialchars($subjShort) ?></p>
                                            <div class="row g-2 text-muted small mb-3">
                                                <div class="col-12">
                                                    <i class="fas fa-user me-1"></i>
                                                    <strong>From:</strong> <?= htmlspecialchars($row['r_from']) ?>
                                                </div>
                                                <div class="col-12">
                                                    <i class="fas fa-pen me-1"></i>
                                                    <strong>Signatory:</strong> <?= htmlspecialchars($row['r_signatory']) ?>
                                                </div>
                                            </div>
                                            <a href="routeslip_info.php?r_no=<?= urlencode($row['r_no']) ?>" class="btn btn-primary btn-sm w-100">
                                                <i class="fas fa-eye me-1"></i>View Details
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-clipboard text-muted" style="font-size: 3rem;"></i>
                            <p class="text-muted mt-2">No routeslips pending for instruction</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($hasOrgDataScope && $showForPrintingSection && $role !== ROLE_SUPERVISOR): ?>
    <!-- For Printing Routeslips -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-white border-bottom">
                    <div class="d-flex justify-content-between align-items-center">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-print text-info me-2"></i>
                            For Printing Routeslips
                            <span class="badge bg-info ms-2"><?= number_format($forPrintingTimeCounts['total']) ?></span>
                        </h5>
                        <a href="view_routeslips.php?r_status=For Printing Routeslip" class="btn btn-info btn-sm">
                            <i class="fas fa-eye me-1"></i>View All
                        </a>
                    </div>
                </div>
                <div class="card-body">
                    <?php if ($forRouteslipResult && $forRouteslipResult->num_rows > 0): ?>
                        <div class="row g-3">
                            <?php while ($row = $forRouteslipResult->fetch_assoc()):
                                $subj = (string) ($row['r_subject'] ?? '');
                                $subjShort = mb_strlen($subj) > 80 ? mb_substr($subj, 0, 80) . '…' : $subj;
                            ?>
                                <div class="col-lg-4 col-md-6">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h6 class="card-title mb-0">Routeslip #<?= htmlspecialchars($row['r_no']) ?></h6>
                                                <span class="badge bg-info">For Printing</span>
                                            </div>
                                            <p class="card-text text-muted small mb-3"><?= htmlspecialchars($subjShort) ?></p>
                                            <div class="mb-3">
                                                <i class="fas fa-user-tag me-1"></i>
                                                <strong>Assigned:</strong>
                                                <?php if (!empty($row['r_assigned_to'])): ?>
                                                    <span class="badge bg-primary"><?= htmlspecialchars($row['r_assigned_to']) ?></span>
                                                <?php else: ?>
                                                    <span class="badge bg-danger">Unassigned</span>
                                                <?php endif; ?>
                                            </div>
                                            <a href="routeslip_info.php?r_no=<?= urlencode($row['r_no']) ?>" class="btn btn-primary btn-sm w-100">
                                                <i class="fas fa-eye me-1"></i>View Details
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-print text-muted" style="font-size: 3rem;"></i>
                            <p class="text-muted mt-2">No routeslips pending for printing</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($hasOrgDataScope): ?>
    <!-- Endorsed to Chief -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-white border-bottom">
                    <h5 class="card-title mb-0">
                        <i class="fas fa-user-check text-success me-2"></i>
                        Endorsed to Chief
                        <span class="badge bg-success ms-2"><?= number_format($endorsedTimeCounts['total']) ?></span>
                    </h5>
                </div>
                <div class="card-body">
                    <?php if ($forforEndorsedCEPResult && $forforEndorsedCEPResult->num_rows > 0): ?>
                        <div class="row g-3">
                            <?php while ($row = $forforEndorsedCEPResult->fetch_assoc()):
                                $subj = (string) ($row['r_subject'] ?? '');
                                $subjShort = mb_strlen($subj) > 80 ? mb_substr($subj, 0, 80) . '…' : $subj;
                            ?>
                                <div class="col-lg-4 col-md-6">
                                    <div class="card border-0 shadow-sm h-100">
                                        <div class="card-body">
                                            <div class="d-flex justify-content-between align-items-start mb-2">
                                                <h6 class="card-title mb-0">Routeslip #<?= htmlspecialchars($row['r_no']) ?></h6>
                                                <span class="badge bg-success">Endorsed</span>
                                            </div>
                                            <p class="card-text text-muted small mb-3"><?= htmlspecialchars($subjShort) ?></p>
                                            <div class="mb-3">
                                                <i class="fas fa-user-tag me-1"></i>
                                                <strong>Assigned:</strong>
                                                <span class="badge bg-primary"><?= htmlspecialchars($row['r_assigned_to']) ?></span>
                                            </div>
                                            <a href="routeslip_info.php?r_no=<?= urlencode($row['r_no']) ?>" class="btn btn-primary btn-sm w-100">
                                                <i class="fas fa-eye me-1"></i>View Details
                                            </a>
                                        </div>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        </div>
                    <?php else: ?>
                        <div class="text-center py-4">
                            <i class="fas fa-user-check text-muted" style="font-size: 3rem;"></i>
                            <p class="text-muted mt-2">No routeslips endorsed to chief</p>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($hasOrgDataScope): ?>
    <!-- Focal Performance Overview -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-white border-bottom">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-users text-primary me-2"></i>
                            Focal Performance Overview
                            <span class="badge bg-primary ms-2"><?= count($focalProgress) ?> focals</span>
                            <?php if ($unassignedOverview['total'] > 0): ?>
                                <span class="badge bg-primary ms-1"
                                      title="Routeslips with no focal in r_assigned_to">
                                    <?= number_format($unassignedOverview['total']) ?> unassigned
                                </span>
                            <?php endif; ?>
                        </h5>
                        <small class="text-muted">Sorted by total assigned routeslips</small>
                    </div>
                </div>
                <div class="card-body">
                    <?php if (empty($focalProgress) && ($unassignedOverview['total'] ?? 0) === 0): ?>
                        <div class="text-center py-4">
                            <i class="fas fa-user-friends text-muted" style="font-size: 3rem;"></i>
                            <p class="text-muted mt-2">No focal data available yet</p>
                        </div>
                    <?php else: ?>
                        <div class="row g-3">
                            <?php if (($unassignedOverview['total'] ?? 0) > 0): ?>
                                <div class="col-lg-4 col-md-6">
                                    <div class="card border-0 shadow-sm h-100 dh-focal-card">
                                        <div class="card-body text-center">
                                            <div class="rounded-circle mb-3 mx-auto d-flex align-items-center justify-content-center bg-light text-primary border"
                                                 style="width: 60px; height: 60px;">
                                                <i class="fas fa-user-slash fa-lg"></i>
                                            </div>
                                            <h6 class="fw-bold mb-1">Unassigned</h6>
                                            <small class="text-muted d-block mb-3">
                                                <?= number_format($unassignedOverview['total']) ?> total &middot;
                                                <?= (int) $unassignedOverview['completedPercentage'] ?>% complete
                                            </small>
                                            <div class="progress mb-2" style="height: 8px;">
                                                <div class="progress-bar bg-success"
                                                     role="progressbar"
                                                     style="width: <?= (int) $unassignedOverview['completedPercentage'] ?>%"></div>
                                            </div>
                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <div class="dh-focal-stat dh-focal-stat-green">
                                                        <strong><?= number_format($unassignedOverview['completed']) ?></strong>
                                                        <small>Completed</small>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="dh-focal-stat dh-focal-stat-orange">
                                                        <strong><?= number_format($unassignedOverview['pending']) ?></strong>
                                                        <small>Pending</small>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="d-grid gap-2">
                                                <a href="a_assigned_focal.php?unassigned=1"
                                                   class="btn btn-primary btn-sm">View Routeslips</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endif; ?>
                            <?php foreach ($focalProgress as $focal): ?>
                                <div class="col-lg-4 col-md-6">
                                    <div class="card border-0 shadow-sm h-100 dh-focal-card">
                                        <div class="card-body text-center">
                                            <img src="<?= htmlspecialchars($focal['profilepic']) ?>"
                                                 alt="Profile"
                                                 class="rounded-circle mb-3"
                                                 width="60" height="60"
                                                 style="object-fit: cover;">
                                            <h6 class="fw-bold mb-1"><?= htmlspecialchars($focal['name']) ?></h6>
                                            <small class="text-muted d-block mb-3">
                                                <?= number_format($focal['total']) ?> total &middot;
                                                <?= $focal['completedPercentage'] ?>% complete
                                            </small>
                                            <div class="progress mb-2" style="height: 8px;">
                                                <div class="progress-bar bg-success"
                                                     role="progressbar"
                                                     style="width: <?= $focal['completedPercentage'] ?>%"></div>
                                            </div>
                                            <div class="row g-2 mb-3">
                                                <div class="col-6">
                                                    <div class="dh-focal-stat dh-focal-stat-green">
                                                        <strong><?= number_format($focal['completed']) ?></strong>
                                                        <small>Completed</small>
                                                    </div>
                                                </div>
                                                <div class="col-6">
                                                    <div class="dh-focal-stat dh-focal-stat-orange">
                                                        <strong><?= number_format($focal['pending']) ?></strong>
                                                        <small>Pending</small>
                                                    </div>
                                                </div>
                                            </div>
                                            <div class="d-grid gap-2">
                                                <a href="profile.php?r_assigned_to=<?= urlencode($focal['name']) ?>"
                                                   class="btn btn-outline-primary btn-sm">View Profile</a>
                                                <a href="a_assigned_focal.php?r_assigned_to=<?= urlencode($focal['name']) ?>"
                                                   class="btn btn-primary btn-sm">View Routeslips</a>
                                            </div>
                                        </div>
                                    </div>
                                </div>
                            <?php endforeach; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($role === ROLE_USER): ?>
    <!-- Personal Dashboard for Focal -->
    <div class="row mb-4">
        <div class="col-md-6 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="avatar bg-warning text-white rounded-circle mx-auto mb-3" style="width: 60px; height: 60px; line-height: 60px;">
                        <i class="fas fa-clock fa-lg"></i>
                    </div>
                    <h3 class="text-warning mb-2"><?= number_format($pendingCount) ?></h3>
                    <h6 class="text-muted mb-0">Pending Routeslips</h6>
                    <small class="text-muted">Assigned to you</small>
                </div>
            </div>
        </div>
        <div class="col-md-6 mb-3">
            <div class="card border-0 shadow-sm h-100">
                <div class="card-body text-center">
                    <div class="avatar bg-success text-white rounded-circle mx-auto mb-3" style="width: 60px; height: 60px; line-height: 60px;">
                        <i class="fas fa-check-circle fa-lg"></i>
                    </div>
                    <h3 class="text-success mb-2"><?= number_format($completedCount) ?></h3>
                    <h6 class="text-muted mb-0">Completed Routeslips</h6>
                    <small class="text-muted">Successfully finished</small>
                </div>
            </div>
        </div>
        <div class="col-12">
            <div class="card">
                <div class="card-body">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h6 class="mb-1">Your Routeslips</h6>
                            <small class="text-muted">Access and manage all assigned routeslips</small>
                        </div>
                        <a href="assigned_focal.php" class="btn btn-primary">
                            <i class="fas fa-list me-2"></i>View All Routeslips
                        </a>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

    <?php if ($showRecentActivity): ?>
    <!-- Recent Activity (Admin & Super Admin) -->
    <div class="row mb-4">
        <div class="col-12">
            <div class="card">
                <div class="card-header bg-white border-bottom">
                    <div class="d-flex justify-content-between align-items-center flex-wrap gap-2">
                        <h5 class="card-title mb-0">
                            <i class="fas fa-history text-primary me-2"></i>
                            Recent Activity
                            <small class="text-muted ms-2">(latest 30 across all users)</small>
                        </h5>
                    </div>
                </div>
                <div class="card-body">
                    <div class="list-group list-group-flush dh-activity" style="max-height: 460px; overflow-y: auto;">
                        <?php
                        $historyResult = null;
                        $historyQuery = "SELECT routeslip_no, user_id, action, created_at
                                         FROM routeslip_history
                                         ORDER BY created_at DESC LIMIT 30";
                        $stmt = $conn->prepare($historyQuery);
                        if ($stmt !== false) {
                            $stmt->execute();
                            $historyResult = $stmt->get_result();
                        }

                        if ($historyResult && $historyResult->num_rows > 0):
                            while ($row = $historyResult->fetch_assoc()):
                                $action = (string) ($row['action'] ?? '');
                                $actionLower = strtolower($action);

                                $badgeClass = "bg-secondary";
                                $iconClass  = "fas fa-info-circle";
                                if (strpos($actionLower, "completed") !== false) {
                                    $badgeClass = "bg-success";
                                    $iconClass  = "fas fa-check-circle";
                                } elseif (strpos($actionLower, "assigned") !== false || strpos($actionLower, "forwarded") !== false) {
                                    $badgeClass = "bg-info";
                                    $iconClass  = "fas fa-user-plus";
                                } elseif (strpos($actionLower, "out") !== false) {
                                    $badgeClass = "bg-warning";
                                    $iconClass  = "fas fa-sign-out-alt";
                                } elseif (strpos($actionLower, "updated") !== false || strpos($actionLower, "edit") !== false) {
                                    $badgeClass = "bg-warning";
                                    $iconClass  = "fas fa-edit";
                                } elseif (strpos($actionLower, "created") !== false || strpos($actionLower, "added") !== false) {
                                    $badgeClass = "bg-primary";
                                    $iconClass  = "fas fa-plus-circle";
                                } elseif (strpos($actionLower, "deleted") !== false || strpos($actionLower, "removed") !== false) {
                                    $badgeClass = "bg-danger";
                                    $iconClass  = "fas fa-trash";
                                } elseif (strpos($actionLower, "review") !== false) {
                                    $badgeClass = "bg-info";
                                    $iconClass  = "fas fa-eye";
                                } elseif (strpos($actionLower, "instruction") !== false) {
                                    $badgeClass = "bg-warning";
                                    $iconClass  = "fas fa-clipboard-list";
                                }

                                $userQuery = "SELECT fullname FROM users WHERE id = ?";
                                $userStmt = $conn->prepare($userQuery);
                                $userStmt->bind_param("i", $row['user_id']);
                                $userStmt->execute();
                                $userRow  = $userStmt->get_result()->fetch_assoc();
                                $userName = $userRow['fullname'] ?? "Unknown User";

                                $createdAt = $row['created_at'] ?? null;
                                $relTime   = $createdAt ? strtotime($createdAt) : false;
                                $relText   = '';
                                if ($relTime) {
                                    $diff = time() - $relTime;
                                    if      ($diff < 60)        $relText = "just now";
                                    elseif  ($diff < 3600)      $relText = floor($diff / 60)   . "m ago";
                                    elseif  ($diff < 86400)     $relText = floor($diff / 3600) . "h ago";
                                    elseif  ($diff < 86400 * 7) $relText = floor($diff / 86400) . "d ago";
                                    else                        $relText = date('M j, Y', $relTime);
                                }
                            ?>
                                <div class="list-group-item border-0 py-3 dh-activity-item">
                                    <div class="d-flex align-items-center">
                                        <div class="dh-activity-icon <?= $badgeClass ?>">
                                            <i class="<?= $iconClass ?> text-white"></i>
                                        </div>
                                        <div class="flex-grow-1 ms-3">
                                            <h6 class="mb-1"><?= htmlspecialchars($action) ?></h6>
                                            <small class="text-muted">
                                                <i class="fas fa-user me-1"></i><?= htmlspecialchars($userName) ?>
                                                &nbsp;&middot;&nbsp;
                                                <i class="fas fa-clock me-1"></i><?= htmlspecialchars($relText) ?>
                                                <?php if ($relTime): ?>
                                                    <span class="text-muted">(<?= date('M j, Y g:i A', $relTime) ?>)</span>
                                                <?php endif; ?>
                                            </small>
                                        </div>
                                        <a href="routeslip_info.php?r_no=<?= htmlspecialchars($row['routeslip_no']) ?>"
                                           class="btn btn-outline-primary btn-sm">
                                            #<?= htmlspecialchars($row['routeslip_no']) ?>
                                        </a>
                                    </div>
                                </div>
                            <?php endwhile; ?>
                        <?php else: ?>
                            <div class="text-center py-4">
                                <i class="fas fa-history text-muted" style="font-size: 3rem;"></i>
                                <p class="text-muted mt-2">No recent activity found</p>
                            </div>
                        <?php endif; ?>
                    </div>
                </div>
            </div>
        </div>
    </div>
    <?php endif; ?>

</div>

<link rel="stylesheet" href="../assets/css/dashboard-subheader.css">
