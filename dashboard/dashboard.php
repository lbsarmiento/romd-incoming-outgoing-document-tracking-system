<?php
session_start();
include "auth/db.php";
if (!isset($conn)) {
    die("Database connection not established.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../dashboard/auth/sign-in.php");
    exit;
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
                              <?php if ($role == ROLE_SUPERADMIN || $role == ROLE_SUPERVISOR): ?>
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
   <?php include "index_subheader.php"; //STATUS HEADER ?>
</div>
      </div>
    <?php include "footer.php"; //JS SCRIPT?>  
    <?php include "js_script.php"; //JS SCRIPT?>
  </body>
</html>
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