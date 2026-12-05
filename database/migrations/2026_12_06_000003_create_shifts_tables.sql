-- A shift is one cashier session on one register: opening float to counted close.
-- open_register_id equals register_id while the shift is open and NULL after,
-- so the unique key allows at most one open shift per register (even under races).
CREATE TABLE shifts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    register_id INT UNSIGNED NOT NULL,
    open_register_id INT UNSIGNED NULL,
    business_date DATE NOT NULL,
    opened_by INT UNSIGNED NOT NULL,
    opened_at DATETIME NOT NULL,
    opening_float_minor INT UNSIGNED NOT NULL,
    closed_by INT UNSIGNED NULL,
    closed_at DATETIME NULL,
    expected_cash_minor INT NULL,
    counted_cash_minor INT UNSIGNED NULL,
    close_note VARCHAR(255) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY shifts_open_register_unique (open_register_id),
    KEY shifts_restaurant_opened_index (restaurant_id, opened_at),
    CONSTRAINT shifts_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
    CONSTRAINT shifts_register_fk FOREIGN KEY (register_id) REFERENCES registers (id),
    CONSTRAINT shifts_opened_by_fk FOREIGN KEY (opened_by) REFERENCES users (id),
    CONSTRAINT shifts_closed_by_fk FOREIGN KEY (closed_by) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Cash put into or taken out of the drawer outside a sale (change top-up, supplier paid in cash).
CREATE TABLE cash_movements (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    shift_id INT UNSIGNED NOT NULL,
    type ENUM('in', 'out') NOT NULL,
    amount_minor INT UNSIGNED NOT NULL,
    reason VARCHAR(160) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY cash_movements_shift_index (shift_id),
    CONSTRAINT cash_movements_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
    CONSTRAINT cash_movements_shift_fk FOREIGN KEY (shift_id) REFERENCES shifts (id) ON DELETE CASCADE,
    CONSTRAINT cash_movements_user_fk FOREIGN KEY (user_id) REFERENCES users (id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE orders
    ADD COLUMN shift_id INT UNSIGNED NULL AFTER cashier_id,
    ADD KEY orders_shift_index (shift_id),
    ADD CONSTRAINT orders_shift_fk FOREIGN KEY (shift_id) REFERENCES shifts (id);
