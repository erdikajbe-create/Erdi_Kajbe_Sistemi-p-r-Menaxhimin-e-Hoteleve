-- Ensure rooms created by seed.sql also have an operational housekeeping state.
INSERT IGNORE INTO room_housekeeping (room_id, status)
SELECT id, IF(status = 'cleaning', 'needs_cleaning', 'ready')
FROM rooms;
