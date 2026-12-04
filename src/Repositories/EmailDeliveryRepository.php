<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class EmailDeliveryRepository
{
    public function __construct(private PDO $pdo) {}

    /** Atomically reserves one delivery per reservation and event. */
    public function claim(int $reservationId, string $event, ?string $recipient, string $language, bool $retryFailed = false): bool
    {
        $statement = $this->pdo->prepare(
            "INSERT IGNORE INTO email_delivery_logs (reservation_id, event, recipient_email, language, status) "
            . "VALUES (:reservation_id, :event, :recipient, :language, 'sending')",
        );
        $statement->execute([
            'reservation_id' => $reservationId,
            'event' => $event,
            'recipient' => $recipient,
            'language' => $language,
        ]);
        if ($statement->rowCount() === 1) return true;
        if (!$retryFailed) return false;
        $retry = $this->pdo->prepare(
            "UPDATE email_delivery_logs SET status = 'sending', attempts = attempts + 1, recipient_email = :recipient, language = :language, error_message = NULL "
            . "WHERE reservation_id = :reservation_id AND event = :event AND status = 'failed'",
        );
        $retry->execute(['reservation_id' => $reservationId, 'event' => $event, 'recipient' => $recipient, 'language' => $language]);
        return $retry->rowCount() === 1;
    }

    public function sent(int $reservationId, string $event): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE email_delivery_logs SET status = 'sent', sent_at = CURRENT_TIMESTAMP, error_message = NULL "
            . 'WHERE reservation_id = :reservation_id AND event = :event',
        );
        $statement->execute(['reservation_id' => $reservationId, 'event' => $event]);
    }

    public function failed(int $reservationId, string $event, string $error): void
    {
        $safeError = preg_replace('/[\r\n\x00-\x1F]+/', ' ', $error) ?? 'Email delivery failed.';
        $statement = $this->pdo->prepare(
            "UPDATE email_delivery_logs SET status = 'failed', error_message = :error "
            . 'WHERE reservation_id = :reservation_id AND event = :event',
        );
        $statement->execute([
            'reservation_id' => $reservationId,
            'event' => $event,
            'error' => mb_substr($safeError, 0, 500),
        ]);
    }
}
