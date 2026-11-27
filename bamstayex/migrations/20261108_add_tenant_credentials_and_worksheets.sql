USE bamstay_onboarding;

ALTER TABLE tenants
  ADD COLUMN username VARCHAR(40) NULL AFTER email,
  ADD COLUMN user_number VARCHAR(40) NULL AFTER username,
  ADD COLUMN credentials_email_status ENUM('not_sent', 'sent', 'failed') NOT NULL DEFAULT 'not_sent' AFTER must_change_password,
  ADD COLUMN credentials_email_sent_at DATETIME NULL AFTER credentials_email_status,
  ADD COLUMN password_changed_at DATETIME NULL AFTER credentials_email_sent_at,
  ADD COLUMN temporary_password_expires_at DATETIME NULL AFTER password_changed_at,
  ADD COLUMN account_activated_at DATETIME NULL AFTER temporary_password_expires_at,
  ADD COLUMN auth_version INT UNSIGNED NOT NULL DEFAULT 0 AFTER account_activated_at;

UPDATE tenants
SET username = CONCAT('tenant', LPAD(id, 6, '0')),
    user_number = CONCAT('BAM-', LPAD(id, 6, '0')),
    account_activated_at = CASE WHEN status = 'active' THEN created_at ELSE NULL END,
    temporary_password_expires_at = CASE
      WHEN must_change_password = 1 THEN DATE_ADD(UTC_TIMESTAMP(), INTERVAL 24 HOUR)
      ELSE NULL
    END;

ALTER TABLE tenants
  ADD UNIQUE KEY tenants_username_unique (username),
  ADD UNIQUE KEY tenants_user_number_unique (user_number),
  ADD INDEX tenants_credentials_status_idx (credentials_email_status, status);

CREATE TABLE IF NOT EXISTS tenant_password_reset_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL,
  expires_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  created_at DATETIME NOT NULL,
  UNIQUE KEY tenant_password_reset_token_hash_unique (token_hash),
  INDEX tenant_password_reset_created_idx (tenant_id, created_at),
  CONSTRAINT tenant_password_reset_tokens_tenant_fk FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_worksheets (
  tenant_id BIGINT UNSIGNED NOT NULL PRIMARY KEY,
  birth_date DATE NOT NULL,
  gender VARCHAR(30) NOT NULL,
  religion VARCHAR(100) NOT NULL,
  permanent_address VARCHAR(500) NOT NULL,
  school VARCHAR(200) NOT NULL,
  course VARCHAR(150) NOT NULL,
  school_year VARCHAR(50) NOT NULL,
  facebook_account VARCHAR(150) NOT NULL DEFAULT '',
  guardian_name VARCHAR(150) NOT NULL,
  guardian_age TINYINT UNSIGNED NOT NULL,
  guardian_birth_date DATE NOT NULL,
  guardian_phone VARCHAR(30) NOT NULL,
  guardian_occupation VARCHAR(150) NOT NULL,
  stay_type ENUM('monthly', 'semestral', 'yearly') NOT NULL,
  valid_id_submitted TINYINT(1) NOT NULL DEFAULT 0,
  barangay_clearance_submitted TINYINT(1) NOT NULL DEFAULT 0,
  rules_agreed TINYINT(1) NOT NULL DEFAULT 0,
  advance_deposit VARCHAR(150) NOT NULL,
  payment_due_day TINYINT UNSIGNED NOT NULL,
  status ENUM('pending_review', 'accepted', 'rejected') NOT NULL DEFAULT 'pending_review',
  review_note VARCHAR(500) NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  submitted_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  CONSTRAINT tenant_worksheets_tenant_fk FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE CASCADE,
  CONSTRAINT tenant_worksheets_reviewer_fk FOREIGN KEY (reviewed_by) REFERENCES admin_users (id),
  INDEX tenant_worksheets_status_submitted_idx (status, submitted_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
