CREATE TABLE IF NOT EXISTS utility_meters (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    meter_code VARCHAR(40) NOT NULL,
    name VARCHAR(120) NOT NULL,
    source ENUM('energy','water','gas','heating','other') NOT NULL,
    unit VARCHAR(16) NOT NULL,
    meter_type ENUM('main','submeter','virtual') NOT NULL DEFAULT 'main',
    parent_id BIGINT UNSIGNED NULL,
    building VARCHAR(120) NULL,
    floor_label VARCHAR(40) NULL,
    zone VARCHAR(120) NULL,
    asset_name VARCHAR(120) NULL,
    location VARCHAR(180) NOT NULL,
    active_from DATE NOT NULL,
    initial_reading DECIMAL(16,4) NOT NULL DEFAULT 0,
    multiplier DECIMAL(12,5) NOT NULL DEFAULT 1,
    generation INT UNSIGNED NOT NULL DEFAULT 0,
    zone_status ENUM('open','closed') NOT NULL DEFAULT 'open',
    status ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_utility_meter_code (meter_code),
    KEY idx_utility_meter_filters (source,status,building,zone),
    CONSTRAINT fk_utility_meter_parent FOREIGN KEY (parent_id) REFERENCES utility_meters(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_meter_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_utility_meter_multiplier CHECK (multiplier > 0),
    CONSTRAINT chk_utility_meter_initial CHECK (initial_reading >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_meter_config_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    meter_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    before_data JSON NULL,
    after_data JSON NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_utility_meter_history (meter_id,changed_at),
    CONSTRAINT fk_utility_config_meter FOREIGN KEY (meter_id) REFERENCES utility_meters(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_config_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_readings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    meter_id BIGINT UNSIGNED NOT NULL,
    read_at DATETIME NOT NULL,
    value DECIMAL(16,4) NOT NULL,
    unit VARCHAR(16) NOT NULL,
    generation INT UNSIGNED NOT NULL DEFAULT 0,
    reading_type ENUM('baseline','reading','replacement','correction') NOT NULL DEFAULT 'reading',
    data_source ENUM('manual','csv','smart_meter','correction','replacement') NOT NULL DEFAULT 'manual',
    notes VARCHAR(1000) NULL,
    correction_reason VARCHAR(500) NULL,
    supersedes_id BIGINT UNSIGNED NULL,
    superseded_at DATETIME NULL,
    recorded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_utility_reading_time (meter_id,read_at,generation),
    KEY idx_utility_reading_superseded (meter_id,superseded_at),
    CONSTRAINT fk_utility_reading_meter FOREIGN KEY (meter_id) REFERENCES utility_meters(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_reading_supersedes FOREIGN KEY (supersedes_id) REFERENCES utility_readings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_reading_user FOREIGN KEY (recorded_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_utility_reading_value CHECK (value >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_import_batches (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    batch_code CHAR(32) NOT NULL,
    row_count SMALLINT UNSIGNED NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_utility_import_batch (batch_code),
    CONSTRAINT fk_utility_import_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_tariffs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    source ENUM('energy','water','gas','heating','other') NOT NULL,
    zone VARCHAR(120) NULL,
    valid_from DATE NOT NULL,
    valid_to DATE NULL,
    unit_price DECIMAL(14,6) NOT NULL,
    fixed_fee DECIMAL(12,2) NOT NULL DEFAULT 0,
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    rate_source VARCHAR(180) NOT NULL,
    tiers JSON NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_utility_tariff_lookup (source,zone,valid_from,valid_to),
    CONSTRAINT fk_utility_tariff_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_utility_tariff_dates CHECK (valid_to IS NULL OR valid_to >= valid_from),
    CONSTRAINT chk_utility_tariff_values CHECK (unit_price >= 0 AND fixed_fee >= 0 AND tax_percent >= 0 AND tax_percent <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_calculations (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    meter_id BIGINT UNSIGNED NOT NULL,
    period_from DATE NOT NULL,
    period_to DATE NOT NULL,
    revision SMALLINT UNSIGNED NOT NULL,
    consumption DECIMAL(18,4) NOT NULL,
    unit VARCHAR(16) NOT NULL,
    amount DECIMAL(14,2) NULL,
    currency CHAR(3) NULL,
    tariff_snapshot JSON NULL,
    formula VARCHAR(1000) NOT NULL,
    completeness ENUM('complete','partial','unrated') NOT NULL,
    calculated_by INT UNSIGNED NULL,
    calculated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_utility_calculation_revision (meter_id,period_from,period_to,revision),
    KEY idx_utility_calculation_period (period_from,period_to,meter_id),
    CONSTRAINT fk_utility_calculation_meter FOREIGN KEY (meter_id) REFERENCES utility_meters(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_calculation_user FOREIGN KEY (calculated_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_utility_calculation_dates CHECK (period_to >= period_from),
    CONSTRAINT chk_utility_calculation_values CHECK (consumption >= 0 AND (amount IS NULL OR amount >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_budgets (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    source ENUM('energy','water','gas','heating','other') NOT NULL,
    zone VARCHAR(120) NULL,
    period_month DATE NOT NULL,
    budget_amount DECIMAL(14,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    savings_target_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    baseline_description VARCHAR(500) NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_utility_budget (source,zone,period_month),
    CONSTRAINT fk_utility_budget_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_utility_budget_values CHECK (budget_amount >= 0 AND savings_target_percent >= 0 AND savings_target_percent <= 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_thresholds (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    meter_id BIGINT UNSIGNED NULL,
    source ENUM('energy','water','gas','heating','other') NULL,
    zone VARCHAR(120) NULL,
    max_period_consumption DECIMAL(16,4) NULL,
    max_period_cost DECIMAL(14,2) NULL,
    max_variance_percent DECIMAL(7,2) NULL,
    missing_after_days SMALLINT UNSIGNED NOT NULL DEFAULT 14,
    severity ENUM('low','normal','high','urgent') NOT NULL DEFAULT 'high',
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_utility_threshold_scope (active,meter_id,source,zone),
    CONSTRAINT fk_utility_threshold_meter FOREIGN KEY (meter_id) REFERENCES utility_meters(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_threshold_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_utility_threshold_values CHECK ((max_period_consumption IS NULL OR max_period_consumption >= 0) AND (max_period_cost IS NULL OR max_period_cost >= 0) AND (max_variance_percent IS NULL OR max_variance_percent >= 0))
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_alerts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    dedupe_key CHAR(64) NOT NULL,
    meter_id BIGINT UNSIGNED NULL,
    alert_type ENUM('high_consumption','high_cost','variance','missing_reading','possible_leak','closed_zone_use','data_gap') NOT NULL,
    severity ENUM('low','normal','high','urgent') NOT NULL,
    status ENUM('open','reviewed','closed') NOT NULL DEFAULT 'open',
    location_snapshot VARCHAR(180) NOT NULL,
    current_value DECIMAL(18,4) NULL,
    threshold_value DECIMAL(18,4) NULL,
    unit VARCHAR(24) NULL,
    message VARCHAR(500) NOT NULL,
    assigned_to INT UNSIGNED NULL,
    action_note VARCHAR(1500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    reviewed_by INT UNSIGNED NULL,
    reviewed_at DATETIME NULL,
    closed_by INT UNSIGNED NULL,
    closed_at DATETIME NULL,
    PRIMARY KEY (id), UNIQUE KEY uq_utility_alert_dedupe (dedupe_key),
    KEY idx_utility_alert_status (status,severity,created_at),
    CONSTRAINT fk_utility_alert_meter FOREIGN KEY (meter_id) REFERENCES utility_meters(id) ON DELETE SET NULL,
    CONSTRAINT fk_utility_alert_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_utility_alert_reviewer FOREIGN KEY (reviewed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_utility_alert_closer FOREIGN KEY (closed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_alert_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    alert_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    before_data JSON NULL,
    after_data JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_utility_alert_history (alert_id,created_at),
    CONSTRAINT fk_utility_alert_history_alert FOREIGN KEY (alert_id) REFERENCES utility_alerts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_alert_history_user FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_alert_tasks (
    alert_id BIGINT UNSIGNED NOT NULL,
    staff_task_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (alert_id,staff_task_id),
    CONSTRAINT fk_utility_alert_task_alert FOREIGN KEY (alert_id) REFERENCES utility_alerts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_alert_task_staff FOREIGN KEY (staff_task_id) REFERENCES staff_tasks(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS utility_notification_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    alert_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    channel ENUM('email','in_app') NOT NULL,
    status ENUM('sending','sent','failed') NOT NULL DEFAULT 'sending',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    error_message VARCHAR(500) NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_utility_notification (alert_id,user_id,channel),
    CONSTRAINT fk_utility_notification_alert FOREIGN KEY (alert_id) REFERENCES utility_alerts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_utility_notification_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
