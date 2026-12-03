<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class SurveyRepository
{
    public function __construct(private PDO $pdo) {}

    public function issue(int $reservationId): ?string
    {
        $token = bin2hex(random_bytes(32));
        $statement = $this->pdo->prepare('INSERT IGNORE INTO reservation_survey_tokens (reservation_id, token_hash, expires_at) SELECT id, :hash, DATE_ADD(UTC_TIMESTAMP(), INTERVAL 30 DAY) FROM reservations WHERE id = :id AND status = \'checked_out\'');
        $statement->execute(['hash' => hash('sha256', $token), 'id' => $reservationId]);
        return $statement->rowCount() === 1 ? $token : null;
    }

    public function reservationIdFor(string $token, bool $lock = false): ?int
    {
        if (preg_match('/^[a-f0-9]{64}$/', $token) !== 1) return null;
        $statement = $this->pdo->prepare('SELECT reservation_id FROM reservation_survey_tokens WHERE token_hash = :hash AND completed_at IS NULL AND expires_at > UTC_TIMESTAMP()' . ($lock ? ' FOR UPDATE' : ''));
        $statement->execute(['hash' => hash('sha256', $token)]);
        $value = $statement->fetchColumn();
        return $value === false ? null : (int) $value;
    }

    public function complete(string $token, int $reservationId): void
    {
        $statement = $this->pdo->prepare('UPDATE reservation_survey_tokens SET completed_at = UTC_TIMESTAMP() WHERE reservation_id = :id AND token_hash = :hash AND completed_at IS NULL AND expires_at > UTC_TIMESTAMP()');
        $statement->execute(['id' => $reservationId, 'hash' => hash('sha256', $token)]);
        if ($statement->rowCount() !== 1) throw new \RuntimeException('Lidhja e pyetësorit ka skaduar ose është përdorur.');
    }
}
