CREATE TABLE IF NOT EXISTS event_spaces (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    image_path VARCHAR(255) NULL,
    location VARCHAR(160) NULL,
    min_capacity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    max_capacity SMALLINT UNSIGNED NOT NULL,
    hourly_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
    half_day_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
    full_day_rate DECIMAL(10,2) NOT NULL DEFAULT 0,
    weekend_multiplier DECIMAL(5,2) NOT NULL DEFAULT 1.00,
    setup_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    cleanup_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('active','inactive','maintenance') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_spaces_code (code),
    KEY idx_event_spaces_status_capacity (status,max_capacity),
    CONSTRAINT fk_event_spaces_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_spaces_capacity CHECK (min_capacity > 0 AND max_capacity >= min_capacity),
    CONSTRAINT chk_event_spaces_rates CHECK (hourly_rate >= 0 AND half_day_rate >= 0 AND full_day_rate >= 0),
    CONSTRAINT chk_event_spaces_weekend CHECK (weekend_multiplier >= 1 AND weekend_multiplier <= 5)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_space_layouts (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    space_id INT UNSIGNED NOT NULL,
    name VARCHAR(80) NOT NULL,
    layout_type ENUM('theatre','classroom','round_tables','u_shape','banquet','custom') NOT NULL DEFAULT 'custom',
    capacity SMALLINT UNSIGNED NOT NULL,
    instructions VARCHAR(1000) NULL,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    PRIMARY KEY (id), UNIQUE KEY uq_event_space_layout (space_id,name),
    CONSTRAINT fk_event_layout_space FOREIGN KEY (space_id) REFERENCES event_spaces(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_resources (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(40) NOT NULL,
    name VARCHAR(120) NOT NULL,
    category ENUM('audio_visual','furniture','catering','accessibility','other') NOT NULL DEFAULT 'other',
    total_quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
    location VARCHAR(160) NULL,
    condition_status ENUM('good','worn','damaged','lost') NOT NULL DEFAULT 'good',
    status ENUM('active','maintenance','inactive') NOT NULL DEFAULT 'active',
    notes VARCHAR(1000) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_resources_code (code),
    CONSTRAINT chk_event_resources_qty CHECK (total_quantity >= 0),
    CONSTRAINT chk_event_resources_cost CHECK (unit_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_catering_packages (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    description TEXT NULL,
    price_per_person DECIMAL(10,2) NOT NULL,
    internal_cost_per_person DECIMAL(10,2) NOT NULL DEFAULT 0,
    min_people SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    lead_hours SMALLINT UNSIGNED NOT NULL DEFAULT 24,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_catering_name (name),
    CONSTRAINT chk_event_catering_prices CHECK (price_per_person >= 0 AND internal_cost_per_person >= 0),
    CONSTRAINT chk_event_catering_people CHECK (min_people > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_vendors (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(150) NOT NULL,
    contact_name VARCHAR(120) NULL,
    email VARCHAR(254) NULL,
    phone VARCHAR(40) NULL,
    service_type VARCHAR(100) NOT NULL,
    payment_terms VARCHAR(500) NULL,
    lead_days SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    active TINYINT(1) NOT NULL DEFAULT 1,
    notes TEXT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_vendors_active (active,name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_bookings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(24) NOT NULL,
    space_id INT UNSIGNED NOT NULL,
    reservation_id INT UNSIGNED NULL,
    guest_id INT UNSIGNED NULL,
    title VARCHAR(180) NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    organization VARCHAR(160) NULL,
    organizer_name VARCHAR(120) NOT NULL,
    organizer_email VARCHAR(254) NULL,
    organizer_phone VARCHAR(40) NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    timezone VARCHAR(64) NOT NULL DEFAULT 'Europe/Belgrade',
    attendees SMALLINT UNSIGNED NOT NULL,
    layout_id INT UNSIGNED NULL,
    layout_snapshot VARCHAR(80) NULL,
    access_requirements VARCHAR(1500) NULL,
    dietary_notes VARCHAR(1500) NULL,
    setup_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    cleanup_minutes SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    price_mode ENUM('hourly','half_day','full_day') NOT NULL DEFAULT 'hourly',
    space_rate_snapshot DECIMAL(10,2) NOT NULL DEFAULT 0,
    weekend_multiplier_snapshot DECIMAL(5,2) NOT NULL DEFAULT 1,
    subtotal DECIMAL(10,2) NOT NULL DEFAULT 0,
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    tax_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    total_amount DECIMAL(10,2) NOT NULL DEFAULT 0,
    quote_expires_at DATETIME NULL,
    status ENUM('inquiry','offered','pending','confirmed','in_progress','completed','cancelled') NOT NULL DEFAULT 'inquiry',
    cancellation_reason VARCHAR(500) NULL,
    post_event_condition VARCHAR(2000) NULL,
    post_event_damage_notes VARCHAR(2000) NULL,
    post_event_lost_items VARCHAR(1500) NULL,
    post_event_completed_by INT UNSIGNED NULL,
    post_event_completed_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_bookings_code (code),
    KEY idx_event_bookings_space_dates (space_id,starts_at,ends_at,status),
    KEY idx_event_bookings_status_dates (status,starts_at),
    KEY idx_event_bookings_reservation (reservation_id),
    CONSTRAINT fk_event_booking_space FOREIGN KEY (space_id) REFERENCES event_spaces(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_booking_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_booking_guest FOREIGN KEY (guest_id) REFERENCES guests(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_booking_layout FOREIGN KEY (layout_id) REFERENCES event_space_layouts(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_booking_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_booking_post_event_user FOREIGN KEY (post_event_completed_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_booking_dates CHECK (ends_at > starts_at),
    CONSTRAINT chk_event_booking_attendees CHECK (attendees > 0),
    CONSTRAINT chk_event_booking_money CHECK (subtotal >= 0 AND tax_percent >= 0 AND tax_amount >= 0 AND total_amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_space_blocks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    space_id INT UNSIGNED NOT NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    reason VARCHAR(500) NOT NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_space_blocks_dates (space_id,starts_at,ends_at),
    CONSTRAINT fk_event_block_space FOREIGN KEY (space_id) REFERENCES event_spaces(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_block_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_block_dates CHECK (ends_at > starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_booking_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    item_type ENUM('service','catering','damage','other') NOT NULL DEFAULT 'service',
    name_snapshot VARCHAR(160) NOT NULL,
    quantity DECIMAL(10,2) NOT NULL DEFAULT 1,
    unit_price DECIMAL(10,2) NOT NULL,
    unit_cost DECIMAL(10,2) NOT NULL DEFAULT 0,
    approved TINYINT(1) NOT NULL DEFAULT 1,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_booking_items_booking (booking_id),
    CONSTRAINT fk_event_item_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT chk_event_item_values CHECK (quantity > 0 AND unit_price >= 0 AND unit_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_booking_resources (
    booking_id BIGINT UNSIGNED NOT NULL,
    resource_id INT UNSIGNED NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL,
    unit_cost_snapshot DECIMAL(10,2) NOT NULL DEFAULT 0,
    PRIMARY KEY (booking_id,resource_id),
    CONSTRAINT fk_event_booking_resource_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_booking_resource_asset FOREIGN KEY (resource_id) REFERENCES event_resources(id) ON DELETE RESTRICT,
    CONSTRAINT chk_event_booking_resource_qty CHECK (quantity > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_booking_catering (
    booking_id BIGINT UNSIGNED NOT NULL,
    package_id INT UNSIGNED NULL,
    name_snapshot VARCHAR(120) NOT NULL,
    people SMALLINT UNSIGNED NOT NULL,
    unit_price_snapshot DECIMAL(10,2) NOT NULL,
    unit_cost_snapshot DECIMAL(10,2) NOT NULL DEFAULT 0,
    order_deadline DATETIME NULL,
    dietary_notes VARCHAR(1500) NULL,
    PRIMARY KEY (booking_id),
    CONSTRAINT fk_event_booking_catering_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_booking_catering_package FOREIGN KEY (package_id) REFERENCES event_catering_packages(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_booking_catering_people CHECK (people > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_staff_assignments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    user_id INT UNSIGNED NOT NULL,
    assignment_type ENUM('setup','service','kitchen','cleaning','technical','security','other') NOT NULL DEFAULT 'other',
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    notes VARCHAR(1000) NULL,
    created_by INT UNSIGNED NULL,
    PRIMARY KEY (id), KEY idx_event_staff_shift (user_id,starts_at,ends_at),
    CONSTRAINT fk_event_staff_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_staff_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_staff_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_staff_dates CHECK (ends_at > starts_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_tasks (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    title VARCHAR(160) NOT NULL,
    details VARCHAR(1500) NULL,
    assigned_to INT UNSIGNED NULL,
    due_at DATETIME NULL,
    status ENUM('open','in_progress','done','cancelled') NOT NULL DEFAULT 'open',
    completed_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_tasks_status_due (status,due_at),
    CONSTRAINT fk_event_task_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_task_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_task_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_vendors_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    vendor_id INT UNSIGNED NOT NULL,
    description VARCHAR(1000) NOT NULL,
    due_at DATETIME NULL,
    cost DECIMAL(10,2) NOT NULL DEFAULT 0,
    status ENUM('requested','confirmed','ordered','delivered','cancelled') NOT NULL DEFAULT 'requested',
    responsible_user_id INT UNSIGNED NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_vendor_orders_status_due (status,due_at),
    CONSTRAINT fk_event_order_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_order_vendor FOREIGN KEY (vendor_id) REFERENCES event_vendors(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_order_responsible FOREIGN KEY (responsible_user_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_order_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_order_cost CHECK (cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_costs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    vendor_id INT UNSIGNED NULL,
    category ENUM('food','staff','equipment','vendor','damage','other') NOT NULL DEFAULT 'other',
    description VARCHAR(500) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    is_billable TINYINT(1) NOT NULL DEFAULT 0,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_costs_booking (booking_id),
    CONSTRAINT fk_event_cost_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_cost_vendor FOREIGN KEY (vendor_id) REFERENCES event_vendors(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_cost_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_cost_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_cost_amount CHECK (amount >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_booking_payments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    method ENUM('cash','card','bank_transfer') NOT NULL,
    reference VARCHAR(100) NULL,
    received_by INT UNSIGNED NULL,
    paid_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_booking_payments (booking_id,paid_at),
    CONSTRAINT fk_event_payment_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_payment_user FOREIGN KEY (received_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_payment_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_booking_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(60) NOT NULL,
    before_data JSON NULL,
    after_data JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_booking_history (booking_id,created_at),
    CONSTRAINT fk_event_history_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
