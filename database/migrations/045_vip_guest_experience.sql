ALTER TABLE guests
    ADD COLUMN vip_status TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN vip_reason VARCHAR(250) NULL,
    ADD COLUMN vip_updated_by INT UNSIGNED NULL,
    ADD COLUMN vip_updated_at DATETIME NULL,
    ADD CONSTRAINT fk_guest_vip_updated_by FOREIGN KEY (vip_updated_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE reservations
    ADD COLUMN is_vip TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN vip_reason VARCHAR(250) NULL,
    ADD COLUMN vip_marked_by INT UNSIGNED NULL,
    ADD COLUMN vip_marked_at DATETIME NULL,
    ADD KEY idx_reservation_vip_arrival (is_vip,check_in,status),
    ADD CONSTRAINT fk_reservation_vip_actor FOREIGN KEY (vip_marked_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE guest_preferences
    ADD COLUMN pillow_type VARCHAR(80) NULL,
    ADD COLUMN room_temperature DECIMAL(4,1) NULL,
    ADD COLUMN allergies VARCHAR(1000) NULL,
    ADD COLUMN housekeeping_preference VARCHAR(500) NULL,
    ADD COLUMN service_schedule VARCHAR(250) NULL,
    ADD COLUMN other_preferences VARCHAR(1000) NULL,
    ADD COLUMN share_preferences TINYINT(1) NOT NULL DEFAULT 0;

CREATE TABLE IF NOT EXISTS guest_preparation_tasks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT UNSIGNED NOT NULL,
    preference_key VARCHAR(40) NOT NULL,
    title VARCHAR(160) NOT NULL,
    details VARCHAR(1000) NULL,
    status ENUM('pending','completed','unavailable') NOT NULL DEFAULT 'pending',
    assigned_to INT UNSIGNED NULL,
    due_at DATETIME NULL,
    staff_note VARCHAR(500) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    UNIQUE KEY uq_guest_prep_reservation_preference (reservation_id,preference_key),
    KEY idx_guest_prep_work (status,due_at,assigned_to),
    CONSTRAINT fk_guest_prep_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    CONSTRAINT fk_guest_prep_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_guest_prep_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS guest_preparation_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    task_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    before_data JSON NULL,
    after_data JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_guest_preparation_history (task_id,created_at),
    CONSTRAINT fk_guest_preparation_history_task FOREIGN KEY (task_id) REFERENCES guest_preparation_tasks(id) ON DELETE CASCADE,
    CONSTRAINT fk_guest_preparation_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
