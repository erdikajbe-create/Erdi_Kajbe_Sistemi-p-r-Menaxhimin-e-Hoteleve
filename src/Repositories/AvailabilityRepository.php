<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class AvailabilityRepository
{
    public function __construct(private PDO $pdo) {}

    /** @return list<array<string, mixed>> Public, aggregated room-type availability; never returns room or reservation IDs. */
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
            . 'SUM(CASE WHEN r.status = \'available\' AND COALESCE(h.status, \'ready\') = \'ready\' '
            . 'AND NOT EXISTS (SELECT 1 FROM reservations res WHERE res.room_id = r.id '
            . 'AND res.status NOT IN (\'cancelled\', \'no_show\') '
            . 'AND res.check_in < :overlap_out AND res.check_out > :overlap_in) THEN 1 ELSE 0 END) AS available_count '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'LEFT JOIN room_housekeeping h ON h.room_id = r.id '
            . "WHERE r.status <> 'maintenance' AND rt.capacity >= :guests" . $typeFilter . ' '
            . 'GROUP BY rt.id, rt.name, rt.name_en, rt.capacity, rt.base_price ORDER BY rt.base_price, rt.name',
        );
        $parameters = [
            'nights_out' => $checkOut,
            'nights_in' => $checkIn,
            'total_out' => $checkOut,
            'total_in' => $checkIn,
            'overlap_out' => $checkOut,
            'overlap_in' => $checkIn,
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
}
