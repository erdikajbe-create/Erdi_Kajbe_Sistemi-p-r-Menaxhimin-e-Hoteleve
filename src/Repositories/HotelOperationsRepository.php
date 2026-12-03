<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class HotelOperationsRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function inventory(): array
    {
        return $this->pdo->query(
            'SELECT i.*, r.number AS room_number, u.name AS checked_by_name FROM room_inventory_items i '
            . 'LEFT JOIN rooms r ON r.id = i.room_id LEFT JOIN users u ON u.id = i.checked_by '
            . 'ORDER BY i.room_number_snapshot, i.item_name',
        )->fetchAll();
    }

    public function saveInventory(?int $id, int $roomId, string $roomNumber, string $name, int $quantity, string $condition, int $actorId): void
    {
        $this->pdo->beginTransaction();
        try {
            if ($id !== null) {
                $select = $this->pdo->prepare('SELECT * FROM room_inventory_items WHERE id = :id FOR UPDATE');
                $select->execute(['id' => $id]);
                $before = $select->fetch();
                if ($before === false) throw new \RuntimeException('Inventory item not found.');
                $update = $this->pdo->prepare(
                    'UPDATE room_inventory_items SET room_id = :room_id, room_number_snapshot = :room_number, '
                    . 'item_name = :name, quantity = :quantity, item_condition = :condition, checked_by = :actor WHERE id = :id',
                );
                $update->execute(['room_id' => $roomId, 'room_number' => $roomNumber, 'name' => $name, 'quantity' => $quantity, 'condition' => $condition, 'actor' => $actorId, 'id' => $id]);
                $itemId = $id;
                $oldQty = (int) $before['quantity'];
                $oldCondition = $before['item_condition'];
            } else {
                $insert = $this->pdo->prepare(
                    'INSERT INTO room_inventory_items (room_id, room_number_snapshot, item_name, quantity, item_condition, checked_by) '
                    . 'VALUES (:room_id, :room_number, :name, :quantity, :condition, :actor)',
                );
                $insert->execute(['room_id' => $roomId, 'room_number' => $roomNumber, 'name' => $name, 'quantity' => $quantity, 'condition' => $condition, 'actor' => $actorId]);
                $itemId = (int) $this->pdo->lastInsertId();
                $oldQty = 0;
                $oldCondition = 'good';
            }
            if ($oldQty !== $quantity || $oldCondition !== $condition) {
                $history = $this->pdo->prepare(
                    'INSERT INTO room_inventory_history (item_id, room_number_snapshot, actor_id, previous_quantity, new_quantity, previous_condition, new_condition) '
                    . 'VALUES (:id, :room, :actor, :old_qty, :new_qty, :old_condition, :new_condition)',
                );
                $history->execute(['id' => $itemId, 'room' => $roomNumber, 'actor' => $actorId, 'old_qty' => $oldQty, 'new_qty' => $quantity, 'old_condition' => $oldCondition, 'new_condition' => $condition]);
            }
            $this->pdo->commit();
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function lostFound(): array
    {
        return $this->pdo->query(
            'SELECT lf.*, u.name AS reporter_name FROM lost_found_items lf LEFT JOIN users u ON u.id = lf.reported_by '
            . 'ORDER BY (lf.status = \'active\') DESC, lf.found_at DESC, lf.id DESC LIMIT 300',
        )->fetchAll();
    }

    public function reportLostFound(string $type, string $description, string $location, string $foundAt, int $actorId): int
    {
        $this->pdo->beginTransaction();
        try {
            $statement = $this->pdo->prepare(
                'INSERT INTO lost_found_items (item_type, description, location, found_at, reported_by) '
                . 'VALUES (:type, :description, :location, :found_at, :actor)',
            );
            $statement->execute(['type' => $type, 'description' => $description, 'location' => $location, 'found_at' => $foundAt, 'actor' => $actorId]);
            $id = (int) $this->pdo->lastInsertId();
            $history = $this->pdo->prepare("INSERT INTO lost_found_history (item_id, actor_id, new_status) VALUES (:id, :actor, 'active')");
            $history->execute(['id' => $id, 'actor' => $actorId]);
            $this->pdo->commit();
            return $id;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function changeLostFoundStatus(int $id, string $status, ?string $claimantName, int $actorId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare('SELECT status FROM lost_found_items WHERE id = :id FOR UPDATE');
            $select->execute(['id' => $id]);
            $before = $select->fetchColumn();
            if ($before === false) { $this->pdo->commit(); return false; }
            $update = $this->pdo->prepare(
                'UPDATE lost_found_items SET status = :status, claimant_name = :claimant, '
                . "returned_at = IF(:returned = 1, CURRENT_TIMESTAMP, NULL) WHERE id = :id",
            );
            $update->execute(['status' => $status, 'claimant' => $claimantName, 'returned' => $status === 'returned' ? 1 : 0, 'id' => $id]);
            if ($before !== $status) {
                $history = $this->pdo->prepare('INSERT INTO lost_found_history (item_id, actor_id, previous_status, new_status) VALUES (:id, :actor, :before, :after)');
                $history->execute(['id' => $id, 'actor' => $actorId, 'before' => $before, 'after' => $status]);
            }
            $this->pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }
}
