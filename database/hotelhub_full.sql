-- HotelHub: databaza e plote (skema + migrimet 001-030 + te dhena demo).
-- Importoje vetem ne databaze te RE ose BOSH. Ky skedar nuk fshin databaze ekzistuese.
CREATE DATABASE IF NOT EXISTS hotelhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotelhub;
SET NAMES utf8mb4;

-- ===== 001_create_users.sql =====
-- 001 · users
CREATE TABLE IF NOT EXISTS users (
    id            INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name          VARCHAR(100) NOT NULL,
    email         VARCHAR(150) NOT NULL,
    password_hash VARCHAR(255) NOT NULL COMMENT 'password_hash() - asnjëherë fjalëkalim i hapur',
    role          ENUM('admin','receptionist','guest') NOT NULL DEFAULT 'guest',
    phone         VARCHAR(30)  NULL,
    created_at    TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_users_email (email),
    KEY idx_users_role (role),
    CONSTRAINT chk_users_email CHECK (email LIKE '%_@_%.__%')
) ENGINE=InnoDB;


-- ===== 002_create_room_types.sql =====
-- 002 · room_types
CREATE TABLE IF NOT EXISTS room_types (
    
    id          INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name        VARCHAR(80)   NOT NULL,
    description TEXT          NULL,
    base_price  DECIMAL(10,2) NOT NULL COMMENT 'çmimi bazë për natë (€)',
    capacity    TINYINT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_room_types_name (name),
    CONSTRAINT chk_room_types_price    CHECK (base_price > 0),
    CONSTRAINT chk_room_types_capacity CHECK (capacity BETWEEN 1 AND 6)
) ENGINE=InnoDB;


-- ===== 003_create_amenities.sql =====
-- 003 · amenities
CREATE TABLE IF NOT EXISTS amenities (
    id   INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(80)  NOT NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_amenities_name (name)
) ENGINE=InnoDB;


