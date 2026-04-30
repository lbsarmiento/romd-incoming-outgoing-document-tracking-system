<?php
<<<<<<< HEAD
session_start();
include "auth/db.php";
include "auth/check_permission.php";

// Check if user has at least Admin role (1)
checkPermission(1);

if (!isset($conn)) {
    die("Database connection not established.");
}

$role = $_SESSION['role'];
$fullname = $_SESSION['fullname'];
$position = $_SESSION['position'];

?>
<?php include "head.php";?>
  <body class=""> 
    <aside class="sidebar sidebar-default sidebar-white sidebar-base navs-rounded-all ">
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
                              <?php if ($role == 1): ?>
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
   <div class="col-sm-12">
    <div class="card">
        <div class="card-header d-flex justify-content-between">
            <div class="header-title">
                <h4 class="card-title">User List</h4>
            </div>
        </div>
        <div class="card-body px-0">
            <div class="table-responsive">
                <table id="user-list-table" class="table table-striped">
                    <thead>
                        <tr>
                            <th>ID</th>
                            <th>Full Name</th>
                            <th>Email</th>
                            <th>Position</th>
                            <th>Role</th>
                            <th>Last Updated</th>
                            <th style="min-width: 100px">Action</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        
                        $query = "SELECT * FROM users";
                        $result = mysqli_query($conn, $query);

                        if (!$result) {
                            die("Query Failed: " . mysqli_error($conn));
                        }

                        while ($users = mysqli_fetch_assoc($result)) {
                            echo "<tr>";
                            echo "<td>" . $users['id'] . "</td>";
                            echo "<td>" . $users['fullname'] . "</td>";
                            echo "<td>" . $users['email'] . "</td>";
                            echo "<td>" . $users['position'] . "</td>";
                            echo "<td>";
                            if ($users['role'] == 1) {
                                echo "Admin";
                            } elseif ($users['role'] == 2) {
                                echo "Super Admin";
                            } else {
                                echo "User";
                            }
                            echo "</td>";
                            echo "<td>" . $users['updated_at'] . "</td>";
                            echo "<td>
                                <div class='flex align-items-center list-user-action'>
                                    <a class='btn btn-sm btn-icon btn-warning' data-bs-toggle='tooltip' title='Edit' href='edit_user.php?id=" . $users['id'] . "'>
                                        <i class='fas fa-edit'></i>
                                    </a>
                                    <a class='btn btn-sm btn-icon btn-danger' data-bs-toggle='tooltip' title='Delete' href='delete_user.php?id=" . $users['id'] . "'>
                                        <i class='fas fa-trash'></i>
                                    </a>
                                </div>
                              </td>";
                            echo "</tr>";
                        }
                        ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>
</div>
      </div>
    <?php include "js_script.php"; //JS SCRIPT?>
  </body>
</html>
=======
require_once __DIR__ . '/includes/bootstrap.php';

Auth::requireRole([ROLE_SUPERADMIN]);

/**
 * @return array{class: string, label: string}
 */
function user_list_role_badge(int $r): array
{
    return match ($r) {
        ROLE_USER       => ['class' => 'bg-secondary', 'label' => 'User'],
        ROLE_ADMIN      => ['class' => 'bg-primary',   'label' => 'Admin'],
        ROLE_SUPERVISOR => ['class' => 'bg-info',      'label' => 'Supervisor'],
        ROLE_SUPERADMIN => ['class' => 'bg-danger',    'label' => 'Super Admin'],
        default         => ['class' => 'bg-light text-dark', 'label' => 'Unknown (' . $r . ')'],
    };
}

