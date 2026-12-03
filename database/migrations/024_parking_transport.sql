CREATE TABLE IF NOT EXISTS parking_spaces (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(20) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    notes VARCHAR(250) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parking_space_code (code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parking_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    parking_space_id INT UNSIGNED NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    vehicle_model VARCHAR(80) NULL,
    license_plate VARCHAR(20) NULL,
    status ENUM('requested','confirmed','cancelled') NOT NULL DEFAULT 'requested',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assigned_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parking_request_reservation (reservation_id),
    KEY idx_parking_dates (parking_space_id, starts_at, ends_at, status),
    CONSTRAINT fk_parking_request_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT fk_parking_request_space FOREIGN KEY (parking_space_id) REFERENCES parking_spaces (id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_request_assigner FOREIGN KEY (assigned_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_parking_request_dates CHECK (ends_at > starts_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transport_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    direction ENUM('airport_pickup','airport_dropoff','other') NOT NULL,
    pickup_at DATETIME NOT NULL,
    pickup_location VARCHAR(200) NOT NULL,
    flight_number VARCHAR(30) NULL,
    passengers TINYINT UNSIGNED NOT NULL DEFAULT 1,
    notes VARCHAR(1000) NULL,
    status ENUM('requested','confirmed','in_progress','completed','cancelled') NOT NULL DEFAULT 'requested',
    vehicle VARCHAR(80) NULL,
    driver_name VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_transport_pickup (pickup_at, status),
    CONSTRAINT fk_transport_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT chk_transport_passengers CHECK (passengers >= 1)
) ENGINE=InnoDB;
