-- Preserve the guest's language independently of the staff session.
-- A rejected request releases inventory like a cancellation, with a guest-facing reason.
ALTER TABLE reservations
    ADD COLUMN booking_language ENUM('sq','en') NULL,
    ADD COLUMN rejection_reason VARCHAR(500) NULL;

ALTER TABLE event_bookings
    ADD COLUMN booking_language ENUM('sq','en') NULL,
    ADD COLUMN rejection_reason VARCHAR(500) NULL;
