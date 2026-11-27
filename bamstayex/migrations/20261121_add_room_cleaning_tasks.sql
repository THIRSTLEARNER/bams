USE bamstay_onboarding;

CREATE TABLE IF NOT EXISTS room_cleaning_tasks (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id VARCHAR(20) NOT NULL,
  title VARCHAR(160) NOT NULL,
  notes VARCHAR(1000) NULL,
  due_date DATE NULL,
  status ENUM('pending', 'in_progress', 'completed', 'cancelled') NOT NULL DEFAULT 'pending',
  created_by BIGINT UNSIGNED NOT NULL,
  completed_by BIGINT UNSIGNED NULL,
  proof_id BIGINT UNSIGNED NULL,
  completed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT room_cleaning_tasks_room_fk FOREIGN KEY (room_id) REFERENCES property_rooms (id),
  CONSTRAINT room_cleaning_tasks_created_by_fk FOREIGN KEY (created_by) REFERENCES admin_users (id),
  CONSTRAINT room_cleaning_tasks_completed_by_fk FOREIGN KEY (completed_by) REFERENCES admin_users (id),
  CONSTRAINT room_cleaning_tasks_proof_fk FOREIGN KEY (proof_id) REFERENCES room_cleaning_proofs (id) ON DELETE SET NULL,
  INDEX room_cleaning_tasks_room_status_idx (room_id, status),
  INDEX room_cleaning_tasks_due_idx (due_date),
  INDEX room_cleaning_tasks_created_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
