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
