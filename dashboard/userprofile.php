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

$user_id = $_SESSION['user_id'];
$fullname = $_SESSION['fullname'];
$position = $_SESSION['position'];

// Fetch all user details
$stmt = $conn->prepare("SELECT email, fullname, position, profilepic FROM users WHERE id = ?");
$stmt->bind_param("i", $user_id);
$stmt->execute();
$stmt->bind_result($email, $fullname, $position, $profilepic);
$stmt->fetch();
$stmt->close();

$profilepic = !empty($profilepic) ? $profilepic : "../assets/images/avatars/01.png";

// Update user details logic
$updateMessage = '';
$updateType = '';
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['update_profile'])) {
    $new_fullname = trim($_POST['fullname']);
    $new_email = trim($_POST['email']);

    if (!empty($new_fullname) && !empty($new_email)) {
        $update_stmt = $conn->prepare("UPDATE users SET fullname = ?, email = ?, updated_at = NOW() WHERE id = ?");
        $update_stmt->bind_param("ssi", $new_fullname, $new_email, $user_id);

        if ($update_stmt->execute()) {
            $_SESSION['fullname'] = $new_fullname;
            $fullname = $new_fullname;
            $email = $new_email;
            $updateMessage = "Profile updated successfully!";
            $updateType = "success";
        } else {
            $updateMessage = "Error updating profile.";
            $updateType = "error";
        }
    } else {
        $updateMessage = "Name and email cannot be empty.";
        $updateType = "error";
    }
}

// Update password logic
if ($_SERVER['REQUEST_METHOD'] == 'POST' && isset($_POST['change_password'])) {
    $old_password = $_POST['old_password'];
    $new_password = $_POST['new_password'];
    $confirm_password = $_POST['confirm_password'];

    if ($new_password !== $confirm_password) {
        $updateMessage = "New passwords do not match.";
        $updateType = "error";
    } else {
        $stmt = $conn->prepare("SELECT password FROM users WHERE id = ?");
        $stmt->bind_param("i", $user_id);
        $stmt->execute();
        $stmt->store_result();
        $stmt->bind_result($db_password);
        $stmt->fetch();

        if (password_verify($old_password, $db_password)) {
            $new_password_hashed = password_hash($new_password, PASSWORD_DEFAULT);
            $update_stmt = $conn->prepare("UPDATE users SET password = ?, updated_at = NOW() WHERE id = ?");
            $update_stmt->bind_param("si", $new_password_hashed, $user_id);

            if ($update_stmt->execute()) {
                $updateMessage = "Password updated successfully!";
                $updateType = "success";
            } else {
                $updateMessage = "Error updating password.";
                $updateType = "error";
            }
        } else {
            $updateMessage = "Old password is incorrect.";
            $updateType = "error";
        }
    }
}
?>

<?php include "head.php"; ?>
<body>
<aside class="sidebar sidebar-default sidebar-white sidebar-base navs-rounded-all">
    <?php include "index_logo.php"; ?>
    <?php include "sidebar.php"; ?>
</aside>

<main class="main-content">
    <!-- Header Section -->
    <div class="iq-navbar-header" style="height: 215px;">
        <div class="container-fluid iq-container">
            <div class="row">
                <div class="col-md-12">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h1>Welcome, <?= htmlspecialchars($fullname); ?>!</h1>
                            <p>Your role: <?= htmlspecialchars($position); ?></p>
                        </div>
                    </div>
                </div>
            </div>
        </div>
        <div class="iq-header-img">
            <img src="../assets/images/dashboard/top-header.png" alt="header" class="theme-color-default-img img-fluid w-100 h-100 animated-scaleX">
        </div>
    </div>

    <!-- Content Section -->
    <div class="container-fluid content-inner mt-n5 py-0">
        <div class="row">
            <div class="col-lg-12">
                <div class="card">
                    <div class="card-body">
                        <!-- Profile Details -->
                        <div class="d-flex flex-wrap align-items-center justify-content-between">
                            <div class="d-flex align-items-center">
                                <div class="profile-img me-3 mb-3 position-relative">
                                    <img id="profile-image" src="<?= htmlspecialchars($profilepic)?>" alt="Profile" class="img-fluid rounded-circle avatar-100">
                                    <button type="button" class="btn btn-primary btn-sm position-absolute bottom-0 end-0" data-bs-toggle="modal" data-bs-target="#changeProfilePictureModal">
                                        <i class="fas fa-pen"></i>
                                    </button>
                                </div>
                                <div>
                                    <h4 class="me-2 h4"><?= htmlspecialchars($fullname); ?></h4>
                                    <span class="text-primary"><?= htmlspecialchars($position); ?></span>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Edit Profile Section -->
                <div class="card mt-3">
                    <div class="card-header d-flex justify-content-between align-items-center">
                        <h4 class="mb-0">Edit Profile</h4>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label for="fullname">Full Name</label>
                                        <input type="text" class="form-control" name="fullname" id="fullname" value="<?= htmlspecialchars($fullname); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label for="email">Email</label>
                                        <input type="email" class="form-control" name="email" id="email" value="<?= htmlspecialchars($email); ?>" required>
                                    </div>
                                </div>
                                <div class="col-md-6">
                                    <div class="form-group mb-3">
                                        <label>Position</label>
                                        <p class="form-control-static mb-0 text-primary"><?= htmlspecialchars($position); ?></p>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" name="update_profile" class="btn btn-primary">Update Profile</button>
                        </form>
                    </div>
                </div>

                <!-- Change Password Section -->
                <div class="card mt-3">
                    <div class="card-header">
                        <h4 class="mb-0">Change Password</h4>
                    </div>
                    <div class="card-body">
                        <form method="POST" action="">
                            <div class="row">
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="old_password">Old Password</label>
                                        <input type="password" class="form-control" name="old_password" id="old_password" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="new_password">New Password</label>
                                        <input type="password" class="form-control" name="new_password" id="new_password" required>
                                    </div>
                                </div>
                                <div class="col-md-4">
                                    <div class="form-group mb-3">
                                        <label for="confirm_password">Confirm New Password</label>
                                        <input type="password" class="form-control" name="confirm_password" id="confirm_password" required>
                                    </div>
                                </div>
                            </div>
                            <button type="submit" name="change_password" class="btn btn-primary">Update Password</button>
                        </form>
                    </div>
                </div>
            </div>
        </div>
    </div>
