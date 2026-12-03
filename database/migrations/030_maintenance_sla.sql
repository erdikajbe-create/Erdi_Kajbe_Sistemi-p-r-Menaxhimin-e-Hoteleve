ALTER TABLE maintenance_issues
    ADD COLUMN due_at DATETIME NULL AFTER priority,
    ADD COLUMN blocks_room TINYINT(1) NOT NULL DEFAULT 1 AFTER due_at,
    ADD COLUMN technician_notes TEXT NULL AFTER description,
    ADD KEY idx_maintenance_sla (status, due_at);

UPDATE maintenance_issues
SET due_at = CASE priority
    WHEN 'urgent' THEN DATE_ADD(created_at, INTERVAL 2 HOUR)
    WHEN 'high' THEN DATE_ADD(created_at, INTERVAL 8 HOUR)
    WHEN 'normal' THEN DATE_ADD(created_at, INTERVAL 24 HOUR)
    ELSE DATE_ADD(created_at, INTERVAL 72 HOUR)
END
WHERE due_at IS NULL;

ALTER TABLE maintenance_issue_history
    ADD COLUMN event_type VARCHAR(40) NOT NULL DEFAULT 'status_changed' AFTER new_status,
    ADD COLUMN details JSON NULL AFTER event_type;
