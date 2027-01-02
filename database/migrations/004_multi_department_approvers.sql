-- Multi-department approver assignments.
-- Safe to run once on an existing MIS database.
CREATE TABLE IF NOT EXISTS user_department_approvers (
 user_id INT UNSIGNED NOT NULL,
 department_id INT UNSIGNED NOT NULL,
 assigned_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 PRIMARY KEY (user_id,department_id),
 INDEX idx_uda_department (department_id),
 CONSTRAINT fk_uda_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE,
 CONSTRAINT fk_uda_department FOREIGN KEY (department_id) REFERENCES departments(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- Preserve each existing Department Approval user's current department assignment.
INSERT IGNORE INTO user_department_approvers (user_id,department_id)
SELECT id,department_id FROM users
WHERE role='department_head' AND department_id IS NOT NULL;
