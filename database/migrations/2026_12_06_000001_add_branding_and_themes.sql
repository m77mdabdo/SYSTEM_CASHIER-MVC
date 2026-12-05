-- Restaurant branding (accent colour, logo) and per-user interface theme.
ALTER TABLE restaurants
    ADD COLUMN accent_color CHAR(7) NULL AFTER receipt_footer,
    ADD COLUMN logo_path VARCHAR(255) NULL AFTER accent_color,
    ADD COLUMN brand_version INT UNSIGNED NOT NULL DEFAULT 1 AFTER logo_path;

ALTER TABLE users
    ADD COLUMN theme ENUM('system', 'light', 'dark') NOT NULL DEFAULT 'system' AFTER locale;
