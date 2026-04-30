<?php
session_start();
include "auth/db.php";
if (!isset($_SESSION['user_id'])) {
    header("Location: ../dashboard/auth/sign-in.php");
    exit;
}

$assigned_focal = $_SESSION['fullname'] ?? null;
$role = $_SESSION['role'] ?? null;
?>

<?php include "head.php";?>
<style type="text/css">
  .table td {
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
    max-width: 200px; /* Adjust width as needed */
}

</style>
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
          </div>          <!-- Nav Header Component End -->
        <!--Nav End-->
      </div>
      <div class="conatiner-fluid content-inner mt-n5 py-0">
        <!-- Button to trigger the modal -->
      <div class="row">
        <div class="col-sm-12">
               <div class="card">
                  <div class="card-header d-flex justify-content-between">
                     <div class="header-title">
                        <h4 class="card-title"> All Routeslips </h4>
                     </div>
                  </div>
                  <div class="card-body">
                      <p>View all routeslip information.</p>
                      <div class="custom-datatable-entries">
                          <table id="datatable" class="table table-hover" data-toggle="data-table">
                              <thead>
                                  <tr>
                                      <th>Routeslip No.</th>
                                      <th>Document Type</th>
                                      <th>Subject</th>
                                      <th>From</th>
                                      <th>Signatory</th>
                                  </tr>
                              </thead>
                                  <?php
                                // Check if r_action_taken is set for filtering
                                if (isset($_GET['r_action_taken'])) {
                                    $r_action_taken = trim($_GET['r_action_taken']); // Trim whitespace
                                    
                                    if ($role == 1) {
                                        // Admin role: Show all routeslips with the specific action
                                        $query = "SELECT * FROM main WHERE r_action_taken = ? ORDER BY r_start_date DESC";
                                        $stmt = $conn->prepare($query);
                                        if (!$stmt) {
                                            die("Error preparing statement: " . $conn->error);
                                        }
                                        $stmt->bind_param("s", $r_action_taken);
                                    } else {
                                        // Non-admin role: Show only assigned routeslips with the specific action
                                        $query = "SELECT * FROM main WHERE r_action_taken = ? AND FIND_IN_SET(?, r_assigned_to) ORDER BY r_document_received_date DESC";
                                        $stmt = $conn->prepare($query);
                                        if (!$stmt) {
                                            die("Error preparing statement: " . $conn->error);
                                        }
                                        $stmt->bind_param("ss", $r_action_taken, $assigned_focal);
                                    }
                                } else {
                                    if ($role == 1 || $role == 2) {
                                        // Admin role: Show all routeslips
                                        $query = "SELECT * FROM main ORDER BY r_start_date DESC";
                                        $stmt = $conn->prepare($query);
                                        if (!$stmt) {
                                            die("Error preparing statement: " . $conn->error);
                                        }
                                    } else {
                                        // Non-admin role: Show only assigned routeslips
                                        $query = "SELECT * FROM main WHERE FIND_IN_SET(?, r_assigned_to) ORDER BY r_document_received_date DESC";
                                        $stmt = $conn->prepare($query);
                                        if (!$stmt) {
                                            die("Error preparing statement: " . $conn->error);
                                        }
                                        $stmt->bind_param("s", $assigned_focal);
                                    }
                                }
                                ?>
                                <tbody>
                                  <?php
                                  $stmt->execute();
                                  $result = $stmt->get_result();
                                  if ($result->num_rows > 0) {
                                      while ($row = $result->fetch_assoc()) {
                                          echo "<tr>
                                                  <td><a href='routeslip_info.php?r_no=" . htmlspecialchars($row["r_no"]) . "'>" . htmlspecialchars($row['r_no']) . "</a></td>
                                                  <td>" . htmlspecialchars($row['r_document_type']) . "</td>
                                                  <td data-bs-toggle='tooltip' data-bs-placement='top' title='" . htmlspecialchars($row['r_subject']) . "'>" . htmlspecialchars($row['r_subject']) . "</td>
                                                  <td data-bs-toggle='tooltip' data-bs-placement='top' title='" . htmlspecialchars($row['r_from']) . "'>" . htmlspecialchars($row['r_from']) . "</td>
                                                  <td data-bs-toggle='tooltip' data-bs-placement='top' title='" . htmlspecialchars($row['r_signatory']) . "'>" . htmlspecialchars($row['r_signatory']) . "</td>
                                                </tr>";
                                      }
                                  }
                                  ?>
                              </tbody>
                              <tfoot>
                                  <tr>
                                      <th>Routeslip No.</th>
                                      <th>Document Type</th>
                                      <th>Subject</th>
                                      <th>From</th>
                                      <th>Signatory</th>
                                  </tr>
                              </tfoot>
                          </table>
                      </div>
                  </div>
                </div>
            </div>
          </div>
        </div>
    <?php include "footer.php"; //FOOTER?>
    <?php include "js_script.php"; //ACTIVITY OVERVIEW?>
  </body>
</html>