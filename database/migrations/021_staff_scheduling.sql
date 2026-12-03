CREATE TABLE IF NOT EXISTS staff_shifts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    notes VARCHAR(500) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_staff_shifts_user_time (user_id, starts_at, ends_at),
    CONSTRAINT fk_staff_shift_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_staff_shift_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_staff_shift_dates CHECK (ends_at > starts_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_tasks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id INT UNSIGNED NULL,
    task_type ENUM('housekeeping','maintenance','custom') NOT NULL DEFAULT 'custom',
    title VARCHAR(120) NOT NULL,
    details TEXT NULL,
    priority ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'normal',
    status ENUM('open','in_progress','done','cancelled') NOT NULL DEFAULT 'open',
    due_at DATETIME NULL,
    assigned_to INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY idx_staff_tasks_assignee_status (assigned_to, status, due_at),
    KEY idx_staff_tasks_room_status (room_id, status),
    CONSTRAINT fk_staff_task_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_task_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_task_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS staff_task_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    task_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    previous_status ENUM('open','in_progress','done','cancelled') NULL,
    new_status ENUM('open','in_progress','done','cancelled') NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_staff_task_history_task_time (task_id, changed_at),
    CONSTRAINT fk_staff_task_history_task FOREIGN KEY (task_id) REFERENCES staff_tasks (id) ON DELETE CASCADE,
    CONSTRAINT fk_staff_task_history_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;
