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
