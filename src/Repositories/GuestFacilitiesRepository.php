<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class GuestFacilitiesRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function spaces(): array
    {
        return $this->pdo->query('SELECT * FROM parking_spaces WHERE active = 1 ORDER BY code')->fetchAll();
    }

    public function parkingRequests(?int $reservationId = null): array
    {
        $sql = 'SELECT p.*, ps.code AS space_code, r.code AS reservation_code, g.first_name, g.last_name '
            . 'FROM parking_requests p LEFT JOIN parking_spaces ps ON ps.id = p.parking_space_id '
            . 'JOIN reservations r ON r.id = p.reservation_id JOIN guests g ON g.id = r.guest_id ';
        if ($reservationId !== null) $sql .= 'WHERE p.reservation_id = :reservation_id ';
        $sql .= 'ORDER BY p.starts_at DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($reservationId === null ? [] : ['reservation_id' => $reservationId]);
        return $statement->fetchAll();
    }

    public function transportRequests(?int $reservationId = null): array
    {
        $sql = 'SELECT t.*, r.code AS reservation_code, g.first_name, g.last_name '
            . 'FROM transport_requests t JOIN reservations r ON r.id = t.reservation_id JOIN guests g ON g.id = r.guest_id ';
        if ($reservationId !== null) $sql .= 'WHERE t.reservation_id = :reservation_id ';
        $sql .= 'ORDER BY t.pickup_at DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($reservationId === null ? [] : ['reservation_id' => $reservationId]);
        return $statement->fetchAll();
    }

    public function createParking(int $reservationId, string $starts, string $ends, ?string $model, ?string $plate): void
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO parking_requests (reservation_id, starts_at, ends_at, vehicle_model, license_plate) "
            . "VALUES (:reservation_id, :starts_at, :ends_at, :model, :plate)",
        );
        $statement->execute(['reservation_id' => $reservationId, 'starts_at' => $starts, 'ends_at' => $ends, 'model' => $model, 'plate' => $plate]);
    }

    public function createTransport(array $data): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO transport_requests (reservation_id, direction, pickup_at, pickup_location, flight_number, passengers, notes) '
            . "VALUES (:reservation_id, :direction, :pickup_at, :pickup_location, :flight_number, :passengers, :notes)",
        );
        $statement->execute($data);
    }

    public function createSpace(string $code, ?string $notes): void
    {
        $statement = $this->pdo->prepare('INSERT INTO parking_spaces (code, notes) VALUES (:code, :notes)');
        $statement->execute(['code' => $code, 'notes' => $notes]);
    }

    public function assignParking(int $id, ?int $spaceId, string $status, int $actorId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $request = $this->pdo->prepare('SELECT * FROM parking_requests WHERE id = :id FOR UPDATE');
            $request->execute(['id' => $id]);
            $row = $request->fetch();
            if ($row === false) { $this->pdo->commit(); return false; }
            if ($status === 'confirmed' && $spaceId !== null) {
                $space = $this->pdo->prepare('SELECT active FROM parking_spaces WHERE id = :id FOR UPDATE');
                $space->execute(['id' => $spaceId]);
                if (!(bool) $space->fetchColumn()) { $this->pdo->commit(); return false; }
                $conflict = $this->pdo->prepare(
                    "SELECT COUNT(*) FROM parking_requests WHERE parking_space_id = :space_id AND status = 'confirmed' "
                    . 'AND id <> :id AND starts_at < :ends_at AND ends_at > :starts_at',
                );
                $conflict->execute(['space_id' => $spaceId, 'id' => $id, 'starts_at' => $row['starts_at'], 'ends_at' => $row['ends_at']]);
                if ((int) $conflict->fetchColumn() > 0) { $this->pdo->commit(); return false; }
            }
            $update = $this->pdo->prepare('UPDATE parking_requests SET parking_space_id = :space, status = :status, assigned_by = :actor WHERE id = :id');
            $update->execute(['space' => $spaceId, 'status' => $status, 'actor' => $actorId, 'id' => $id]);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function updateTransport(int $id, string $status, ?string $vehicle, ?string $driver): bool
    {
        $statement = $this->pdo->prepare('UPDATE transport_requests SET status = :status, vehicle = :vehicle, driver_name = :driver WHERE id = :id');
        $statement->execute(['status' => $status, 'vehicle' => $vehicle, 'driver' => $driver, 'id' => $id]);
        if ($statement->rowCount() > 0) return true;
        $check = $this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM transport_requests WHERE id = :id)');
        $check->execute(['id' => $id]);
        return (bool) $check->fetchColumn();
    }
}
