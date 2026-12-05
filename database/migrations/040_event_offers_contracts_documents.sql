CREATE TABLE IF NOT EXISTS event_offer_templates (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    name VARCHAR(120) NOT NULL,
    event_type VARCHAR(80) NOT NULL,
    terms TEXT NOT NULL,
    payment_terms TEXT NULL,
    cancellation_terms TEXT NULL,
    active TINYINT(1) NOT NULL DEFAULT 1,
    created_by INT UNSIGNED NULL,
    updated_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_offer_template_name (name),
    CONSTRAINT fk_event_template_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_template_updater FOREIGN KEY (updated_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_offers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    template_id INT UNSIGNED NULL,
    version_no SMALLINT UNSIGNED NOT NULL,
    document_number VARCHAR(40) NOT NULL,
    status ENUM('draft','sent','accepted','rejected','expired') NOT NULL DEFAULT 'draft',
    snapshot JSON NOT NULL,
    terms TEXT NOT NULL,
    payment_terms TEXT NULL,
    cancellation_terms TEXT NULL,
    expires_at DATETIME NOT NULL,
    created_by INT UNSIGNED NULL,
    sent_at DATETIME NULL,
    accepted_at DATETIME NULL,
    accepted_by_user_id INT UNSIGNED NULL,
    accepted_by_name VARCHAR(160) NULL,
    rejected_at DATETIME NULL,
    rejected_by_name VARCHAR(160) NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_offer_version (booking_id,version_no), UNIQUE KEY uq_event_offer_number (document_number),
    KEY idx_event_offer_status_expiry (status,expires_at),
    CONSTRAINT fk_event_offer_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_offer_template FOREIGN KEY (template_id) REFERENCES event_offer_templates(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_offer_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT fk_event_offer_accept_user FOREIGN KEY (accepted_by_user_id) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_contract_versions (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    offer_id BIGINT UNSIGNED NOT NULL,
    version_no SMALLINT UNSIGNED NOT NULL,
    document_number VARCHAR(40) NOT NULL,
    snapshot JSON NOT NULL,
    pdf_path VARCHAR(255) NULL,
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_contract_version (offer_id,version_no), UNIQUE KEY uq_event_contract_number (document_number),
    CONSTRAINT fk_event_contract_offer FOREIGN KEY (offer_id) REFERENCES event_offers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_contract_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_document_files (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    offer_id BIGINT UNSIGNED NULL,
    contract_version_id BIGINT UNSIGNED NULL,
    document_type ENUM('offer_pdf','contract_pdf','confirmation_pdf','attachment') NOT NULL,
    original_name VARCHAR(180) NOT NULL,
    stored_name CHAR(64) NOT NULL,
    mime_type VARCHAR(80) NOT NULL,
    file_size INT UNSIGNED NOT NULL,
    uploaded_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_document_stored_name (stored_name), KEY idx_event_document_booking (booking_id,created_at),
    CONSTRAINT fk_event_document_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_document_offer FOREIGN KEY (offer_id) REFERENCES event_offers(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_document_contract FOREIGN KEY (contract_version_id) REFERENCES event_contract_versions(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_document_user FOREIGN KEY (uploaded_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_offer_email_logs (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    offer_id BIGINT UNSIGNED NOT NULL,
    recipient_email VARCHAR(254) NOT NULL,
    status ENUM('sending','sent','failed') NOT NULL DEFAULT 'sending',
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 1,
    error_message VARCHAR(500) NULL,
    sent_at DATETIME NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id), UNIQUE KEY uq_event_offer_email_delivery (offer_id),
    CONSTRAINT fk_event_offer_email_offer FOREIGN KEY (offer_id) REFERENCES event_offers(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS event_payment_installments (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    booking_id BIGINT UNSIGNED NOT NULL,
    label VARCHAR(120) NOT NULL,
    amount DECIMAL(10,2) NOT NULL,
    due_date DATE NOT NULL,
    status ENUM('due','paid','cancelled') NOT NULL DEFAULT 'due',
    created_by INT UNSIGNED NULL,
    created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id), KEY idx_event_installment_due (booking_id,status,due_date),
    CONSTRAINT fk_event_installment_booking FOREIGN KEY (booking_id) REFERENCES event_bookings(id) ON DELETE RESTRICT,
    CONSTRAINT fk_event_installment_creator FOREIGN KEY (created_by) REFERENCES users(id) ON DELETE SET NULL,
    CONSTRAINT chk_event_installment_amount CHECK (amount > 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
