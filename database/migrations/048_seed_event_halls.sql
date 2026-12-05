-- Hall records let guests submit inquiries without publishing rates.
-- Existing rows are preserved so staff-maintained settings are never overwritten.
INSERT IGNORE INTO event_spaces (
    code, name, description, image_path, location,
    min_capacity, max_capacity,
    hourly_rate, half_day_rate, full_day_rate, weekend_multiplier,
    setup_minutes, cleanup_minutes, status
) VALUES
    ('MEETING-HALL', 'Meeting Hall', 'Sallë takimesh. Kapacitetin dhe çmimin e konfirmon stafi.', '/images/event-halls/meetinghall.png', 'Hotel Erdi', 1, 2000, 0.00, 0.00, 0.00, 1.00, 0, 0, 'active'),
    ('CONFERENCE-HALL', 'Conference Hall', 'Sallë konferencash. Kapacitetin dhe çmimin e konfirmon stafi.', '/images/event-halls/conferencehall.png', 'Hotel Erdi', 1, 2000, 0.00, 0.00, 0.00, 1.00, 0, 0, 'active'),
    ('DIAMOND-HALL', 'Diamond Hall', 'Sallë eventesh speciale. Kapacitetin dhe çmimin e konfirmon stafi.', '/images/event-halls/diamondhall.png', 'Hotel Erdi', 1, 2000, 0.00, 0.00, 0.00, 1.00, 0, 0, 'active');
