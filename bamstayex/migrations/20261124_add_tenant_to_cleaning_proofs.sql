USE bamstay_onboarding;

ALTER TABLE room_cleaning_proofs
  MODIFY COLUMN cleaned_by BIGINT UNSIGNED NULL,
  ADD COLUMN tenant_id BIGINT UNSIGNED NULL AFTER cleaned_by,
  ADD CONSTRAINT room_cleaning_proofs_tenant_fk
    FOREIGN KEY (tenant_id) REFERENCES tenants (id) ON DELETE SET NULL;
