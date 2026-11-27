USE bamstay_onboarding;

ALTER TABLE registration_requests
  ADD COLUMN birth_date DATE NULL AFTER preferred_bedspace,
  ADD COLUMN gender VARCHAR(30) NULL AFTER birth_date,
  ADD COLUMN religion VARCHAR(100) NULL AFTER gender,
  ADD COLUMN permanent_address VARCHAR(500) NULL AFTER religion,
  ADD COLUMN school VARCHAR(200) NULL AFTER permanent_address,
  ADD COLUMN course VARCHAR(150) NULL AFTER school,
  ADD COLUMN school_year VARCHAR(50) NULL AFTER course,
  ADD COLUMN facebook_account VARCHAR(150) NULL AFTER school_year,
  ADD COLUMN guardian_name VARCHAR(150) NULL AFTER facebook_account,
  ADD COLUMN guardian_birth_date DATE NULL AFTER guardian_name,
  ADD COLUMN guardian_phone VARCHAR(30) NULL AFTER guardian_birth_date,
  ADD COLUMN guardian_occupation VARCHAR(150) NULL AFTER guardian_phone,
  ADD COLUMN move_in_date DATE NULL AFTER guardian_occupation,
  ADD COLUMN stay_type VARCHAR(20) NULL AFTER move_in_date,
  ADD COLUMN rules_agreed TINYINT(1) NOT NULL DEFAULT 0 AFTER stay_type,
  ADD COLUMN terms_agreed TINYINT(1) NOT NULL DEFAULT 0 AFTER rules_agreed;
