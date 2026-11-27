USE bamstay_onboarding;

SET @image_type_column_exists := (
  SELECT COUNT(*)
  FROM information_schema.columns
  WHERE table_schema = DATABASE()
    AND table_name = 'registration_verification_files'
    AND column_name = 'image_type'
);

SET @image_type_migration := IF(
  @image_type_column_exists = 0,
  'ALTER TABLE registration_verification_files ADD COLUMN image_type ENUM(''document'', ''selfie'') NOT NULL DEFAULT ''document'' AFTER filename',
  'SET @image_type_already_exists := 1'
);

PREPARE image_type_statement FROM @image_type_migration;
EXECUTE image_type_statement;
DEALLOCATE PREPARE image_type_statement;