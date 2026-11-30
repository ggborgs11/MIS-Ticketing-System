-- Run once on an existing installation after backing up the database.
CREATE TABLE push_subscriptions (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 endpoint TEXT NOT NULL,
 endpoint_hash CHAR(64) NOT NULL UNIQUE,
 p256dh VARCHAR(255) NOT NULL,
 auth VARCHAR(255) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_push_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 INDEX idx_push_user (user_id)
) ENGINE=InnoDB;
