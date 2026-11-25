-- Apply to the AYOO production database before exposing the portal.
CREATE TABLE IF NOT EXISTS ayoo_pp_accounts (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 business_name VARCHAR(180) NOT NULL, address VARCHAR(600) NOT NULL,
 latitude DECIMAL(10,7) NOT NULL, longitude DECIMAL(10,7) NOT NULL,
 owner_name VARCHAR(180) NOT NULL, phone VARCHAR(40) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE, facebook_url VARCHAR(500) DEFAULT NULL,
 password_hash VARCHAR(255) NOT NULL, logo_token CHAR(48) NOT NULL,
 status ENUM('pending','verified','suspended') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ayoo_pp_media (
 token CHAR(48) PRIMARY KEY, image_data MEDIUMBLOB NOT NULL,
 created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ayoo_pp_categories (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, partner_id BIGINT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL, UNIQUE KEY uq_pp_category(partner_id,name),
 UNIQUE KEY uq_pp_category_owner(partner_id,id),
 FOREIGN KEY(partner_id) REFERENCES ayoo_pp_accounts(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ayoo_pp_products (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY, partner_id BIGINT UNSIGNED NOT NULL,
 category_id BIGINT UNSIGNED NOT NULL, name VARCHAR(180) NOT NULL,
 description TEXT NOT NULL, price DECIMAL(10,2) NOT NULL, photo_token CHAR(48) NOT NULL,
 available TINYINT(1) NOT NULL DEFAULT 1, created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(partner_id,category_id) REFERENCES ayoo_pp_categories(partner_id,id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
CREATE TABLE IF NOT EXISTS ayoo_pp_attempts (
 throttle_key CHAR(64) PRIMARY KEY, window_started BIGINT NOT NULL, attempts INT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
