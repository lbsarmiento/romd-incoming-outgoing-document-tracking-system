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
                                  <h1>Hello, User!</h1>
                                  <p>Welcome to ROMD Incoming/Outgoing Documents</p>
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
<body>
<div class="container mt-5">
    <div class="card">
        <div class="card-header d-flex justify-content-between">
            <h4 class="card-title">Create New Routeslip</h4>
        </div>
        <div class="card-body">
            <form action="save_routeslip.php" method="POST" enctype="multipart/form-data">
                <div class="form-group">
                    <label class="form-label" for="routeslipNo">Route Slip No.</label>
                    <input type="text" class="form-control" id="routeslipNo" name="routeslip_no" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="received">Received (Date and Time)</label>
                    <input type="datetime-local" class="form-control" id="received" name="received" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="documentType">Document Type</label>
                    <select class="form-control" id="documentType" name="document_type" required>
                        <option value="Advisory">Advisory</option>
                        <option value="After Activity Report">After Activity Report</option>
                        <option value="Complete Staff Work">Complete Staff Work</option>
                        <option value="Email">Email</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="papsTag">PAPs Tag</label>
                    <select class="form-control" id="papsTag" name="paps_tag" required>
                        <option value="Administrative and Financial Support">Administrative and Financial Support</option>
                        <option value="AgroStudies">AgroStudies</option>
                        <option value="Devolution">Devolution</option>
                        <option value="Disaster Response Management">Disaster Response Management</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="memoNo">Memo No.</label>
                    <input type="text" class="form-control" id="memoNo" name="memo_no">
                </div>
                <div class="form-group">
                    <label class="form-label" for="subject">Subject</label>
                    <textarea class="form-control" id="subject" name="subject" rows="3" required></textarea>
                </div>
                <div class="form-group">
                    <label class="form-label" for="from">From</label>
                    <input type="text" class="form-control" id="from" name="from" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="signatory">Signatory</label>
                    <input type="text" class="form-control" id="signatory" name="signatory" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="dateOfDocuments">Date of Documents</label>
                    <input type="datetime-local" class="form-control" id="dateOfDocuments" name="date_of_documents" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="reference">Reference</label>
                    <input type="text" class="form-control" id="reference" name="reference">
                </div>
                <div class="form-group">
                    <label class="form-label" for="assignedTo">Assigned To</label>
                    <select class="form-control" id="assignedTo" name="assigned_to" required>
                        <option value="John Doe">John Doe</option>
                        <option value="Jane Smith">Jane Smith</option>
                        <option value="Mark Anthony">Mark Anthony</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="urgency">Urgency</label>
                    <select class="form-control" id="urgency" name="urgency" required>
                        <option value="Urgent">Urgent</option>
                        <option value="Priority">Priority</option>
                        <option value="Normal">Normal</option>
                        <option value="Low">Low</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="status">Status</label>
                    <select class="form-control" id="status" name="status" required>
                        <option value="In Progress">In Progress</option>
                        <option value="Overdue">Overdue</option>
                        <option value="Pending Review">Pending Review</option>
                        <option value="Done">Done</option>
                        <option value="Cancelled">Cancelled</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="startDate">Start Date</label>
                    <input type="date" class="form-control" id="startDate" name="start_date" required>
                </div>
                <div class="form-group">
                    <label class="form-label" for="actionCompleted">Action Completed (Date)</label>
                    <input type="date" class="form-control" id="actionCompleted" name="action_completed">
                </div>
                <div class="form-group">
                    <label class="form-label" for="timeLeft">Time Left (in Days)</label>
                    <input type="number" class="form-control" id="timeLeft" name="time_left">
                </div>
                <div class="form-group">
                    <label class="form-label" for="drafts">Drafts</label>
                    <input type="file" class="form-control" id="drafts" name="drafts">
                </div>
                <div class="form-group">
                    <label class="form-label" for="scannedCopy">Scanned Copy</label>
                    <input type="file" class="form-control" id="scannedCopy" name="scanned_copy">
                </div>
                <div class="form-group">
                    <label class="form-label" for="actionsTaken">Actions Taken</label>
                    <select class="form-control" id="actionsTaken" name="actions_taken" required>
                        <option value="For Instruction">For Instruction</option>
                        <option value="Forwarded to focal">Forwarded to focal</option>
                        <option value="For Review">For Review</option>
                        <option value="For Signature">For Signature</option>
                        <option value="For Revision">For Revision</option>
                        <option value="Out">Out</option>
                        <option value="Completed">Completed</option>
                    </select>
                </div>
                <div class="form-group">
                    <label class="form-label" for="instructions">Instructions</label>
                    <textarea class="form-control" id="instructions" name="instructions" rows="5"></textarea>
                </div>
                <button type="submit" class="btn btn-primary">Submit</button>
                <button type="reset" class="btn btn-danger">Cancel</button>
            </form>
        </div>
    </div>
</div>
<script src="path_to_hope_ui_js/bootstrap.bundle.min.js"></script> <!-- Update with the actual path -->
</body>
</html>
