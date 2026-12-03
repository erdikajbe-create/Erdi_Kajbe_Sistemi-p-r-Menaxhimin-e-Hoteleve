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
