-- Run once on an existing MIS Ticketing System database.
ALTER TABLE tickets
 MODIFY status ENUM('pending_department','pending_admin','pending_final','pending_it','in_progress','pending_parts_admin','pending_parts_final','pending_parts_fulfilment','rejected','closed') NOT NULL DEFAULT 'pending_department';

CREATE TABLE IF NOT EXISTS parts_requests (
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
