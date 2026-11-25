-- Additive seller settings drafts; run after the three original Pabili Partner migrations.
CREATE TABLE IF NOT EXISTS ayoo_pp_settings (
 partner_id BIGINT UNSIGNED PRIMARY KEY,
 hours_json TEXT DEFAULT NULL,
 banner_webp MEDIUMBLOB DEFAULT NULL,
 poster_webp MEDIUMBLOB DEFAULT NULL,
 pickup_address VARCHAR(600) DEFAULT NULL,
 pickup_latitude DECIMAL(10,7) DEFAULT NULL,
 pickup_longitude DECIMAL(10,7) DEFAULT NULL,
 revision BIGINT UNSIGNED NOT NULL DEFAULT 0,
 updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(partner_id) REFERENCES ayoo_pp_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
