CREATE TABLE IF NOT EXISTS users (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL,
 email VARCHAR(190) NOT NULL UNIQUE,
 password_hash VARCHAR(255) NOT NULL,
 role ENUM('Admin','Seller','Rider') NOT NULL DEFAULT 'Seller',
 active TINYINT(1) NOT NULL DEFAULT 1,
 session_version INT UNSIGNED NOT NULL DEFAULT 1,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS login_limits (
 bucket CHAR(64) PRIMARY KEY,
 attempts INT UNSIGNED NOT NULL DEFAULT 1,
 window_started BIGINT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS audit_log (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 user_id INT UNSIGNED NULL,
 event VARCHAR(50) NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (user_id) REFERENCES users(id),
 INDEX (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
-- ===== Module 3 (ZHOUXINGCHEN): parcels + status_history, group ERD =====
-- NOTE: `parcels` is owned by Module 2 (Mahi). IF NOT EXISTS keeps both versions compatible.
CREATE TABLE IF NOT EXISTS parcels (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 tracking_number VARCHAR(30) NOT NULL UNIQUE,
 seller_id INT UNSIGNED NOT NULL,
 rider_id INT UNSIGNED NULL,
 recipient_name VARCHAR(100) NOT NULL,
 phone VARCHAR(30) NOT NULL,
 address VARCHAR(255) NOT NULL,
 weight DECIMAL(6,2) NOT NULL CHECK (weight > 0),
 current_status ENUM('Registered','Assigned','Out for Delivery','Delivered','Failed') NOT NULL DEFAULT 'Registered',
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (seller_id) REFERENCES users(id),
 FOREIGN KEY (rider_id) REFERENCES users(id),
 INDEX (rider_id, current_status),
 INDEX (current_status)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE IF NOT EXISTS status_history (
 id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 parcel_id INT UNSIGNED NOT NULL,
 old_status VARCHAR(20) NULL,
 status VARCHAR(20) NOT NULL,
 changed_by INT UNSIGNED NOT NULL,
 photo_path VARCHAR(64) NULL,
 note VARCHAR(200) NOT NULL DEFAULT '',
 changed_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY (parcel_id) REFERENCES parcels(id),
 FOREIGN KEY (changed_by) REFERENCES users(id),
 INDEX (parcel_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
