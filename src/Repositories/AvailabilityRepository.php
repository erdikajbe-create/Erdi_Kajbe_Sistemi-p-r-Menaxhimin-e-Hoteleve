<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class AvailabilityRepository
{
    public function __construct(private PDO $pdo) {}

    /** @return list<array<string, mixed>> Public, aggregated type availability; does not expose operational room records. */
    public function search(string $checkIn, string $checkOut, int $guests, ?int $roomTypeId = null): array
    {
        return $this->roomsForDates($checkIn, $checkOut, $guests, $roomTypeId);
    }

    /** @return list<array<string, mixed>> Public room-type availability, with no operational room details. */
    public function roomsForDates(string $checkIn, string $checkOut, int $guests, ?int $roomTypeId = null): array
    {
        $typeFilter = $roomTypeId === null ? '' : ' AND rt.id = :room_type_id';
        $statement = $this->pdo->prepare(
            'SELECT rt.id AS room_type_id, rt.name AS room_type_name, rt.name_en AS room_type_name_en, rt.capacity, rt.base_price, rt.image_path, '
            . 'DATEDIFF(:nights_out, :nights_in) AS nights, '
            . 'CAST(rt.base_price * DATEDIFF(:total_out, :total_in) AS DECIMAL(10,2)) AS total_amount, '
            . 'SUM(CASE WHEN (:arrival > CURDATE() OR (r.status = \'available\' AND COALESCE(h.status, \'ready\') = \'ready\')) '
            . 'AND NOT EXISTS (SELECT 1 FROM reservations res WHERE res.room_id = r.id '
            . 'AND res.status NOT IN (\'cancelled\', \'no_show\') '
            . 'AND res.check_in < :overlap_out AND res.check_out > :overlap_in) THEN 1 ELSE 0 END) AS available_count '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'LEFT JOIN room_housekeeping h ON h.room_id = r.id '
            . "WHERE r.status <> 'maintenance' AND rt.capacity >= :guests" . $typeFilter . ' '
            . 'GROUP BY rt.id, rt.name, rt.name_en, rt.capacity, rt.base_price, rt.image_path ORDER BY rt.base_price, rt.name',
        );
        $parameters = [
            'nights_out' => $checkOut,
            'nights_in' => $checkIn,
            'total_out' => $checkOut,
            'total_in' => $checkIn,
            'overlap_out' => $checkOut,
            'arrival' => $checkIn, 'overlap_in' => $checkIn,
            'guests' => $guests,
        ];
        if ($roomTypeId !== null) {
            $parameters['room_type_id'] = $roomTypeId;
        }
        $statement->execute($parameters);
        $types = $statement->fetchAll();
        foreach ($types as &$type) {
            $type['available_count'] = (int) $type['available_count'];
            $type['is_available'] = $type['available_count'] > 0;
            $type['availability_message'] = $type['is_available'] ? 'E disponueshme' : 'Nuk disponohet për këto data';
        }
        unset($type);

        return $types;
    }

    /**
     * Individual rooms available to book. The public booking flow intentionally exposes only the chosen room's
     * number, floor and room type; reservation and operational fields are never selected.
     *
     * @return list<array{room_id:int,number:string,floor:int,room_type_id:int,room_type_name:string,room_type_name_en:?string,capacity:int,base_price:string,image_path:?string}>
     */
    public function freeRooms(string $checkIn, string $checkOut, int $guests, ?int $roomTypeId = null): array
    {
        $typeFilter = $roomTypeId === null ? '' : ' AND rt.id = :room_type_id';
        $statement = $this->pdo->prepare(
            'SELECT r.id AS room_id, r.number, r.floor, rt.id AS room_type_id, rt.name AS room_type_name, '
            . 'rt.name_en AS room_type_name_en, rt.capacity, rt.base_price, rt.image_path '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'LEFT JOIN room_housekeeping h ON h.room_id = r.id '
            . "WHERE r.status <> 'maintenance' AND (:arrival > CURDATE() OR (r.status = 'available' AND COALESCE(h.status, 'ready') = 'ready')) AND rt.capacity >= :guests "
            . 'AND NOT EXISTS (SELECT 1 FROM reservations res WHERE res.room_id = r.id '
            . "AND res.status NOT IN ('cancelled','no_show') AND res.check_in < :overlap_out AND res.check_out > :overlap_in) "
            . $typeFilter . ' ORDER BY rt.base_price, rt.name, r.number',
        );
        $parameters = ['guests' => $guests, 'overlap_out' => $checkOut, 'arrival' => $checkIn, 'overlap_in' => $checkIn];
        if ($roomTypeId !== null) $parameters['room_type_id'] = $roomTypeId;
        $statement->execute($parameters);
        return array_map(static fn (array $row): array => [
            'room_id' => (int) $row['room_id'], 'number' => (string) $row['number'], 'floor' => (int) $row['floor'],
            'room_type_id' => (int) $row['room_type_id'], 'room_type_name' => (string) $row['room_type_name'],
            'room_type_name_en' => $row['room_type_name_en'] === null ? null : (string) $row['room_type_name_en'],
            'capacity' => (int) $row['capacity'], 'base_price' => (string) $row['base_price'],
            'image_path' => $row['image_path'] === null ? null : (string) $row['image_path'],
        ], $statement->fetchAll());
    }
}
