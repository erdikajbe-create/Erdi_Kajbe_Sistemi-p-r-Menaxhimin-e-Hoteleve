ALTER TABLE message_delivery_logs
    MODIFY status ENUM('sending','sent','failed','skipped') NOT NULL,
    ADD COLUMN delivery_key CHAR(64) NULL AFTER event,
    ADD COLUMN attempts TINYINT UNSIGNED NOT NULL DEFAULT 1 AFTER status,
    ADD UNIQUE KEY uq_message_delivery_key (delivery_key);
