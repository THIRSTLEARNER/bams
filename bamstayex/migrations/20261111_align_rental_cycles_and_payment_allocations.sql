USE bamstay_onboarding;

ALTER TABLE payments
  ADD COLUMN coverage_end DATE NULL AFTER obligation_id,
  ADD COLUMN rent_due_snapshot DECIMAL(14,2) NULL,
  ADD COLUMN previous_balance_snapshot DECIMAL(14,2) NULL,
  ADD COLUMN late_fee_snapshot DECIMAL(14,2) NULL,
  ADD COLUMN total_due_snapshot DECIMAL(14,2) NULL,
  ADD COLUMN paid_before_snapshot DECIMAL(14,2) NULL,
  ADD COLUMN remaining_balance_snapshot DECIMAL(14,2) NULL,
  ADD COLUMN payment_status_snapshot ENUM('Fully Paid', 'Partially Paid', 'Unpaid', 'Overdue') NULL;

CREATE TABLE IF NOT EXISTS payment_allocations (
  payment_id CHAR(36) NOT NULL,
  obligation_id BIGINT UNSIGNED NOT NULL,
  amount_allocated DECIMAL(10,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (payment_id, obligation_id),
  CONSTRAINT payment_allocations_payment_fk FOREIGN KEY (payment_id) REFERENCES payments (id),
  CONSTRAINT payment_allocations_obligation_fk FOREIGN KEY (obligation_id) REFERENCES rental_obligations (id),
  INDEX payment_allocations_obligation_idx (obligation_id, payment_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_credits (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  tenant_id BIGINT UNSIGNED NOT NULL,
  source_payment_id CHAR(36) NOT NULL,
  amount DECIMAL(10,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY tenant_credits_source_payment_unique (source_payment_id),
  CONSTRAINT tenant_credits_tenant_fk FOREIGN KEY (tenant_id) REFERENCES tenants (id),
  CONSTRAINT tenant_credits_payment_fk FOREIGN KEY (source_payment_id) REFERENCES payments (id),
  INDEX tenant_credits_tenant_created_idx (tenant_id, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS tenant_credit_allocations (
  tenant_credit_id BIGINT UNSIGNED NOT NULL,
  obligation_id BIGINT UNSIGNED NOT NULL,
  amount_allocated DECIMAL(10,2) NOT NULL,
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (tenant_credit_id, obligation_id),
  CONSTRAINT tenant_credit_allocations_credit_fk FOREIGN KEY (tenant_credit_id) REFERENCES tenant_credits (id),
  CONSTRAINT tenant_credit_allocations_obligation_fk FOREIGN KEY (obligation_id) REFERENCES rental_obligations (id),
  INDEX tenant_credit_allocations_obligation_idx (obligation_id, tenant_credit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

UPDATE rental_obligations o
JOIN tenants t ON t.id = o.tenant_id
SET o.billing_month = STR_TO_DATE(
      CONCAT(
        DATE_FORMAT(o.billing_month, '%Y-%m-'),
        LPAD(LEAST(DAY(t.move_in_date), DAY(LAST_DAY(o.billing_month))), 2, '0')
      ),
      '%Y-%m-%d'
    ),
    o.due_date = STR_TO_DATE(
      CONCAT(
        DATE_FORMAT(DATE_ADD(o.billing_month, INTERVAL 1 MONTH), '%Y-%m-'),
        LPAD(
          LEAST(
            DAY(t.move_in_date),
            DAY(LAST_DAY(DATE_ADD(o.billing_month, INTERVAL 1 MONTH)))
          ),
          2,
          '0'
        )
      ),
      '%Y-%m-%d'
    );

UPDATE payment_submissions s
JOIN tenants t ON t.id = s.tenant_id
SET s.billing_month = STR_TO_DATE(
  CONCAT(
    DATE_FORMAT(s.billing_month, '%Y-%m-'),
    LPAD(LEAST(DAY(t.move_in_date), DAY(LAST_DAY(s.billing_month))), 2, '0')
  ),
  '%Y-%m-%d'
);

INSERT INTO payment_allocations (payment_id, obligation_id, amount_allocated)
SELECT legacy.payment_id, legacy.obligation_id, legacy.allocated_amount
FROM (
  SELECT p.id AS payment_id,
         p.obligation_id,
         LEAST(
           p.amount_received,
           GREATEST(
             0,
             o.amount_due + o.late_fee
               - COALESCE(
                   SUM(CASE WHEN p.status = 'confirmed' THEN p.amount_received ELSE 0 END)
                     OVER (
                       PARTITION BY p.obligation_id
                       ORDER BY p.payment_date, p.created_at, p.id
                       ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                     ),
                   0
                 )
           )
         ) AS allocated_amount
  FROM payments p
  JOIN rental_obligations o ON o.id = p.obligation_id
  WHERE p.status = 'confirmed'
) legacy
WHERE legacy.allocated_amount > 0;

INSERT INTO tenant_credits (tenant_id, source_payment_id, amount)
SELECT legacy.tenant_id, legacy.payment_id, legacy.credit_amount
FROM (
  SELECT o.tenant_id,
         p.id AS payment_id,
         p.amount_received - LEAST(
           p.amount_received,
           GREATEST(
             0,
             o.amount_due + o.late_fee
               - COALESCE(
                   SUM(CASE WHEN p.status = 'confirmed' THEN p.amount_received ELSE 0 END)
                     OVER (
                       PARTITION BY p.obligation_id
                       ORDER BY p.payment_date, p.created_at, p.id
                       ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING
                     ),
                   0
                 )
           )
         ) AS credit_amount
  FROM payments p
  JOIN rental_obligations o ON o.id = p.obligation_id
  WHERE p.status = 'confirmed'
) legacy
WHERE legacy.credit_amount > 0;

CREATE TEMPORARY TABLE payment_legacy_base AS
SELECT p.id AS payment_id,
       o.due_date AS coverage_end,
       o.amount_due AS rent_due,
       o.late_fee,
       COALESCE((
         SELECT SUM(GREATEST(
           0,
           previous.amount_due + previous.late_fee
             - COALESCE((
                 SELECT SUM(prior_payment.amount_received)
                 FROM payments prior_payment
                 WHERE prior_payment.obligation_id = previous.id
                   AND prior_payment.status = 'confirmed'
                   AND (
                     prior_payment.payment_date < p.payment_date
                     OR (
                       prior_payment.payment_date = p.payment_date
                       AND prior_payment.created_at < p.created_at
                     )
                   )
               ), 0)
         ))
         FROM rental_obligations previous
         WHERE previous.tenant_id = o.tenant_id
           AND previous.billing_month < o.billing_month
       ), 0) AS previous_balance,
       LEAST(
         o.amount_due + o.late_fee,
         COALESCE((
           SELECT SUM(prior_payment.amount_received)
           FROM payments prior_payment
           WHERE prior_payment.obligation_id = o.id
             AND prior_payment.status = 'confirmed'
             AND (
               prior_payment.payment_date < p.payment_date
               OR (
                 prior_payment.payment_date = p.payment_date
                 AND prior_payment.created_at < p.created_at
               )
             )
         ), 0)
       ) AS paid_before,
       EXISTS (
         SELECT 1
         FROM rental_obligations overdue
         WHERE overdue.tenant_id = o.tenant_id
         AND overdue.billing_month < o.billing_month
         AND overdue.due_date < p.payment_date
         AND overdue.amount_due + overdue.late_fee > COALESCE((
           SELECT SUM(prior_payment.amount_received)
           FROM payments prior_payment
           WHERE prior_payment.obligation_id = overdue.id
             AND prior_payment.status = 'confirmed'
             AND (
               prior_payment.payment_date < p.payment_date
               OR (
                 prior_payment.payment_date = p.payment_date
                 AND prior_payment.created_at < p.created_at
               )
             )
         ), 0)
       ) AS prior_overdue
FROM payments p
JOIN rental_obligations o ON o.id = p.obligation_id
WHERE p.status = 'confirmed';

CREATE TEMPORARY TABLE payment_legacy_snapshots AS
SELECT base.payment_id,
       base.coverage_end,
       base.rent_due,
       base.previous_balance,
       base.late_fee,
       base.paid_before,
       GREATEST(
         0,
         base.previous_balance + base.rent_due + base.late_fee
         - base.paid_before - p.amount_received
       ) AS remaining_balance,
       CASE
         WHEN base.previous_balance + base.rent_due + base.late_fee
         - base.paid_before - p.amount_received <= 0 THEN 'Fully Paid'
         WHEN base.prior_overdue OR base.coverage_end < p.payment_date THEN 'Overdue'
         ELSE 'Partially Paid'
       END AS payment_status
FROM payment_legacy_base base
JOIN payments p ON p.id = base.payment_id;

UPDATE payments p
JOIN payment_legacy_snapshots snapshot ON snapshot.payment_id = p.id
SET p.coverage_end = snapshot.coverage_end,
    p.rent_due_snapshot = snapshot.rent_due,
    p.previous_balance_snapshot = snapshot.previous_balance,
    p.late_fee_snapshot = snapshot.late_fee,
    p.total_due_snapshot = snapshot.previous_balance + snapshot.rent_due + snapshot.late_fee,
    p.paid_before_snapshot = snapshot.paid_before,
    p.remaining_balance_snapshot = snapshot.remaining_balance,
    p.payment_status_snapshot = snapshot.payment_status;

DROP TEMPORARY TABLE payment_legacy_snapshots;
DROP TEMPORARY TABLE payment_legacy_base;
