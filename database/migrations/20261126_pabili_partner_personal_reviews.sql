-- Append-only identity review history; existing intake records and payment controls unchanged.
CREATE TABLE IF NOT EXISTS ayoo_pp_personal_reviews (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 partner_id BIGINT UNSIGNED NOT NULL,
 account_source ENUM('registration','additional') NOT NULL,
 account_id BIGINT UNSIGNED NOT NULL,
 identity_hash CHAR(64) NOT NULL,
 decision ENUM('approved','rejected','revoked') NOT NULL,
 reviewed_by BIGINT UNSIGNED NOT NULL,
 review_note VARCHAR(500) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 KEY idx_pp_review_account(partner_id,account_source,account_id,id),
 FOREIGN KEY(partner_id) REFERENCES ayoo_pp_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
