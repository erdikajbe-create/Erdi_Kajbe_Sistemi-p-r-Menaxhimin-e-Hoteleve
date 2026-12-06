-- Restore a readiness row for any room missing one without overwriting existing state.
INSERT IGNORE INTO room_housekeeping (room_id, status)
SELECT id, IF(status = 'cleaning', 'needs_cleaning', 'ready')
FROM rooms;
