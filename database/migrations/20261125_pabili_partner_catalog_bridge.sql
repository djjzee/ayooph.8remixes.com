-- Additive link only; no modification to existing orders or financial tables.
CREATE TABLE IF NOT EXISTS ayoo_pp_catalog_links (
 partner_id BIGINT UNSIGNED PRIMARY KEY,
 brand_slug VARCHAR(80) NOT NULL UNIQUE,
 branch_key VARCHAR(100) NOT NULL UNIQUE,
 synced_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
 FOREIGN KEY(partner_id) REFERENCES ayoo_pp_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
