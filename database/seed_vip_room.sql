INSERT INTO room_types(name,name_en,description,description_en,base_price,capacity)
SELECT 'VIP','VIP','Dhomë VIP me shërbime dhe pajisje të personalizuara.','VIP room with tailored amenities and services.',250.00,2
WHERE NOT EXISTS (SELECT 1 FROM room_types WHERE UPPER(name)='VIP');

INSERT INTO amenities(name,name_en)
SELECT 'Shërbim VIP','VIP service' WHERE NOT EXISTS (SELECT 1 FROM amenities WHERE name='Shërbim VIP');
INSERT INTO amenities(name,name_en)
SELECT 'Minibar premium','Premium minibar' WHERE NOT EXISTS (SELECT 1 FROM amenities WHERE name='Minibar premium');
INSERT INTO amenities(name,name_en)
SELECT 'Komoditete luksoze','Luxury amenities' WHERE NOT EXISTS (SELECT 1 FROM amenities WHERE name='Komoditete luksoze');
INSERT INTO amenity_room_type(amenity_id,room_type_id)
SELECT a.id,rt.id FROM amenities a JOIN room_types rt ON UPPER(rt.name)='VIP'
WHERE a.name IN ('Shërbim VIP','Minibar premium','Komoditete luksoze')
AND NOT EXISTS (SELECT 1 FROM amenity_room_type x WHERE x.amenity_id=a.id AND x.room_type_id=rt.id);
