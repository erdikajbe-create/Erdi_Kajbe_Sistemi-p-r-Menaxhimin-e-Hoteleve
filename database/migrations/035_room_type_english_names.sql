ALTER TABLE room_types
    ADD COLUMN name_en VARCHAR(80) NULL AFTER name;

ALTER TABLE amenities
    ADD COLUMN name_en VARCHAR(80) NULL AFTER name;
