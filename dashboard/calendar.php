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
  <body class="app-body"> 
    <aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all ">
        <?php include "index_logo.php"; ?>
        <?php include "sidebar.php";?>
        <div class="sidebar-footer"></div>
    </aside>    <main class="main-content">
      <div class="position-relative iq-banner">
        <?php include "header.php";?>
          <div class="iq-navbar-header" style="height: 215px;">
              <div class="container-fluid iq-container">
                  <div class="row">
                      <div class="col-md-12">
                          <div class="flex-wrap d-flex justify-content-between align-items-center">
                              <div>
                                  <h1>Regional Operations Management Division</h1>
                                  <p>Documents Data Summary</p>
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
      <div class="container-fluid content-inner mt-n5 py-0">
        <div class="row">
          <div class="card">
            <div class="card-header">
              <button type="button" class="btn btn-primary mb-4" data-bs-toggle="modal" data-bs-target="#createEventModal">
                  Create New Event
              </button>
              <div class="mb-4" id='calendar'></div>
            </div>
          </div>
        </div>
      </div>
    <?php include "footer.php";?>  
    <?php include "js_script.php";?>

    <div class="modal fade" id="createEventModal" tabindex="-1" aria-labelledby="createEventModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="createEventForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="createEventModalLabel">Create New Event</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <div class="mb-3">
                            <label for="eventTitle" class="form-label">Title</label>
                            <input type="text" class="form-control" id="eventTitle" name="title" required>
                        </div>
                        <div class="mb-3">
                            <label for="startDate" class="form-label">Start Date</label>
                            <input type="datetime-local" class="form-control" id="startDate" name="start_date" required>
                        </div>
                        <div class="mb-3">
                            <label for="endDate" class="form-label">End Date</label>
                            <input type="datetime-local" class="form-control" id="endDate" name="end_date">
                        </div>
                        <div class="mb-3">
                            <label for="routeslipNo" class="form-label">Routeslip No</label>
                            <input type="text" class="form-control" id="routeslipNo" name="routeslip_no" placeholder="Leave blank if no routeslip">
                        </div>
                        <div class="mb-3">
                            <label class="form-label">Attendees</label>
                            <div class="row" id="attendeesCheckboxes"></div>
                        </div>
                        <div class="mb-3">
                            <label for="location" class="form-label">Location</label>
                            <input type="text" class="form-control" id="location" name="location" required>
                        </div>
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success">Create Event</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    <div class="modal fade" id="eventDetailsModal" tabindex="-1" aria-labelledby="eventDetailsModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <div class="modal-header">
                    <h5 class="modal-title" id="eventDetailsModalLabel">Event Details</h5>
                    <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                </div>
                <div class="modal-body">
                    <!-- Event details loaded via AJAX -->
                </div>
                <div class="modal-footer">
                    <button type="button" class="btn btn-primary" id="editEventButton">Edit</button>
                    <button type="button" class="btn btn-danger" id="deleteEventButton">Delete</button>
                </div>
            </div>
        </div>
    </div>
    <div class="modal fade" id="editEventModal" tabindex="-1" aria-labelledby="editEventModalLabel" aria-hidden="true">
        <div class="modal-dialog modal-lg">
            <div class="modal-content">
                <form id="editEventForm">
                    <div class="modal-header">
                        <h5 class="modal-title" id="editEventModalLabel">Edit Event</h5>
                        <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
                    </div>
                    <div class="modal-body">
                        <!-- Edit form fields will be loaded here via AJAX -->
                    </div>
                    <div class="modal-footer">
                        <button type="submit" class="btn btn-success">Save Changes</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
  </body>
</html>
<script>
    document.addEventListener('DOMContentLoaded', function() {
        var calendarEl = document.getElementById('calendar');
        var calendar = new FullCalendar.Calendar(calendarEl, {
            initialView: 'dayGridMonth',
            headerToolbar: {
                left: 'prev,next today',
                center: 'title',
                right: 'dayGridMonth,timeGridWeek,timeGridDay,listWeek'
            },
            events: 'fetch_events.php',

            eventClick: function(info) {
                $.ajax({
                    url: 'get_event_details.php',
                    type: 'GET',
                    data: { id: info.event.id },
                    success: function(data) {
                        $('#eventDetailsModal .modal-body').html(data);
                        $('#eventDetailsModal').modal('show');
                    }
                });

                $('#deleteEventButton').off('click').on('click', function() {
                    if (confirm('Are you sure you want to delete this event?')) {
                        $.ajax({
                            url: 'delete_event.php',
                            type: 'POST',
                            data: { id: info.event.id },
                            success: function() {
                                $('#eventDetailsModal').modal('hide');
                                calendar.refetchEvents();
                                alert('Event deleted successfully!');
                            }
                        });
                    }
                });

                $('#editEventButton').off('click').on('click', function() {
                    $.ajax({
                        url: 'edit_event_form.php',
                        type: 'GET',
                        data: { id: info.event.id },
                        success: function(form) {
                            $('#editEventModal .modal-body').html(form);
                            $('#eventDetailsModal').modal('hide');
                            $('#editEventModal').modal('show');
                        }
                    });
                });
            },

        });

        $(document).ready(function() {
            $('#createEventModal').on('shown.bs.modal', function() {
                $.ajax({
                    url: 'fetch_users.php',
                    type: 'GET',
                    success: function(data) {
                        $('#attendeesCheckboxes').html(data);
                    }
                });
            });

            $('#createEventForm').on('submit', function(e) {
                e.preventDefault();
                var formData = $(this).serialize();

                $.ajax({
                    url: 'add_event.php',
                    type: 'POST',
                    data: formData,
                    success: function() {
                        $('#createEventModal').modal('hide');
                        calendar.refetchEvents();
                        alert('Event created successfully!');
                    }
                });
            });

            $('#editEventForm').on('submit', function(e) {
                e.preventDefault();
                var formData = $(this).serialize();

                $.ajax({
                    url: 'update_event.php',
                    type: 'POST',
                    data: formData,
                    dataType: 'json',  // Ensure the response is parsed as JSON
                    success: function(response) {
                        if(response.status === 'success') {  // Check for 'status' instead of 'success'
                            $('#editEventModal').modal('hide');
                            calendar.refetchEvents();
                            alert(response.message);  // Display the success message from PHP
                        } else {
                            alert('Error updating event: ' + response.message);  // Show the error message
                        }
                    },
                    error: function(xhr, status, error) {
                        alert('An unexpected error occurred: ' + error);
                    }
                });
            });
        });

        calendar.render();
    });
</script>
