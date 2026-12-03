<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class HotelMapRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(bool $includePrivate = false): array
    {
        $sql = 'SELECT * FROM hotel_map_locations ' . ($includePrivate ? '' : 'WHERE is_public = 1 ')
            . 'ORDER BY floor_label, sort_order, title';
        return $this->pdo->query($sql)->fetchAll();
    }

    public function save(?int $id, array $data, int $actorId): void
    {
        if ($id === null) {
            $statement = $this->pdo->prepare(
                'INSERT INTO hotel_map_locations (title, description, floor_label, x_percent, y_percent, icon, is_public, created_by) '
                . 'VALUES (:title, :description, :floor, :x, :y, :icon, :public, :actor)',
            );
            $statement->execute($data + ['actor' => $actorId]);
        } else {
            $statement = $this->pdo->prepare(
                'UPDATE hotel_map_locations SET title = :title, description = :description, floor_label = :floor, '
                . 'x_percent = :x, y_percent = :y, icon = :icon, is_public = :public WHERE id = :id',
            );
            $statement->execute($data + ['id' => $id]);
        }
    }

    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM hotel_map_locations WHERE id = :id');
        $statement->execute(['id' => $id]);
    }
}
