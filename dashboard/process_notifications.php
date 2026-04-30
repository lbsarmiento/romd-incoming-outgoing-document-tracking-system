<?php
require_once __DIR__ . '/includes/bootstrap.php';
require_once __DIR__ . '/notification_delivery.php';

if (PHP_SAPI !== 'cli') {
    Auth::requireRole([ROLE_ADMIN, ROLE_SUPERVISOR, ROLE_SUPERADMIN]);
}

// Initialize notification delivery system
$delivery = new NotificationDelivery($conn);

// Process the queue
$delivery->processQueue();

// Clean up old notifications (optional)
$cleanup_days = 30; // Keep notifications for 30 days
$stmt = $conn->prepare("
    DELETE FROM notifications 
    WHERE created_at < DATE_SUB(NOW(), INTERVAL ? DAY)
    AND status = 'read'
");
$stmt->bind_param("i", $cleanup_days);
$stmt->execute();

// Clean up failed queue items (optional)
$stmt = $conn->prepare("
    DELETE FROM notification_queue 
    WHERE status = 'failed' 
    AND processed_at < DATE_SUB(NOW(), INTERVAL 7 DAY)
");
$stmt->execute();

$conn->close(); 