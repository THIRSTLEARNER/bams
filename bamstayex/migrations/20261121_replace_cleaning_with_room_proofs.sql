USE bamstay_onboarding;

DROP TABLE IF EXISTS cleaning_assignments;

CREATE TABLE IF NOT EXISTS room_cleaning_proofs (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  room_id VARCHAR(20) NOT NULL,
  cleaned_at DATE NOT NULL,
  proof_filename VARCHAR(40) NOT NULL,
  proof_mime VARCHAR(32) NOT NULL,
  proof_data MEDIUMBLOB NOT NULL,
  notes VARCHAR(1000) NULL,
  cleaned_by BIGINT UNSIGNED NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT room_cleaning_proofs_room_fk FOREIGN KEY (room_id) REFERENCES property_rooms (id),
  CONSTRAINT room_cleaning_proofs_admin_fk FOREIGN KEY (cleaned_by) REFERENCES admin_users (id),
  INDEX room_cleaning_proofs_room_cleaned_idx (room_id, cleaned_at),
  INDEX room_cleaning_proofs_created_idx (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
