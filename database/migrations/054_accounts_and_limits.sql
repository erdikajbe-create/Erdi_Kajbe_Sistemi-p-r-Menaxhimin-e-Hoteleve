ALTER TABLE users
    ADD COLUMN is_active BOOLEAN NOT NULL DEFAULT TRUE,
    ADD COLUMN session_version INT UNSIGNED NOT NULL DEFAULT 1,
    ADD COLUMN email_verified_at TIMESTAMP NULL,
    ADD COLUMN verification_hash CHAR(64) NULL UNIQUE,
    ADD COLUMN verification_expires TIMESTAMP NULL;
UPDATE users SET email_verified_at = CURRENT_TIMESTAMP;

CREATE TABLE assistant_usage (
    bucket VARCHAR(90) NOT NULL,
    window_start BIGINT NOT NULL,
    consumed BIGINT NOT NULL DEFAULT 0,
    PRIMARY KEY (bucket, window_start),
    INDEX idx_usage_cleanup (window_start)
) ENGINE=InnoDB;
