CREATE TABLE IF NOT EXISTS room_inventory_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id INT UNSIGNED NULL,
    room_number_snapshot VARCHAR(10) NOT NULL,
    item_name VARCHAR(120) NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    item_condition ENUM('good','damaged','missing') NOT NULL DEFAULT 'good',
    checked_by INT UNSIGNED NULL,
    checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_room_inventory_item (room_id, item_name),
    KEY idx_room_inventory_condition (item_condition, checked_at),
    CONSTRAINT fk_room_inventory_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE SET NULL,
    CONSTRAINT fk_room_inventory_checker FOREIGN KEY (checked_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_room_inventory_qty CHECK (quantity >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS room_inventory_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    room_number_snapshot VARCHAR(10) NOT NULL,
    actor_id INT UNSIGNED NULL,
    previous_quantity SMALLINT UNSIGNED NOT NULL,
    new_quantity SMALLINT UNSIGNED NOT NULL,
    previous_condition ENUM('good','damaged','missing') NOT NULL,
    new_condition ENUM('good','damaged','missing') NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_room_inventory_history_item (item_id, changed_at),
    CONSTRAINT fk_room_inventory_history_item FOREIGN KEY (item_id) REFERENCES room_inventory_items (id) ON DELETE RESTRICT,
    CONSTRAINT fk_room_inventory_history_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lost_found_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_type ENUM('lost','found') NOT NULL,
    description TEXT NOT NULL,
    location VARCHAR(150) NOT NULL,
    found_at DATETIME NOT NULL,
    status ENUM('active','claimed','returned','closed') NOT NULL DEFAULT 'active',
    reported_by INT UNSIGNED NULL,
    claimant_name VARCHAR(120) NULL,
    returned_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lost_found_status (status, found_at),
    CONSTRAINT fk_lost_found_reporter FOREIGN KEY (reported_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lost_found_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    previous_status ENUM('active','claimed','returned','closed') NULL,
    new_status ENUM('active','claimed','returned','closed') NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lost_found_history_item (item_id, changed_at),
    CONSTRAINT fk_lost_found_history_item FOREIGN KEY (item_id) REFERENCES lost_found_items (id) ON DELETE CASCADE,
    CONSTRAINT fk_lost_found_history_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;
