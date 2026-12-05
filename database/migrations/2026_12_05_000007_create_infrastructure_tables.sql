-- Database session driver (SESSION_DRIVER=database).
CREATE TABLE sessions (
    id VARCHAR(128) NOT NULL,
    payload MEDIUMBLOB NOT NULL,
    last_activity INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY sessions_last_activity_index (last_activity)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Login / sign-up throttling. Keys are SHA-256 hashes, never raw emails or IPs.
CREATE TABLE rate_limits (
    `key` CHAR(64) NOT NULL,
    hits INT UNSIGNED NOT NULL,
    reset_at INT UNSIGNED NOT NULL,
    PRIMARY KEY (`key`)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
