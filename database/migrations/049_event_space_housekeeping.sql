CREATE TABLE IF NOT EXISTS event_space_housekeeping (
    space_id INT UNSIGNED NOT NULL,
    status ENUM('needs_cleaning','in_cleaning','ready') NOT NULL DEFAULT 'ready',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    updated_by INT UNSIGNED NULL,
    PRIMARY KEY (space_id),
    KEY idx_event_space_housekeeping_status (status, updated_at),
    CONSTRAINT fk_event_space_housekeeping_space FOREIGN KEY (space_id) REFERENCES event_spaces(id) ON DELETE CASCADE,
    CONSTRAINT fk_event_space_housekeeping_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_space_housekeeping_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    space_id INT UNSIGNED NULL,
    space_name VARCHAR(120) NOT NULL,
    previous_status ENUM('needs_cleaning','in_cleaning','ready') NOT NULL,
    new_status ENUM('needs_cleaning','in_cleaning','ready') NOT NULL,
    changed_by INT UNSIGNED NULL,
    reason VARCHAR(180) NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_event_space_housekeeping_history (space_id, changed_at),
    CONSTRAINT fk_event_space_housekeeping_history_space FOREIGN KEY (space_id) REFERENCES event_spaces(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_space_housekeeping_history_user FOREIGN KEY (changed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

INSERT IGNORE INTO event_space_housekeeping (space_id, status)
SELECT id, 'ready' FROM event_spaces;
