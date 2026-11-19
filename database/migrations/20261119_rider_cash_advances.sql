-- AYOO Smart Pabili secure V3 rider cash advances.
-- Separate from rider earnings, COD capacity, customer wallet and Purchase Float.
-- InnoDB + UNIQUE(order_id) prevents duplicate store-payment claims.
-- Applied once using Admin > Secure Smart Pabili > Install Cash Advance, which
-- uses the matching reviewed DDL inside api/v1/_smart_pabili_rider_cash.php.
CREATE TABLE IF NOT EXISTS ayoo_sp_rider_cash_advances (
  id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
  order_id BIGINT UNSIGNED NOT NULL,
  rider_id BIGINT UNSIGNED NOT NULL,
  livemode TINYINT UNSIGNED NOT NULL,
  amount_cents BIGINT UNSIGNED NOT NULL,
  request_key VARCHAR(100) NOT NULL,
  status ENUM('declared','approved','rejected','reimbursed') NOT NULL DEFAULT 'declared',
  declared_at_utc DATETIME(6) NOT NULL DEFAULT CURRENT_TIMESTAMP(6),
  reviewed_at_utc DATETIME(6) DEFAULT NULL,
  reviewed_by BIGINT UNSIGNED DEFAULT NULL,
  review_note VARCHAR(1000) DEFAULT NULL,
  reimbursed_at_utc DATETIME(6) DEFAULT NULL,
  reimbursed_by BIGINT UNSIGNED DEFAULT NULL,
  reimbursement_reference VARCHAR(160) DEFAULT NULL,
  reimbursement_note VARCHAR(1000) DEFAULT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_cash_advance_order (order_id),
  UNIQUE KEY uq_cash_advance_request (request_key),
  UNIQUE KEY uq_cash_advance_reimbursement (reimbursement_reference),
  KEY idx_cash_advance_rider (rider_id,livemode,status),
  KEY idx_cash_advance_status (livemode,status,declared_at_utc)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
