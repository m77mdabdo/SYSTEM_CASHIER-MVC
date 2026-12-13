-- Refunds of chosen lines and quantities. An order may now have several refunds;
-- the last one that empties it marks the order cancelled (is_full = 1).
ALTER TABLE refunds
    ADD KEY refunds_order_index (order_id),
    DROP INDEX refunds_order_unique,
    ADD COLUMN tax_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER total_minor,
    ADD COLUMN is_full TINYINT(1) NOT NULL DEFAULT 1 AFTER tax_minor;

CREATE TABLE refund_lines (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    refund_id INT UNSIGNED NOT NULL,
    order_item_id BIGINT UNSIGNED NOT NULL,
    quantity INT UNSIGNED NOT NULL,
    amount_minor INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY refund_lines_refund_index (refund_id),
    KEY refund_lines_item_index (order_item_id),
    CONSTRAINT refund_lines_refund_fk FOREIGN KEY (refund_id) REFERENCES refunds (id) ON DELETE CASCADE,
    CONSTRAINT refund_lines_item_fk FOREIGN KEY (order_item_id) REFERENCES order_items (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE order_items ADD COLUMN refunded_qty INT UNSIGNED NOT NULL DEFAULT 0 AFTER quantity;

-- Running totals of what went back, so reports and customer spend stay simple sums.
ALTER TABLE orders
    ADD COLUMN refunded_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER card_minor,
    ADD COLUMN refunded_tax_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER refunded_minor,
    ADD COLUMN refunded_cash_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER refunded_tax_minor,
    ADD COLUMN refunded_card_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER refunded_cash_minor;

-- Full refunds made before this change.
UPDATE refunds r JOIN orders o ON o.id = r.order_id SET r.tax_minor = o.tax_minor;
UPDATE orders o JOIN refunds r ON r.order_id = o.id
SET o.refunded_minor = r.total_minor, o.refunded_tax_minor = o.tax_minor,
    o.refunded_cash_minor = r.cash_minor, o.refunded_card_minor = r.card_minor;
UPDATE order_items i JOIN refunds r ON r.order_id = i.order_id SET i.refunded_qty = i.quantity WHERE i.voided_at IS NULL;