$users = Database::all(
    'SELECT id, fullname, email, position, role, updated_at FROM users ORDER BY fullname ASC',
    '',
    []
);
$totalUsers = count($users);
?>
<?php include 'head.php'; ?>
  <body class="">
    <aside class="sidebar sidebar-default sidebar-white sidebar-base navs-rounded-all ">
        <?php include 'index_logo.php'; ?>
        <?php include 'sidebar.php'; ?>
        <div class="sidebar-footer"></div>
    </aside>
    <main class="main-content">
      <div class="position-relative iq-banner">
        <?php include 'header.php'; ?>
        <div class="iq-navbar-header" style="height: 215px;">
            <div class="container-fluid iq-container">
                <div class="row">
                    <div class="col-md-12">
                        <div class="flex-wrap d-flex justify-content-between align-items-center">
                            <div>
                                <h1>User management</h1>
                                <p>Accounts, roles, and last update — Super Admin only</p>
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
            <div class="col-12">
                <div class="card shadow-sm">
                    <div class="card-header border-bottom py-3">
                        <div class="d-flex flex-column flex-md-row align-items-md-center justify-content-md-between gap-3">
                            <div>
                                <h4 class="card-title mb-1">All users</h4>
                                <p class="text-muted small mb-0">
                                    <span class="fw-semibold text-body"><?= (int) $totalUsers ?></span> registered
                                    &middot; roles: 0 User, 1 Admin, 2 Supervisor, 3 Super Admin
                                </p>
                            </div>
                            <div class="input-group" style="max-width: 320px;">
                                <span class="input-group-text"><i class="fas fa-search"></i></span>
                                <input type="search" class="form-control" id="userListSearch" placeholder="Filter by name, email, position…" autocomplete="off" aria-label="Filter users">
                            </div>
                        </div>
                    </div>
                    <div class="card-body px-0 pt-0">
                        <div class="table-responsive">
                            <table class="table table-hover table-striped align-middle mb-0" id="userListTable">
                                <thead class="table-light">
                                    <tr>
                                        <th scope="col" class="ps-3">#</th>
                                        <th scope="col">Name</th>
                                        <th scope="col">Email</th>
                                        <th scope="col">Position</th>
                                        <th scope="col">Role</th>
                                        <th scope="col">Last updated</th>
                                        <th scope="col" class="text-end pe-3" style="min-width: 7rem">Actions</th>
                                    </tr>
                                </thead>
                                <tbody>
                                <?php if ($totalUsers === 0): ?>
                                    <tr>
                                        <td colspan="7" class="text-center text-muted py-5">No users found.</td>
                                    </tr>
                                <?php else: ?>
                                <?php foreach ($users as $u):
                                    $rid     = (int) ($u['id'] ?? 0);
                                    $rval    = (int) ($u['role'] ?? 0);
                                    $rb      = user_list_role_badge($rval);
                                    $rowSearch = function_exists('mb_strtolower')
                                        ? mb_strtolower(($u['fullname'] ?? '') . ' ' . ($u['email'] ?? '') . ' ' . ($u['position'] ?? ''), 'UTF-8')
                                        : strtolower(($u['fullname'] ?? '') . ' ' . ($u['email'] ?? '') . ' ' . ($u['position'] ?? ''));
                                    $rawUpd  = (string) ($u['updated_at'] ?? '');
                                    $ts      = $rawUpd !== '' ? strtotime($rawUpd) : false;
                                    $upLabel = $ts ? date('M j, Y g:i A', $ts) : '—';
                                    $upRel   = '';
                                    if ($ts) {
                                        $d = time() - $ts;
                                        if      ($d < 60)          $upRel = 'just now';
                                        elseif  ($d < 3600)        $upRel = floor($d / 60)   . 'm ago';
                                        elseif  ($d < 86400)       $upRel = floor($d / 3600) . 'h ago';
                                        elseif  ($d < 86400 * 7)  $upRel = floor($d / 86400) . 'd ago';
                                    }
                                    $isSelf  = $rid > 0 && $rid === (int) Auth::id();
                                ?>
                                    <tr class="user-list-row" data-search="<?= e($rowSearch) ?>">
                                        <td class="ps-3 text-muted small"><?= $rid ?></td>
                                        <td>
                                            <div class="fw-semibold"><?= e($u['fullname'] ?? '') ?></div>
                                            <?php if ($isSelf): ?>
                                                <span class="badge bg-light text-dark border">You</span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-break small"><?= e($u['email'] ?? '') ?></td>
                                        <td class="small"><?= e($u['position'] ?? '—') ?></td>
                                        <td><span class="badge <?= e($rb['class']) ?>"><?= e($rb['label']) ?></span></td>
                                        <td class="small">
                                            <div><?= e($upLabel) ?></div>
                                            <?php if ($upRel !== ''): ?>
                                                <span class="text-muted"><?= e($upRel) ?></span>
                                            <?php endif; ?>
                                        </td>
                                        <td class="text-end pe-3">
                                            <a class="btn btn-sm btn-icon btn-warning" data-bs-toggle="tooltip" title="Edit" href="edit_user.php?id=<?= (int) $rid ?>">
                                                <i class="fas fa-edit"></i>
                                            </a>
                                            <?php if ($isSelf): ?>
                                                <span class="btn btn-sm btn-icon btn-light disabled opacity-50" title="You cannot delete your own account"><i class="fas fa-trash"></i></span>
                                            <?php else: ?>
                                                <a class="btn btn-sm btn-icon btn-danger" data-bs-toggle="tooltip" title="Delete" href="delete_user.php?id=<?= (int) $rid ?>" onclick="return confirm('Delete this user? This cannot be undone.');">
                                                    <i class="fas fa-trash"></i>
                                                </a>
                                            <?php endif; ?>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php endif; ?>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </div>
            </div>
        </div>
      </div>
    <?php include 'footer.php'; ?>
    <?php include 'js_script.php'; ?>
    <script>
    (function () {
        var input = document.getElementById('userListSearch');
        var table = document.getElementById('userListTable');
        if (!input || !table) return;
        var rows = table.querySelectorAll('tbody tr.user-list-row');
        input.addEventListener('input', function () {
            var q = (input.value || '').trim().toLowerCase();
            rows.forEach(function (row) {
                var hay = (row.getAttribute('data-search') || '');
                row.style.display = (q === '' || hay.indexOf(q) !== -1) ? '' : 'none';
            });
        });
    })();
    </script>
  </body>
</html>
>>>>>>> 63f4a12a (Initial commit)
