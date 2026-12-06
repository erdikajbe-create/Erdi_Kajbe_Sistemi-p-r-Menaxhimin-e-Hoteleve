-- HotelHub: databaza e plote (skema + migrimet 001-047 + te dhena demo).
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


-- ===== 031_email_notification_delivery.sql =====
-- Durable, idempotent delivery records for reservation email events.
CREATE TABLE IF NOT EXISTS email_delivery_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    event VARCHAR(60) NOT NULL,
    recipient_email VARCHAR(254) NULL,
    language ENUM('sq','en') NOT NULL DEFAULT 'sq',
    status ENUM('sending','sent','failed') NOT NULL DEFAULT 'sending',
    attempts TINYINT UNSIGNED NOT NULL DEFAULT 1,
    error_message VARCHAR(500) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    sent_at TIMESTAMP NULL,
    PRIMARY KEY (id),
    UNIQUE KEY uq_email_delivery_reservation_event (reservation_id, event),
    KEY idx_email_delivery_status (status, created_at),
    CONSTRAINT fk_email_delivery_reservation FOREIGN KEY (reservation_id)
        REFERENCES reservations (id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE arrival_reminders
    ADD COLUMN recipient_email VARCHAR(254) NULL AFTER reservation_id,
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP AFTER created_at;

ALTER TABLE guest_preferences
    ADD COLUMN email_language ENUM('sq','en') NOT NULL DEFAULT 'sq' AFTER messaging_channel;


-- ===== 032_reservation_stay_events.sql =====
CREATE TABLE IF NOT EXISTS reservation_stay_events (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    reservation_id INT UNSIGNED NOT NULL,
    room_id INT UNSIGNED NOT NULL,
    actor_id INT UNSIGNED NULL,
    event_type ENUM('check_in','check_out') NOT NULL,
    special_requests TEXT NULL,
    room_condition TEXT NULL,
    invoice_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    paid_total DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    balance_due DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    occurred_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_stay_event_reservation_type (reservation_id, event_type),
    KEY idx_stay_event_reservation (reservation_id, occurred_at),
    KEY idx_stay_event_room (room_id, occurred_at),
    KEY idx_stay_event_actor (actor_id, occurred_at),
    CONSTRAINT fk_stay_event_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE RESTRICT,
    CONSTRAINT fk_stay_event_room FOREIGN KEY (room_id) REFERENCES rooms (id) ON DELETE RESTRICT,
    CONSTRAINT fk_stay_event_actor FOREIGN KEY (actor_id) REFERENCES users (id) ON DELETE SET NULL
) ENGINE=InnoDB;


-- ===== 033_pricing_rules_and_reservation_rates.sql =====
CREATE TABLE IF NOT EXISTS pricing_rules (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    room_type_id INT UNSIGNED NULL,
    starts_on DATE NOT NULL,
    ends_on DATE NOT NULL,
    weekdays_mask TINYINT UNSIGNED NOT NULL DEFAULT 127 COMMENT 'bit 0=Mon ... bit 6=Sun',
    pricing_mode ENUM('fixed','increase_percent','decrease_percent') NOT NULL,
    price_value DECIMAL(10,2) NOT NULL,
    priority SMALLINT UNSIGNED NOT NULL DEFAULT 100,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_pricing_rule_match (active, room_type_id, starts_on, ends_on, priority),
    CONSTRAINT fk_pricing_rule_room_type FOREIGN KEY (room_type_id) REFERENCES room_types (id) ON DELETE RESTRICT,
    CONSTRAINT fk_pricing_rule_creator FOREIGN KEY (created_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT fk_pricing_rule_updater FOREIGN KEY (updated_by) REFERENCES users (id) ON DELETE SET NULL,
    CONSTRAINT chk_pricing_rule_dates CHECK (ends_on >= starts_on),
    CONSTRAINT chk_pricing_rule_weekdays CHECK (weekdays_mask BETWEEN 1 AND 127),
    CONSTRAINT chk_pricing_rule_value CHECK (price_value >= 0),
    CONSTRAINT chk_pricing_rule_percent CHECK (pricing_mode = 'fixed' OR price_value <= 500)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservation_nightly_prices (
    reservation_id INT UNSIGNED NOT NULL,
    stay_date DATE NOT NULL,
    base_rate DECIMAL(10,2) NOT NULL,
    applied_rate DECIMAL(10,2) NOT NULL,
    pricing_rule_id INT UNSIGNED NULL,
    rule_name_snapshot VARCHAR(120) NULL,
    rule_mode_snapshot ENUM('fixed','increase_percent','decrease_percent') NULL,
    rule_value_snapshot DECIMAL(10,2) NULL,
    rule_priority_snapshot SMALLINT UNSIGNED NULL,
    recorded_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (reservation_id, stay_date),
    KEY idx_reservation_nightly_rule (pricing_rule_id),
    CONSTRAINT fk_nightly_price_reservation FOREIGN KEY (reservation_id) REFERENCES reservations (id) ON DELETE CASCADE,
    CONSTRAINT fk_nightly_price_rule FOREIGN KEY (pricing_rule_id) REFERENCES pricing_rules (id) ON DELETE SET NULL,
    CONSTRAINT chk_nightly_rate_nonnegative CHECK (base_rate >= 0 AND applied_rate >= 0)
) ENGINE=InnoDB;


-- ===== 034_room_type_public_content.sql =====
ALTER TABLE room_types
    ADD COLUMN description_en TEXT NULL AFTER description,
    ADD COLUMN image_path VARCHAR(255) NULL AFTER description_en;


-- ===== 035_room_type_english_names.sql =====
ALTER TABLE room_types
    ADD COLUMN name_en VARCHAR(80) NULL AFTER name;

ALTER TABLE amenities
    ADD COLUMN name_en VARCHAR(80) NULL AFTER name;


-- ===== 036_guest_incidents.sql =====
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


-- ===== 037_payment_idempotency.sql =====
ALTER TABLE payments
    ADD COLUMN idempotency_key CHAR(64) NULL AFTER received_by,
    ADD UNIQUE KEY uq_payments_idempotency_key (idempotency_key);


-- ===== 038_room_ready_delivery.sql =====
ALTER TABLE message_delivery_logs
    MODIFY status ENUM('sending','sent','failed','skipped') NOT NULL,
    ADD COLUMN delivery_key CHAR(64) NULL AFTER event,
    ADD COLUMN attempts TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER status,
    ADD UNIQUE KEY uq_message_delivery_key (delivery_key);


-- ===== 039_event_management.sql =====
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

-- ===== 048_seed_event_halls.sql =====
INSERT IGNORE INTO event_spaces (
    code, name, description, image_path, location,
    min_capacity, max_capacity,
    hourly_rate, half_day_rate, full_day_rate, weekend_multiplier,
    setup_minutes, cleanup_minutes, status
) VALUES
    ('MEETING-HALL', 'Meeting Hall', 'Sallë takimesh. Kapacitetin dhe çmimin e konfirmon stafi.', '/images/event-halls/meetinghall.png', 'Hotel Erdi', 1, 2000, 0.00, 0.00, 0.00, 1.00, 0, 0, 'active'),
    ('CONFERENCE-HALL', 'Conference Hall', 'Sallë konferencash. Kapacitetin dhe çmimin e konfirmon stafi.', '/images/event-halls/conferencehall.png', 'Hotel Erdi', 1, 2000, 0.00, 0.00, 0.00, 1.00, 0, 0, 'active'),
    ('DIAMOND-HALL', 'Diamond Hall', 'Sallë eventesh speciale. Kapacitetin dhe çmimin e konfirmon stafi.', '/images/event-halls/diamondhall.png', 'Hotel Erdi', 1, 2000, 0.00, 0.00, 0.00, 1.00, 0, 0, 'active');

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


-- ===== 040_event_offers_contracts_documents.sql =====
CREATE TABLE IF NOT EXISTS event_offer_templates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    terms TEXT NOT NULL,
    payment_terms TEXT NULL,
    cancellation_terms TEXT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_offer_template_name (name),
    CONSTRAINT fk_event_template_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_template_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_offers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    template_id INT UNSIGNED NULL,
    version_no SMALLINT UNSIGNED NOT NULL,
    document_number VARCHAR(40) NOT NULL,
    status ENUM('draft','sent','accepted','rejected','expired') NOT NULL DEFAULT 'draft',
    snapshot JSON NOT NULL,
    terms TEXT NOT NULL,
    payment_terms TEXT NULL,
    cancellation_terms TEXT NULL,
    expires_at DATETIME NOT NULL,
    created_by INT UNSIGNED NULL,
    sent_at DATETIME NULL,
    accepted_at DATETIME NULL,
    accepted_by_user_id INT UNSIGNED NULL,
    accepted_by_name VARCHAR(160) NULL,
    rejected_at DATETIME NULL,
    rejected_by_name VARCHAR(160) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_offer_version (booking_id,version_no), UNIQUE KEY uq_event_offer_number (document_number),
    KEY idx_event_offer_status_expiry (status,expires_at),
    CONSTRAINT fk_event_offer_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_offer_template FOREIGN KEY (template_id) REFERENCES event_offer_templates(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_offer_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_offer_accept_user FOREIGN KEY (accepted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_contract_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    offer_id BIGINT UNSIGNED NOT NULL,
    version_no SMALLINT UNSIGNED NOT NULL,
    document_number VARCHAR(40) NOT NULL,
    snapshot JSON NOT NULL,
    pdf_path VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_contract_version (offer_id,version_no), UNIQUE KEY uq_event_contract_number (document_number),
    CONSTRAINT fk_event_contract_offer FOREIGN KEY (offer_id) REFERENCES event_offers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_contract_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_document_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    offer_id BIGINT UNSIGNED NULL,
    contract_version_id BIGINT UNSIGNED NULL,
    document_type ENUM('offer_pdf','contract_pdf','confirmation_pdf','attachment') NOT NULL,
    original_name VARCHAR(180) NOT NULL,
    stored_name CHAR(64) NOT NULL,
    mime_type VARCHAR(80) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_document_stored_name (stored_name), KEY idx_event_document_booking (booking_id,created_at),
    CONSTRAINT fk_event_document_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_document_offer FOREIGN KEY (offer_id) REFERENCES event_offers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_document_contract FOREIGN KEY (contract_version_id) REFERENCES event_contract_versions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_document_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_offer_email_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    offer_id BIGINT UNSIGNED NOT NULL,
    recipient_email VARCHAR(254) NOT NULL,
    status ENUM('sending','sent','failed') NOT NULL DEFAULT 'sending',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    error_message VARCHAR(500) NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_offer_email_delivery (offer_id),
    CONSTRAINT fk_event_offer_email_offer FOREIGN KEY (offer_id) REFERENCES event_offers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_payment_installments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('due','paid','cancelled') NOT NULL DEFAULT 'due',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_installment_due (booking_id,status,due_date),
    CONSTRAINT fk_event_installment_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_installment_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_installment_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 041_utility_management.sql =====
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


-- ===== 042_stock_procurement.sql =====
CREATE TABLE IF NOT EXISTS stock_categories (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(100) NOT NULL,
    description VARCHAR(500) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_category_name (name),
    CONSTRAINT fk_stock_category_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_warehouses (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    code VARCHAR(30) NOT NULL,
    name VARCHAR(120) NOT NULL,
    building VARCHAR(120) NULL,
    floor_label VARCHAR(40) NULL,
    sector VARCHAR(100) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_warehouse_code (code),
    CONSTRAINT fk_stock_warehouse_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_suppliers (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(160) NOT NULL,
    contact_name VARCHAR(120) NULL,
    email VARCHAR(190) NULL,
    phone VARCHAR(40) NULL,
    payment_terms VARCHAR(300) NULL,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    lead_time_days SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    notes VARCHAR(1500) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_stock_supplier_name (name,active),
    CONSTRAINT fk_stock_supplier_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_items (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    sku VARCHAR(60) NOT NULL,
    barcode VARCHAR(100) NULL,
    name VARCHAR(160) NOT NULL,
    category_id INT UNSIGNED NULL,
    description VARCHAR(1500) NULL,
    unit VARCHAR(24) NOT NULL,
    unit_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    preferred_supplier_id INT UNSIGNED NULL,
    default_warehouse_id INT UNSIGNED NULL,
    minimum_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
    safety_qty DECIMAL(14,3) NOT NULL DEFAULT 0,
    reorder_point DECIMAL(14,3) NOT NULL DEFAULT 0,
    perishable TINYINT(1) NOT NULL DEFAULT 0,
    storage_notes VARCHAR(500) NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_item_sku (sku), UNIQUE KEY uq_stock_item_barcode (barcode),
    KEY idx_stock_item_category (category_id,active),
    CONSTRAINT fk_stock_item_category FOREIGN KEY (category_id) REFERENCES stock_categories(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_item_supplier FOREIGN KEY (preferred_supplier_id) REFERENCES stock_suppliers(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_item_warehouse FOREIGN KEY (default_warehouse_id) REFERENCES stock_warehouses(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_item_user FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_item_values CHECK (unit_cost >= 0 AND tax_percent BETWEEN 0 AND 100 AND minimum_qty >= 0 AND safety_qty >= 0 AND reorder_point >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_balances (
    item_id BIGINT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (item_id,warehouse_id),
    CONSTRAINT fk_stock_balance_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_balance_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_balance_qty CHECK (quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_purchase_orders (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_code VARCHAR(40) NOT NULL,
    supplier_id INT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    status ENUM('draft','pending_approval','approved','sent','partially_received','received','cancelled') NOT NULL DEFAULT 'draft',
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    shipping_cost DECIMAL(14,2) NOT NULL DEFAULT 0,
    expected_delivery DATE NULL,
    department VARCHAR(80) NULL,
    notes VARCHAR(1500) NULL,
    created_by INT UNSIGNED NOT NULL,
    approved_by INT UNSIGNED NULL,
    approved_at DATETIME NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_order_code (order_code), KEY idx_stock_order_status_date (status,expected_delivery),
    CONSTRAINT fk_stock_order_supplier FOREIGN KEY (supplier_id) REFERENCES stock_suppliers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_order_shipping CHECK (shipping_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_purchase_order_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    order_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    item_name_snapshot VARCHAR(160) NOT NULL,
    sku_snapshot VARCHAR(60) NOT NULL,
    unit_snapshot VARCHAR(24) NOT NULL,
    qty_ordered DECIMAL(14,3) NOT NULL,
    qty_received DECIMAL(14,3) NOT NULL DEFAULT 0,
    unit_cost DECIMAL(14,4) NOT NULL,
    tax_percent DECIMAL(5,2) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_stock_order_line (order_id,item_id),
    CONSTRAINT fk_stock_order_line_order FOREIGN KEY (order_id) REFERENCES stock_purchase_orders(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_order_line_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_order_line_values CHECK (qty_ordered > 0 AND qty_received >= 0 AND qty_received <= qty_ordered AND unit_cost >= 0 AND tax_percent BETWEEN 0 AND 100)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_lots (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    lot_code VARCHAR(100) NULL,
    expires_on DATE NULL,
    quantity DECIMAL(14,3) NOT NULL DEFAULT 0,
    received_at DATETIME NOT NULL,
    PRIMARY KEY (id), KEY idx_stock_lot_expiry (item_id,warehouse_id,expires_on),
    CONSTRAINT fk_stock_lot_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_lot_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_lot_qty CHECK (quantity >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_movements (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    warehouse_id INT UNSIGNED NOT NULL,
    lot_id BIGINT UNSIGNED NULL,
    movement_type ENUM('purchase','consumption','transfer_in','transfer_out','return_supplier','return_stock','loss','damage','expiry','adjustment','count') NOT NULL,
    quantity_delta DECIMAL(14,3) NOT NULL,
    unit_cost DECIMAL(14,4) NOT NULL DEFAULT 0,
    currency CHAR(3) NOT NULL DEFAULT 'EUR',
    department VARCHAR(80) NULL,
    reference_type VARCHAR(40) NULL,
    reference_id BIGINT UNSIGNED NULL,
    reason VARCHAR(500) NOT NULL,
    actor_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_stock_movement_history (item_id,warehouse_id,created_at), KEY idx_stock_movement_department (department,created_at),
    CONSTRAINT fk_stock_movement_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_movement_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_movement_lot FOREIGN KEY (lot_id) REFERENCES stock_lots(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_movement_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_movement_nonzero CHECK (quantity_delta <> 0 AND unit_cost >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_transfers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    item_id BIGINT UNSIGNED NOT NULL,
    source_warehouse_id INT UNSIGNED NOT NULL,
    destination_warehouse_id INT UNSIGNED NOT NULL,
    quantity DECIMAL(14,3) NOT NULL,
    reason VARCHAR(500) NOT NULL,
    actor_id INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    CONSTRAINT fk_stock_transfer_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_transfer_source FOREIGN KEY (source_warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_transfer_destination FOREIGN KEY (destination_warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_transfer_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_stock_transfer_values CHECK (quantity > 0 AND source_warehouse_id <> destination_warehouse_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_counts (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    warehouse_id INT UNSIGNED NOT NULL,
    status ENUM('draft','completed','cancelled') NOT NULL DEFAULT 'draft',
    reason VARCHAR(500) NOT NULL,
    created_by INT UNSIGNED NULL,
    completed_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    completed_at DATETIME NULL,
    PRIMARY KEY (id), CONSTRAINT fk_stock_count_warehouse FOREIGN KEY (warehouse_id) REFERENCES stock_warehouses(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_count_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_stock_count_completer FOREIGN KEY (completed_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS stock_count_lines (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    count_id BIGINT UNSIGNED NOT NULL,
    item_id BIGINT UNSIGNED NOT NULL,
    expected_qty DECIMAL(14,3) NOT NULL,
    counted_qty DECIMAL(14,3) NOT NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_stock_count_item (count_id,item_id),
    CONSTRAINT fk_stock_count_line_count FOREIGN KEY (count_id) REFERENCES stock_counts(id) ON DELETE RESTRICT,
    CONSTRAINT fk_stock_count_line_item FOREIGN KEY (item_id) REFERENCES stock_items(id) ON DELETE RESTRICT,
    CONSTRAINT chk_stock_count_line_qty CHECK (expected_qty >= 0 AND counted_qty >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 043_staff_shift_planning.sql =====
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


-- ===== 044_parking_management.sql =====
ALTER TABLE parking_spaces
    ADD COLUMN zone VARCHAR(80) NOT NULL DEFAULT 'Main',
    ADD COLUMN floor_label VARCHAR(40) NULL,
    ADD COLUMN sector VARCHAR(40) NULL,
    ADD COLUMN space_type ENUM('standard','family','electric','accessible','vip') NOT NULL DEFAULT 'standard',
    ADD COLUMN space_status ENUM('free','reserved','occupied','out_of_service') NOT NULL DEFAULT 'free',
    ADD COLUMN reserved_for ENUM('guest','staff','special') NOT NULL DEFAULT 'guest',
    ADD COLUMN capacity TINYINT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN max_length_cm SMALLINT UNSIGNED NULL,
    ADD COLUMN max_width_cm SMALLINT UNSIGNED NULL,
    ADD COLUMN max_height_cm SMALLINT UNSIGNED NULL,
    ADD COLUMN maintenance_reason VARCHAR(500) NULL,
    ADD COLUMN maintenance_until DATETIME NULL,
    ADD COLUMN charger_connector VARCHAR(40) NULL,
    ADD COLUMN charger_power_kw DECIMAL(6,2) NULL,
    ADD COLUMN charger_status ENUM('not_applicable','available','in_use','out_of_service') NOT NULL DEFAULT 'not_applicable',
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD KEY idx_parking_space_status (space_status,zone,sector);

ALTER TABLE parking_requests
    ADD COLUMN plate_country CHAR(2) NULL,
    ADD COLUMN requested_space_type ENUM('standard','family','electric','accessible','vip') NOT NULL DEFAULT 'standard',
    ADD COLUMN vehicle_color VARCHAR(40) NULL,
    ADD COLUMN expected_entry_at DATETIME NULL,
    ADD COLUMN expected_exit_at DATETIME NULL,
    ADD COLUMN actual_entry_at DATETIME NULL,
    ADD COLUMN actual_exit_at DATETIME NULL,
    ADD COLUMN operational_notes VARCHAR(1000) NULL,
    ADD COLUMN fee_amount DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN fee_unit ENUM('free','night','day','hour','flat') NOT NULL DEFAULT 'free',
    ADD COLUMN fee_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    ADD COLUMN approved_by INT UNSIGNED NULL,
    ADD COLUMN walk_in TINYINT(1) NOT NULL DEFAULT 0,
    ADD COLUMN updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    ADD KEY idx_parking_actual_presence (actual_entry_at,actual_exit_at,status),
    ADD CONSTRAINT fk_parking_request_approver FOREIGN KEY (approved_by) REFERENCES users(id) ON DELETE SET NULL;

ALTER TABLE reservation_service
    ADD COLUMN parking_request_id BIGINT UNSIGNED NULL,
    ADD UNIQUE KEY uq_reservation_service_parking_request (parking_request_id),
    ADD CONSTRAINT fk_reservation_service_parking_request FOREIGN KEY (parking_request_id) REFERENCES parking_requests(id) ON DELETE SET NULL;

CREATE TABLE IF NOT EXISTS parking_rate_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY,
    rate_unit ENUM('free','night','day','hour','flat') NOT NULL DEFAULT 'free',
    standard_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    family_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    electric_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    accessible_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    vip_rate DECIMAL(10,2) NOT NULL DEFAULT 0.00,
    updated_by INT UNSIGNED NULL,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_parking_rates_user FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_space_history (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    parking_request_id BIGINT UNSIGNED NULL,
    parking_space_id INT UNSIGNED NULL,
    actor_id INT UNSIGNED NULL,
    action VARCHAR(40) NOT NULL,
    details JSON NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_parking_history_request (parking_request_id,created_at),
    CONSTRAINT fk_parking_history_request FOREIGN KEY (parking_request_id) REFERENCES parking_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_history_space FOREIGN KEY (parking_space_id) REFERENCES parking_spaces(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_history_actor FOREIGN KEY (actor_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_waitlist (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    reservation_id INT UNSIGNED NOT NULL,
    requested_start DATETIME NOT NULL,
    requested_end DATETIME NOT NULL,
    space_type ENUM('standard','family','electric','accessible','vip') NOT NULL DEFAULT 'standard',
    status ENUM('waiting','offered','accepted','cancelled','expired') NOT NULL DEFAULT 'waiting',
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    KEY idx_parking_waitlist_period (status,requested_start,requested_end),
    CONSTRAINT fk_parking_waitlist_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(id) ON DELETE CASCADE,
    CONSTRAINT chk_parking_waitlist_dates CHECK (requested_end > requested_start)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS parking_incidents (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    parking_space_id INT UNSIGNED NULL,
    parking_request_id BIGINT UNSIGNED NULL,
    reported_by INT UNSIGNED NULL,
    assigned_to INT UNSIGNED NULL,
    incident_type ENUM('damage','accident','obstruction','lost_item','other') NOT NULL,
    description VARCHAR(3000) NOT NULL,
    status ENUM('open','in_progress','resolved','closed') NOT NULL DEFAULT 'open',
    image_path VARCHAR(255) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    KEY idx_parking_incident_status (status,created_at),
    CONSTRAINT fk_parking_incident_space FOREIGN KEY (parking_space_id) REFERENCES parking_spaces(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_incident_request FOREIGN KEY (parking_request_id) REFERENCES parking_requests(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_incident_reporter FOREIGN KEY (reported_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_parking_incident_assignee FOREIGN KEY (assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;


-- ===== 045_vip_guest_experience.sql =====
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


-- ===== 046_restore_reservation_update_trigger.sql =====
-- Restore the reservation update guard after the complete SQL snapshot is imported.
-- The guard must allow no-show transitions introduced by migration 019.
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
        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Kalim i palejuar i statusit te rezervimit';
    END IF;

    IF NEW.status = 'checked_out' AND OLD.status <> 'checked_out' THEN
        SELECT COALESCE(SUM(quantity * unit_price), 0) INTO v_services
          FROM reservation_service WHERE reservation_id = OLD.id;
        SELECT COALESCE(SUM(amount), 0) INTO v_paid
          FROM payments WHERE reservation_id = OLD.id;
        IF NEW.total_amount + v_services - v_paid <> 0 THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Check-out nuk lejohet: bilanci nuk eshte 0';
        END IF;
    END IF;

    IF NEW.room_id <> OLD.room_id OR NEW.check_in <> OLD.check_in OR NEW.check_out <> OLD.check_out
       OR NEW.adults <> OLD.adults OR NEW.children <> OLD.children
       OR (NEW.status <> 'cancelled' AND OLD.status = 'cancelled') THEN
        SELECT rt.capacity INTO v_capacity FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id WHERE r.id = NEW.room_id;
        IF NEW.adults + NEW.children > v_capacity THEN
            SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Numri i personave kalon kapacitetin e dhomes';
        END IF;
        IF NEW.status NOT IN ('cancelled','no_show') THEN
            SELECT COUNT(*) INTO v_overlaps FROM reservations x
             WHERE x.room_id = NEW.room_id AND x.id <> OLD.id AND x.status NOT IN ('cancelled','no_show')
               AND x.check_in < NEW.check_out AND x.check_out > NEW.check_in;
            IF v_overlaps > 0 THEN
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'Dhoma nuk eshte me e lire';
            END IF;
        END IF;
    END IF;
END$$
DELIMITER ;

-- ===== 047_seed_housekeeping_state_for_rooms.sql =====
INSERT IGNORE INTO room_housekeeping (room_id, status)
SELECT id, IF(status = 'cleaning', 'needs_cleaning', 'ready')
FROM rooms;

-- ===== seed.sql =====
-- Kredencialet lokale: stafi përdor HotelHub2026; mysafiri demo përdor password.
-- Nëse nuk ke zgjedhur databazën: USE hotelhub;

INSERT INTO users (name, email, password_hash, role, phone) VALUES
('HotelHub Admin',  'admin123@hotelhub.test',  '$2y$12$2ggtDcjtnlWSy26pg78itOZ5jnKWRQXFU1XwyFHqCbL3drrqwdCJq', 'admin',        '+38344000001'),
('HotelHub Reception', 'recepsion.123@hotelhub.test', '$2y$12$2ggtDcjtnlWSy26pg78itOZ5jnKWRQXFU1XwyFHqCbL3drrqwdCJq', 'receptionist', '+38344000002'),
('HotelHub Housekeeping', 'pastrimi@hotelhub.test', '$2y$12$2ggtDcjtnlWSy26pg78itOZ5jnKWRQXFU1XwyFHqCbL3drrqwdCJq', 'housekeeping', '+38344000004'),
('HotelHub Maintenance', 'mirembajtja@hotelhub.test', '$2y$12$2ggtDcjtnlWSy26pg78itOZ5jnKWRQXFU1XwyFHqCbL3drrqwdCJq', 'maintenance', '+38344000005'),
('HotelHub Finance', 'financa@hotelhub.test', '$2y$12$2ggtDcjtnlWSy26pg78itOZ5jnKWRQXFU1XwyFHqCbL3drrqwdCJq', 'finance', '+38344000006'),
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

INSERT IGNORE INTO room_housekeeping (room_id, status)
SELECT id, IF(status = 'cleaning', 'needs_cleaning', 'ready') FROM rooms;

INSERT INTO guests (user_id, first_name, last_name, email, phone, document_number) VALUES
(6,    'Besa',  'Mysafire', 'besa@example.test',  '+38344000003', 'ID1234567'),
(NULL, 'Arben', 'Krasniqi', 'arben@example.test', '+38344111222', 'ID7654321');

INSERT INTO services (name, price, active) VALUES
('Mëngjes', 6.00, 1), ('Parking', 5.00, 1), ('Spa', 25.00, 1);

-- 1) pending nga mysafiri online (dhoma 201, 3 netë × 65)
INSERT INTO reservations (code, guest_id, room_id, created_by, check_in, check_out, adults, children, status, subtotal_amount, total_amount)
VALUES ('A1B2C3D4', 1, 3, 6, CURDATE() + INTERVAL 10 DAY, CURDATE() + INTERVAL 13 DAY, 2, 0, 'pending', 195.00, 195.00);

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
VALUES ('T1U2V3W4', 1, 3, 6, CURDATE() + INTERVAL 10 DAY, CURDATE() + INTERVAL 12 DAY, 2, 0, 'cancelled', 130.00, 130.00);


-- ===== seed_vip_room.sql =====
INSERT INTO room_types(name,name_en,description,description_en,base_price,capacity)
SELECT 'VIP','VIP','Dhomë VIP me shërbime dhe pajisje të personalizuara.','VIP room with tailored amenities and services.',250.00,2
WHERE NOT EXISTS (SELECT 1 FROM room_types WHERE UPPER(name)='VIP');

INSERT INTO amenities(name,name_en)
SELECT 'Shërbim VIP','VIP service' WHERE NOT EXISTS (SELECT 1 FROM amenities WHERE name='Shërbim VIP');
INSERT INTO amenities(name,name_en)
SELECT 'Minibar premium','Premium minibar' WHERE NOT EXISTS (SELECT 1 FROM amenities WHERE name='Minibar premium');
INSERT INTO amenities(name,name_en)
SELECT 'Komoditete luksoze','Luxury amenities' WHERE NOT EXISTS (SELECT 1 FROM amenities WHERE name='Komoditete luksoze');
INSERT INTO amenity_room_type(amenity_id,room_type_id)
SELECT a.id,rt.id FROM amenities a JOIN room_types rt ON UPPER(rt.name)='VIP'
WHERE a.name IN ('Shërbim VIP','Minibar premium','Komoditete luksoze')
AND NOT EXISTS (SELECT 1 FROM amenity_room_type x WHERE x.amenity_id=a.id AND x.room_type_id=rt.id);


CREATE TABLE hotelhub_schema_migrations (
    version INT UNSIGNED NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO hotelhub_schema_migrations (version) VALUES
    (1),(2),(3),(4),(5),(6),(7),(8),(9),(10),(11),(12),(13),(14),(15),
    (16),(17),(18),(19),(20),(21),(22),(23),(24),(25),(26),(27),(28),(29),(30),
    (31),(32),(33),(34),(35),(36),(37),(38),(39),(40),(41),(42),(43),(44),(45),(46),(47),(48);

-- Event hall housekeeping and defect tracking (migrations 049-050).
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

INSERT INTO hotelhub_schema_migrations (version) VALUES (49),(50);

-- Migration 051: restore missing room housekeeping readiness rows.
INSERT IGNORE INTO room_housekeeping (room_id, status)
SELECT id, IF(status = 'cleaning', 'needs_cleaning', 'ready') FROM rooms;
INSERT INTO hotelhub_schema_migrations (version) VALUES (51);
