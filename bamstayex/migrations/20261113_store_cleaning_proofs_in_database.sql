USE bamstay_onboarding;

ALTER TABLE cleaning_assignments
  ADD COLUMN proof_mime VARCHAR(32) NULL AFTER proof_filename,
  ADD COLUMN proof_data MEDIUMBLOB NULL AFTER proof_mime;
