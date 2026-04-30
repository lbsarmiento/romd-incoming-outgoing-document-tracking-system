-- Create or update notifications table
DELIMITER //

-- Create notifications table if it doesn't exist
SET @exist := (SELECT COUNT(*) 
               FROM INFORMATION_SCHEMA.TABLES 
               WHERE TABLE_NAME = 'notifications'
               AND TABLE_SCHEMA = DATABASE());
SET @query = IF(@exist = 0,
    'CREATE TABLE notifications (
        id INT PRIMARY KEY AUTO_INCREMENT,
        routeslip_id VARCHAR(255) NOT NULL,
        message TEXT NOT NULL,
        assigned_focal VARCHAR(255) NOT NULL,
        status ENUM("read", "unread") DEFAULT "unread",
        priority ENUM("low", "medium", "high") DEFAULT "low",
        type VARCHAR(50) NOT NULL DEFAULT "system",
        read_at TIMESTAMP NULL,
        created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
        INDEX idx_assigned_focal_status (assigned_focal, status),
        INDEX idx_created_at (created_at)
    )',
    'SELECT "notifications table already exists"');
PREPARE stmt FROM @query;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- If table exists, add missing columns
IF @exist > 0 THEN
    -- Add priority column if it doesn't exist
    SET @exist := (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.COLUMNS 
                   WHERE TABLE_NAME = 'notifications' 
                   AND COLUMN_NAME = 'priority'
                   AND TABLE_SCHEMA = DATABASE());
    IF @exist = 0 THEN
        ALTER TABLE notifications 
        ADD COLUMN priority ENUM('low', 'medium', 'high') DEFAULT 'low';
    END IF;

    -- Add read_at column if it doesn't exist
    SET @exist := (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.COLUMNS 
                   WHERE TABLE_NAME = 'notifications' 
                   AND COLUMN_NAME = 'read_at'
                   AND TABLE_SCHEMA = DATABASE());
    IF @exist = 0 THEN
        ALTER TABLE notifications 
        ADD COLUMN read_at TIMESTAMP NULL;
    END IF;

    -- Add indexes if they don't exist
    SET @exist := (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.STATISTICS 
                   WHERE TABLE_NAME = 'notifications' 
                   AND INDEX_NAME = 'idx_assigned_focal_status'
                   AND TABLE_SCHEMA = DATABASE());
    IF @exist = 0 THEN
        ALTER TABLE notifications 
        ADD INDEX idx_assigned_focal_status (assigned_focal, status);
    END IF;

    SET @exist := (SELECT COUNT(*) 
                   FROM INFORMATION_SCHEMA.STATISTICS 
                   WHERE TABLE_NAME = 'notifications' 
                   AND INDEX_NAME = 'idx_created_at'
                   AND TABLE_SCHEMA = DATABASE());
    IF @exist = 0 THEN
        ALTER TABLE notifications 
        ADD INDEX idx_created_at (created_at);
    END IF;
END IF //

DELIMITER ;

-- Create notification preferences table
CREATE TABLE IF NOT EXISTS notification_preferences (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    preferences JSON NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY unique_user (user_id),
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Create notification queue table for background processing
CREATE TABLE IF NOT EXISTS notification_queue (
    id INT PRIMARY KEY AUTO_INCREMENT,
    user_id INT NOT NULL,
    notification_id INT NOT NULL,
    delivery_type ENUM('email', 'desktop', 'database') NOT NULL,
    status ENUM('pending', 'processing', 'completed', 'failed') DEFAULT 'pending',
    attempts INT DEFAULT 0,
    error_message TEXT,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    processed_at TIMESTAMP NULL,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (notification_id) REFERENCES notifications(id) ON DELETE CASCADE,
    INDEX idx_status_type (status, delivery_type),
    INDEX idx_user_type (user_id, delivery_type)
);