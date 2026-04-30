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

$query = "SELECT * FROM documents ORDER BY id";
$result = $conn->query($query);

if (!$result) {
    die("Query failed: " . $conn->error);
}

// Store all results in an array
$documents = array();
while ($row = $result->fetch_assoc()) {
    $documents[] = $row;
}
?>

<?php include "head.php";?>
  <body class="app-body"> 
    <aside class="sidebar sidebar-default sidebar-dark sidebar-base navs-rounded-all ">
        <?php include "index_logo.php"; ?>
        <?php include "sidebar.php";?>
        <div class="sidebar-footer"></div>
    </aside>
    <main class="main-content">
      <div class="position-relative iq-banner">
        <?php include "header.php";?>
        <!-- Add header search -->
        <div class="header-search position-absolute top-0 end-0 mt-3 me-3">
            <div class="form-group position-relative">
                <input type="text" class="form-control" id="headerSearch" placeholder="Search all documents...">
                <div id="headerSearchResults" class="list-group position-absolute w-100 mt-1" style="z-index: 1001; display: none; min-width: 300px; right: 0;"></div>
            </div>
        </div>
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
                </div>
              </div>
      </div>
      <div class="conatiner-fluid content-inner mt-n5 py-0">
        <div class="row">
            <div class="col-md-12">
                <div class="card">
                        <div class="card-header d-flex justify-content-between align-items-center">
                        <h4 class="card-title">ROMO-ROMD Memorandum No. List</h4>
                            <div class="col-md-4">
                                <div class="form-group position-relative">
                                    <input type="text" class="form-control" id="documentSearch" placeholder="Search ROMO-ROMD Memo...">
                                </div>
                            </div>
                    </div>
                    <div class="card-body">
                            <div id="documents-container" class="row g-4">
                                <?php if (count($documents) > 0): ?>
                                    <?php foreach ($documents as $row): ?>
                                        <div class="col-md-6 col-lg-4 document-card" 
                                             data-document-no="<?php echo htmlspecialchars($row['document_no']); ?>"
                                             data-document-type="<?php echo htmlspecialchars($row['document_type']); ?>"
                                             data-subject="<?php echo htmlspecialchars($row['subject']); ?>"
                                             data-to-for="<?php echo htmlspecialchars($row['to_for']); ?>"
                                             data-from="<?php echo htmlspecialchars($row['from_field']); ?>"
                                             data-date="<?php echo htmlspecialchars($row['document_date']); ?>">
                                            <div class="card border-0 shadow-lg rounded-lg h-100">
                                                <div class="card-body d-flex flex-column">
                                                    <div class="d-flex justify-content-between align-items-center mb-3">
                                                        <h6 class="card-title text-dark fw-bold">ROMO-ROMD No. <?php echo htmlspecialchars($row['document_no']); ?></h6>
                                                        <span class="badge bg-primary"><?php echo htmlspecialchars($row['document_type']); ?></span>
                                                    </div>
                                                    <div class="mb-3">
                                                        <p class="card-text text-truncate"><strong>Subject:</strong> <?php echo htmlspecialchars($row['subject']); ?></p>
                                                    </div>
                                                    <div class="document-details mb-3">
                                                        <p class="mb-1"><i class="fas fa-user"></i> <strong>To/For:</strong> <?php echo htmlspecialchars($row['to_for']); ?></p>
                                                        <p class="mb-1"><i class="fas fa-user-tie"></i> <strong>From:</strong> <?php echo htmlspecialchars($row['from_field']); ?></p>
                                                        <p class="mb-1"><i class="fas fa-calendar"></i> <strong>Date:</strong> <?php echo htmlspecialchars($row['document_date']); ?></p>
                                                    </div>
                                                    <div class="mt-auto">
                                                        <div class="d-flex gap-2">
                                                            <?php if (!empty($row['subject_link']) && $row['subject_link'] !== '#REF!'): ?>
                                                                <a href="<?php echo htmlspecialchars($row['subject_link']); ?>" class="btn btn-soft-info btn-sm flex-grow-1" target="_blank">
                                                                    <i class="fas fa-file-alt"></i> View Draft
                                                                </a>
                                                            <?php else: ?>
                                                                <button class="btn btn-soft-secondary btn-sm flex-grow-1" disabled>
                                                                    <i class="fas fa-file-alt"></i> No Draft Available
                                                                </button>
                                                            <?php endif; ?>
                                                            <?php if (!empty($row['scanned_copy_link']) && $row['scanned_copy_link'] !== '#REF!'): ?>
                                                                <a href="<?php echo htmlspecialchars($row['scanned_copy_link']); ?>" class="btn btn-soft-primary btn-sm flex-grow-1" target="_blank">
                                                                    <i class="fas fa-file-pdf"></i> View Scanned Copy
                                                                </a>
                                                            <?php else: ?>
                                                                <button class="btn btn-soft-secondary btn-sm flex-grow-1" disabled>
                                                                    <i class="fas fa-file-pdf"></i> No Scanned Copy
                                                                </button>
                                                            <?php endif; ?>
                                                        </div>
                                                        <div class="mt-2">
                                                            <?php
                                                            $statusClass = 'secondary'; // Default gray color
                                                            $statusText = 'No Status';
                                                            
                                                            if (!empty($row['status'])) {
                                                                if ($row['status'] == 'Complete') {
                                                                    $statusClass = 'success';
                                                                    $statusText = $row['status'];
                                                                } elseif ($row['status'] == 'Pending') {
                                                                    $statusClass = 'warning';
                                                                    $statusText = $row['status'];
                                                                } else {
                                                                    $statusClass = 'info';
                                                                    $statusText = $row['status'];
                                                                }
                                                            }
                                                            ?>
                                                            <span class="badge bg-<?php echo $statusClass; ?> w-100">
                                                                <?php echo htmlspecialchars($statusText); ?>
                                                            </span>
                                                        </div>
                                                    </div>
                                                </div>
                                            </div>
                                        </div>
                                    <?php endforeach; ?>
                                <?php else: ?>
                                    <div class="col-12">
                                        <div class="alert alert-info">
                                            No documents found.
                                        </div>
                                    </div>
                                <?php endif; ?>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </main>
    <?php include "footer.php"; ?>
    <?php include "js_script.php"; ?>
    <style>
        .document-card {
            transition: transform 0.3s ease, box-shadow 0.3s ease;
        }
        .document-card:hover {
            transform: translateY(-5px);
            box-shadow: 0 10px 20px rgba(0, 0, 0, 0.1) !important;
        }
        .btn-soft-info {
            background-color: rgba(13, 202, 240, 0.1);
            color: #0dcaf0;
        }
        .btn-soft-info:hover {
            background-color: #0dcaf0;
            color: white;
        }
        .btn-soft-primary {
            background-color: rgba(13, 110, 253, 0.1);
            color: #0d6efd;
        }
        .btn-soft-primary:hover {
            background-color: #0d6efd;
            color: white;
        }
        #autocomplete-list {
            max-height: 300px;
            overflow-y: auto;
            box-shadow: 0 4px 6px rgba(0, 0, 0, 0.1);
            background: white;
            border: 1px solid #ddd;
            border-radius: 4px;
        }
        .list-group-item {
            cursor: pointer;
            padding: 10px 15px;
            border-left: none;
            border-right: none;
        }
        .list-group-item:hover {
            background-color: #f8f9fa;
        }
        .highlight {
            background-color: yellow;
            padding: 2px;
        }
        .search-item {
            display: flex;
            flex-direction: column;
        }
        .search-item-title {
            font-weight: bold;
            color: #333;
        }
        .search-item-details {
            font-size: 0.85em;
            color: #666;
        }
        /* Header search styles */
        .header-search .form-control {
            background: rgba(255, 255, 255, 0.9);
            border: none;
            border-radius: 20px;
            padding: 8px 15px;
            width: 300px;
            backdrop-filter: blur(5px);
        }
        
        .header-search .form-control:focus {
            background: white;
            box-shadow: 0 0 15px rgba(0,0,0,0.1);
            outline: none;
        }

        #headerSearchResults {
            background: white;
            border-radius: 8px;
            box-shadow: 0 4px 15px rgba(0,0,0,0.1);
        }

        .search-result-item {
            padding: 10px 15px;
            border-bottom: 1px solid #eee;
            cursor: pointer;
            transition: background-color 0.2s;
        }

        .search-result-item:hover {
            background-color: #f8f9fa;
        }

        .search-result-item:last-child {
            border-bottom: none;
        }

        .search-result-title {
            font-weight: 600;
            color: #333;
            margin-bottom: 3px;
        }

        .search-result-subtitle {
            font-size: 0.85em;
            color: #666;
        }

        .search-result-type {
            font-size: 0.75em;
            text-transform: uppercase;
            color: #0d6efd;
            margin-bottom: 2px;
        }

        .btn-soft-secondary {
            background-color: rgba(108, 117, 125, 0.1);
            color: #6c757d;
            cursor: not-allowed;
        }
        
        .btn-soft-secondary:hover {
            background-color: rgba(108, 117, 125, 0.1);
            color: #6c757d;
        }
    </style>
    <script type="text/javascript">
        $(document).ready(function () {
            // Header Search
            let headerSearchTimeout;
            $("#headerSearch").on("input", function() {
                const searchText = $(this).val().trim();
                clearTimeout(headerSearchTimeout);

                if (searchText.length > 0) {
                    headerSearchTimeout = setTimeout(function() {
                        $.ajax({
                            url: "search_autocomplete.php",
                            method: "GET",
                            data: { 
                                search: searchText,
                                type: 'header'
                            },
                            success: function(data) {
                                if (data.length > 0) {
                                    let html = '';
                                    data.forEach(item => {
                                        html += `
                                            <div class="search-result-item" onclick="window.location.href='${item.type === 'document' ? 'view_document.php?id=' : 'view_memo.php?id='}${item.id}'">
                                                <div class="search-result-type">${item.type}</div>
                                                <div class="search-result-title">${item.id}</div>
                                                <div class="search-result-subtitle">${item.title}</div>
                                            </div>
                                        `;
                                    });
                                    $("#headerSearchResults").html(html).show();
                                } else {
                                    $("#headerSearchResults").html('<div class="search-result-item">No results found</div>').show();
                                }
                            },
                            error: function() {
                                $("#headerSearchResults").html('<div class="search-result-item text-danger">Error occurred while searching</div>').show();
                            }
                        });
                    }, 300);
                } else {
                    $("#headerSearchResults").hide();
                }
            });

            // Document Filter
            $("#documentSearch").on("input", function() {
                const searchText = $(this).val().toLowerCase().trim();
                
                $('.document-card').each(function() {
                    const card = $(this);
                    const searchData = [
                        card.data('document-no'),
                        card.data('document-type'),
                        card.data('subject'),
                        card.data('to-for'),
                        card.data('from'),
                        card.data('date')
                    ].join(' ').toLowerCase();

                    if (searchData.includes(searchText)) {
                        card.show();
                    } else {
                        card.hide();
                    }
                });
            });

            // Hide header search results when clicking outside
            $(document).on("click", function(e) {
                if (!$(e.target).closest(".header-search").length) {
                    $("#headerSearchResults").hide();
                }
            });
        });
    </script>
</body>
</html>