</main>

<!-- Change Profile Picture Modal -->
<div class="modal fade" id="changeProfilePictureModal" tabindex="-1" aria-labelledby="changeProfilePictureModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="changeProfilePictureModalLabel">Change Profile Picture</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <form id="profilePictureForm" enctype="multipart/form-data">
                    <div class="form-group mb-3">
                        <label for="profile_picture">Upload New Profile Picture</label>
                        <input type="file" class="form-control" name="profile_picture" id="profile_picture" accept="image/jpeg, image/png, image/gif" required>
                        <small class="form-text text-muted">Allowed formats: JPEG, PNG, GIF</small>
                    </div>
                    <div class="d-flex justify-content-end">
                        <button type="button" class="btn btn-secondary me-2" data-bs-dismiss="modal">Cancel</button>
                        <button type="submit" id="uploadBtn" class="btn btn-primary">
                            <span class="spinner-border spinner-border-sm d-none" role="status" aria-hidden="true"></span>
                            Upload
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Response Modal -->
<div class="modal fade" id="responseModal" tabindex="-1" aria-labelledby="responseModalLabel" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered">
        <div class="modal-content">
            <div class="modal-header">
                <h5 class="modal-title" id="responseModalLabel">Notification</h5>
                <button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button>
            </div>
            <div class="modal-body">
                <div id="responseMessage" class="alert" role="alert"></div>
            </div>
            <div class="modal-footer">
                <button type="button" class="btn btn-primary" data-bs-dismiss="modal">OK</button>
            </div>
        </div>
    </div>
</div>

<?php include "footer.php"; //FOOTER?>
<?php include "js_script.php"; ?>

<script>
document.addEventListener('DOMContentLoaded', function() {
    // Handle profile picture upload via AJAX
    const profileForm = document.getElementById('profilePictureForm');
    const uploadBtn = document.getElementById('uploadBtn');
    const spinner = uploadBtn.querySelector('.spinner-border');
    
    profileForm.addEventListener('submit', function(e) {
        e.preventDefault();
        
        const formData = new FormData(profileForm);
        
        // Show loading state
        uploadBtn.disabled = true;
        spinner.classList.remove('d-none');
        uploadBtn.innerHTML = '<span class="spinner-border spinner-border-sm" role="status" aria-hidden="true"></span> Uploading...';
        
        fetch('upload_profile_picture.php', {
            method: 'POST',
            body: formData
        })
        .then(response => response.json())
        .then(data => {
            // Reset button state
            uploadBtn.disabled = false;
            spinner.classList.add('d-none');
            uploadBtn.innerHTML = 'Upload';
            
            if (data.success) {
                // Update profile image in real-time
                const profileImage = document.getElementById('profile-image');
                profileImage.src = data.new_image_path + '?t=' + new Date().getTime(); // Add timestamp to prevent caching
                
                // Close the upload modal
                const uploadModal = bootstrap.Modal.getInstance(document.getElementById('changeProfilePictureModal'));
                uploadModal.hide();
                
                // Show success message in response modal
                showResponseModal(data.message, 'success');
                
                // Reset form
                profileForm.reset();
            } else {
                // Show error message in response modal
                showResponseModal(data.message, 'error');
            }
        })
        .catch(error => {
            // Reset button state
            uploadBtn.disabled = false;
            spinner.classList.add('d-none');
            uploadBtn.innerHTML = 'Upload';
            
            console.error('Error:', error);
            showResponseModal('An unexpected error occurred. Please try again.', 'error');
        });
    });

    // Function to show response modal
    function showResponseModal(message, type) {
        const responseMessage = document.getElementById('responseMessage');
        const responseModal = new bootstrap.Modal(document.getElementById('responseModal'));
        
        // Set alert class based on type
        responseMessage.className = 'alert ' + (type === 'success' ? 'alert-success' : 'alert-danger');
        responseMessage.textContent = message;
        
        // Show modal
        responseModal.show();
    }

    // Show response modal if there's a PHP message
    <?php if (!empty($updateMessage)): ?>
        showResponseModal('<?= addslashes($updateMessage) ?>', '<?= $updateType ?>');
    <?php endif; ?>
});
</script>

</body>
</html>