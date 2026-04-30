<?php
include "auth/db.php";

if (!isset($conn)) {
    die("Database connection not established.");
}

if (!isset($_SESSION['user_id'])) {
    header("Location: ../dashboard/auth/sign-in.php");
    exit;
}

$user_id = $_SESSION['user_id'];
$assigned_focal = $_SESSION['fullname'] ?? null;

// Fetch unread notifications count
$count_query = "SELECT COUNT(*) AS unread_count FROM notifications WHERE assigned_focal = ? AND status = 'unread'";
$count_stmt = $conn->prepare($count_query);
$count_stmt->bind_param("s", $assigned_focal);
$count_stmt->execute();
$count_result = $count_stmt->get_result();
$unread_count = $count_result->fetch_assoc()['unread_count'] ?? 0;
?>

<style>
.notification-sidebar {
    position: fixed;
    top: 0;
    right: -400px;
    width: 400px;
    height: 100vh;
    background: white;
    box-shadow: -2px 0 5px rgba(0,0,0,0.1);
    z-index: 1050;
    transition: right 0.3s ease-in-out;
    display: flex;
    flex-direction: column;
}

.notification-sidebar.active {
    right: 0;
}

.notification-overlay {
    position: fixed;
    top: 0;
    left: 0;
    width: 100%;
    height: 100%;
    background: rgba(0,0,0,0.5);
    z-index: 1040;
    opacity: 0;
    visibility: hidden;
    transition: all 0.3s ease-in-out;
}

.notification-overlay.active {
    opacity: 1;
    visibility: visible;
}

.notification-header {
    padding: 1rem;
    border-bottom: 1px solid #eee;
    display: flex;
    justify-content: space-between;
    align-items: center;
}

.notification-list {
    flex: 1;
    overflow-y: auto;
    padding: 1rem;
}

.notification-item {
    padding: 1rem;
    border-bottom: 1px solid #eee;
    transition: background-color 0.2s;
}

.notification-item:hover {
    background-color: #f8f9fa;
}

.notification-item.unread {
    background-color: #e3f2fd;
}

.notification-item .notification-content {
    display: flex;
    align-items: flex-start;
    gap: 1rem;
}

.notification-item .notification-icon {
    width: 40px;
    height: 40px;
    border-radius: 50%;
    display: flex;
    align-items: center;
    justify-content: center;
    background: #e3f2fd;
    color: #1976d2;
}

.notification-item .notification-details {
    flex: 1;
}

.notification-item .notification-message {
    margin: 0;
    font-size: 0.9rem;
    color: #333;
}

.notification-item .notification-time {
    font-size: 0.8rem;
    color: #666;
    margin-top: 0.25rem;
}

.notification-actions {
    display: flex;
    gap: 0.5rem;
    margin-top: 0.5rem;
}

.notification-actions button {
    padding: 0.25rem 0.5rem;
    font-size: 0.8rem;
    border: none;
    background: none;
    color: #666;
    cursor: pointer;
    transition: color 0.2s;
}

.notification-actions button:hover {
    color: #1976d2;
}

.notification-empty {
    text-align: center;
    padding: 2rem;
    color: #666;
}

.notification-empty i {
    font-size: 2rem;
    margin-bottom: 1rem;
    color: #ccc;
}

.notification-badge {
    position: absolute;
    top: -5px;
    right: -5px;
    background: #dc3545;
    color: white;
    border-radius: 50%;
    min-width: 18px;
    height: 18px;
    font-size: 0.75rem;
    display: flex;
    align-items: center;
    justify-content: center;
    padding: 0 5px;
    animation: pulse 2s infinite;
}

@keyframes pulse {
    0% { transform: scale(1); }
    50% { transform: scale(1.2); }
    100% { transform: scale(1); }
}

.notification-tabs {
    display: flex;
    border-bottom: 1px solid #eee;
    padding: 0 1rem;
}

.notification-tab {
    padding: 0.75rem 1rem;
    border: none;
    background: none;
    color: #666;
    cursor: pointer;
    position: relative;
}

.notification-tab.active {
    color: #1976d2;
}

.notification-tab.active::after {
    content: '';
    position: absolute;
    bottom: -1px;
    left: 0;
    width: 100%;
    height: 2px;
    background: #1976d2;
}
</style>

<!-- Notification Button in Sidebar -->
<li class="nav-item">
    <a href="#" class="nav-link notification-trigger-btn">
        <div class="icon-box">
            <i class="fas fa-bell"></i>
            <?php if ($unread_count > 0): ?>
                <span class="notification-badge"><?= $unread_count ?></span>
            <?php endif; ?>
        </div>
        <span class="item-name">Notifications</span>
    </a>
</li>

<!-- Notification Panel -->
<div class="notification-overlay"></div>
<div class="notification-sidebar">
    <div class="notification-header">
        <h5 class="mb-0">Notifications</h5>
        <button class="btn-close" id="closeNotifications"></button>
    </div>
    <div class="notification-tabs">
        <button class="notification-tab active" data-tab="all">All</button>
        <button class="notification-tab" data-tab="unread">Unread</button>
    </div>
    <div class="notification-list">
        <div class="notification-loading">
            <div class="spinner-border text-primary" role="status">
                <span class="visually-hidden">Loading...</span>
            </div>
        </div>
    </div>
</div>

