USE bamstay_onboarding;

CREATE TABLE IF NOT EXISTS remember_tokens (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  selector CHAR(32) NOT NULL,
  validator_hash CHAR(64) NOT NULL,
  account_role ENUM('admin', 'tenant') NOT NULL,
  account_id BIGINT UNSIGNED NOT NULL,
  expires_at DATETIME NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY remember_tokens_selector_unique (selector),
  INDEX remember_tokens_account_idx (account_role, account_id),
  INDEX remember_tokens_expiry_idx (expires_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
