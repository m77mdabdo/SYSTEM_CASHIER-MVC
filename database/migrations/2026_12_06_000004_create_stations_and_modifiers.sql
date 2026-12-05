-- Kitchen stations (grill, cold, drinks): each category prints/shows on one station.
CREATE TABLE kitchen_stations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY kitchen_stations_restaurant_name_unique (restaurant_id, name),
    CONSTRAINT kitchen_stations_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE categories
    ADD COLUMN station_id INT UNSIGNED NULL AFTER restaurant_id,
    ADD CONSTRAINT categories_station_fk FOREIGN KEY (station_id) REFERENCES kitchen_stations (id) ON DELETE SET NULL;

-- Modifier groups ("Size", "Extras", "Without") with how many options must / may be picked.
CREATE TABLE modifier_groups (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    min_select TINYINT UNSIGNED NOT NULL DEFAULT 0,
    max_select TINYINT UNSIGNED NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY modifier_groups_restaurant_name_unique (restaurant_id, name),
    CONSTRAINT modifier_groups_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE modifiers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    restaurant_id INT UNSIGNED NOT NULL,
    modifier_group_id INT UNSIGNED NOT NULL,
    name VARCHAR(60) NOT NULL,
    price_minor INT UNSIGNED NOT NULL DEFAULT 0,
    is_available TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (id),
    UNIQUE KEY modifiers_group_name_unique (modifier_group_id, name),
    KEY modifiers_restaurant_index (restaurant_id),
    CONSTRAINT modifiers_restaurant_fk FOREIGN KEY (restaurant_id) REFERENCES restaurants (id) ON DELETE CASCADE,
    CONSTRAINT modifiers_group_fk FOREIGN KEY (modifier_group_id) REFERENCES modifier_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE menu_item_modifier_groups (
    menu_item_id INT UNSIGNED NOT NULL,
    modifier_group_id INT UNSIGNED NOT NULL,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    PRIMARY KEY (menu_item_id, modifier_group_id),
    KEY menu_item_modifier_groups_group_index (modifier_group_id),
    CONSTRAINT menu_item_modifier_groups_item_fk FOREIGN KEY (menu_item_id) REFERENCES menu_items (id) ON DELETE CASCADE,
    CONSTRAINT menu_item_modifier_groups_group_fk FOREIGN KEY (modifier_group_id) REFERENCES modifier_groups (id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Order lines keep a snapshot of the chosen modifiers (names and prices at sale time)
-- and of the station they go to, so later menu edits never change history.
ALTER TABLE order_items
    ADD COLUMN modifiers JSON NULL AFTER line_total_minor,
    ADD COLUMN station_id INT UNSIGNED NULL AFTER modifiers,
    ADD KEY order_items_station_index (station_id);
