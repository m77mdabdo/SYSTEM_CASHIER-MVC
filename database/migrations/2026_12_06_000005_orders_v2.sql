-- Orders v2: tickets stay open until paid (dine-in), split tender, discounts,
-- voided lines, kitchen rounds and optimistic locking.
ALTER TABLE orders
    MODIFY payment_method ENUM('cash', 'card', 'mixed') NULL,
    ADD COLUMN payment_status ENUM('unpaid', 'paid') NOT NULL DEFAULT 'paid' AFTER status,
    ADD COLUMN cash_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER change_minor,
    ADD COLUMN card_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER cash_minor,
    ADD COLUMN items_total_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER payment_method,
    ADD COLUMN discount_type ENUM('amount', 'percent') NULL AFTER items_total_minor,
    ADD COLUMN discount_value INT UNSIGNED NULL AFTER discount_type,
    ADD COLUMN discount_minor INT UNSIGNED NOT NULL DEFAULT 0 AFTER discount_value,
    ADD COLUMN discount_reason VARCHAR(160) NULL AFTER discount_minor,
    ADD COLUMN customer_name VARCHAR(80) NULL AFTER note,
    ADD COLUMN guests TINYINT UNSIGNED NULL AFTER customer_name,
    ADD COLUMN version INT UNSIGNED NOT NULL DEFAULT 1 AFTER guests,
    ADD COLUMN paid_at DATETIME NULL AFTER placed_at,
    ADD COLUMN paid_by INT UNSIGNED NULL AFTER paid_at,
    ADD KEY orders_restaurant_payment_index (restaurant_id, payment_status);

-- Every order placed before this change was paid at the counter.
UPDATE orders SET
    paid_at = placed_at,
    paid_by = cashier_id,
    cash_minor = IF(payment_method = 'cash', total_minor, 0),
    card_minor = IF(payment_method = 'card', total_minor, 0);
UPDATE orders o JOIN restaurants r ON r.id = o.restaurant_id
    SET o.items_total_minor = IF(r.prices_include_tax = 1, o.total_minor, o.subtotal_minor);

ALTER TABLE orders ALTER payment_status SET DEFAULT 'unpaid';

ALTER TABLE order_items
    ADD COLUMN round TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER station_id,
    ADD COLUMN voided_at DATETIME NULL AFTER round,
    ADD COLUMN voided_by INT UNSIGNED NULL AFTER voided_at,
    ADD COLUMN void_reason VARCHAR(160) NULL AFTER voided_by;
