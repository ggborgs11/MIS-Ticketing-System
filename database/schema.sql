CREATE DATABASE IF NOT EXISTS mis_ticketing CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE mis_ticketing;
CREATE TABLE departments (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(120) NOT NULL UNIQUE,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
CREATE TABLE users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 full_name VARCHAR(160) NOT NULL,
 username VARCHAR(80) NOT NULL UNIQUE,
 email VARCHAR(254) NULL,
 password_hash VARCHAR(255) NOT NULL,
 department_id INT UNSIGNED NULL,
 role ENUM('end_user','department_head','admin','final_approval','it','superuser') NOT NULL DEFAULT 'end_user',
 is_active TINYINT(1) NOT NULL DEFAULT 1,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_user_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
 INDEX idx_users_role_department (role,department_id,is_active)
) ENGINE=InnoDB;
CREATE TABLE tickets (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 requester_id INT UNSIGNED NOT NULL,
 department_id INT UNSIGNED NULL,
 title VARCHAR(180) NOT NULL,
 description TEXT NOT NULL,
 priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
 status ENUM('pending_department','pending_admin','pending_final','pending_it','in_progress','pending_parts_admin','pending_parts_final','pending_parts_fulfilment','rejected','closed') NOT NULL DEFAULT 'pending_department',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 closed_at DATETIME NULL,
 CONSTRAINT fk_ticket_requester FOREIGN KEY (requester_id) REFERENCES users(id),
 CONSTRAINT fk_ticket_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE SET NULL,
 INDEX idx_ticket_queue (status,department_id,created_at),
 INDEX idx_ticket_requester (requester_id,created_at)
) ENGINE=InnoDB;
CREATE TABLE parts_requests (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 ticket_id BIGINT UNSIGNED NOT NULL,
 requested_by INT UNSIGNED NOT NULL,
 item_name VARCHAR(180) NOT NULL,
 specification TEXT NULL,
 quantity INT UNSIGNED NOT NULL DEFAULT 1,
 reason TEXT NOT NULL,
 estimated_unit_cost DECIMAL(12,2) NULL,
 estimated_total_cost DECIMAL(12,2) NULL,
 it_recommendation TEXT NULL,
 status ENUM('pending_admin','pending_final','approved_waiting_fulfilment','returned_to_it') NOT NULL DEFAULT 'pending_admin',
 admin_remarks TEXT NULL,
 final_remarks TEXT NULL,
 fulfilment_reference VARCHAR(180) NULL,
 fulfilment_notes TEXT NULL,
 fulfilled_by INT UNSIGNED NULL,
 fulfilled_at DATETIME NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 CONSTRAINT fk_parts_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
 CONSTRAINT fk_parts_requester FOREIGN KEY (requested_by) REFERENCES users(id),
 CONSTRAINT fk_parts_fulfiller FOREIGN KEY (fulfilled_by) REFERENCES users(id) ON DELETE SET NULL,
 INDEX idx_parts_ticket (ticket_id,created_at),
 INDEX idx_parts_status (status,created_at)
) ENGINE=InnoDB;
CREATE TABLE ticket_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 ticket_id BIGINT UNSIGNED NOT NULL,
 user_id INT UNSIGNED NOT NULL,
 action VARCHAR(40) NOT NULL,
 remarks TEXT NULL,
 from_status VARCHAR(40) NULL,
 to_status VARCHAR(40) NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_history_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE CASCADE,
 CONSTRAINT fk_history_user FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX idx_history_ticket (ticket_id,created_at)
) ENGINE=InnoDB;
CREATE TABLE notifications (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NOT NULL,
 ticket_id BIGINT UNSIGNED NULL,
 title VARCHAR(180) NOT NULL,
 message TEXT NOT NULL,
 is_read TINYINT(1) NOT NULL DEFAULT 0,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 CONSTRAINT fk_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_notification_ticket FOREIGN KEY (ticket_id) REFERENCES tickets(id) ON DELETE SET NULL,
 INDEX idx_notifications_user_unread (user_id,is_read,created_at)
) ENGINE=InnoDB;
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
INSERT INTO departments(name) VALUES ('Information Technology'),('Human Resources'),('Finance'),('Administration');
