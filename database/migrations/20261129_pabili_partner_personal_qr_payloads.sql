-- AYOO Pabili Partner personal GCash P2P QR evidence.
-- Run once in phpMyAdmin after the code deployment. QR payloads are encrypted
-- with AYOO_MODEL2_DATA_KEY; raw payloads are never stored in plaintext.
ALTER TABLE ayoo_pp_payment_accounts
  ADD COLUMN qr_fingerprint CHAR(64) NULL AFTER qr_image,
  ADD COLUMN qr_payload_encrypted MEDIUMTEXT NULL AFTER qr_fingerprint;

ALTER TABLE ayoo_pp_personal_accounts
  ADD COLUMN qr_mime VARCHAR(24) NULL AFTER mobile_number,
  ADD COLUMN qr_image MEDIUMBLOB NULL AFTER qr_mime,
  ADD COLUMN qr_fingerprint CHAR(64) NULL AFTER qr_image,
  ADD COLUMN qr_payload_encrypted MEDIUMTEXT NULL AFTER qr_fingerprint;

-- Requested LIVE Personal GCash P2P policy: the approved-recipient, verified-store,
-- provider-contract, owner switch, device, balance, and per-order cap gates still apply.
UPDATE ayoo_sp_v3_settings SET personal_enabled=1,personal_cap=200000 WHERE livemode=1;
