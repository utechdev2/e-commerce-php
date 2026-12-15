CREATE TABLE IF NOT EXISTS in_app_notifications (
    id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    audience ENUM('admin','customer') NOT NULL,
    user_id BIGINT UNSIGNED NULL,
    notification_type VARCHAR(60) NOT NULL,
    title VARCHAR(190) NOT NULL,
    message VARCHAR(500) NOT NULL,
    target_url VARCHAR(500) NULL,
    related_order_id BIGINT UNSIGNED NULL,
    read_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    CONSTRAINT fk_in_app_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
    CONSTRAINT fk_in_app_notification_order FOREIGN KEY (related_order_id) REFERENCES orders(id) ON DELETE SET NULL,
    INDEX idx_notifications_admin (audience, read_at, created_at),
    INDEX idx_notifications_customer (audience, user_id, read_at, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
