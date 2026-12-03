-- Operational room readiness, housekeeping history, and maintenance tickets.
CREATE TABLE IF NOT EXISTS room_housekeeping (
    room_id INT UNSIGNED NOT NULL,
    status ENUM('needs_cleaning','in_cleaning','ready') NOT NULL DEFAULT 'ready',
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (room_id),
    CONSTRAINT fk_room_housekeeping_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE CASCADE
) ENGINE=InnoDB;

INSERT IGNORE INTO room_housekeeping (room_id, status)
SELECT id, IF(status = 'cleaning', 'needs_cleaning', 'ready')
FROM rooms;

CREATE TABLE housekeeping_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id INT UNSIGNED NULL,
    room_number VARCHAR(10) NOT NULL,
    previous_status ENUM('needs_cleaning','in_cleaning','ready') NOT NULL,
    new_status ENUM('needs_cleaning','in_cleaning','ready') NOT NULL,
    changed_by INT UNSIGNED NULL,
    reason VARCHAR(120) NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_housekeeping_room_time (room_id, changed_at),
    CONSTRAINT fk_housekeeping_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE SET NULL,
    CONSTRAINT fk_housekeeping_user FOREIGN KEY (changed_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE maintenance_issues (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id INT UNSIGNED NOT NULL,
    description TEXT NOT NULL,
    priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    status ENUM('open','in_progress','resolved','cancelled') NOT NULL DEFAULT 'open',
    reported_by INT UNSIGNED NULL,
    assigned_to INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY idx_maintenance_room_status (room_id, status),
    KEY idx_maintenance_status_priority (status, priority, created_at),
    CONSTRAINT fk_maintenance_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE RESTRICT,
    CONSTRAINT fk_maintenance_reporter FOREIGN KEY (reported_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_maintenance_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE maintenance_issue_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    issue_id BIGINT UNSIGNED NOT NULL,
    changed_by INT UNSIGNED NULL,
    previous_status ENUM('open','in_progress','resolved','cancelled') NOT NULL,
    new_status ENUM('open','in_progress','resolved','cancelled') NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_maintenance_history_issue_time (issue_id, changed_at),
    CONSTRAINT fk_maintenance_history_issue FOREIGN KEY (issue_id)
        REFERENCES maintenance_issues (id) ON DELETE CASCADE,
    CONSTRAINT fk_maintenance_history_user FOREIGN KEY (changed_by)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;
