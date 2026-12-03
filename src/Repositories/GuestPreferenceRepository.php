<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class GuestPreferenceRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function find(int $userId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM guest_preferences WHERE user_id = :id');
        $statement->execute(['id' => $userId]);
        return $statement->fetch() ?: ['food_preferences' => '', 'birthday' => null, 'anniversary' => null, 'celebration_opt_in' => 0, 'messaging_consent' => 0, 'messaging_channel' => null, 'email_language' => 'sq'];
    }

    public function save(int $userId, ?string $food, ?string $birthday, ?string $anniversary, bool $consent, bool $messagingConsent = false, ?string $channel = null, string $emailLanguage = 'sq'): void
    {
        if (!in_array($emailLanguage, ['sq', 'en'], true)) $emailLanguage = 'sq';
        $statement = $this->pdo->prepare(
            'INSERT INTO guest_preferences (user_id, food_preferences, birthday, anniversary, celebration_opt_in, messaging_consent, messaging_channel, email_language) '
            . 'VALUES (:user_id, :food, :birthday, :anniversary, :consent, :messaging_consent, :messaging_channel, :email_language) ON DUPLICATE KEY UPDATE '
            . 'food_preferences = VALUES(food_preferences), birthday = VALUES(birthday), '
            . 'anniversary = VALUES(anniversary), celebration_opt_in = VALUES(celebration_opt_in), messaging_consent = VALUES(messaging_consent), messaging_channel = VALUES(messaging_channel), email_language = VALUES(email_language)',
        );
        $statement->execute([
            'user_id' => $userId, 'food' => $food, 'birthday' => $birthday,
            'anniversary' => $anniversary, 'consent' => $consent ? 1 : 0, 'messaging_consent' => $messagingConsent ? 1 : 0, 'messaging_channel' => $messagingConsent ? $channel : null, 'email_language' => $emailLanguage,
        ]);
    }
}
