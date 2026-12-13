-- What a modifier option adds to (extra cheese +20 g) or takes from (no onions -15 g)
-- one portion. A line's use of an ingredient never goes below zero.
CREATE TABLE modifier_recipe_lines (
    modifier_id INT UNSIGNED NOT NULL,
    ingredient_id INT UNSIGNED NOT NULL,
    restaurant_id INT UNSIGNED NOT NULL,
    qty_milli BIGINT NOT NULL,
    PRIMARY KEY (modifier_id, ingredient_id),
    KEY modifier_recipe_lines_ingredient_index (ingredient_id),
    CONSTRAINT modifier_recipe_lines_modifier_fk FOREIGN KEY (modifier_id) REFERENCES modifiers (id) ON DELETE CASCADE,
    CONSTRAINT modifier_recipe_lines_ingredient_fk FOREIGN KEY (ingredient_id) REFERENCES ingredients (id) ON DELETE CASCADE,
    CONSTRAINT modifier_recipe_lines_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