-- ===== 004_create_amenity_room_type.sql =====
-- 004 · amenity_room_type (pivot M:N)
CREATE TABLE IF NOT EXISTS amenity_room_type (
    amenity_id   INT UNSIGNED NOT NULL,
    room_type_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (amenity_id, room_type_id),
    KEY idx_art_room_type (room_type_id),
    CONSTRAINT fk_art_amenity   FOREIGN KEY (amenity_id)
        REFERENCES amenities (id) ON DELETE CASCADE,
    CONSTRAINT fk_art_room_type FOREIGN KEY (room_type_id)
        REFERENCES room_types (id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- ===== 005_create_rooms.sql =====
-- 005 · rooms
CREATE TABLE IF NOT EXISTS rooms (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_type_id INT UNSIGNED NOT NULL,
    number       VARCHAR(10)  NOT NULL,
    floor        TINYINT      NOT NULL,
    status       ENUM('available','occupied','cleaning','maintenance')
                 NOT NULL DEFAULT 'available',
    PRIMARY KEY (id),
    UNIQUE KEY uq_rooms_number (number),
    KEY idx_rooms_type (room_type_id),
    KEY idx_rooms_status (status),
    CONSTRAINT fk_rooms_type FOREIGN KEY (room_type_id)
        REFERENCES room_types (id) ON DELETE RESTRICT          -- RB10
) ENGINE=InnoDB;


-- ===== 006_create_guests.sql =====
-- 006 · guests
CREATE TABLE IF NOT EXISTS guests (
    id              INT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id         INT UNSIGNED NULL COMMENT 'NULL = mysafir pa llogari (regjistruar nga recepsioni)',
    first_name      VARCHAR(80)  NOT NULL,
    last_name       VARCHAR(80)  NOT NULL,
    email           VARCHAR(150) NULL,
    phone           VARCHAR(30)  NULL,
    document_number VARCHAR(50)  NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_guests_user (user_id),
    KEY idx_guests_name (last_name, first_name),
    KEY idx_guests_email (email),
    CONSTRAINT fk_guests_user FOREIGN KEY (user_id)
        REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- ===== 007_create_reservations.sql =====
-- 007 · reservations (qendra e modelit)
CREATE TABLE IF NOT EXISTS reservations (
    id           INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code         CHAR(8)      NOT NULL COMMENT 'kod unik 8 karakterësh',
    guest_id     INT UNSIGNED NOT NULL,
    room_id      INT UNSIGNED NOT NULL,
    created_by   INT UNSIGNED NULL COMMENT 'përdoruesi që e krijoi',
    check_in     DATE         NOT NULL,
    check_out    DATE         NOT NULL,
    adults       TINYINT UNSIGNED NOT NULL DEFAULT 1,
    children     TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status       ENUM('pending','confirmed','checked_in','checked_out','cancelled')
                 NOT NULL DEFAULT 'pending',
    total_amount DECIMAL(10,2) NOT NULL COMMENT 'netë × çmimi bazë në momentin e rezervimit (RB05)',
    notes        TEXT         NULL,
    created_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at   TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reservations_code (code),
    KEY idx_res_availability (room_id, check_in, check_out),    -- KJF07
    KEY idx_res_guest  (guest_id),
    KEY idx_res_status (status, check_in),
    KEY idx_res_check_out (check_out),
    CONSTRAINT fk_res_guest   FOREIGN KEY (guest_id)   REFERENCES guests (id) ON DELETE RESTRICT,
    CONSTRAINT fk_res_room    FOREIGN KEY (room_id)    REFERENCES rooms  (id) ON DELETE RESTRICT,
    CONSTRAINT fk_res_creator FOREIGN KEY (created_by) REFERENCES users  (id) ON DELETE SET NULL,
    CONSTRAINT chk_res_dates  CHECK (check_out > check_in),     -- RB03
    CONSTRAINT chk_res_adults CHECK (adults >= 1),
    CONSTRAINT chk_res_total  CHECK (total_amount >= 0)
) ENGINE=InnoDB;


-- ===== 008_create_services.sql =====
-- 008 · services
CREATE TABLE IF NOT EXISTS services (
    id     INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    name   VARCHAR(80)   NOT NULL,
    price  DECIMAL(10,2) NOT NULL,
    active TINYINT(1)    NOT NULL DEFAULT 1,
    PRIMARY KEY (id),
    UNIQUE KEY uq_services_name (name),
    CONSTRAINT chk_services_price CHECK (price >= 0)
) ENGINE=InnoDB;


-- ===== 009_create_reservation_service.sql =====
-- 009 · reservation_service (pivot M:N me çmim historik - RB09)
CREATE TABLE IF NOT EXISTS reservation_service (
    reservation_id INT UNSIGNED NOT NULL,
    service_id     INT UNSIGNED NOT NULL,
    quantity       SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    unit_price     DECIMAL(10,2) NOT NULL COMMENT 'çmimi në momentin e shtimit',
    added_at       TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reservation_id, service_id),
    KEY idx_rs_service (service_id),
    CONSTRAINT fk_rs_reservation FOREIGN KEY (reservation_id)
        REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT fk_rs_service FOREIGN KEY (service_id)
        REFERENCES services (id) ON DELETE RESTRICT,
    CONSTRAINT chk_rs_quantity CHECK (quantity > 0),
    CONSTRAINT chk_rs_price    CHECK (unit_price >= 0)
) ENGINE=InnoDB;


-- ===== 010_create_payments.sql =====
-- 010 · payments
CREATE TABLE IF NOT EXISTS payments (
    id             INT UNSIGNED  NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED  NOT NULL,
    amount         DECIMAL(10,2) NOT NULL,
    method         ENUM('cash','card','bank_transfer') NOT NULL,
    reference      VARCHAR(100)  NULL,
    received_by    INT UNSIGNED  NULL,
    paid_at        TIMESTAMP     NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pay_reservation (reservation_id),
    KEY idx_pay_paid_at (paid_at),                              -- të ardhurat mujore
    CONSTRAINT fk_pay_reservation FOREIGN KEY (reservation_id)
        REFERENCES reservations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_pay_user FOREIGN KEY (received_by)
        REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_pay_amount CHECK (amount > 0)                -- KF18
) ENGINE=InnoDB;


-- ===== 011_create_login_attempts.sql =====
-- 011 · login_attempts (OPSIONALE - për KJF06: 5 tentativa/minutë për IP)
-- Nëse e mban kufizimin në sesion/cache, mos e ekzekuto këtë skedar.
CREATE TABLE IF NOT EXISTS login_attempts (
    id           BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    ip_address   VARCHAR(45)  NOT NULL,
    email        VARCHAR(150) NULL,
    attempted_at TIMESTAMP    NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_la_ip_time (ip_address, attempted_at)
) ENGINE=InnoDB;
-- Numrimi: SELECT COUNT(*) FROM login_attempts
--          WHERE ip_address = :ip AND attempted_at > NOW() - INTERVAL 1 MINUTE;
-- Pastrimi: DELETE FROM login_attempts WHERE attempted_at < NOW() - INTERVAL 1 DAY;


-- ===== 012_create_triggers.sql =====
-- 012 · Triggers: rrjeti i sigurisë në nivel databaze
-- Rregullat kryesore mbeten në Services (siç thotë dokumenti, seksioni 6);
-- këto parandalojnë gabimet edhe nëse dikush shkruan drejt në databazë.
-- Ekzekutohet me klientin mysql (DELIMITER). Në phpMyAdmin: fusha "Delimiter" = $$

DROP TRIGGER IF EXISTS trg_reservations_bi;
DROP TRIGGER IF EXISTS trg_reservations_bu;

DELIMITER $$

CREATE TRIGGER trg_reservations_bi
BEFORE INSERT ON reservations
FOR EACH ROW
BEGIN
    DECLARE v_capacity TINYINT UNSIGNED;
    DECLARE v_overlaps INT DEFAULT 0;

    -- RB04: kapaciteti
    SELECT rt.capacity INTO v_capacity
    FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id
    WHERE r.id = NEW.room_id;

    IF NEW.adults + NEW.children > v_capacity THEN
        SIGNAL SQLSTATE '45000'
            SET MESSAGE_TEXT = 'Numri i personave kalon kapacitetin e dhomës';
    END IF;

    -- RB01 + RB02: mbivendosja (krahasim strikt; cancelled nuk llogaritet)
    IF NEW.status <> 'cancelled' THEN
        SELECT COUNT(*) INTO v_overlaps
        FROM reservations x
        WHERE x.room_id   = NEW.room_id
          AND x.status   <> 'cancelled'
          AND x.check_in  < NEW.check_out
          AND x.check_out > NEW.check_in;

        IF v_overlaps > 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Dhoma nuk është më e lirë';
        END IF;
    END IF;
END$$

CREATE TRIGGER trg_reservations_bu
BEFORE UPDATE ON reservations
FOR EACH ROW
BEGIN
    DECLARE v_capacity TINYINT UNSIGNED;
    DECLARE v_overlaps INT DEFAULT 0;
    DECLARE v_services DECIMAL(10,2) DEFAULT 0;
    DECLARE v_paid     DECIMAL(10,2) DEFAULT 0;

    -- RB06: kalimet e lejuara të statusit
    IF NEW.status <> OLD.status THEN
        IF NOT (
               (OLD.status = 'pending'     AND NEW.status IN ('confirmed','cancelled'))
            OR (OLD.status = 'confirmed'   AND NEW.status IN ('checked_in','cancelled'))
            OR (OLD.status = 'checked_in'  AND NEW.status = 'checked_out')
        ) THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Kalim i palejuar i statusit të rezervimit';
        END IF;
    END IF;

    -- RB08: check-out vetëm me bilanc 0
    IF NEW.status = 'checked_out' AND OLD.status <> 'checked_out' THEN
        SELECT COALESCE(SUM(quantity * unit_price), 0) INTO v_services
        FROM reservation_service WHERE reservation_id = OLD.id;

        SELECT COALESCE(SUM(amount), 0) INTO v_paid
        FROM payments WHERE reservation_id = OLD.id;

        IF NEW.total_amount + v_services - v_paid <> 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Check-out nuk lejohet: bilanci nuk është 0';
        END IF;
    END IF;

    -- Rikontrollo kapacitetin dhe mbivendosjen kur ndryshon dhoma/datat/personat
    IF NEW.room_id <> OLD.room_id OR NEW.check_in <> OLD.check_in
       OR NEW.check_out <> OLD.check_out
       OR NEW.adults <> OLD.adults OR NEW.children <> OLD.children
       OR (NEW.status <> 'cancelled' AND OLD.status = 'cancelled') THEN

        SELECT rt.capacity INTO v_capacity
        FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id
        WHERE r.id = NEW.room_id;

        IF NEW.adults + NEW.children > v_capacity THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Numri i personave kalon kapacitetin e dhomës';
        END IF;

        IF NEW.status <> 'cancelled' THEN
            SELECT COUNT(*) INTO v_overlaps
            FROM reservations x
            WHERE x.room_id   = NEW.room_id
              AND x.id       <> OLD.id
              AND x.status   <> 'cancelled'
              AND x.check_in  < NEW.check_out
              AND x.check_out > NEW.check_in;

            IF v_overlaps > 0 THEN
                SIGNAL SQLSTATE '45000'
                    SET MESSAGE_TEXT = 'Dhoma nuk është më e lirë';
            END IF;
        END IF;
    END IF;
END$$

DELIMITER ;


-- ===== 013_create_views.sql =====
-- 013 · Views: fatura dhe dashboard (KF19, KF21)

CREATE OR REPLACE VIEW v_invoice AS
SELECT
    r.id                                   AS reservation_id,
    r.code,
    r.guest_id,
    r.status,
    r.total_amount                         AS nights_total,
    COALESCE(s.services_total, 0)          AS services_total,
    COALESCE(p.paid_total, 0)              AS paid_total,
    r.total_amount + COALESCE(s.services_total, 0) - COALESCE(p.paid_total, 0) AS balance
FROM reservations r
LEFT JOIN (SELECT reservation_id, SUM(quantity * unit_price) AS services_total
           FROM reservation_service GROUP BY reservation_id) s ON s.reservation_id = r.id
LEFT JOIN (SELECT reservation_id, SUM(amount) AS paid_total
           FROM payments GROUP BY reservation_id) p ON p.reservation_id = r.id;

CREATE OR REPLACE VIEW v_dashboard AS
SELECT
    (SELECT COUNT(*) FROM reservations
      WHERE status = 'checked_in')                                   AS occupied_rooms,
    (SELECT COUNT(*) FROM rooms)                                     AS total_rooms,
    (SELECT COUNT(*) FROM reservations
      WHERE check_in  = CURDATE() AND status IN ('pending','confirmed')) AS arrivals_today,
    (SELECT COUNT(*) FROM reservations
      WHERE check_out = CURDATE() AND status = 'checked_in')         AS departures_today,
    (SELECT COALESCE(SUM(amount), 0) FROM payments
      WHERE paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
        AND paid_at <  DATE_FORMAT(CURDATE(), '%Y-%m-01') + INTERVAL 1 MONTH) AS month_revenue;


-- ===== 014_reservation_service_line_items.sql =====
-- 014 · reservation_service si rreshta fature (RB09)
-- Me PK (reservation_id, service_id) i njëjti shërbim mund të shtohej vetëm një herë:
-- "2 mëngjese" sot dhe "1 mëngjes" nesër (me çmim të ri) nuk mund të ruheshin si dy rreshta
-- me çmimin e momentit të shtimit. Çdo shtim tani është rresht më vete me id-në e vet.
ALTER TABLE reservation_service
    ADD KEY idx_rs_reservation (reservation_id),
    DROP PRIMARY KEY,
    ADD COLUMN id INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY FIRST,
    ADD COLUMN added_by INT UNSIGNED NULL AFTER unit_price,
    ADD CONSTRAINT fk_rs_user FOREIGN KEY (added_by) REFERENCES users (id) ON DELETE SET NULL;


-- ===== 015_create_reviews.sql =====
CREATE TABLE IF NOT EXISTS reviews (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    comment VARCHAR(1200) NOT NULL,
    approved TINYINT(1) NOT NULL DEFAULT 0,
    moderated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    moderated_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_reviews_reservation (reservation_id),
    KEY idx_reviews_approved (approved, created_at),
    CONSTRAINT fk_reviews_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT fk_reviews_moderator FOREIGN KEY (moderated_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_reviews_rating CHECK (rating BETWEEN 1 AND 5)
) ENGINE=InnoDB;


-- ===== 016_create_stripe_checkouts.sql =====
ALTER TABLE payments MODIFY method ENUM('cash','card','bank_transfer','stripe') NOT NULL;

CREATE TABLE IF NOT EXISTS stripe_checkout_sessions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    session_id VARCHAR(255) NOT NULL,
    checkout_url VARCHAR(2048) NOT NULL,
    payment_intent_id VARCHAR(255) NULL,
    amount DECIMAL(10,2) NOT NULL,
    currency CHAR(3) NOT NULL DEFAULT 'eur',
    status ENUM('pending','paid','expired','failed') NOT NULL DEFAULT 'pending',
    expires_at TIMESTAMP NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    paid_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stripe_session (session_id),
    UNIQUE KEY uq_stripe_reservation (reservation_id),
    CONSTRAINT fk_stripe_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE RESTRICT,
    CONSTRAINT chk_stripe_amount CHECK (amount > 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS stripe_webhook_events (
    event_id VARCHAR(255) NOT NULL,
    event_type VARCHAR(100) NOT NULL,
    received_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (event_id)
) ENGINE=InnoDB;


-- ===== 017_room_operations.sql =====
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


-- ===== 018_roles_audit_log.sql =====
-- Add operational roles and an append-only audit log.
ALTER TABLE users
    MODIFY role ENUM('admin','receptionist','guest','housekeeping','maintenance','finance')
    NOT NULL DEFAULT 'guest';

CREATE TABLE IF NOT EXISTS audit_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(80) NOT NULL,
    entity_type VARCHAR(50) NOT NULL,
    entity_id VARCHAR(64) NOT NULL,
    before_data JSON NULL,
    after_data JSON NULL,
    occurred_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_audit_logs_occurred_at (occurred_at),
    KEY idx_audit_logs_entity (entity_type, entity_id),
    KEY idx_audit_logs_actor (actor_id, occurred_at),
    CONSTRAINT fk_audit_logs_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- ===== 019_booking_extensions.sql =====
ALTER TABLE reservations
    MODIFY status ENUM('pending','confirmed','checked_in','checked_out','cancelled','no_show') NOT NULL DEFAULT 'pending',
    ADD COLUMN subtotal_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER status,
    ADD COLUMN discount_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00 AFTER subtotal_amount,
    ADD COLUMN discount_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00 AFTER discount_percent,
    ADD COLUMN promotion_id INT UNSIGNED NULL AFTER discount_amount,
    ADD COLUMN promotion_name VARCHAR(120) NULL AFTER promotion_id,
    ADD COLUMN cancellation_reason VARCHAR(500) NULL AFTER notes;

UPDATE reservations SET subtotal_amount = total_amount WHERE subtotal_amount = 0.00;

CREATE TABLE IF NOT EXISTS waitlist_entries (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    room_type_id INT UNSIGNED NULL,
    check_in DATE NOT NULL,
    check_out DATE NOT NULL,
    adults TINYINT UNSIGNED NOT NULL DEFAULT 1,
    children TINYINT UNSIGNED NOT NULL DEFAULT 0,
    status ENUM('waiting','offered','booked','expired','cancelled') NOT NULL DEFAULT 'waiting',
    offered_room_type_id INT UNSIGNED NULL,
    offered_at TIMESTAMP NULL,
    expires_at TIMESTAMP NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_waitlist_dates_status (check_in, check_out, status, created_at),
    CONSTRAINT fk_waitlist_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_waitlist_room_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE SET NULL,
    CONSTRAINT fk_waitlist_offered_room_type FOREIGN KEY (offered_room_type_id) REFERENCES room_types (id) ON DELETE SET NULL,
    CONSTRAINT chk_waitlist_dates CHECK (check_out > check_in),
    CONSTRAINT chk_waitlist_people CHECK (adults >= 1)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS promotions (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    discount_type ENUM('percent','fixed') NOT NULL,
    discount_value DECIMAL(10,2) NOT NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    min_nights SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    room_type_id INT UNSIGNED NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_promotions_dates (active, starts_on, ends_on),
    CONSTRAINT fk_promotion_room_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE SET NULL,
    CONSTRAINT fk_promotion_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_promotion_dates CHECK (ends_on >= starts_on),
    CONSTRAINT chk_promotion_value CHECK (discount_value > 0),
    CONSTRAINT chk_promotion_percent CHECK (discount_type <> 'percent' OR discount_value <= 100)
) ENGINE=InnoDB;

ALTER TABLE reservations
    ADD CONSTRAINT fk_reservation_promotion FOREIGN KEY (promotion_id) REFERENCES promotions (id) ON DELETE SET NULL;

DROP TRIGGER IF EXISTS trg_reservations_bu;
DELIMITER $$
CREATE TRIGGER trg_reservations_bu
BEFORE UPDATE ON reservations
FOR EACH ROW
BEGIN
    DECLARE v_capacity TINYINT UNSIGNED;
    DECLARE v_overlaps INT DEFAULT 0;
    DECLARE v_services DECIMAL(10,2) DEFAULT 0;
    DECLARE v_paid DECIMAL(10,2) DEFAULT 0;

    IF NEW.status <> OLD.status AND NOT (
           (OLD.status = 'pending' AND NEW.status IN ('confirmed','cancelled'))
        OR (OLD.status = 'confirmed' AND NEW.status IN ('checked_in','cancelled','no_show'))
        OR (OLD.status = 'checked_in' AND NEW.status = 'checked_out')
    ) THEN
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kalim i palejuar i statusit të rezervimit';
    END IF;

    IF NEW.status = 'checked_out' AND OLD.status <> 'checked_out' THEN
        SELECT COALESCE(SUM(quantity * unit_price), 0) INTO v_services
          FROM reservation_service WHERE reservation_id = OLD.id;
        SELECT COALESCE(SUM(amount), 0) INTO v_paid
          FROM payments WHERE reservation_id = OLD.id;
        IF NEW.total_amount + v_services - v_paid <> 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Check-out nuk lejohet: bilanci nuk është 0';
        END IF;
    END IF;

    IF NEW.room_id <> OLD.room_id OR NEW.check_in <> OLD.check_in OR NEW.check_out <> OLD.check_out
       OR NEW.adults <> OLD.adults OR NEW.children <> OLD.children
       OR (NEW.status <> 'cancelled' AND OLD.status = 'cancelled') THEN
        SELECT rt.capacity INTO v_capacity FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.id = NEW.room_id;
        IF NEW.adults + NEW.children > v_capacity THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Numri i personave kalon kapacitetin e dhomës';
        END IF;
        IF NEW.status NOT IN ('cancelled','no_show') THEN
            SELECT COUNT(*) INTO v_overlaps FROM reservations x
             WHERE x.room_id = NEW.room_id AND x.id <> OLD.id AND x.status NOT IN ('cancelled','no_show')
               AND x.check_in < NEW.check_out AND x.check_out > NEW.check_in;
            IF v_overlaps > 0 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Dhoma nuk është më e lirë';
            END IF;
        END IF;
    END IF;
END$$
DELIMITER ;


-- ===== 020_arrival_reminders.sql =====
CREATE TABLE IF NOT EXISTS arrival_reminders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    status ENUM('pending','sending','sent','failed') NOT NULL DEFAULT 'pending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 0,
    last_error VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_arrival_reminder_reservation (reservation_id),
    KEY idx_arrival_reminder_status (status, created_at),
    CONSTRAINT fk_arrival_reminder_reservation FOREIGN KEY (reservation_id)
        REFERENCES reservations (id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- ===== 021_staff_scheduling.sql =====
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


-- ===== 022_guest_requests.sql =====
CREATE TABLE IF NOT EXISTS guest_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    user_id INT UNSIGNED NOT NULL,
    reservation_id INT UNSIGNED NOT NULL,
    category ENUM('housekeeping','maintenance','food','other') NOT NULL DEFAULT 'other',
    message TEXT NOT NULL,
    status ENUM('open','in_progress','resolved','cancelled') NOT NULL DEFAULT 'open',
    staff_response TEXT NULL,
    assigned_to INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    resolved_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    KEY idx_guest_requests_user (user_id, created_at),
    KEY idx_guest_requests_status (status, created_at),
    CONSTRAINT fk_guest_request_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE,
    CONSTRAINT fk_guest_request_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT fk_guest_request_assignee FOREIGN KEY (assigned_to) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS guest_preferences (
    user_id INT UNSIGNED NOT NULL,
    food_preferences VARCHAR(1000) NULL,
    birthday DATE NULL,
    anniversary DATE NULL,
    celebration_opt_in TINYINT(1) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (user_id),
    CONSTRAINT fk_guest_preferences_user FOREIGN KEY (user_id) REFERENCES users (id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- ===== 023_room_inventory_lost_found.sql =====
CREATE TABLE IF NOT EXISTS room_inventory_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    room_id INT UNSIGNED NULL,
    room_number_snapshot VARCHAR(10) NOT NULL,
    item_name VARCHAR(120) NOT NULL,
    quantity SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    item_condition ENUM('good','damaged','missing') NOT NULL DEFAULT 'good',
    checked_by INT UNSIGNED NULL,
    checked_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_room_inventory_item (room_id, item_name),
    KEY idx_room_inventory_condition (item_condition, checked_at),
    CONSTRAINT fk_room_inventory_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE SET NULL,
    CONSTRAINT fk_room_inventory_checker FOREIGN KEY (checked_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_room_inventory_qty CHECK (quantity >= 0)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS room_inventory_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    room_number_snapshot VARCHAR(10) NOT NULL,
    actor_id INT UNSIGNED NULL,
    previous_quantity SMALLINT UNSIGNED NOT NULL,
    new_quantity SMALLINT UNSIGNED NOT NULL,
    previous_condition ENUM('good','damaged','missing') NOT NULL,
    new_condition ENUM('good','damaged','missing') NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_room_inventory_history_item (item_id, changed_at),
    CONSTRAINT fk_room_inventory_history_item FOREIGN KEY (item_id) REFERENCES room_inventory_items (id) ON DELETE RESTRICT,
    CONSTRAINT fk_room_inventory_history_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lost_found_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_type ENUM('lost','found') NOT NULL,
    description TEXT NOT NULL,
    location VARCHAR(150) NOT NULL,
    found_at DATETIME NOT NULL,
    status ENUM('active','claimed','returned','closed') NOT NULL DEFAULT 'active',
    reported_by INT UNSIGNED NULL,
    claimant_name VARCHAR(120) NULL,
    returned_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lost_found_status (status, found_at),
    CONSTRAINT fk_lost_found_reporter FOREIGN KEY (reported_by) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS lost_found_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    previous_status ENUM('active','claimed','returned','closed') NULL,
    new_status ENUM('active','claimed','returned','closed') NOT NULL,
    changed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_lost_found_history_item (item_id, changed_at),
    CONSTRAINT fk_lost_found_history_item FOREIGN KEY (item_id) REFERENCES lost_found_items (id) ON DELETE CASCADE,
    CONSTRAINT fk_lost_found_history_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- ===== 024_parking_transport.sql =====
CREATE TABLE IF NOT EXISTS parking_spaces (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(20) NOT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    notes VARCHAR(250) NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parking_space_code (code)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS parking_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    parking_space_id INT UNSIGNED NULL,
    starts_at DATETIME NOT NULL,
    ends_at DATETIME NOT NULL,
    vehicle_model VARCHAR(80) NULL,
    license_plate VARCHAR(20) NULL,
    status ENUM('requested','confirmed','cancelled') NOT NULL DEFAULT 'requested',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    assigned_by INT UNSIGNED NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_parking_request_reservation (reservation_id),
    KEY idx_parking_dates (parking_space_id, starts_at, ends_at, status),
    CONSTRAINT fk_parking_request_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT fk_parking_request_space FOREIGN KEY (parking_space_id) REFERENCES parking_spaces (id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_request_assigner FOREIGN KEY (assigned_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_parking_request_dates CHECK (ends_at > starts_at)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS transport_requests (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    direction ENUM('airport_pickup','airport_dropoff','other') NOT NULL,
    pickup_at DATETIME NOT NULL,
    pickup_location VARCHAR(200) NOT NULL,
    flight_number VARCHAR(30) NULL,
    passengers TINYINT UNSIGNED NOT NULL DEFAULT 1,
    notes VARCHAR(1000) NULL,
    status ENUM('requested','confirmed','in_progress','completed','cancelled') NOT NULL DEFAULT 'requested',
    vehicle VARCHAR(80) NULL,
    driver_name VARCHAR(120) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_transport_pickup (pickup_at, status),
    CONSTRAINT fk_transport_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT chk_transport_passengers CHECK (passengers >= 1)
) ENGINE=InnoDB;


-- ===== 025_hotel_map.sql =====
CREATE TABLE IF NOT EXISTS hotel_map_locations (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    title VARCHAR(100) NOT NULL,
    description VARCHAR(300) NOT NULL,
    floor_label VARCHAR(30) NOT NULL DEFAULT 'Përdhesë',
    x_percent DECIMAL(5,2) NOT NULL,
    y_percent DECIMAL(5,2) NOT NULL,
    icon VARCHAR(30) NOT NULL DEFAULT 'location',
    is_public TINYINT(1) NOT NULL DEFAULT 1,
    sort_order SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_hotel_map_floor (floor_label, is_public, sort_order),
    CONSTRAINT fk_hotel_map_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_hotel_map_x CHECK (x_percent BETWEEN 0 AND 100),
    CONSTRAINT chk_hotel_map_y CHECK (y_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB;


-- ===== 026_service_appointments.sql =====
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


-- ===== 027_gift_vouchers.sql =====
ALTER TABLE payments
    MODIFY method ENUM('cash','card','bank_transfer','gift_voucher') NOT NULL;

CREATE TABLE IF NOT EXISTS gift_vouchers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    code CHAR(32) NOT NULL,
    initial_amount DECIMAL(10,2) NOT NULL,
    balance DECIMAL(10,2) NOT NULL,
    expires_on DATE NULL,
    status ENUM('active','exhausted','expired','disabled') NOT NULL DEFAULT 'active',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_gift_voucher_code (code),
    KEY idx_gift_voucher_status_expiry (status, expires_on),
    CONSTRAINT fk_gift_voucher_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_gift_voucher_amount CHECK (initial_amount > 0 AND balance >= 0 AND balance <= initial_amount)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS gift_voucher_redemptions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    voucher_id BIGINT UNSIGNED NOT NULL,
    reservation_id INT UNSIGNED NOT NULL,
    payment_id INT UNSIGNED NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    redeemed_by INT UNSIGNED NULL,
    redeemed_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_gift_voucher_payment (payment_id),
    KEY idx_gift_voucher_redemption (voucher_id, redeemed_at),
    CONSTRAINT fk_gift_redemption_voucher FOREIGN KEY (voucher_id) REFERENCES gift_vouchers (id) ON DELETE RESTRICT,
    CONSTRAINT fk_gift_redemption_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_gift_redemption_payment FOREIGN KEY (payment_id) REFERENCES payments (id) ON DELETE RESTRICT,
    CONSTRAINT fk_gift_redemption_user FOREIGN KEY (redeemed_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_gift_redemption_amount CHECK (amount > 0)
) ENGINE=InnoDB;


-- ===== 028_guest_messaging.sql =====
ALTER TABLE guest_preferences
    ADD COLUMN messaging_consent TINYINT(1) NOT NULL DEFAULT 0 AFTER celebration_opt_in,
    ADD COLUMN messaging_channel ENUM('sms','whatsapp') NULL AFTER messaging_consent;

CREATE TABLE IF NOT EXISTS message_delivery_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    channel ENUM('sms','whatsapp') NOT NULL,
    event VARCHAR(60) NOT NULL,
    status ENUM('sent','failed','skipped') NOT NULL,
    provider_message_id VARCHAR(100) NULL,
    error_message VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_message_delivery_reservation (reservation_id, created_at),
    CONSTRAINT fk_message_delivery_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- ===== 029_post_checkout_surveys.sql =====
CREATE TABLE IF NOT EXISTS reservation_survey_tokens (
    reservation_id INT UNSIGNED NOT NULL,
    token_hash CHAR(64) NOT NULL,
    expires_at DATETIME NOT NULL,
    sent_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (reservation_id),
    UNIQUE KEY uq_survey_token_hash (token_hash),
    CONSTRAINT fk_survey_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE
) ENGINE=InnoDB;


-- ===== 030_maintenance_sla.sql =====
ALTER TABLE maintenance_issues
    ADD COLUMN due_at DATETIME NULL AFTER priority,
    ADD COLUMN blocks_room TINYINT(1) NOT NULL DEFAULT 1 AFTER due_at,
    ADD COLUMN technician_notes TEXT NULL AFTER description,
    ADD KEY idx_maintenance_sla (status, due_at);

UPDATE maintenance_issues
SET due_at = CASE priority
    WHEN 'urgent' THEN DATE_ADD(created_at, INTERVAL 2 HOUR)
    WHEN 'high' THEN DATE_ADD(created_at, INTERVAL 8 HOUR)
    WHEN 'normal' THEN DATE_ADD(created_at, INTERVAL 24 HOUR)
    ELSE DATE_ADD(created_at, INTERVAL 72 HOUR)
END
WHERE due_at IS NULL;

ALTER TABLE maintenance_issue_history
    ADD COLUMN event_type VARCHAR(40) NOT NULL DEFAULT 'status_changed' AFTER new_status,
    ADD COLUMN details JSON NULL AFTER event_type;


-- ===== seed.sql =====
-- Kredencialet lokale: stafi përdor HotelHub2026; mysafiri demo përdor password.
-- Nëse nuk ke zgjedhur databazën: USE hotelhub;

INSERT INTO users (name, email, password_hash, role, phone) VALUES
('HotelHub Admin',  'admin123@hotelhub.test',  '$2y$12$2ggtDcjtnlWSy26pg78itOZ5jnKWRQXFU1XwyFHqCbL3drrqwdCJq', 'admin',        '+38344000001'),
('HotelHub Reception', 'recepsion.123@hotelhub.test', '$2y$12$2ggtDcjtnlWSy26pg78itOZ5jnKWRQXFU1XwyFHqCbL3drrqwdCJq', 'receptionist', '+38344000002'),
('Besa Mysafire',   'besa@example.test',      '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'guest',        '+38344000003');

INSERT INTO room_types (name, description, base_price, capacity) VALUES
('Single',    'Dhomë me një shtrat për një person',          40.00, 1),
('Double',    'Dhomë me shtrat dyshe ose dy shtretër',       65.00, 2),
('Familjare', 'Dhomë e gjerë për familje',                   95.00, 4),
('Suite',     'Suitë luksoze me ballkon dhe zonë ndenjeje', 120.00, 3);

INSERT INTO amenities (name) VALUES ('Wi-Fi'), ('TV'), ('Minibar'), ('Ballkon');

INSERT INTO amenity_room_type (amenity_id, room_type_id) VALUES
(1,1),(1,2),(1,3),(1,4),
(2,1),(2,2),(2,3),(2,4),
(3,2),(3,4),
(4,3),(4,4);

-- 30 dhoma fillestare; numerat pasues mbeten te lire per dhoma te reja ne panel.
INSERT INTO rooms (room_type_id, number, floor, status) VALUES
(1,'101',1,'available'),(1,'102',1,'available'),
(2,'201',2,'available'),(2,'202',2,'available'),(2,'203',2,'available'),
(3,'301',3,'available'),(3,'302',3,'maintenance'),
(4,'401',4,'available'),(4,'402',4,'available'),
(1,'103',1,'available'),(1,'104',1,'available'),(1,'105',1,'available'),
(1,'106',1,'available'),(1,'107',1,'available'),(1,'108',1,'available'),
(2,'204',2,'available'),(2,'205',2,'available'),(2,'206',2,'available'),
(2,'207',2,'available'),(2,'208',2,'available'),
(3,'303',3,'available'),(3,'304',3,'available'),(3,'305',3,'available'),
(3,'306',3,'available'),(3,'307',3,'available'),(3,'308',3,'available'),
(4,'403',4,'available'),(4,'404',4,'available'),(4,'405',4,'available'),(4,'406',4,'available');

INSERT INTO guests (user_id, first_name, last_name, email, phone, document_number) VALUES
(3,    'Besa',  'Mysafire', 'besa@example.test',  '+38344000003', 'ID1234567'),
(NULL, 'Arben', 'Krasniqi', 'arben@example.test', '+38344111222', 'ID7654321');

INSERT INTO services (name, price, active) VALUES
('Mëngjes', 6.00, 1), ('Parking', 5.00, 1), ('Spa', 25.00, 1);

-- 1) pending nga mysafiri online (dhoma 201, 3 netë × 65)
INSERT INTO reservations (code, guest_id, room_id, created_by, check_in, check_out, adults, children, status, subtotal_amount, total_amount)
VALUES ('A1B2C3D4', 1, 3, 3, CURDATE() + INTERVAL 10 DAY, CURDATE() + INTERVAL 13 DAY, 2, 0, 'pending', 195.00, 195.00);

-- 2) confirmed, mbërrin sot (Suite 401, 2 netë × 120)
INSERT INTO reservations (code, guest_id, room_id, created_by, check_in, check_out, adults, children, status, subtotal_amount, total_amount)
VALUES ('E5F6G7H8', 2, 8, 2, CURDATE(), CURDATE() + INTERVAL 2 DAY, 2, 0, 'confirmed', 240.00, 240.00);

-- 3) checked_in me shërbime dhe pagesë të pjesshme (Familjare 301, 3 netë × 95)
INSERT INTO reservations (code, guest_id, room_id, created_by, check_in, check_out, adults, children, status, subtotal_amount, total_amount)
VALUES ('J9K2L3M4', 2, 6, 2, CURDATE() - INTERVAL 1 DAY, CURDATE() + INTERVAL 2 DAY, 2, 2, 'checked_in', 285.00, 285.00);
UPDATE rooms SET status = 'occupied' WHERE id = 6;
INSERT INTO reservation_service (reservation_id, service_id, quantity, unit_price) VALUES (3, 1, 2, 6.00), (3, 2, 1, 5.00);
INSERT INTO payments (reservation_id, amount, method, reference, received_by) VALUES (3, 100.00, 'cash', 'Paradhënie', 2);

-- 4) i përfunduar para 18 ditësh, bilanc 0 (Double 202, 2 netë × 65)
INSERT INTO reservations (code, guest_id, room_id, created_by, check_in, check_out, adults, children, status, subtotal_amount, total_amount)
VALUES ('P5Q6R7S8', 1, 4, 2, CURDATE() - INTERVAL 20 DAY, CURDATE() - INTERVAL 18 DAY, 2, 0, 'checked_out', 130.00, 130.00);
INSERT INTO payments (reservation_id, amount, method, received_by, paid_at) VALUES (4, 130.00, 'card', 2, NOW() - INTERVAL 18 DAY);

-- 5) e anuluar (nuk bllokon datat e rezervimit 1)
INSERT INTO reservations (code, guest_id, room_id, created_by, check_in, check_out, adults, children, status, subtotal_amount, total_amount)
VALUES ('T1U2V3W4', 1, 3, 3, CURDATE() + INTERVAL 10 DAY, CURDATE() + INTERVAL 12 DAY, 2, 0, 'cancelled', 130.00, 130.00);
