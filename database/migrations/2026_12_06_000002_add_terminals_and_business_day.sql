-- Business day ends at a configurable hour after midnight (restaurants trade late).
ALTER TABLE restaurants
    ADD COLUMN day_cutoff_hour TINYINT UNSIGNED NOT NULL DEFAULT 4 AFTER timezone;

-- Staff PIN for quick sign-in on paired terminals (bcrypt hash, never the PIN).
ALTER TABLE users
    ADD COLUMN pin_hash VARCHAR(255) NULL AFTER password_hash;

-- A register is a cash drawer; shifts and payments belong to one.
CREATE TABLE registers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY registers_restaurant_name_unique (restaurant_id, name),
    CONSTRAINT registers_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- A paired browser (counter tablet, kitchen screen). Only the SHA-256 of its cookie token is stored.
CREATE TABLE devices (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    register_id INT UNSIGNED NULL,
    name VARCHAR(60) NOT NULL,
    token_hash CHAR(64) NOT NULL,
    paired_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    last_seen_at DATETIME NULL,
    revoked_at DATETIME NULL,
    PRIMARY KEY (id),
    UNIQUE KEY devices_token_unique (token_hash),
    KEY devices_restaurant_index (restaurant_id, revoked_at),
    CONSTRAINT devices_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
    CONSTRAINT devices_register_fk FOREIGN KEY (register_id) REFERENCES registers (id) ON DELETE SET NULL,
    CONSTRAINT devices_paired_by_fk FOREIGN KEY (paired_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
