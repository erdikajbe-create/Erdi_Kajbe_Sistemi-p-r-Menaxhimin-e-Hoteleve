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
