CREATE TABLE IF NOT EXISTS two_factor_credentials (
    account_role ENUM('admin', 'tenant') NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    secret_encrypted TEXT NOT NULL,
    last_used_counter BIGINT UNSIGNED NULL,
    confirmed_at DATETIME NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (account_role, account_id),
    KEY idx_two_factor_credentials_account (account_id, account_role)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS two_factor_recovery_codes (
    account_role ENUM('admin', 'tenant') NOT NULL,
    account_id BIGINT UNSIGNED NOT NULL,
    code_hash CHAR(64) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (account_role, account_id, code_hash),
    KEY idx_two_factor_recovery_account (account_role, account_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
