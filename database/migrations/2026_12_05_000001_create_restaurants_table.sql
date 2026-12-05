-- Tenants. Every business row in the system belongs to one restaurant.
CREATE TABLE restaurants (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    slug VARCHAR(80) NOT NULL,
    vat_number CHAR(15) NULL,
    phone VARCHAR(32) NULL,
    address VARCHAR(255) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'SAR',
    tax_rate_bps SMALLINT UNSIGNED NOT NULL DEFAULT 1500,
    prices_include_tax TINYINT(1) NOT NULL DEFAULT 1,
    timezone VARCHAR(64) NOT NULL DEFAULT 'Asia/Riyadh',
    locale CHAR(2) NOT NULL DEFAULT 'ar',
    receipt_footer VARCHAR(255) NULL,
    kitchen_version BIGINT UNSIGNED NOT NULL DEFAULT 0,
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY restaurants_slug_unique (slug)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
