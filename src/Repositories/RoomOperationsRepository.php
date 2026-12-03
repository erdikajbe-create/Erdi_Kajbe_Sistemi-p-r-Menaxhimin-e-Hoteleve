<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class RoomOperationsRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function lockRoom(int $roomId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT r.id, r.number, r.status, COALESCE(h.status, \'ready\') AS housekeeping_status '
            . 'FROM rooms r LEFT JOIN room_housekeeping h ON h.room_id = r.id WHERE r.id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $roomId]);
        $room = $statement->fetch();

        return $room === false ? null : $room;
    }

    public function rooms(): array
    {
        return $this->pdo->query(
            'SELECT r.id, r.number, r.floor, r.status, COALESCE(h.status, \'ready\') AS housekeeping_status, '
            . 'rt.name AS room_type_name, '
            . '(SELECT COUNT(*) FROM maintenance_issues mi WHERE mi.room_id = r.id '
            . "AND mi.status IN ('open','in_progress')) AS active_maintenance_count "
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'LEFT JOIN room_housekeeping h ON h.room_id = r.id ORDER BY r.number',
        )->fetchAll();
    }

    public function maintenanceIssues(): array
    {
        return $this->pdo->query(
            'SELECT mi.id, mi.room_id, r.number AS room_number, mi.description, mi.priority, mi.status, '
            . 'mi.created_at, mi.updated_at, mi.resolved_at, reporter.name AS reporter_name, assignee.name AS assignee_name '
            . 'FROM maintenance_issues mi JOIN rooms r ON r.id = mi.room_id '
            . 'LEFT JOIN users reporter ON reporter.id = mi.reported_by '
            . 'LEFT JOIN users assignee ON assignee.id = mi.assigned_to '
            . 'ORDER BY FIELD(mi.status, \'open\', \'in_progress\', \'resolved\', \'cancelled\'), '
            . 'FIELD(mi.priority, \'urgent\', \'high\', \'normal\', \'low\'), mi.created_at DESC LIMIT 200',
        )->fetchAll();
    }

    public function housekeepingHistory(): array
    {
        return $this->pdo->query(
            'SELECT room_number, previous_status, new_status, reason, changed_at, u.name AS changed_by_name '
            . 'FROM housekeeping_history h LEFT JOIN users u ON u.id = h.changed_by '
            . 'ORDER BY h.changed_at DESC, h.id DESC LIMIT 50',
        )->fetchAll();
    }

    public function hasActiveStay(int $roomId): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT EXISTS(SELECT 1 FROM reservations WHERE room_id = :id AND status = 'checked_in')",
        );
        $statement->execute(['id' => $roomId]);

        return (bool) $statement->fetchColumn();
    }

    public function hasActiveMaintenance(int $roomId): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT EXISTS(SELECT 1 FROM maintenance_issues WHERE room_id = :id AND status IN ('open','in_progress'))",
        );
        $statement->execute(['id' => $roomId]);

        return (bool) $statement->fetchColumn();
    }

    public function isStaff(int $userId): bool
    {
        $statement = $this->pdo->prepare(
            "SELECT EXISTS(SELECT 1 FROM users WHERE id = :id AND role IN ('admin','receptionist','housekeeping','maintenance'))",
        );
        $statement->execute(['id' => $userId]);

        return (bool) $statement->fetchColumn();
    }

    public function updateRoomStatus(int $roomId, string $status): void
    {
        $statement = $this->pdo->prepare('UPDATE rooms SET status = :status WHERE id = :id');
        $statement->execute(['status' => $status, 'id' => $roomId]);
    }

    public function updateHousekeepingStatus(int $roomId, string $status): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO room_housekeeping (room_id, status) VALUES (:id, :status) '
            . 'ON DUPLICATE KEY UPDATE status = VALUES(status)',
        );
        $statement->execute(['status' => $status, 'id' => $roomId]);
    }

    public function markNeedsCleaningAfterCheckout(int $roomId, int $actorId): ?array
    {
        $room = $this->lockRoom($roomId);
        if ($room === null) {
            return null;
        }

        $previous = (string) $room['housekeeping_status'];
        if ($previous !== 'needs_cleaning') {
            $this->updateHousekeepingStatus($roomId, 'needs_cleaning');
            $this->recordHousekeepingChange(
                $roomId,
                (string) $room['number'],
                $previous,
                'needs_cleaning',
                $actorId,
                'Check-out',
            );
        }

        $nextRoomStatus = $this->hasActiveMaintenance($roomId) ? 'maintenance' : 'cleaning';
        $this->updateRoomStatus($roomId, $nextRoomStatus);

        return [
            'previous_room_status' => (string) $room['status'],
            'room_status' => $nextRoomStatus,
            'previous_housekeeping_status' => $previous,
            'housekeeping_status' => 'needs_cleaning',
            'room_number' => (string) $room['number'],
        ];
    }

    public function recordHousekeepingChange(
        int $roomId,
        string $roomNumber,
        string $previous,
        string $next,
        ?int $actorId,
        string $reason,
    ): void {
        $statement = $this->pdo->prepare(
            'INSERT INTO housekeeping_history (room_id, room_number, previous_status, new_status, changed_by, reason) '
            . 'VALUES (:room_id, :room_number, :previous, :next, :changed_by, :reason)',
        );
        $statement->execute([
            'room_id' => $roomId,
            'room_number' => $roomNumber,
            'previous' => $previous,
            'next' => $next,
            'changed_by' => $actorId,
            'reason' => $reason,
        ]);
    }

    public function createMaintenanceIssue(
        int $roomId,
        string $description,
        string $priority,
        int $reporterId,
        ?int $assigneeId,
    ): int {
        $statement = $this->pdo->prepare(
            'INSERT INTO maintenance_issues (room_id, description, priority, reported_by, assigned_to) '
            . 'VALUES (:room_id, :description, :priority, :reported_by, :assigned_to)',
        );
        $statement->execute([
            'room_id' => $roomId,
            'description' => $description,
            'priority' => $priority,
            'reported_by' => $reporterId,
            'assigned_to' => $assigneeId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function lockMaintenanceIssue(int $issueId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, room_id, status FROM maintenance_issues WHERE id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $issueId]);
        $issue = $statement->fetch();

        return $issue === false ? null : $issue;
    }

    public function updateMaintenanceStatus(int $issueId, string $status): void
    {
        $statement = $this->pdo->prepare(
            'UPDATE maintenance_issues SET status = :status, '
            . "resolved_at = CASE WHEN :resolved = 'resolved' THEN CURRENT_TIMESTAMP "
            . "WHEN :not_resolved = 'resolved' THEN NULL ELSE resolved_at END WHERE id = :id",
        );
        $statement->execute([
            'status' => $status,
            'resolved' => $status,
            'not_resolved' => $status,
            'id' => $issueId,
        ]);
    }

    public function recordMaintenanceStatusChange(int $issueId, int $actorId, string $previous, string $next): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO maintenance_issue_history (issue_id, changed_by, previous_status, new_status) '
            . 'VALUES (:issue_id, :changed_by, :previous, :next)',
        );
        $statement->execute([
            'issue_id' => $issueId,
            'changed_by' => $actorId,
            'previous' => $previous,
            'next' => $next,
        ]);
    }
}
