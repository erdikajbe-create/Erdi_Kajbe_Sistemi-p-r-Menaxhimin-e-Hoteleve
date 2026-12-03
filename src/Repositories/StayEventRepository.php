<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class StayEventRepository
{
    public function __construct(private PDO $pdo) {}

    /** @param array<string, mixed> $data */
    public function record(array $data): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO reservation_stay_events '
            . '(reservation_id, room_id, actor_id, event_type, special_requests, room_condition, invoice_total, paid_total, balance_due) '
            . 'VALUES (:reservation_id, :room_id, :actor_id, :event_type, :special_requests, :room_condition, :invoice_total, :paid_total, :balance_due)',
        );
        $statement->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    /** @return list<array<string, mixed>> */
    public function forReservation(int $reservationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT e.*, u.name AS actor_name, r.number AS room_number '
            . 'FROM reservation_stay_events e '
            . 'JOIN rooms r ON r.id = e.room_id '
            . 'LEFT JOIN users u ON u.id = e.actor_id '
            . 'WHERE e.reservation_id = :reservation_id ORDER BY e.occurred_at, e.id',
        );
        $statement->execute(['reservation_id' => $reservationId]);
        return $statement->fetchAll();
    }
}
