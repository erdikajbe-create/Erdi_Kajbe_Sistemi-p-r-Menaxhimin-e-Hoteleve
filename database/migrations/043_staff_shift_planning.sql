CREATE TABLE IF NOT EXISTS staff_schedules (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    department VARCHAR(80) NOT NULL,
    period_start DATE NOT NULL,
    period_end DATE NOT NULL,
    version_no SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    status ENUM('draft','published','archived') NOT NULL DEFAULT 'draft',
    timezone VARCHAR(80) NOT NULL DEFAULT 'Europe/Belgrade',
    notes VARCHAR(1000) NULL,
    created_by INT UNSIGNED NULL,
    published_by INT UNSIGNED NULL,
    published_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_staff_schedule_version (department,period_start,version_no),
    KEY idx_staff_schedule_period (status,period_start,period_end),
    CONSTRAINT fk_staff_schedule_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_schedule_publisher FOREIGN KEY (published_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_staff_schedule_dates CHECK (period_end >= period_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

ALTER TABLE staff_shifts
    ADD COLUMN schedule_id BIGINT UNSIGNED NULL AFTER user_id,
    ADD COLUMN department VARCHAR(80) NOT NULL DEFAULT 'general' AFTER schedule_id,
    ADD COLUMN role_snapshot VARCHAR(40) NULL AFTER department,
    ADD COLUMN location VARCHAR(120) NULL AFTER role_snapshot,
    ADD COLUMN break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0 AFTER ends_at,
    ADD COLUMN timezone VARCHAR(80) NOT NULL DEFAULT 'Europe/Belgrade' AFTER break_minutes,
    ADD COLUMN shift_status ENUM('scheduled','cancelled') NOT NULL DEFAULT 'scheduled' AFTER timezone,
    ADD KEY idx_staff_shift_schedule (schedule_id,starts_at,ends_at),
    ADD KEY idx_staff_shift_department_time (department,starts_at,ends_at),
    ADD CONSTRAINT fk_staff_shift_schedule FOREIGN KEY (schedule_id) REFERENCES staff_schedules(id) ON DELETE RESTRICT;

CREATE TABLE IF NOT EXISTS staff_schedule_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    schedule_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    before_data JSON NULL,
    after_data JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_staff_schedule_history (schedule_id,created_at),
    CONSTRAINT fk_staff_schedule_history_schedule FOREIGN KEY (schedule_id) REFERENCES staff_schedules(id) ON DELETE RESTRICT,
    CONSTRAINT fk_staff_schedule_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_shift_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_type ENUM('availability','time_off','swap') NOT NULL,
    availability_type ENUM('available','unavailable') NULL,
    requester_id INT UNSIGNED NOT NULL,
    replacement_user_id INT UNSIGNED NULL,
    shift_id BIGINT UNSIGNED NULL,
    requested_start DATETIME NULL,
    requested_end DATETIME NULL,
    reason VARCHAR(1000) NOT NULL,
    status ENUM('pending','replacement_approved','approved','rejected','cancelled') NOT NULL DEFAULT 'pending',
    replacement_decided_by INT UNSIGNED NULL,
    replacement_decided_at DATETIME NULL,
    manager_decided_by INT UNSIGNED NULL,
    manager_decided_at DATETIME NULL,
    manager_note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_staff_shift_request_status (status,created_at), KEY idx_staff_shift_request_user (requester_id,status),
    CONSTRAINT fk_staff_shift_request_user FOREIGN KEY (requester_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_staff_shift_request_replacement FOREIGN KEY (replacement_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_shift_request_shift FOREIGN KEY (shift_id) REFERENCES staff_shifts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_staff_shift_request_replacement_actor FOREIGN KEY (replacement_decided_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_shift_request_manager FOREIGN KEY (manager_decided_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_staff_shift_request_dates CHECK (requested_end IS NULL OR requested_start IS NULL OR requested_end > requested_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_shift_request_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    request_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    before_status VARCHAR(32) NULL,
    after_status VARCHAR(32) NOT NULL,
    note VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_staff_shift_request_history (request_id,created_at),
    CONSTRAINT fk_staff_shift_request_history_request FOREIGN KEY (request_id) REFERENCES staff_shift_requests(id) ON DELETE RESTRICT,
    CONSTRAINT fk_staff_shift_request_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_shift_attendance (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    shift_id BIGINT UNSIGNED NOT NULL,
    clock_in DATETIME NULL,
    clock_out DATETIME NULL,
    break_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    clock_in_source ENUM('manual','device') NOT NULL DEFAULT 'manual',
    clock_out_source ENUM('manual','device') NULL,
    status ENUM('open','complete','review') NOT NULL DEFAULT 'open',
    note VARCHAR(500) NULL,
    recorded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_staff_attendance_shift (shift_id), KEY idx_staff_attendance_times (clock_in,clock_out,status),
    CONSTRAINT fk_staff_attendance_shift FOREIGN KEY (shift_id) REFERENCES staff_shifts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_staff_attendance_recorder FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_staff_attendance_times CHECK (clock_out IS NULL OR clock_in IS NULL OR clock_out >= clock_in)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_schedule_settings (
    id TINYINT UNSIGNED NOT NULL,
    timezone VARCHAR(80) NOT NULL DEFAULT 'Europe/Belgrade',
    max_weekly_hours DECIMAL(5,2) NULL,
    min_rest_hours DECIMAL(5,2) NULL,
    min_days_off_per_week TINYINT UNSIGNED NULL,
    critical_roles JSON NULL,
    updated_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), CONSTRAINT chk_staff_schedule_settings_id CHECK (id=1),
    CONSTRAINT fk_staff_schedule_settings_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_schedule_templates (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    department VARCHAR(80) NOT NULL,
    definition JSON NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_staff_schedule_template (department,active),
    CONSTRAINT fk_staff_schedule_template_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_schedule_template_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_schedule_notifications (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    schedule_id BIGINT UNSIGNED NULL,
    shift_id BIGINT UNSIGNED NULL,
    user_id INT UNSIGNED NOT NULL,
    channel ENUM('in_app','email') NOT NULL,
    status ENUM('pending','sent','failed') NOT NULL DEFAULT 'pending',
    message VARCHAR(500) NOT NULL,
    error_message VARCHAR(500) NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_staff_schedule_notification (schedule_id,user_id,channel), KEY idx_staff_shift_notifications (user_id,status,created_at),
    CONSTRAINT fk_staff_shift_notification_schedule FOREIGN KEY (schedule_id) REFERENCES staff_schedules(id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_shift_notification_shift FOREIGN KEY (shift_id) REFERENCES staff_shifts(id) ON DELETE SET NULL,
    CONSTRAINT fk_staff_shift_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
