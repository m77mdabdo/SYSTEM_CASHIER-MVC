-- "Forgot password" links. Only the SHA-256 of the token is stored; a link works once, for one hour.
CREATE TABLE password_resets (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    used_at DATETIME NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY password_resets_token_unique (token_hash),
    KEY password_resets_user_index (user_id),
    CONSTRAINT password_resets_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Raised when the password changes; sessions signed in before that are ended.
ALTER TABLE users ADD COLUMN auth_epoch INT UNSIGNED NOT NULL DEFAULT 0 AFTER password_hash;
