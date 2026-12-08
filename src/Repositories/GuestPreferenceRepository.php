<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;
use Throwable;

final readonly class GuestPreferenceRepository
{
    public function __construct(
        private PDO $pdo,
        private ?AuditLogRepository $audit = null,
    ) {
    }

    public function find(int $userId): array
    {
        $statement = $this->pdo->prepare('SELECT * FROM guest_preferences WHERE user_id = :id');
        $statement->execute(['id' => $userId]);

        return $statement->fetch() ?: [
            'food_preferences' => '',
            'birthday' => null,
            'anniversary' => null,
            'celebration_opt_in' => 0,
            'messaging_consent' => 0,
            'messaging_channel' => null,
            'email_language' => 'sq',
            'pillow_type' => null,
            'room_temperature' => null,
            'allergies' => null,
            'housekeeping_preference' => null,
            'service_schedule' => null,
            'other_preferences' => null,
            'share_preferences' => 0,
        ];
    }

    public function save(
        int $userId,
        ?string $food,
        ?string $birthday,
        ?string $anniversary,
        bool $consent,
        bool $messagingConsent = false,
        ?string $channel = null,
        string $emailLanguage = 'sq',
        array $stay = [],
        ?int $actorId = null,
    ): void {
        if (!in_array($emailLanguage, ['sq', 'en'], true)) {
            $emailLanguage = 'sq';
        }

        if ($stay === []) {
            $this->transaction(function () use (
                $userId,
                $food,
                $birthday,
                $anniversary,
                $consent,
                $messagingConsent,
                $channel,
                $emailLanguage,
                $actorId,
            ): void {
                $previous = $this->find($userId);
                $statement = $this->pdo->prepare(
                    'INSERT INTO guest_preferences '
                    . '(user_id,food_preferences,birthday,anniversary,celebration_opt_in,messaging_consent,messaging_channel,email_language) '
                    . 'VALUES (:user_id,:food,:birthday,:anniversary,:consent,:messaging_consent,:messaging_channel,:email_language) '
                    . 'ON DUPLICATE KEY UPDATE food_preferences=VALUES(food_preferences),birthday=VALUES(birthday),'
                    . 'anniversary=VALUES(anniversary),celebration_opt_in=VALUES(celebration_opt_in),'
                    . 'messaging_consent=VALUES(messaging_consent),messaging_channel=VALUES(messaging_channel),'
                    . 'email_language=VALUES(email_language)',
                );
                $statement->execute([
                    'user_id' => $userId,
                    'food' => $food,
                    'birthday' => $birthday,
                    'anniversary' => $anniversary,
                    'consent' => $consent ? 1 : 0,
                    'messaging_consent' => $messagingConsent ? 1 : 0,
                    'messaging_channel' => $messagingConsent ? $channel : null,
                    'email_language' => $emailLanguage,
                ]);

                if (($previous['food_preferences'] ?: null) !== $food) {
                    $this->purgePreparationTasks(
                        $userId,
                        $actorId,
                        true,
                        'guest.preparation_preference_changed',
                    );
                }
            });
            return;
        }

        $this->transaction(function () use (
            $userId,
            $food,
            $birthday,
            $anniversary,
            $consent,
            $messagingConsent,
            $channel,
            $emailLanguage,
            $stay,
            $actorId,
        ): void {
            $previous = $this->find($userId);
            $share = !empty($stay['share_preferences']);
            $statement = $this->pdo->prepare(
                'INSERT INTO guest_preferences '
                . '(user_id,food_preferences,birthday,anniversary,celebration_opt_in,messaging_consent,messaging_channel,email_language,'
                . 'pillow_type,room_temperature,allergies,housekeeping_preference,service_schedule,other_preferences,share_preferences) '
                . 'VALUES (:user_id,:food,:birthday,:anniversary,:consent,:messaging_consent,:messaging_channel,:email_language,'
                . ':pillow,:temperature,:allergies,:housekeeping,:schedule,:other,:share) '
                . 'ON DUPLICATE KEY UPDATE food_preferences=VALUES(food_preferences),birthday=VALUES(birthday),'
                . 'anniversary=VALUES(anniversary),celebration_opt_in=VALUES(celebration_opt_in),'
                . 'messaging_consent=VALUES(messaging_consent),messaging_channel=VALUES(messaging_channel),'
                . 'email_language=VALUES(email_language),pillow_type=VALUES(pillow_type),'
                . 'room_temperature=VALUES(room_temperature),allergies=VALUES(allergies),'
                . 'housekeeping_preference=VALUES(housekeeping_preference),service_schedule=VALUES(service_schedule),'
                . 'other_preferences=VALUES(other_preferences),share_preferences=VALUES(share_preferences)',
            );
            $statement->execute([
                'user_id' => $userId,
                'food' => $food,
                'birthday' => $birthday,
                'anniversary' => $anniversary,
                'consent' => $consent ? 1 : 0,
                'messaging_consent' => $messagingConsent ? 1 : 0,
                'messaging_channel' => $messagingConsent ? $channel : null,
                'email_language' => $emailLanguage,
                'pillow' => $stay['pillow_type'] ?? null,
                'temperature' => $stay['room_temperature'] ?? null,
                'allergies' => $stay['allergies'] ?? null,
                'housekeeping' => $stay['housekeeping_preference'] ?? null,
                'schedule' => $stay['service_schedule'] ?? null,
                'other' => $stay['other_preferences'] ?? null,
                'share' => $share ? 1 : 0,
            ]);

            if (!$share) {
                $this->purgePreparationTasks(
                    $userId,
                    $actorId,
                    (int) ($previous['share_preferences'] ?? 0) === 1,
                    'guest.preparation_preferences_revoked',
                );
            }
        });
    }

    public function clearStayPreferences(int $userId, ?int $actorId = null): void
    {
        $this->transaction(function () use ($userId, $actorId): void {
            $this->pdo->prepare(
                'UPDATE guest_preferences SET food_preferences=NULL,pillow_type=NULL,room_temperature=NULL,'
                . 'allergies=NULL,housekeeping_preference=NULL,service_schedule=NULL,other_preferences=NULL,'
                . 'share_preferences=0 WHERE user_id=:id',
            )->execute(['id' => $userId]);

            $this->purgePreparationTasks($userId, $actorId, true, 'guest.preparation_preferences_revoked');
        });
    }

    public function forStaffPreparation(int $userId): array
    {
        $preferences = $this->find($userId);

        return (int) ($preferences['share_preferences'] ?? 0) === 1 ? $preferences : [];
    }

    private function purgePreparationTasks(
        int $userId,
        ?int $actorId,
        bool $recordChange,
        string $action,
    ): void
    {
        $query = $this->pdo->prepare(
            'SELECT g.id, COUNT(t.id) AS task_count FROM guests g '
            . 'LEFT JOIN reservations r ON r.guest_id=g.id '
            . 'LEFT JOIN guest_preparation_tasks t ON t.reservation_id=r.id '
            . 'WHERE g.user_id=:user_id GROUP BY g.id',
        );
        $query->execute(['user_id' => $userId]);
        $guest = $query->fetch();
        if ($guest === false) {
            return;
        }

        $taskCount = (int) $guest['task_count'];
        $this->pdo->prepare(
            'DELETE t FROM guest_preparation_tasks t '
            . 'JOIN reservations r ON r.id=t.reservation_id '
            . 'JOIN guests g ON g.id=r.guest_id WHERE g.user_id=:user_id',
        )->execute(['user_id' => $userId]);

        if ($this->audit !== null && ($recordChange || $taskCount > 0)) {
            $this->audit->record(
                $actorId,
                $action,
                'guest',
                (int) $guest['id'],
                ['preparation_task_count' => $taskCount],
                ['preparation_task_count' => 0],
            );
        }
    }

    private function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();

        try {
            $result = $callback();
            $this->pdo->commit();

            return $result;
        } catch (Throwable $exception) {
            if ($this->pdo->inTransaction()) {
                $this->pdo->rollBack();
            }
            throw $exception;
        }
    }
}
