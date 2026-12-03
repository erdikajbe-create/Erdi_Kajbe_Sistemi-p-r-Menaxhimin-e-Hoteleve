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
            "SELECT r.id, r.code, r.check_in, r.check_out, g.first_name, g.email, rm.number AS room_number, "
            . "COALESCE(gp.email_language, 'sq') AS email_language "
            . "FROM reservations r JOIN guests g ON g.id = r.guest_id JOIN rooms rm ON rm.id = r.room_id "
            . "LEFT JOIN guest_preferences gp ON gp.user_id = g.user_id "
            . "LEFT JOIN arrival_reminders ar ON ar.reservation_id = r.id "
            . "WHERE r.status = 'confirmed' AND r.check_in = :arrival_date "
            . "AND ar.id IS NULL "
            . 'ORDER BY r.id',
        );
        $statement->execute(['arrival_date' => $arrivalDate]);
        return $statement->fetchAll();
    }

    public function claim(int $reservationId, string $recipientEmail): bool
    {
        $insert = $this->pdo->prepare("INSERT IGNORE INTO arrival_reminders (reservation_id, recipient_email, status, attempts) VALUES (:id, :email, 'sending', 1)");
        $insert->execute(['id' => $reservationId, 'email' => $recipientEmail]);
        return $insert->rowCount() === 1;
    }

    public function complete(int $reservationId): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE arrival_reminders SET status = 'sent', sent_at = CURRENT_TIMESTAMP, last_error = NULL, updated_at = CURRENT_TIMESTAMP WHERE reservation_id = :id",
        );
        $statement->execute(['id' => $reservationId]);
    }

    public function fail(int $reservationId, string $error): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE arrival_reminders SET status = 'failed', last_error = :error, updated_at = CURRENT_TIMESTAMP WHERE reservation_id = :id",
        );
        $statement->execute(['id' => $reservationId, 'error' => mb_substr($error, 0, 500)]);
    }
}
