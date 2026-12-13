-- Receipt printer: paper roll width (58 or 80 mm) and whether the POS prints after each payment.
ALTER TABLE restaurants
    ADD COLUMN receipt_width TINYINT UNSIGNED NOT NULL DEFAULT 80 AFTER receipt_footer,
    ADD COLUMN auto_print TINYINT(1) NOT NULL DEFAULT 0 AFTER receipt_width;
