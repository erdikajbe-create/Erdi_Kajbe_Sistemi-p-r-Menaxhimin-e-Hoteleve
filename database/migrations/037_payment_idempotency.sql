ALTER TABLE payments
    ADD COLUMN idempotency_key CHAR(64) NULL AFTER received_by,
    ADD UNIQUE KEY uq_payments_idempotency_key (idempotency_key);
