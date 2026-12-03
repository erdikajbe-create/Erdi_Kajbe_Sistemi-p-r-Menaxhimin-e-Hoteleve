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
