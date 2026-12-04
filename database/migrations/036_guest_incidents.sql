CREATE TABLE IF NOT EXISTS guest_incidents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(20) NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    reservation_id INT UNSIGNED NOT NULL,
    room_id INT UNSIGNED NULL,
    category ENUM('room','cleanliness','noise','staff','safety','billing','service_other') NOT NULL,
    title VARCHAR(160) NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    status ENUM('new','in_review','waiting','resolved','closed') NOT NULL DEFAULT 'new',
    assigned_to INT UNSIGNED NULL,
    response_due_at DATETIME NOT NULL,
    resolved_at DATETIME NULL,
    closed_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_guest_incidents_code (code),
    KEY idx_guest_incidents_guest (user_id, created_at),
    KEY idx_guest_incidents_queue (status, priority, response_due_at),
    KEY idx_guest_incidents_reservation (reservation_id),
    CONSTRAINT fk_guest_incidents_user FOREIGN KEY (user_id) REFERENCES users(id),
    CONSTRAINT fk_guest_incidents_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id),
    CONSTRAINT fk_guest_incidents_room FOREIGN KEY (room_id) REFERENCES rooms(id) ON DELETE SET NULL,
    CONSTRAINT fk_guest_incidents_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS guest_incident_messages (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    incident_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    is_internal TINYINT(1) NOT NULL DEFAULT 0,
    message TEXT NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_guest_incident_messages_incident (incident_id, created_at),
    CONSTRAINT fk_guest_incident_messages_incident FOREIGN KEY (incident_id) REFERENCES guest_incidents(id),
    CONSTRAINT fk_guest_incident_messages_user FOREIGN KEY (user_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS guest_incident_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    incident_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NOT NULL,
    action VARCHAR(40) NOT NULL,
    before_value VARCHAR(255) NULL,
    after_value VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_guest_incident_history_incident (incident_id, created_at),
    CONSTRAINT fk_guest_incident_history_incident FOREIGN KEY (incident_id) REFERENCES guest_incidents(id),
    CONSTRAINT fk_guest_incident_history_actor FOREIGN KEY (actor_id) REFERENCES users(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
