-- AYOO Customer Credit V1 / TEST-only rollout.
-- A separate receivable, NOT a negative spendable AYOO Pay wallet.
-- Run once in the selected TEST database. No old balances/orders altered.
CREATE TABLE IF NOT EXISTS ayoo_customer_credit (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 order_id BIGINT NOT NULL,
 customer_id BIGINT NOT NULL,
 rider_id BIGINT NOT NULL,
 livemode TINYINT(1) NOT NULL DEFAULT 0,
 amount_cents BIGINT NOT NULL,
 remaining_cents BIGINT NOT NULL DEFAULT 0,
 state ENUM('offered','approved','issued','settled','cancelled') NOT NULL DEFAULT 'offered',
 consent_version VARCHAR(32) DEFAULT NULL,
 accepted_at_utc DATETIME(6) DEFAULT NULL,
 issued_at_utc DATETIME(6) DEFAULT NULL,
 created_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 updated_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6) ON UPDATE CURRENT_TIMESTAMP(6),
 PRIMARY KEY(id), UNIQUE KEY uq_ayoo_customer_credit_order(order_id),
 KEY ix_ayoo_credit_customer(customer_id,livemode,state,id),
 KEY ix_ayoo_credit_rider(rider_id,order_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ayoo_customer_credit_repayments (
 id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
 credit_id BIGINT UNSIGNED NOT NULL,
 topup_id BIGINT UNSIGNED NULL,
 source_key VARCHAR(128) NOT NULL,
 amount_cents BIGINT NOT NULL,
 created_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
 PRIMARY KEY(id), UNIQUE KEY uq_credit_repayment_source(source_key),
 KEY ix_credit_repayment_topup(topup_id), KEY ix_credit_repayment_debt(credit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- No enabling LIVE without separate reviewed finance and regulatory sign-off.
