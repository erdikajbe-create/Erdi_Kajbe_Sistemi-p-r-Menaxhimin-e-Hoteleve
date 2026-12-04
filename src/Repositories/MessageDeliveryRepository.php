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

    public function claimOnce(int $reservationId, string $channel, string $event, string $key): bool
    {
        $q=$this->pdo->prepare("INSERT IGNORE INTO message_delivery_logs(reservation_id,channel,event,status,delivery_key) VALUES(:reservation,:channel,:event,'sending',:key)");
        $q->execute(['reservation'=>$reservationId,'channel'=>$channel,'event'=>$event,'key'=>$key]);
        if($q->rowCount()===1)return true;
        $retry=$this->pdo->prepare("UPDATE message_delivery_logs SET status='sending',attempts=attempts+1,error_message=NULL,provider_message_id=NULL WHERE delivery_key=:key AND status='failed'");
        $retry->execute(['key'=>$key]);return $retry->rowCount()===1;
    }

    public function sentOnce(string $key, ?string $providerId): void
    {
        $q=$this->pdo->prepare("UPDATE message_delivery_logs SET status='sent',provider_message_id=:provider,error_message=NULL WHERE delivery_key=:key");
        $q->execute(['provider'=>$providerId,'key'=>$key]);
    }

    public function failedOnce(string $key, string $error): void
    {
        $safe=preg_replace('/[\\r\\n\\x00-\\x1F]+/',' ',$error)??'Message provider delivery failed.';
        $q=$this->pdo->prepare("UPDATE message_delivery_logs SET status='failed',error_message=:error WHERE delivery_key=:key");
        $q->execute(['error'=>mb_substr($safe,0,500),'key'=>$key]);
    }
}
