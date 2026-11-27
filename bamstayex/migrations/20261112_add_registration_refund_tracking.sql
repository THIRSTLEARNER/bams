USE bamstay_onboarding;

ALTER TABLE registration_requests
  MODIFY COLUMN status ENUM('pending', 'converted', 'closed', 'declined') NOT NULL DEFAULT 'pending',
  ADD COLUMN gcash_account_name VARCHAR(150) NULL AFTER phone,
  ADD COLUMN gcash_number VARCHAR(30) NULL AFTER gcash_account_name,
  ADD COLUMN refund_amount DECIMAL(10,2) NULL AFTER gcash_number,
  ADD COLUMN refund_reference VARCHAR(100) NULL AFTER refund_amount,
  ADD COLUMN refund_receipt_number VARCHAR(40) NULL AFTER refund_reference,
  ADD COLUMN refund_at DATETIME NULL AFTER refund_receipt_number,
  ADD COLUMN refund_processed_by BIGINT UNSIGNED NULL AFTER refund_at,
  ADD COLUMN decline_email_status ENUM('not_sent', 'sending', 'sent', 'failed') NOT NULL DEFAULT 'not_sent' AFTER refund_processed_by,
  ADD COLUMN decline_email_attempted_at DATETIME NULL AFTER decline_email_status,
  ADD COLUMN decline_email_sent_at DATETIME NULL AFTER decline_email_status,
  ADD CONSTRAINT registration_requests_refund_reviewer_fk
    FOREIGN KEY (refund_processed_by) REFERENCES admin_users (id),
  ADD INDEX registration_requests_refund_email_idx (status, decline_email_status);
