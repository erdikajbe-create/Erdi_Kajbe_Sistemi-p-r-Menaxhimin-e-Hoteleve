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
