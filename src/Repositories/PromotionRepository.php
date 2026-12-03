<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use HotelHub\Core\Money;
use PDO;

final readonly class PromotionRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        return $this->pdo->query(
            'SELECT p.*, rt.name AS room_type_name FROM promotions p '
            . 'LEFT JOIN room_types rt ON rt.id = p.room_type_id ORDER BY p.created_at DESC, p.id DESC',
        )->fetchAll();
    }

    public function create(array $data, int $actorId): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO promotions (name, discount_type, discount_value, starts_on, ends_on, min_nights, room_type_id, created_by) '
            . 'VALUES (:name, :discount_type, :discount_value, :starts_on, :ends_on, :min_nights, :room_type_id, :created_by)',
        );
        $statement->execute($data + ['created_by' => $actorId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function toggle(int $id): void
    {
        $statement = $this->pdo->prepare('UPDATE promotions SET active = IF(active = 1, 0, 1) WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    /** @return array{id:int,name:string,discount_amount:string,discount_percent:string}|null */
    public function bestForStay(int $roomTypeId, string $checkIn, string $checkOut, string $subtotal): ?array
    {
        $lastNight = (new \DateTimeImmutable($checkOut))->modify('-1 day')->format('Y-m-d');
        $nights = (int) (new \DateTimeImmutable($checkIn))->diff(new \DateTimeImmutable($checkOut))->days;
        $statement = $this->pdo->prepare(
            'SELECT id, name, discount_type, discount_value FROM promotions '
            . 'WHERE active = 1 AND starts_on <= :check_in AND ends_on >= :last_night '
            . 'AND min_nights <= :nights AND (room_type_id IS NULL OR room_type_id = :room_type_id) '
            . 'ORDER BY id',
        );
        $statement->execute([
            'check_in' => $checkIn, 'last_night' => $lastNight,
            'nights' => $nights, 'room_type_id' => $roomTypeId,
        ]);

        $best = null;
        foreach ($statement->fetchAll() as $row) {
            $amount = $row['discount_type'] === 'percent'
                ? bcdiv(bcmul($subtotal, (string) $row['discount_value'], 2), '100', 2)
                : Money::normalize((string) $row['discount_value']);
            if (Money::compare($amount, $subtotal) > 0) {
                $amount = $subtotal;
            }
            if ($best === null || Money::compare($amount, $best['discount_amount']) > 0) {
                $best = [
                    'id' => (int) $row['id'],
                    'name' => (string) $row['name'],
                    'discount_amount' => $amount,
                    'discount_percent' => $subtotal === '0.00' ? '0.00' : bcdiv(bcmul($amount, '100', 2), $subtotal, 2),
                ];
            }
        }
        return $best;
    }
}
