ALTER TABLE payments MODIFY method ENUM('cash','card','bank_transfer','gift_voucher','stripe') NOT NULL;

ALTER TABLE stripe_checkout_sessions ADD INDEX idx_stripe_history (reservation_id, id);
ALTER TABLE stripe_checkout_sessions
    DROP INDEX uq_stripe_reservation,
    ADD COLUMN attempt_key CHAR(32) NULL UNIQUE,
    ADD COLUMN claimed_until TIMESTAMP NULL,
    ADD COLUMN processing BOOLEAN DEFAULT FALSE,
    ADD COLUMN request_body TEXT NULL,
    ADD COLUMN active_reservation INT UNSIGNED GENERATED ALWAYS AS
        (CASE WHEN status = 'pending' THEN reservation_id ELSE NULL END) STORED,
    ADD UNIQUE KEY uq_stripe_active (active_reservation);

CREATE TABLE payment_refunds (
    payment_id INT UNSIGNED PRIMARY KEY,
    status ENUM('queued','pending','succeeded','manual','review') NOT NULL,
    refund_id VARCHAR(100) NULL UNIQUE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    last_attempt_at TIMESTAMP NULL,
    processed_at TIMESTAMP NULL,
    processed_by INT UNSIGNED NULL,
    FOREIGN KEY (payment_id) REFERENCES payments(id),
    FOREIGN KEY (processed_by) REFERENCES users(id),
    INDEX idx_refund_queue (status, created_at)
) ENGINE=InnoDB;

CREATE VIEW net_payments AS
    SELECT p.* FROM payments p LEFT JOIN payment_refunds f ON f.payment_id=p.id
    WHERE f.status IS NULL OR f.status <> 'succeeded';

ALTER TABLE reservations ADD COLUMN confirm_by TIMESTAMP NULL,
    ADD INDEX idx_confirmation_due (status, confirm_by);
UPDATE reservations SET confirm_by = CURRENT_TIMESTAMP + INTERVAL 24 HOUR WHERE status = 'pending';

DROP TRIGGER IF EXISTS trg_reservations_bi;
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
    IF NEW.status NOT IN ('cancelled','no_show') THEN
        SELECT COUNT(*) INTO v_overlaps
        FROM reservations x
        WHERE x.room_id   = NEW.room_id
          AND x.status   NOT IN ('cancelled','no_show')
          AND x.check_in  < NEW.check_out
          AND x.check_out > NEW.check_in;

        IF v_overlaps > 0 THEN
            SIGNAL SQLSTATE '45000'
                SET MESSAGE_TEXT = 'Dhoma nuk është më e lirë';
        END IF;
    END IF;
END$$

DELIMITER ;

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
    IF(r.status='cancelled',0,r.total_amount + COALESCE(s.services_total, 0) - COALESCE(p.paid_total, 0)) AS balance
FROM reservations r
LEFT JOIN (SELECT reservation_id, SUM(quantity * unit_price) AS services_total
           FROM reservation_service GROUP BY reservation_id) s ON s.reservation_id = r.id
LEFT JOIN (SELECT reservation_id, SUM(amount) AS paid_total
           FROM net_payments GROUP BY reservation_id) p ON p.reservation_id = r.id;

CREATE OR REPLACE VIEW v_dashboard AS
SELECT
    (SELECT COUNT(*) FROM reservations
      WHERE status = 'checked_in')                                   AS occupied_rooms,
    (SELECT COUNT(*) FROM rooms)                                     AS total_rooms,
    (SELECT COUNT(*) FROM reservations
      WHERE check_in  = CURDATE() AND status IN ('pending','confirmed')) AS arrivals_today,
    (SELECT COUNT(*) FROM reservations
      WHERE check_out = CURDATE() AND status = 'checked_in')         AS departures_today,
    (SELECT COALESCE(SUM(amount), 0) FROM net_payments
      WHERE paid_at >= DATE_FORMAT(CURDATE(), '%Y-%m-01')
        AND paid_at <  DATE_FORMAT(CURDATE(), '%Y-%m-01') + INTERVAL 1 MONTH) AS month_revenue;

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
          FROM net_payments WHERE reservation_id = OLD.id;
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
