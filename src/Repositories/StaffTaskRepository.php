<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class StaffTaskRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function tasks(?int $assigneeId = null): array
    {
        $sql = 'SELECT t.*, r.number AS room_number, u.name AS assignee_name FROM staff_tasks t '
            . 'LEFT JOIN rooms r ON r.id = t.room_id LEFT JOIN users u ON u.id = t.assigned_to ';
        if ($assigneeId !== null) $sql .= 'WHERE t.assigned_to = :assignee_id ';
        $sql .= "ORDER BY (t.status IN ('done','cancelled')), t.due_at IS NULL, t.due_at, t.id DESC LIMIT 300";
        $statement = $this->pdo->prepare($sql);
        $statement->execute($assigneeId === null ? [] : ['assignee_id' => $assigneeId]);
        return $statement->fetchAll();
    }

    public function shifts(?int $userId = null): array
    {
        $sql = 'SELECT s.*, u.name AS staff_name, u.role FROM staff_shifts s JOIN users u ON u.id = s.user_id ';
        if ($userId !== null) $sql .= 'WHERE s.user_id = :user_id ';
        $sql .= 'ORDER BY s.starts_at DESC LIMIT 300';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($userId === null ? [] : ['user_id' => $userId]);
        return $statement->fetchAll();
    }

    public function createTask(array $data): int
    {
        $statement = $this->pdo->prepare(
            "INSERT INTO staff_tasks (room_id, task_type, title, details, priority, due_at, assigned_to, created_by) "
            . 'VALUES (:room_id, :task_type, :title, :details, :priority, :due_at, :assigned_to, :created_by)',
        );
        $statement->execute($data);
        $id = (int) $this->pdo->lastInsertId();
        $history = $this->pdo->prepare("INSERT INTO staff_task_history (task_id, actor_id, new_status) VALUES (:id, :actor, 'open')");
        $history->execute(['id' => $id, 'actor' => $data['created_by']]);
        return $id;
    }

    public function createShift(array $data): int
    {
        $conflict = $this->pdo->prepare(
            'SELECT COUNT(*) FROM staff_shifts WHERE user_id = :user_id '
            . 'AND starts_at < :ends_at AND ends_at > :starts_at',
        );
        $conflict->execute(['user_id' => $data['user_id'], 'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at']]);
        if ((int) $conflict->fetchColumn() > 0) return 0;
        $statement = $this->pdo->prepare(
            'INSERT INTO staff_shifts (user_id, starts_at, ends_at, notes, created_by) '
            . 'VALUES (:user_id, :starts_at, :ends_at, :notes, :created_by)',
        );
        $statement->execute($data);
        return (int) $this->pdo->lastInsertId();
    }

    public function changeStatus(int $id, string $status, int $actorId, ?int $assignedUserId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $select = $this->pdo->prepare('SELECT status, assigned_to FROM staff_tasks WHERE id = :id FOR UPDATE');
            $select->execute(['id' => $id]);
            $task = $select->fetch();
            if ($task === false) { $this->pdo->commit(); return false; }
            $allowed = match ($task['status']) {
                'open' => ['in_progress', 'done', 'cancelled'],
                'in_progress' => ['open', 'done', 'cancelled'],
                default => [],
            };
            if (!in_array($status, $allowed, true)) { $this->pdo->commit(); return false; }
            if ($assignedUserId !== null && (int) $task['assigned_to'] !== $assignedUserId) { $this->pdo->commit(); return false; }
            $update = $this->pdo->prepare(
                "UPDATE staff_tasks SET status = :status, completed_at = IF(:is_done = 1, CURRENT_TIMESTAMP, NULL) WHERE id = :id",
            );
            $update->execute(['status' => $status, 'is_done' => $status === 'done' ? 1 : 0, 'id' => $id]);
            $history = $this->pdo->prepare(
                'INSERT INTO staff_task_history (task_id, actor_id, previous_status, new_status) VALUES (:id, :actor, :before, :after)',
            );
            $history->execute(['id' => $id, 'actor' => $actorId, 'before' => $task['status'], 'after' => $status]);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }
}
