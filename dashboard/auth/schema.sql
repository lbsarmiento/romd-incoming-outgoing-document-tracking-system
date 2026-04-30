-- Run this once against the `documents` database to enable login rate limiting.
CREATE TABLE IF NOT EXISTS `login_attempts` (
    `id`           BIGINT NOT NULL AUTO_INCREMENT,
    `ip`           VARCHAR(45)  NOT NULL,
    `email`        VARCHAR(190) NOT NULL,
    `success`      TINYINT(1)   NOT NULL DEFAULT 0,
    `attempted_at` TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (`id`),
    KEY `idx_ip_time`    (`ip`, `attempted_at`),
    KEY `idx_email_time` (`email`, `attempted_at`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
