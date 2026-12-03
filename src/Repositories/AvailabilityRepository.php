<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class AvailabilityRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    /**
     * @return list<array<string, int|string>>
     */
    public function search(string $checkIn, string $checkOut, int $guests): array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.number, r.floor, r.room_type_id, rt.name AS room_type_name, rt.capacity, '
            . 'rt.base_price, DATEDIFF(:nights_check_out, :nights_check_in) AS nights, '
            . 'CAST(rt.base_price * DATEDIFF(:total_check_out, :total_check_in) AS DECIMAL(10,2)) AS total_amount '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'WHERE r.status <> \'maintenance\' AND rt.capacity >= :guests '
            . 'AND NOT EXISTS ('
            . 'SELECT 1 FROM reservations res WHERE res.room_id = r.id '
            . 'AND res.status NOT IN (\'cancelled\', \'no_show\') '
            . 'AND res.check_in < :overlap_check_out AND res.check_out > :overlap_check_in'
            . ') ORDER BY rt.base_price, r.number',
        );
        $statement->execute([
            'nights_check_out' => $checkOut,
            'nights_check_in' => $checkIn,
            'total_check_out' => $checkOut,
            'total_check_in' => $checkIn,
            'guests' => $guests,
            'overlap_check_out' => $checkOut,
            'overlap_check_in' => $checkIn,
        ]);

        return $statement->fetchAll();
    }

    /** @return list<array<string, int|string>> */
    public function roomsForDates(string $checkIn, string $checkOut, int $guests): array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.number, r.floor, r.room_type_id, r.status AS room_status, rt.name AS room_type_name, rt.capacity, '
            . 'rt.base_price, DATEDIFF(:nights_out, :nights_in) AS nights, '
            . 'CAST(rt.base_price * DATEDIFF(:total_out, :total_in) AS DECIMAL(10,2)) AS total_amount, '
            . 'EXISTS (SELECT 1 FROM reservations res WHERE res.room_id = r.id AND res.status NOT IN (\'cancelled\', \'no_show\') '
            . 'AND res.check_in < :overlap_out AND res.check_out > :overlap_in) AS is_reserved '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id ORDER BY rt.base_price, r.number',
        );
        $statement->execute([
            'nights_out' => $checkOut, 'nights_in' => $checkIn,
            'total_out' => $checkOut, 'total_in' => $checkIn,
            'overlap_out' => $checkOut, 'overlap_in' => $checkIn,
        ]);
        $rooms = $statement->fetchAll();
        foreach ($rooms as &$room) {
            $room['is_available'] = $room['room_status'] !== 'maintenance'
                && (int) $room['capacity'] >= $guests && !(bool) $room['is_reserved'];
            $room['availability_message'] = $room['room_status'] === 'maintenance' ? 'Në mirëmbajtje'
                : ((int) $room['capacity'] < $guests ? 'Kapacitet i pamjaftueshëm'
                    : ((bool) $room['is_reserved'] ? 'E rezervuar për këto data' : 'E lirë'));
        }
        unset($room);
        return $rooms;
    }
}
