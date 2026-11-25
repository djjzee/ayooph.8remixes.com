-- Additive. Apply after 20261125_pabili_partner_portal.sql.
-- Intake only: submission is NOT a verified recipient or payment authority.
CREATE TABLE IF NOT EXISTS ayoo_pp_payment_accounts (
 partner_id BIGINT UNSIGNED PRIMARY KEY,
 account_type ENUM('merchant','personal') NOT NULL,
 provider ENUM('gcash','maya','qrph','cash') NOT NULL,
 holder_name VARCHAR(180) DEFAULT NULL,
 mobile_number VARCHAR(11) DEFAULT NULL,
 qr_mime VARCHAR(32) DEFAULT NULL,
 qr_image MEDIUMBLOB DEFAULT NULL,
 status ENUM('not_required','pending','rejected') NOT NULL,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(partner_id) REFERENCES ayoo_pp_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
