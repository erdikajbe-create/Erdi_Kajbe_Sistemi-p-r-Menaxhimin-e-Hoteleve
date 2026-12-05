<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class RoomTypeRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function all(): array
    {
        $statement = $this->pdo->query(
            'SELECT id, name, name_en, description, description_en, image_path, base_price, capacity FROM room_types ORDER BY name',
        );
        $types = $statement->fetchAll();
        $amenities = $this->pdo->query(
            'SELECT art.room_type_id, a.id, a.name, a.name_en FROM amenity_room_type art '
            . 'JOIN amenities a ON a.id = art.amenity_id ORDER BY a.name',
        )->fetchAll();
        $byType = [];

        foreach ($amenities as $amenity) {
            $byType[(int) $amenity['room_type_id']][] = $amenity;
        }

        foreach ($types as &$type) {
            $type['amenities'] = $byType[(int) $type['id']] ?? [];
        }
        unset($type);

        return $types;
    }

    /** Room types backed by at least one physical room; used on public booking pages. */
    public function publicAll(): array
    {
        $statement=$this->pdo->query('SELECT id,name,name_en,description,description_en,image_path,base_price,capacity FROM room_types rt WHERE EXISTS (SELECT 1 FROM rooms r WHERE r.room_type_id=rt.id) ORDER BY base_price,name');$types=$statement->fetchAll();$amenities=$this->pdo->query('SELECT art.room_type_id,a.id,a.name,a.name_en FROM amenity_room_type art JOIN amenities a ON a.id=art.amenity_id ORDER BY a.name')->fetchAll();$byType=[];foreach($amenities as $amenity)$byType[(int)$amenity['room_type_id']][]=$amenity;foreach($types as &$type)$type['amenities']=$byType[(int)$type['id']]??[];unset($type);return $types;
    }

    public function find(int $id): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, name, name_en, description, description_en, image_path, base_price, capacity FROM room_types WHERE id = :id',
        );
        $statement->execute(['id' => $id]);
        $type = $statement->fetch();

        if ($type === false) {
            return null;
        }

        $statement = $this->pdo->prepare(
            'SELECT a.id, a.name, a.name_en FROM amenities a '
            . 'JOIN amenity_room_type art ON art.amenity_id = a.id '
            . 'WHERE art.room_type_id = :id ORDER BY a.name',
        );
        $statement->execute(['id' => $id]);
        $type['amenities'] = $statement->fetchAll();

        return $type;
    }

    public function findPublic(int $id): ?array {$type=$this->find($id);if($type===null)return null;$q=$this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM rooms WHERE room_type_id=:id)');$q->execute(['id'=>$id]);return (bool)$q->fetchColumn()?$type:null;}

    public function create(string $name, ?string $nameEn, ?string $description, ?string $descriptionEn, ?string $imagePath, string $price, int $capacity): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO room_types (name, name_en, description, description_en, image_path, base_price, capacity) '
            . 'VALUES (:name, :name_en, :description, :description_en, :image_path, :base_price, :capacity)',
        );
        $statement->execute([
            'name' => $name,
            'name_en' => $nameEn,
            'description' => $description,
            'description_en' => $descriptionEn,
            'image_path' => $imagePath,
            'base_price' => $price,
            'capacity' => $capacity,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function update(int $id, string $name, ?string $nameEn, ?string $description, ?string $descriptionEn, ?string $imagePath, string $price, int $capacity): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE room_types SET name = :name, name_en = :name_en, description = :description, description_en = :description_en, '
            . 'image_path = :image_path, base_price = :base_price, capacity = :capacity WHERE id = :id',
        );
        $statement->execute([
            'name' => $name,
            'name_en' => $nameEn,
            'description' => $description,
            'description_en' => $descriptionEn,
            'image_path' => $imagePath,
            'base_price' => $price,
            'capacity' => $capacity,
            'id' => $id,
        ]);
    }

    public function delete(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM room_types WHERE id = :id');
        $statement->execute(['id' => $id]);
    }

    public function setAmenities(int $id, array $amenityIds): void
    {
        $delete = $this->pdo->prepare('DELETE FROM amenity_room_type WHERE room_type_id = :id');
        $delete->execute(['id' => $id]);

        $insert = $this->pdo->prepare(
            'INSERT INTO amenity_room_type (amenity_id, room_type_id) VALUES (:amenity_id, :room_type_id)',
        );
        foreach (array_unique($amenityIds) as $amenityId) {
            $insert->execute(['amenity_id' => (int) $amenityId, 'room_type_id' => $id]);
        }
    }

    public function amenities(): array
    {
        return $this->pdo->query('SELECT id, name, name_en FROM amenities ORDER BY name')->fetchAll();
    }

    public function createAmenity(string $name, ?string $nameEn): void
    {
        $statement = $this->pdo->prepare('INSERT INTO amenities (name, name_en) VALUES (:name, :name_en)');
        $statement->execute(['name' => $name, 'name_en' => $nameEn]);
    }

    public function updateAmenity(int $id, string $name, ?string $nameEn): void
    {
        $statement = $this->pdo->prepare('UPDATE amenities SET name = :name, name_en = :name_en WHERE id = :id');
        $statement->execute(['name' => $name, 'name_en' => $nameEn, 'id' => $id]);
    }

    public function deleteAmenity(int $id): void
    {
        $statement = $this->pdo->prepare('DELETE FROM amenities WHERE id = :id');
        $statement->execute(['id' => $id]);
    }
}
