-- Ekzekuto nga dosja database/:   mysql -u root -p < install.sql
DROP DATABASE IF EXISTS hotelhub;
CREATE DATABASE hotelhub CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE hotelhub;

SOURCE migrations/001_create_users.sql;
SOURCE migrations/002_create_room_types.sql;
SOURCE migrations/003_create_amenities.sql;
SOURCE migrations/004_create_amenity_room_type.sql;
SOURCE migrations/005_create_rooms.sql;
SOURCE migrations/006_create_guests.sql;
SOURCE migrations/007_create_reservations.sql;
SOURCE migrations/008_create_services.sql;
SOURCE migrations/009_create_reservation_service.sql;
SOURCE migrations/010_create_payments.sql;
SOURCE migrations/011_create_login_attempts.sql;
SOURCE migrations/012_create_triggers.sql;
SOURCE migrations/013_create_views.sql;
SOURCE migrations/014_reservation_service_line_items.sql;
SOURCE migrations/015_create_reviews.sql;
SOURCE migrations/016_create_stripe_checkouts.sql;
SOURCE migrations/017_room_operations.sql;
SOURCE migrations/018_roles_audit_log.sql;
SOURCE migrations/019_booking_extensions.sql;
SOURCE migrations/020_arrival_reminders.sql;
SOURCE migrations/021_staff_scheduling.sql;
SOURCE migrations/022_guest_requests.sql;
SOURCE migrations/023_room_inventory_lost_found.sql;
SOURCE migrations/024_parking_transport.sql;
SOURCE migrations/025_hotel_map.sql;
SOURCE migrations/026_service_appointments.sql;
SOURCE migrations/027_gift_vouchers.sql;
SOURCE migrations/028_guest_messaging.sql;
SOURCE migrations/029_post_checkout_surveys.sql;
SOURCE migrations/030_maintenance_sla.sql;
SOURCE migrations/031_email_notification_delivery.sql;
SOURCE migrations/032_reservation_stay_events.sql;
SOURCE migrations/033_pricing_rules_and_reservation_rates.sql;
SOURCE migrations/034_room_type_public_content.sql;
SOURCE migrations/035_room_type_english_names.sql;
SOURCE migrations/036_guest_incidents.sql;
SOURCE migrations/037_payment_idempotency.sql;
SOURCE migrations/038_room_ready_delivery.sql;
SOURCE migrations/039_event_management.sql;
SOURCE migrations/040_event_offers_contracts_documents.sql;
SOURCE migrations/041_utility_management.sql;
SOURCE migrations/042_stock_procurement.sql;
SOURCE migrations/043_staff_shift_planning.sql;
SOURCE migrations/044_parking_management.sql;
SOURCE migrations/045_vip_guest_experience.sql;
SOURCE migrations/046_restore_reservation_update_trigger.sql;
SOURCE migrations/047_seed_housekeeping_state_for_rooms.sql;
SOURCE migrations/048_seed_event_halls.sql;
SOURCE migrations/049_event_space_housekeeping.sql;
SOURCE migrations/050_event_space_defects.sql;
SOURCE seed.sql;
SOURCE seed_vip_room.sql;
SOURCE migrations/051_seed_housekeeping_for_rooms.sql;
SOURCE migrations/052_booking_decisions.sql;

CREATE TABLE hotelhub_schema_migrations (
    version INT UNSIGNED NOT NULL PRIMARY KEY,
    applied_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;
INSERT INTO hotelhub_schema_migrations (version) VALUES
    (1),(2),(3),(4),(5),(6),(7),(8),(9),(10),(11),(12),(13),(14),(15),
    (16),(17),(18),(19),(20),(21),(22),(23),(24),(25),(26),(27),(28),(29),(30),
    (31),(32),(33),(34),(35),(36),(37),(38),(39),(40),(41),(42),(43),(44),(45),(46),(47),(48),(49),(50),(51),(52);
