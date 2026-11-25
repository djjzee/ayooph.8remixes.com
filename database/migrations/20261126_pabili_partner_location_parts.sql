-- Additive: structured Pabili Partner pickup location, including reviewed changes.
CREATE TABLE IF NOT EXISTS ayoo_pp_location_parts (
 partner_id BIGINT UNSIGNED PRIMARY KEY,
 city VARCHAR(120) DEFAULT NULL,
 province VARCHAR(120) DEFAULT NULL,
 pending_city VARCHAR(120) DEFAULT NULL,
 pending_province VARCHAR(120) DEFAULT NULL,
 FOREIGN KEY(partner_id) REFERENCES ayoo_pp_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