<script>
$(document).ready(function() {
    let currentTab = 'all';
    let loading = false;
    let currentPage = 1;
    let hasMore = true;

    // Load notifications
    function loadNotifications(page = 1, append = false) {
        if (loading || (!append && !hasMore)) return;
        
        loading = true;
        if (!append) {
            $('.notification-list').html('<div class="notification-loading"><div class="spinner-border text-primary" role="status"><span class="visually-hidden">Loading...</span></div></div>');
        }
        
        $.ajax({
            url: 'api/notifications.php',
            method: 'GET',
            data: { 
                action: 'get', 
                page: page,
                limit: 10,
                filter: currentTab
            },
            success: function(response) {
                const container = $('.notification-list');
                
                if (!append) {
                    container.empty();
                }

                if (response.notifications && response.notifications.length > 0) {
                    response.notifications.forEach(notification => {
                        container.append(createNotificationElement(notification));
                    });
                    
                    hasMore = page < response.pages;
                    currentPage = page;
                } else if (!append) {
                    container.html(`
                        <div class="notification-empty">
                            <i class="fas fa-bell-slash"></i>
                            <p>No notifications available</p>
                        </div>
                    `);
                }
                
                loading = false;
                updateNotificationCount();
            },
            error: function(xhr, status, error) {
                console.error('Error loading notifications:', error);
                loading = false;
                if (!append) {
                    $('.notification-list').html(`
                        <div class="notification-empty">
                            <i class="fas fa-exclamation-circle text-danger"></i>
                            <p>Error loading notifications</p>
                        </div>
                    `);
                }
            }
        });
    }

    function createNotificationElement(notification) {
        const icon = getNotificationIcon(notification.type);
        
        return `
            <div class="notification-item ${notification.status === 'unread' ? 'unread' : ''}" data-id="${notification.id}">
                <div class="notification-content">
                    <div class="notification-icon">
                        <i class="${icon}"></i>
                    </div>
                    <div class="notification-details">
                        <p class="notification-message">${notification.message}</p>
                        <small class="notification-time">${formatDate(notification.created_at)}</small>
                    </div>
                </div>
                <div class="notification-actions">
                    ${notification.status === 'unread' ? `
                        <button class="mark-read" data-id="${notification.id}">
                            <i class="fas fa-check"></i> Mark as read
                        </button>
                    ` : ''}
                    <button class="delete-notification" data-id="${notification.id}">
                        <i class="fas fa-trash"></i> Delete
                    </button>
                </div>
            </div>
        `;
    }

    function getNotificationIcon(type) {
        const icons = {
            'routeslip': 'fas fa-envelope-open-text',
            'system': 'fas fa-cog',
            'alert': 'fas fa-exclamation-triangle',
            'info': 'fas fa-info-circle'
        };
        return icons[type] || 'fas fa-bell';
    }

    // Event handlers
    $('.notification-trigger-btn').click(function(e) {
        e.preventDefault();
        $('.notification-sidebar').addClass('active');
        $('.notification-overlay').addClass('active');
        loadNotifications();
    });

    $('#closeNotifications').click(function() {
        $('.notification-sidebar').removeClass('active');
        $('.notification-overlay').removeClass('active');
    });

    $('.notification-overlay').click(function() {
        $('.notification-sidebar').removeClass('active');
        $('.notification-overlay').removeClass('active');
    });

    $('.notification-tab').click(function() {
        $('.notification-tab').removeClass('active');
        $(this).addClass('active');
        currentTab = $(this).data('tab');
        loadNotifications(1);
    });

    $(document).on('click', '.mark-read', function(e) {
        e.preventDefault();
        const id = $(this).data('id');
        $.post('api/notifications.php', {
            action: 'mark_read',
            ids: [id]
        }, function() {
            loadNotifications();
        });
    });

    $(document).on('click', '.delete-notification', function(e) {
        e.preventDefault();
        const id = $(this).data('id');
        if (confirm('Are you sure you want to delete this notification?')) {
            $.post('api/notifications.php', {
                action: 'delete',
                id: id
            }, function() {
                loadNotifications();
            });
        }
    });

    // Infinite scroll
    $('.notification-list').scroll(function() {
        if ($(this).scrollTop() + $(this).innerHeight() >= $(this)[0].scrollHeight - 50) {
            if (!loading && hasMore) {
                loadNotifications(currentPage + 1, true);
            }
        }
    });

    function updateNotificationCount() {
        $.ajax({
            url: 'api/notifications.php',
            method: 'GET',
            data: { 
                action: 'get',
                limit: 1
            },
            success: function(response) {
                const unreadCount = response.total || 0;
                const badge = $('.notification-badge');
                
                if (unreadCount > 0) {
                    badge.text(unreadCount).show();
                } else {
                    badge.hide();
                }
            }
        });
    }

    function formatDate(dateString) {
        const date = new Date(dateString);
        const now = new Date();
        const diff = now - date;
        
        if (diff < 60000) { // Less than 1 minute
            return 'Just now';
        } else if (diff < 3600000) { // Less than 1 hour
            const minutes = Math.floor(diff / 60000);
            return `${minutes} minute${minutes > 1 ? 's' : ''} ago`;
        } else if (diff < 86400000) { // Less than 1 day
            const hours = Math.floor(diff / 3600000);
            return `${hours} hour${hours > 1 ? 's' : ''} ago`;
        } else {
            return date.toLocaleDateString();
        }
    }
});
</script> 