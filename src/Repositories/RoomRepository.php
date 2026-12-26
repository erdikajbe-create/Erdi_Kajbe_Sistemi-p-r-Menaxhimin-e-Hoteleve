<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class RoomRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        return $this->pdo->query(
            'SELECT r.id, r.number, r.floor, r.status, COALESCE(h.status, \'ready\') AS housekeeping_status, rt.id AS room_type_id, '
            . 'rt.name AS room_type_name, rt.capacity '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'LEFT JOIN room_housekeeping h ON h.room_id = r.id ORDER BY r.number',
        )->fetchAll();
    }

    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.room_type_id, r.number, r.status, '
            . 'COALESCE(h.status, \'ready\') AS housekeeping_status '
            . 'FROM rooms r LEFT JOIN room_housekeeping h ON h.room_id = r.id WHERE r.id = :id',
        );
        $statement->execute(['id' => $id]);
        $room = $statement->fetch();

        return $room === false ? null : $room;
    }

    public function lock(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, room_type_id, number, floor, status FROM rooms WHERE id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $id]);
        $room = $statement->fetch();
        return $room === false ? null : $room;
    }

    /** Bllokon dhomën gjatë verifikimit dhe krijimit të rezervimit. */
    public function lockWithType(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.number, r.floor, r.status, r.room_type_id, '
            . "COALESCE((SELECT h.status FROM room_housekeeping h WHERE h.room_id = r.id), 'ready') AS housekeeping_status, "
            . 'rt.name AS room_type_name, rt.capacity, rt.base_price '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'WHERE r.id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $id]);
        $room = $statement->fetch();

        return $room === false ? null : $room;
    }

    /** Lock one suitable physical room internally; callers expose only its room type publicly. */
    public function lockAvailableByType(int $typeId, string $checkIn, string $checkOut, int $guests): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.number, r.floor, r.status, r.room_type_id, '
            . "COALESCE((SELECT h.status FROM room_housekeeping h WHERE h.room_id = r.id), 'ready') AS housekeeping_status, "
            . 'rt.name AS room_type_name, rt.capacity, rt.base_price '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'WHERE r.room_type_id = :room_type_id AND r.status <> \'maintenance\' AND rt.capacity >= :guests '
            . "AND (:arrival > CURDATE() OR (r.status='available' AND COALESCE((SELECT h.status FROM room_housekeeping h WHERE h.room_id=r.id),'ready')='ready')) "
            . 'AND NOT EXISTS (SELECT 1 FROM reservations res WHERE res.room_id = r.id '
            . 'AND res.status NOT IN (\'cancelled\', \'no_show\') '
            . 'AND res.check_in < :check_out AND res.check_out > :check_in) '
            . 'ORDER BY r.id LIMIT 1 FOR UPDATE',
        );
        $statement->execute([
            'room_type_id' => $typeId,
            'guests' => $guests,
            'check_out' => $checkOut,
            'arrival' => $checkIn, 'check_in' => $checkIn,
        ]);
        $room = $statement->fetch();

        return $room === false ? null : $room;
    }

    /** Lock and revalidate the exact public room selected during availability search. */
    public function lockAvailableRoom(int $roomId, int $typeId, string $checkIn, string $checkOut, int $guests): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.number, r.floor, r.status, r.room_type_id, '
            . "COALESCE((SELECT h.status FROM room_housekeeping h WHERE h.room_id = r.id), 'ready') AS housekeeping_status, "
            . 'rt.name AS room_type_name, rt.capacity, rt.base_price '
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . "WHERE r.id = :room_id AND r.room_type_id = :room_type_id AND r.status <> 'maintenance' AND rt.capacity >= :guests "
            . "AND (:arrival > CURDATE() OR (r.status='available' AND COALESCE((SELECT h.status FROM room_housekeeping h WHERE h.room_id=r.id),'ready')='ready')) "
            . 'AND NOT EXISTS (SELECT 1 FROM reservations res WHERE res.room_id = r.id '
            . "AND res.status NOT IN ('cancelled','no_show') AND res.check_in < :check_out AND res.check_out > :check_in) "
            . 'LIMIT 1 FOR UPDATE',
        );
        $statement->execute([
            'room_id' => $roomId, 'room_type_id' => $typeId, 'guests' => $guests,
            'check_out' => $checkOut, 'arrival' => $checkIn, 'check_in' => $checkIn,
        ]);
        $room = $statement->fetch();
        return $room === false ? null : $room;
    }

    public function create(int $typeId, string $number, int $floor): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO rooms (room_type_id, number, floor) '
            . 'VALUES (:room_type_id, :number, :floor)',
        );
        $statement->execute([
            'room_type_id' => $typeId,
            'number' => $number,
            'floor' => $floor,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, int $typeId, string $number, int $floor): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE rooms SET room_type_id = :room_type_id, number = :number, floor = :floor WHERE id = :id',
        );
        $statement->execute([
            'room_type_id' => $typeId,
            'number' => $number,
            'floor' => $floor,
            'id' => $id,
        ]);
    }

    public function updateStatus(int $id, string $status): void
    {
        $statement = $this->pdo->prepare('UPDATE rooms SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $id]);
    }

    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM rooms WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public function roomTypes(): array
    {
        return $this->pdo->query('SELECT id, name FROM room_types ORDER BY name')->fetchAll();
    }

    public function hasReservations(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM reservations WHERE room_id = :id)');
        $statement->execute(['id' => $id]);

        return (bool) $statement->fetchColumn();
    }

    public function hasActiveOrUpcomingReservations(int $id): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT EXISTS(SELECT 1 FROM reservations WHERE room_id = :id AND (status = 'checked_in' "
            . "OR (status NOT IN ('cancelled','no_show','checked_out') AND check_out > CURRENT_TIMESTAMP)))",
        );
        $statement->execute(['id' => $id]);
        return (bool) $statement->fetchColumn();
    }

    /** Remove or detach room-owned operational rows before deleting the room. */
    public function deleteDependents(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM maintenance_issues WHERE room_id = :id');
        $statement->execute(['id' => $id]);
        $statement = $this->pdo->prepare("DELETE FROM staff_tasks WHERE room_id = :id AND status IN ('open','in_progress')");
        $statement->execute(['id' => $id]);
        $statement = $this->pdo->prepare('UPDATE staff_tasks SET room_id = NULL WHERE room_id = :id');
        $statement->execute(['id' => $id]);
        foreach (['room_inventory_items', 'guest_incidents'] as $table) {
            $statement = $this->pdo->prepare('UPDATE ' . $table . ' SET room_id = NULL WHERE room_id = :id');
            $statement->execute(['id' => $id]);
        }
        $statement = $this->pdo->prepare('DELETE FROM room_housekeeping WHERE room_id = :id');
        $statement->execute(['id' => $id]);
    }

    /** @return list<int> */
    public function idsForType(int $typeId): array
    {
        $statement = $this->pdo->prepare('SELECT id FROM rooms WHERE room_type_id = :id ORDER BY id');
        $statement->execute(['id' => $typeId]);
        return array_map('intval', array_column($statement->fetchAll(), 'id'));
    }

    public function typeHasReservations(int $typeId): bool
    {
        $statement = $this->pdo->prepare(
            'SELECT EXISTS(SELECT 1 FROM reservations res JOIN rooms r ON r.id = res.room_id WHERE r.room_type_id = :id)',
        );
        $statement->execute(['id' => $typeId]);
        return (bool) $statement->fetchColumn();
    }

    /**
     * KF10 + RB01 + RB04: dhomat me kapacitet të mjaftueshëm, jo në mirëmbajtje,
     * pa rezervim aktiv që mbivendoset. Përdor indeksin (room_id, check_in, check_out).
     *
     * @return list<array<string, mixed>>
     */
    public function available(string $checkIn, string $checkOut, int $guests): array
    {
        $statement = $this->pdo->prepare(
            "SELECT r.id, r.number, r.floor, r.status, rt.id AS room_type_id, rt.name AS room_type_name, "
            . "rt.description, rt.base_price, rt.capacity, "
            . "(SELECT GROUP_CONCAT(a.name ORDER BY a.name SEPARATOR ', ') FROM amenity_room_type art "
            . " JOIN amenities a ON a.id = art.amenity_id WHERE art.room_type_id = rt.id) AS amenities "
            . "FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id "
            . "WHERE r.status <> 'maintenance' AND rt.capacity >= :guests "
            . "AND (:arrival > CURDATE() OR (r.status='available' AND COALESCE((SELECT h.status FROM room_housekeeping h WHERE h.room_id=r.id),'ready')='ready')) "
            . "AND NOT EXISTS (SELECT 1 FROM reservations x WHERE x.room_id = r.id "
            . "  AND x.status NOT IN ('cancelled','no_show') AND x.check_in < :check_out AND x.check_out > :check_in) "
            . "ORDER BY rt.base_price, r.number",
        );
        $statement->execute(['guests' => $guests, 'arrival' => $checkIn, 'check_in' => $checkIn, 'check_out' => $checkOut]);

        return $statement->fetchAll();
    }

    public function hasActiveStay(int $id): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT EXISTS(SELECT 1 FROM reservations WHERE room_id = :id AND status = 'checked_in')",
        );
        $statement->execute(['id' => $id]);

        return (bool) $statement->fetchColumn();
    }

    public function typeHasRooms(int $id): bool
    {
        $statement = $this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM rooms WHERE room_type_id = :id)');
        $statement->execute(['id' => $id]);

        return (bool) $statement->fetchColumn();
    }
}
