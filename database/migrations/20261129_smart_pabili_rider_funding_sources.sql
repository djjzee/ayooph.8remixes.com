-- AYOO Model 2: select and reserve a rider wallet source for the same verified
-- PayMongo outgoing transfer. Existing rows remain company_funds.
ALTER TABLE ayoo_sp_v3_authorizations
  ADD COLUMN funding_source ENUM('company_funds','ayoo_pay','rider_earnings') NOT NULL DEFAULT 'company_funds' AFTER qr_encrypted;

ALTER TABLE ayoo_sp_v3_attempts
  ADD COLUMN funding_source ENUM('company_funds','ayoo_pay','rider_earnings') NOT NULL DEFAULT 'company_funds' AFTER simulated,
  ADD COLUMN provider_qr_id VARCHAR(100) NULL AFTER provider_id;

ALTER TABLE ayoo_sp_v3_reservations
  ADD COLUMN funding_source ENUM('company_funds','ayoo_pay','rider_earnings') NOT NULL DEFAULT 'company_funds' AFTER fee_cents;
