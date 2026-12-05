ALTER TABLE parking_spaces
    ADD COLUMN zone VARCHAR(80) NOT NULL DEFAULT 'Main',
    ADD COLUMN floor_label VARCHAR(40) NULL,
    ADD COLUMN sector VARCHAR(40) NULL,
    ADD COLUMN space_type ENUM('standard','family','electric','accessible','vip') NOT NULL DEFAULT 'standard',
    ADD COLUMN space_status ENUM('free','reserved','occupied','out_of_service') NOT NULL DEFAULT 'free',
    ADD COLUMN reserved_for ENUM('guest','staff','special') NOT NULL DEFAULT 'guest',
    ADD COLUMN capacity TINYINT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN max_length_cm SMALLINT UNSIGNED NULL,
    ADD COLUMN max_width_cm SMALLINT UNSIGNED NULL,
    ADD COLUMN max_height_cm SMALLINT UNSIGNED NULL,
    ADD COLUMN maintenance_reason VARCHAR(500) NULL,
    ADD COLUMN maintenance_until DATETIME NULL,
    ADD COLUMN charger_connector VARCHAR(40) NULL,
    ADD COLUMN charger_power_kw DECIMAL(6,2) NULL,
    ADD COLUMN charger_status ENUM('not_applicable','available','in_use','out_of_service') NOT NULL DEFAULT 'not_applicable',
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD KEY idx_parking_space_status (space_status,zone,sector);

ALTER TABLE parking_requests
    ADD COLUMN plate_country CHAR(2) NULL,
    ADD COLUMN requested_space_type ENUM('standard','family','electric','accessible','vip') NOT NULL DEFAULT 'standard',
    ADD COLUMN vehicle_color VARCHAR(40) NULL,
    ADD COLUMN expected_entry_at DATETIME NULL,
    ADD COLUMN expected_exit_at DATETIME NULL,
    ADD COLUMN actual_entry_at DATETIME NULL,
    ADD COLUMN actual_exit_at DATETIME NULL,
    ADD COLUMN operational_notes VARCHAR(1000) NULL,
    ADD COLUMN fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN fee_unit ENUM('free','night','day','hour','flat') NOT NULL DEFAULT 'free',
    ADD COLUMN fee_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN approved_by INT UNSIGNED NULL,
    ADD COLUMN walk_in TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD KEY idx_parking_actual_presence (actual_entry_at,actual_exit_at,status),
    ADD CONSTRAINT fk_parking_request_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE reservation_service
    ADD COLUMN parking_request_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY uq_reservation_service_parking_request (parking_request_id),
    ADD CONSTRAINT fk_reservation_service_parking_request FOREIGN KEY (parking_request_id) REFERENCES parking_requests(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS parking_rate_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    rate_unit ENUM('free','night','day','hour','flat') NOT NULL DEFAULT 'free',
    standard_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    family_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    electric_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    accessible_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    vip_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    updated_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_parking_rates_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_space_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    parking_request_id BIGINT UNSIGNED NULL,
    parking_space_id INT UNSIGNED NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    details JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_parking_history_request (parking_request_id,created_at),
    CONSTRAINT fk_parking_history_request FOREIGN KEY (parking_request_id) REFERENCES parking_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_history_space FOREIGN KEY (parking_space_id) REFERENCES parking_spaces(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_waitlist (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT UNSIGNED NOT NULL,
    requested_start DATETIME NOT NULL,
    requested_end DATETIME NOT NULL,
    space_type ENUM('standard','family','electric','accessible','vip') NOT NULL DEFAULT 'standard',
    status ENUM('waiting','offered','accepted','cancelled','expired') NOT NULL DEFAULT 'waiting',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_parking_waitlist_period (status,requested_start,requested_end),
    CONSTRAINT fk_parking_waitlist_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    CONSTRAINT chk_parking_waitlist_dates CHECK (requested_end > requested_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_incidents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    parking_space_id INT UNSIGNED NULL,
    parking_request_id BIGINT UNSIGNED NULL,
    reported_by INT UNSIGNED NULL,
    assigned_to INT UNSIGNED NULL,
    incident_type ENUM('damage','accident','obstruction','lost_item','other') NOT NULL,
    description VARCHAR(3000) NOT NULL,
    status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
    image_path VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_parking_incident_status (status,created_at),
    CONSTRAINT fk_parking_incident_space FOREIGN KEY (parking_space_id) REFERENCES parking_spaces(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_incident_request FOREIGN KEY (parking_request_id) REFERENCES parking_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_incident_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_incident_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
