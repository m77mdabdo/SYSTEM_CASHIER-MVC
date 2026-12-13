-- Money given back for a paid order. It belongs to the shift whose drawer paid it
-- out, which may be later than the shift that took the sale. One refund per order.
CREATE TABLE refunds (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    order_id BIGINT UNSIGNED NOT NULL,
    shift_id INT UNSIGNED NULL,
    cash_minor INT UNSIGNED NOT NULL DEFAULT 0,
    card_minor INT UNSIGNED NOT NULL DEFAULT 0,
    total_minor INT UNSIGNED NOT NULL,
    reason VARCHAR(255) NOT NULL,
    refunded_by INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY refunds_order_unique (order_id),
    KEY refunds_shift_index (shift_id),
    KEY refunds_restaurant_created_index (restaurant_id, created_at),
    CONSTRAINT refunds_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
    CONSTRAINT refunds_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE CASCADE,
    CONSTRAINT refunds_shift_fk FOREIGN KEY (shift_id) REFERENCES shifts (id) ON DELETE SET NULL,
    CONSTRAINT refunds_user_fk FOREIGN KEY (refunded_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Paid orders cancelled before this table existed were refunded from their own shift.
INSERT INTO refunds (restaurant_id, order_id, shift_id, cash_minor, card_minor, total_minor, reason, refunded_by, created_at)
SELECT restaurant_id, id, shift_id, cash_minor, card_minor, cash_minor + card_minor,
       COALESCE(cancel_reason, ''), cancelled_by, COALESCE(cancelled_at, placed_at)
FROM orders
WHERE status = 'cancelled' AND payment_status = 'paid';
