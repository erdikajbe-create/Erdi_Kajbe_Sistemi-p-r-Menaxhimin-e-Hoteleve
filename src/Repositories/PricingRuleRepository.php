<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class PricingRuleRepository
{
    public function __construct(private PDO $pdo) {}

    /** @return list<array<string, mixed>> */
    public function all(): array
    {
        return $this->pdo->query(
            'SELECT p.*, rt.name AS room_type_name, u.name AS updated_by_name FROM pricing_rules p '
            . 'LEFT JOIN room_types rt ON rt.id = p.room_type_id LEFT JOIN users u ON u.id = p.updated_by '
            . 'ORDER BY p.priority DESC, p.name, p.id DESC',
        )->fetchAll();
    }

    /** @return array<string, mixed>|null */
    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare('SELECT * FROM pricing_rules WHERE id = :id');
        $statement->execute(['id' => $id]);
        return $statement->fetch() ?: null;
    }

    /** @param array<string, mixed> $data */
    public function create(array $data, int $actorId): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO pricing_rules (name, room_type_id, starts_on, ends_on, weekdays_mask, pricing_mode, price_value, priority, created_by, updated_by) '
            . 'VALUES (:name, :room_type_id, :starts_on, :ends_on, :weekdays_mask, :pricing_mode, :price_value, :priority, :created_by, :updated_by)',
        );
        $statement->execute($data + ['created_by' => $actorId, 'updated_by' => $actorId]);
        return (int) $this->pdo->lastInsertId();
    }

    /** @param array<string, mixed> $data */
    public function update(int $id, array $data, int $actorId): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE pricing_rules SET name = :name, room_type_id = :room_type_id, starts_on = :starts_on, '
            . 'ends_on = :ends_on, weekdays_mask = :weekdays_mask, pricing_mode = :pricing_mode, '
            . 'price_value = :price_value, priority = :priority, updated_by = :actor_id WHERE id = :id',
        );
        $statement->execute($data + ['actor_id' => $actorId, 'id' => $id]);
    }

    public function toggle(int $id, int $actorId): void
    {
        $statement = $this->pdo->prepare('UPDATE pricing_rules SET active = 1 - active, updated_by = :actor WHERE id = :id');
        $statement->execute(['actor' => $actorId, 'id' => $id]);
    }

    /** @return list<array<string, mixed>> */
    public function candidatesForStay(int $roomTypeId, string $checkIn, string $checkOut): array
    {
        $lastNight = (new \DateTimeImmutable($checkOut))->modify('-1 day')->format('Y-m-d');
        $statement = $this->pdo->prepare(
            'SELECT id, name, room_type_id, starts_on, ends_on, weekdays_mask, pricing_mode, price_value, priority '
            . 'FROM pricing_rules WHERE active = 1 AND starts_on <= :last_night AND ends_on >= :check_in '
            . 'AND (room_type_id IS NULL OR room_type_id = :room_type_id) ORDER BY priority DESC, id DESC',
        );
        $statement->execute(['last_night' => $lastNight, 'check_in' => $checkIn, 'room_type_id' => $roomTypeId]);
        return $statement->fetchAll();
    }

    /** @param list<array<string, mixed>> $nightlyRates */
    public function replaceReservationRates(int $reservationId, array $nightlyRates): void
    {
        $delete = $this->pdo->prepare('DELETE FROM reservation_nightly_prices WHERE reservation_id = :id');
        $delete->execute(['id' => $reservationId]);
        $insert = $this->pdo->prepare(
            'INSERT INTO reservation_nightly_prices '
            . '(reservation_id, stay_date, base_rate, applied_rate, pricing_rule_id, rule_name_snapshot, rule_mode_snapshot, rule_value_snapshot, rule_priority_snapshot) '
            . 'VALUES (:reservation_id, :stay_date, :base_rate, :applied_rate, :pricing_rule_id, :rule_name, :rule_mode, :rule_value, :rule_priority)',
        );
        foreach ($nightlyRates as $rate) {
            $insert->execute([
                'reservation_id' => $reservationId,
                'stay_date' => $rate['date'],
                'base_rate' => $rate['base_rate'],
                'applied_rate' => $rate['rate'],
                'pricing_rule_id' => $rate['rule_id'],
                'rule_name' => $rate['rule_name'],
                'rule_mode' => $rate['rule_mode'],
                'rule_value' => $rate['rule_value'],
                'rule_priority' => $rate['rule_priority'],
            ]);
        }
    }

    /** @return list<array<string, mixed>> */
    public function nightlyRates(int $reservationId): array
    {
        $statement = $this->pdo->prepare(
            'SELECT stay_date, base_rate, applied_rate, pricing_rule_id, rule_name_snapshot, '
            . 'rule_mode_snapshot, rule_value_snapshot, rule_priority_snapshot '
            . 'FROM reservation_nightly_prices WHERE reservation_id = :id ORDER BY stay_date',
        );
        $statement->execute(['id' => $reservationId]);
        return $statement->fetchAll();
    }
}
