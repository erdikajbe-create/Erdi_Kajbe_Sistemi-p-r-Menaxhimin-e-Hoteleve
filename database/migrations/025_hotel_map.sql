CREATE TABLE IF NOT EXISTS hotel_map_locations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(100) NOT NULL,
    description VARCHAR(300) NOT NULL,
    floor_label VARCHAR(30) NOT NULL DEFAULT 'Përdhesë',
    x_percent DECIMAL(5,2) NOT NULL,
    y_percent DECIMAL(5,2) NOT NULL,
    icon VARCHAR(30) NOT NULL DEFAULT 'location',
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hotel_map_floor (floor_label, is_public, sort_order),
    CONSTRAINT fk_hotel_map_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_hotel_map_x CHECK (x_percent BETWEEN 0 AND 100),
    CONSTRAINT chk_hotel_map_y CHECK (y_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB;
