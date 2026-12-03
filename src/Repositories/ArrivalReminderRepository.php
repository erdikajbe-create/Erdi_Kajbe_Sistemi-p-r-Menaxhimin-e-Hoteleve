<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class ArrivalReminderRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function due(string $arrivalDate): array
    {
        $statement = $this->pdo->prepare(
            "SELECT r.id, r.code, r.check_in, r.check_out, g.first_name, g.email, rm.number AS room_number "
            . "FROM reservations r JOIN guests g ON g.id = r.guest_id JOIN rooms rm ON rm.id = r.room_id "
            . "LEFT JOIN arrival_reminders ar ON ar.reservation_id = r.id "
            . "WHERE r.status = 'confirmed' AND r.check_in = :arrival_date "
            . "AND g.email IS NOT NULL AND (ar.id IS NULL OR (ar.status = 'failed' AND ar.attempts < 3) "
            . "OR (ar.status = 'sending' AND ar.created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE))) "
            . 'ORDER BY r.id',
        );
        $statement->execute(['arrival_date' => $arrivalDate]);
        return $statement->fetchAll();
    }

    public function claim(int $reservationId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $insert = $this->pdo->prepare("INSERT IGNORE INTO arrival_reminders (reservation_id, status, attempts) VALUES (:id, 'sending', 1)");
            $insert->execute(['id' => $reservationId]);
            if ($insert->rowCount() === 1) {
                $this->pdo->commit();
                return true;
            }
            $select = $this->pdo->prepare(
                'SELECT status, attempts, created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 15 MINUTE) AS stale '
                . 'FROM arrival_reminders WHERE reservation_id = :id FOR UPDATE',
            );
            $select->execute(['id' => $reservationId]);
            $row = $select->fetch();
            if ($row !== false && (($row['status'] === 'failed' && (int) $row['attempts'] < 3)
                || ($row['status'] === 'sending' && (bool) $row['stale'] && (int) $row['attempts'] < 3))) {
                $update = $this->pdo->prepare("UPDATE arrival_reminders SET status = 'sending', attempts = attempts + 1 WHERE reservation_id = :id");
                $update->execute(['id' => $reservationId]);
                $this->pdo->commit();
                return true;
            }
            $this->pdo->commit();
            return false;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function complete(int $reservationId): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE arrival_reminders SET status = 'sent', sent_at = CURRENT_TIMESTAMP, last_error = NULL WHERE reservation_id = :id",
        );
        $statement->execute(['id' => $reservationId]);
    }

    public function fail(int $reservationId, string $error): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE arrival_reminders SET status = 'failed', last_error = :error WHERE reservation_id = :id",
        );
        $statement->execute(['id' => $reservationId, 'error' => mb_substr($error, 0, 500)]);
    }
}
