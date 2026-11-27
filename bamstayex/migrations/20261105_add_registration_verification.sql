USE bamstay_onboarding;

ALTER TABLE registration_requests
  ADD COLUMN document_type VARCHAR(40) NULL AFTER message,
  ADD COLUMN verification_file VARCHAR(64) NULL AFTER document_type;
