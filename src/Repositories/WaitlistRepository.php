<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class WaitlistRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function create(int $userId, ?int $roomTypeId, string $checkIn, string $checkOut, int $adults): int
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO waitlist_entries (user_id, room_type_id, check_in, check_out, adults) "
            . "VALUES (:user_id, :room_type_id, :check_in, :check_out, :adults)",
        );
        $statement->execute([
            'user_id' => $userId, 'room_type_id' => $roomTypeId,
            'check_in' => $checkIn, 'check_out' => $checkOut, 'adults' => $adults,
        ]);
        return (int) $this->pdo->lastInsertId();
    }

    public function all(): array
    {
        return $this->pdo->query(
            'SELECT w.*, u.name AS guest_name, u.email, rt.name AS room_type_name '
            . 'FROM waitlist_entries w JOIN users u ON u.id = w.user_id '
            . 'LEFT JOIN room_types rt ON rt.id = w.room_type_id ORDER BY w.created_at, w.id',
        )->fetchAll();
    }

    /** @return list<array{check_in:string,check_out:string,adults:int}> */
    public function waitingPeriodsForType(int $roomTypeId): array
    {
        $statement = $this->pdo->prepare(
            "SELECT DISTINCT check_in, check_out FROM waitlist_entries WHERE status = 'waiting' "
            . 'AND check_in >= CURRENT_DATE AND (room_type_id IS NULL OR room_type_id = :type_id) '
            . 'ORDER BY check_in, check_out LIMIT 500',
        );
        $statement->execute(['type_id' => $roomTypeId]);
        return $statement->fetchAll();
    }

    public function offerFirstFor(string $checkIn, string $checkOut, int $roomTypeId): ?array
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                "SELECT w.id, u.name, u.email FROM waitlist_entries w JOIN users u ON u.id = w.user_id "
                . 'JOIN room_types rt ON rt.id = :room_type_id AND rt.capacity >= w.adults + w.children '
                . "WHERE w.status = 'waiting' AND w.check_in = :check_in AND w.check_out = :check_out "
                . 'AND w.check_in >= CURRENT_DATE AND (w.room_type_id IS NULL OR w.room_type_id = rt.id) '
                . 'ORDER BY w.created_at, w.id LIMIT 1 FOR UPDATE',
            );
            $statement->execute(['check_in' => $checkIn, 'check_out' => $checkOut, 'room_type_id' => $roomTypeId]);
            $entry = $statement->fetch();
            if ($entry === false) {
                $this->pdo->commit();
                return null;
            }

            $update = $this->pdo->prepare(
                "UPDATE waitlist_entries SET status = 'offered', offered_room_type_id = :room_type_id, offered_at = CURRENT_TIMESTAMP, "
                . 'expires_at = DATE_ADD(CURRENT_TIMESTAMP, INTERVAL 24 HOUR) WHERE id = :id AND status = \'waiting\'',
            );
            $update->execute(['id' => $entry['id'], 'room_type_id' => $roomTypeId]);
            $this->pdo->commit();
            return $entry;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function restoreUndeliveredOffer(int $id, int $roomTypeId): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE waitlist_entries SET status = 'waiting', offered_room_type_id = NULL, offered_at = NULL, expires_at = NULL "
            . "WHERE id = :id AND status = 'offered' AND offered_room_type_id = :room_type_id",
        );
        $statement->execute(['id' => $id, 'room_type_id' => $roomTypeId]);
    }

    public function expireDue(): array
    {
        $this->pdo->beginTransaction();
        try {
            $rows = $this->pdo->query(
                "SELECT id, check_in, check_out, offered_room_type_id, adults FROM waitlist_entries "
                . "WHERE status = 'offered' AND expires_at <= CURRENT_TIMESTAMP FOR UPDATE",
            )->fetchAll();
            $this->pdo->exec("UPDATE waitlist_entries SET status = 'expired' WHERE status = 'offered' AND expires_at <= CURRENT_TIMESTAMP");
            $this->pdo->commit();
            return $rows;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }
}
