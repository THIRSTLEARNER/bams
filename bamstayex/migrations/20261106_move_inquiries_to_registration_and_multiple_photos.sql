USE bamstay_onboarding;

ALTER TABLE registration_requests
  ADD COLUMN request_type ENUM('inquiry', 'registration') NOT NULL DEFAULT 'registration' AFTER email,
  ADD COLUMN preferred_room VARCHAR(100) NULL AFTER phone,
  ADD COLUMN preferred_bedspace VARCHAR(100) NULL AFTER preferred_room;

CREATE TABLE registration_verification_files (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  registration_request_id BIGINT UNSIGNED NOT NULL,
  filename VARCHAR(64) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY registration_verification_files_filename_unique (filename),
  INDEX registration_verification_files_request_idx (registration_request_id),
  CONSTRAINT registration_verification_files_request_fk
    FOREIGN KEY (registration_request_id) REFERENCES registration_requests (id)
    ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT INTO registration_verification_files (registration_request_id, filename)
SELECT id, verification_file
FROM registration_requests
WHERE verification_file IS NOT NULL AND verification_file <> '';

UPDATE registration_requests SET verification_file = NULL WHERE verification_file IS NOT NULL;
