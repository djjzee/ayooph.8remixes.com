-- Additive: keeps original registration payment account unchanged.
CREATE TABLE IF NOT EXISTS ayoo_pp_personal_accounts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 partner_id BIGINT UNSIGNED NOT NULL,
 holder_name VARCHAR(180) NOT NULL,
 mobile_number VARCHAR(11) NOT NULL,
 status ENUM('pending','rejected') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
 UNIQUE KEY uq_pp_personal_number(partner_id,mobile_number),
 FOREIGN KEY(partner_id) REFERENCES ayoo_pp_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
