<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class MessageDeliveryRepository
{
    public function __construct(private PDO $pdo) {}

    public function record(int $reservationId, string $channel, string $event, string $status, ?string $providerId = null, ?string $error = null): void
    {
        $statement = $this->pdo->prepare('INSERT INTO message_delivery_logs (reservation_id, channel, event, status, provider_message_id, error_message) VALUES (:reservation_id, :channel, :event, :status, :provider_id, :error)');
        $statement->execute(['reservation_id' => $reservationId, 'channel' => $channel, 'event' => $event, 'status' => $status, 'provider_id' => $providerId, 'error' => $error === null ? null : mb_substr($error, 0, 500)]);
    }
}
