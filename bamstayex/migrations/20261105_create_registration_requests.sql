USE bamstay_onboarding;

CREATE TABLE IF NOT EXISTS registration_requests (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(150) NOT NULL,
  email VARCHAR(254) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  message VARCHAR(1000) NOT NULL DEFAULT '',
  status ENUM('pending', 'converted', 'closed') NOT NULL DEFAULT 'pending',
  tenant_id BIGINT UNSIGNED NULL,
  reviewed_by BIGINT UNSIGNED NULL,
  reviewed_at DATETIME NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY registration_requests_tenant_unique (tenant_id),
  INDEX registration_requests_status_created_idx (status, created_at),
  INDEX registration_requests_email_status_idx (email, status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
