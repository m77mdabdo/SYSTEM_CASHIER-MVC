-- Stock of raw ingredients. Quantities are integers in thousandths of the unit
-- (g, ml or pieces), so 0.25 kg of meat is 250000 and nothing is lost to rounding.
CREATE TABLE ingredients (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    name VARCHAR(120) NOT NULL,
    unit ENUM('g', 'ml', 'pcs') NOT NULL,
    stock_milli BIGINT NOT NULL DEFAULT 0,
    low_milli BIGINT UNSIGNED NOT NULL DEFAULT 0,
    cost_minor INT UNSIGNED NOT NULL DEFAULT 0 COMMENT 'halalas per kg, per litre or per piece',
    is_active TINYINT(1) NOT NULL DEFAULT 1,
    created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY ingredients_restaurant_name_unique (restaurant_id, name),
    CONSTRAINT ingredients_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- What one portion of a menu item uses.
CREATE TABLE recipe_lines (
    menu_item_id INT UNSIGNED NOT NULL,
    ingredient_id INT UNSIGNED NOT NULL,
    restaurant_id INT UNSIGNED NOT NULL,
    qty_milli BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (menu_item_id, ingredient_id),
    KEY recipe_lines_ingredient_index (ingredient_id),
    CONSTRAINT recipe_lines_item_fk FOREIGN KEY (menu_item_id) REFERENCES menu_items (id) ON DELETE CASCADE,
    CONSTRAINT recipe_lines_ingredient_fk FOREIGN KEY (ingredient_id) REFERENCES ingredients (id) ON DELETE CASCADE,
    CONSTRAINT recipe_lines_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Every change to a stock level, with the level after it (an audit trail per ingredient).
CREATE TABLE stock_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    ingredient_id INT UNSIGNED NOT NULL,
    type ENUM('purchase', 'sale', 'return', 'count', 'waste') NOT NULL,
    qty_milli BIGINT NOT NULL,
    balance_milli BIGINT NOT NULL,
    order_id BIGINT UNSIGNED NULL,
    note VARCHAR(160) NULL,
    user_id INT UNSIGNED NULL,
    created_at DATETIME NOT NULL,
    PRIMARY KEY (id),
    KEY stock_movements_ingredient_index (ingredient_id, id),
    KEY stock_movements_order_index (order_id),
    CONSTRAINT stock_movements_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
    CONSTRAINT stock_movements_ingredient_fk FOREIGN KEY (ingredient_id) REFERENCES ingredients (id) ON DELETE CASCADE,
    CONSTRAINT stock_movements_order_fk FOREIGN KEY (order_id) REFERENCES orders (id) ON DELETE SET NULL,
    CONSTRAINT stock_movements_user_fk FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
