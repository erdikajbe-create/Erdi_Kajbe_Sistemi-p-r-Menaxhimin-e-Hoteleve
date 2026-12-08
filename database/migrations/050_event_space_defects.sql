CREATE TABLE IF NOT EXISTS event_space_defects (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    space_id INT UNSIGNED NOT NULL,
    event_booking_id BIGINT UNSIGNED NULL,
    category ENUM('audio_visual','electrical','hvac','plumbing','furniture','structural','cleaning_damage','other') NOT NULL DEFAULT 'other',
    description TEXT NOT NULL,
    priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    status ENUM('open','in_progress','resolved','cancelled') NOT NULL DEFAULT 'open',
    reported_by INT UNSIGNED NULL,
    assigned_to INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at DATETIME NULL,
    PRIMARY KEY (id),
    KEY idx_event_space_defect_space_status (space_id, status, priority),
    KEY idx_event_space_defect_status_created (status, created_at),
    KEY idx_event_space_defect_booking (event_booking_id),
    CONSTRAINT fk_event_space_defect_space FOREIGN KEY (space_id) REFERENCES event_spaces(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_space_defect_booking FOREIGN KEY (event_booking_id) REFERENCES event_bookings(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_space_defect_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_space_defect_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_space_defect_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    defect_id BIGINT UNSIGNED NOT NULL,
    changed_by INT UNSIGNED NULL,
    event_type VARCHAR(40) NOT NULL DEFAULT 'status_changed',
    previous_status ENUM('open','in_progress','resolved','cancelled') NULL,
    new_status ENUM('open','in_progress','resolved','cancelled') NULL,
    details JSON NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_event_space_defect_history (defect_id, changed_at),
    CONSTRAINT fk_event_space_defect_history_issue FOREIGN KEY (defect_id) REFERENCES event_space_defects(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_space_defect_history_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
