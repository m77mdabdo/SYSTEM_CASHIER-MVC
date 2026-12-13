-- Regular customers, found at the POS by phone. The phone is stored as digits only.
CREATE TABLE customers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    name VARCHAR(80) NULL,
    phone VARCHAR(20) NOT NULL,
    notes VARCHAR(255) NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY customers_restaurant_phone_unique (restaurant_id, phone),
    KEY customers_restaurant_name_index (restaurant_id, name),
    CONSTRAINT customers_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE orders
    ADD COLUMN customer_id INT UNSIGNED NULL AFTER customer_name,
    ADD KEY orders_customer_index (customer_id),
    ADD CONSTRAINT orders_customer_fk FOREIGN KEY (customer_id) REFERENCES customers (id) ON DELETE SET NULL;
