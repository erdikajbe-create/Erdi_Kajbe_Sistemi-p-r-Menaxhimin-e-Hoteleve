<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class AppointmentRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function slots(?string $from = null, ?string $to = null): array
    {
        $where = ['s.active = 1', 's.starts_at >= CURRENT_TIMESTAMP'];
        $params = [];
        if ($from !== null) { $where[] = 'DATE(s.starts_at) >= :from_date'; $params['from_date'] = $from; }
        if ($to !== null) { $where[] = 'DATE(s.starts_at) <= :to_date'; $params['to_date'] = $to; }
        $statement = $this->pdo->prepare(
            'SELECT s.*, c.name AS service_name, '
            . "COALESCE(SUM(CASE WHEN a.status IN ('requested','confirmed') THEN a.people ELSE 0 END), 0) AS booked "
            . 'FROM service_appointment_slots s JOIN services c ON c.id = s.service_id '
            . 'LEFT JOIN service_appointments a ON a.slot_id = s.id WHERE ' . implode(' AND ', $where)
            . ' GROUP BY s.id ORDER BY s.starts_at LIMIT 500',
        );
        $statement->execute($params);
        return array_values(array_filter($statement->fetchAll(), static fn (array $slot): bool => (int) $slot['booked'] < (int) $slot['capacity']));
    }

    public function forReservation(int $reservationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT a.*, s.starts_at, s.ends_at, c.name AS service_name FROM service_appointments a '
            . 'JOIN service_appointment_slots s ON s.id = a.slot_id JOIN services c ON c.id = s.service_id '
            . 'WHERE a.reservation_id = :id ORDER BY s.starts_at',
        );
        $statement->execute(['id' => $reservationId]);
        return $statement->fetchAll();
    }

    public function all(): array
    {
        return $this->pdo->query(
            'SELECT a.*, s.starts_at, s.ends_at, c.name AS service_name, r.code AS reservation_code, '
            . 'g.first_name, g.last_name FROM service_appointments a JOIN service_appointment_slots s ON s.id = a.slot_id '
            . 'JOIN services c ON c.id = s.service_id JOIN reservations r ON r.id = a.reservation_id '
            . 'JOIN guests g ON g.id = r.guest_id ORDER BY s.starts_at DESC LIMIT 500',
        )->fetchAll();
    }

    public function createSlot(int $serviceId, string $startsAt, string $endsAt, int $capacity, int $actorId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO service_appointment_slots (service_id, starts_at, ends_at, capacity, created_by) '
            . 'VALUES (:service_id, :starts_at, :ends_at, :capacity, :actor)',
        );
        $statement->execute(['service_id' => $serviceId, 'starts_at' => $startsAt, 'ends_at' => $endsAt, 'capacity' => $capacity, 'actor' => $actorId]);
    }

    public function book(int $slotId, int $reservationId, int $people, ?string $notes): bool
    {
        $this->pdo->beginTransaction();
        try {
            $slot = $this->pdo->prepare('SELECT capacity, active FROM service_appointment_slots WHERE id = :id FOR UPDATE');
            $slot->execute(['id' => $slotId]);
            $row = $slot->fetch();
            if ($row === false || !(bool) $row['active']) { $this->pdo->commit(); return false; }
            $booked = $this->pdo->prepare("SELECT COALESCE(SUM(people), 0) FROM service_appointments WHERE slot_id = :id AND status IN ('requested','confirmed')");
            $booked->execute(['id' => $slotId]);
            if ((int) $booked->fetchColumn() + $people > (int) $row['capacity']) { $this->pdo->commit(); return false; }
            $insert = $this->pdo->prepare(
                "INSERT INTO service_appointments (slot_id, reservation_id, people, notes) VALUES (:slot, :reservation, :people, :notes)",
            );
            $insert->execute(['slot' => $slotId, 'reservation' => $reservationId, 'people' => $people, 'notes' => $notes]);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function updateStatus(int $id, string $status): bool
    {
        $statement = $this->pdo->prepare('UPDATE service_appointments SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $id]);
        if ($statement->rowCount() > 0) return true;
        $check = $this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM service_appointments WHERE id = :id)');
        $check->execute(['id' => $id]);
        return (bool) $check->fetchColumn();
    }
}
