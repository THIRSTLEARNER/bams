USE bamstay_onboarding;

DELETE f FROM tenant_feedback f
JOIN (
    SELECT tenant_id, MAX(id) AS keep_id FROM tenant_feedback GROUP BY tenant_id
) keep ON f.tenant_id = keep.tenant_id AND f.id <> keep.keep_id;

ALTER TABLE tenant_feedback
  ADD UNIQUE KEY tenant_feedback_tenant_unique (tenant_id);
