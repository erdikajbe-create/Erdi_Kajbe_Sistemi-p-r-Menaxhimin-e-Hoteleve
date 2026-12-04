ALTER TABLE room_types
    ADD COLUMN description_en TEXT NULL AFTER description,
    ADD COLUMN image_path VARCHAR(255) NULL AFTER description_en;
