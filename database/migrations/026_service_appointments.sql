CREATE TABLE IF NOT EXISTS service_appointment_slots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    service_id INT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    capacity SMALLINT UNSIGNED NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_appointment_slots_service_time (service_id, starts_at, active),
    CONSTRAINT fk_appointment_slot_service FOREIGN KEY (service_id) REFERENCES services (id) ON DELETE CASCADE,
    CONSTRAINT fk_appointment_slot_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_appointment_slot_dates CHECK (ends_at > starts_at),
    CONSTRAINT chk_appointment_slot_capacity CHECK (capacity > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS service_appointments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    slot_id BIGINT UNSIGNED NOT NULL,
    reservation_id INT UNSIGNED NOT NULL,
    people SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    notes VARCHAR(500) NULL,
    status ENUM('requested','confirmed','cancelled','completed') NOT NULL DEFAULT 'requested',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_service_appointments_slot_status (slot_id, status),
    KEY idx_service_appointments_reservation (reservation_id, status),
    CONSTRAINT fk_service_appointment_slot FOREIGN KEY (slot_id) REFERENCES service_appointment_slots (id) ON DELETE RESTRICT,
    CONSTRAINT fk_service_appointment_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT chk_service_appointment_people CHECK (people > 0)
) ENGINE=InnoDB;
