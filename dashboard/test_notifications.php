<?php
include "auth/db.php";

// Check database connection
if (!isset($conn)) {
    die("Database connection not established.");
}

// Check if user is logged in
if (!isset($_SESSION['user_id'])) {
    die("User not logged in.");
}

// Check if notifications table exists
$result = $conn->query("SHOW TABLES LIKE 'notifications'");
if ($result->num_rows == 0) {
    die("Notifications table does not exist.");
}

// Get user's notifications
$stmt = $conn->prepare("SELECT * FROM notifications WHERE assigned_focal = ? ORDER BY created_at DESC LIMIT 5");
$stmt->bind_param("s", $_SESSION['fullname']);
$stmt->execute();
$result = $stmt->get_result();

echo "<h2>Your Notifications:</h2>";
if ($result->num_rows > 0) {
    while ($row = $result->fetch_assoc()) {
        echo "<div style='border: 1px solid #ddd; padding: 10px; margin: 10px 0;'>";
        echo "<p><strong>Message:</strong> " . htmlspecialchars($row['message']) . "</p>";
        echo "<p><strong>Status:</strong> " . htmlspecialchars($row['status']) . "</p>";
        echo "<p><strong>Created:</strong> " . htmlspecialchars($row['created_at']) . "</p>";
        echo "</div>";
    }
} else {
    echo "<p>No notifications found.</p>";
}
?> 