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
            'SELECT r.id, r.room_type_id, r.number, r.status, COALESCE(h.status, \'ready\') AS housekeeping_status '
            . 'FROM rooms r LEFT JOIN room_housekeeping h ON h.room_id = r.id WHERE r.id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $roomId]);
        $room = $statement->fetch();

        return $room === false ? null : $room;
    }

    public function rooms(array $filters = []): array
    {
        $clauses = [];
        $params = [];
        if (in_array(($filters['housekeeping_status'] ?? ''), ['needs_cleaning', 'in_cleaning', 'ready'], true)) {
            $clauses[] = "COALESCE(h.status, 'ready') = :housekeeping_status";
            $params['housekeeping_status'] = $filters['housekeeping_status'];
        }
        if (($filters['floor'] ?? '') !== '' && filter_var($filters['floor'], FILTER_VALIDATE_INT) !== false) {
            $clauses[] = 'r.floor = :floor';
            $params['floor'] = (int) $filters['floor'];
        }
        if (($filters['search'] ?? '') !== '') {
            $clauses[] = 'r.number LIKE :room_search';
            $params['room_search'] = '%' . $filters['search'] . '%';
        }
        if (($filters['arrivals_today'] ?? '') === '1') {
            $clauses[] = "EXISTS (SELECT 1 FROM reservations ar WHERE ar.room_id = r.id AND ar.check_in = CURRENT_DATE AND ar.status = 'confirmed')";
        }
        $sql = 'SELECT r.id, r.number, r.floor, r.status, COALESCE(h.status, \'ready\') AS housekeeping_status, '
            . 'rt.name AS room_type_name, '
            . "EXISTS (SELECT 1 FROM reservations ar WHERE ar.room_id = r.id AND ar.check_in = CURRENT_DATE AND ar.status = 'confirmed') AS arrival_today, "
            . '(SELECT COUNT(*) FROM maintenance_issues mi WHERE mi.room_id = r.id '
            . "AND mi.status IN ('open','in_progress') AND mi.blocks_room = 1) AS active_maintenance_count "
            . 'FROM rooms r JOIN room_types rt ON rt.id = r.room_type_id '
            . 'LEFT JOIN room_housekeeping h ON h.room_id = r.id '
            . ($clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses) . ' ')
            . 'ORDER BY arrival_today DESC, r.floor, r.number';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function maintenanceIssues(array $filters = [], ?int $assignedTo = null): array
    {
        [$where, $params] = $this->maintenanceWhere($filters, $assignedTo);
        $statement = $this->pdo->prepare(
            'SELECT mi.id, mi.room_id, r.number AS room_number, mi.description, mi.technician_notes, '
            . 'mi.priority, mi.status, mi.assigned_to, mi.due_at, mi.blocks_room, mi.created_at, mi.updated_at, mi.resolved_at, '
            . 'reporter.name AS reporter_name, assignee.name AS assignee_name, '
            . "(mi.status IN ('open','in_progress') AND mi.due_at < CURRENT_TIMESTAMP) AS is_overdue "
            . 'FROM maintenance_issues mi JOIN rooms r ON r.id = mi.room_id '
            . 'LEFT JOIN users reporter ON reporter.id = mi.reported_by '
            . 'LEFT JOIN users assignee ON assignee.id = mi.assigned_to ' . $where
            . 'ORDER BY (mi.status IN (\'resolved\', \'cancelled\')), '
            . 'FIELD(mi.priority, \'urgent\', \'high\', \'normal\', \'low\'), mi.due_at IS NULL, mi.due_at, mi.created_at DESC LIMIT 300',
        );
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function maintenanceMetrics(array $filters = [], ?int $assignedTo = null): array
    {
        [$where, $params] = $this->maintenanceWhere($filters, $assignedTo);
        $statement = $this->pdo->prepare(
            'SELECT '
            . "COALESCE(SUM(status IN ('open','in_progress')),0) AS open_count, "
            . "COALESCE(SUM(status IN ('open','in_progress') AND due_at < CURRENT_TIMESTAMP),0) AS overdue_count, "
            . "COALESCE(SUM(status IN ('open','in_progress') AND priority = 'urgent'),0) AS urgent_count, "
            . "AVG(CASE WHEN status = 'resolved' AND resolved_at IS NOT NULL THEN TIMESTAMPDIFF(MINUTE, created_at, resolved_at) END) AS avg_resolution_minutes "
            . 'FROM maintenance_issues mi ' . $where,
        );
        $statement->execute($params);
        $row = $statement->fetch() ?: [];
        return [
            'open' => (int) ($row['open_count'] ?? 0), 'overdue' => (int) ($row['overdue_count'] ?? 0),
            'urgent' => (int) ($row['urgent_count'] ?? 0), 'avg_resolution_minutes' => $row['avg_resolution_minutes'] === null ? null : (int) round((float) $row['avg_resolution_minutes']),
        ];
    }

    public function maintenanceHistory(?int $assignedTo = null): array
    {
        $sql = 'SELECT h.id, h.issue_id, h.previous_status, h.new_status, h.event_type, h.details, h.changed_at, '
            . 'r.number AS room_number, u.name AS actor_name FROM maintenance_issue_history h '
            . 'JOIN maintenance_issues mi ON mi.id = h.issue_id JOIN rooms r ON r.id = mi.room_id '
            . 'LEFT JOIN users u ON u.id = h.changed_by ';
        if ($assignedTo !== null) $sql .= 'WHERE mi.assigned_to = :assignee ';
        $sql .= 'ORDER BY h.changed_at DESC, h.id DESC LIMIT 100';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($assignedTo === null ? [] : ['assignee' => $assignedTo]);
        return $statement->fetchAll();
    }

    /** @return array{0:string,1:array<string,mixed>} */
    private function maintenanceWhere(array $filters, ?int $assignedTo): array
    {
        $clauses = [];
        $params = [];
        foreach (['room_id' => 'mi.room_id', 'status' => 'mi.status', 'priority' => 'mi.priority', 'assigned_to' => 'mi.assigned_to'] as $key => $column) {
            if (($filters[$key] ?? '') !== '') { $clauses[] = $column . ' = :' . $key; $params[$key] = $filters[$key]; }
        }
        if (($filters['from'] ?? '') !== '') { $clauses[] = 'mi.created_at >= :date_from'; $params['date_from'] = $filters['from'] . ' 00:00:00'; }
        if (($filters['to'] ?? '') !== '') { $clauses[] = 'mi.created_at < :date_to'; $params['date_to'] = (new \DateTimeImmutable($filters['to']))->modify('+1 day')->format('Y-m-d 00:00:00'); }
        if (($filters['overdue'] ?? '') === '1') $clauses[] = "mi.status IN ('open','in_progress') AND mi.due_at < CURRENT_TIMESTAMP";
        if ($assignedTo !== null) { $clauses[] = 'mi.assigned_to = :assigned_scope'; $params['assigned_scope'] = $assignedTo; }
        return [$clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses) . ' ', $params];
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
            "SELECT EXISTS(SELECT 1 FROM maintenance_issues WHERE room_id = :id AND status IN ('open','in_progress') AND blocks_room = 1)",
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

    public function isMaintenanceStaff(int $userId): bool
    {
        $statement = $this->pdo->prepare("SELECT EXISTS(SELECT 1 FROM users WHERE id = :id AND role = 'maintenance')");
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
        string $dueAt,
        bool $blocksRoom,
    ): int {
        $statement = $this->pdo->prepare(
            'INSERT INTO maintenance_issues (room_id, description, priority, due_at, blocks_room, reported_by, assigned_to) '
            . 'VALUES (:room_id, :description, :priority, :due_at, :blocks_room, :reported_by, :assigned_to)',
        );
        $statement->execute([
            'room_id' => $roomId,
            'description' => $description,
            'priority' => $priority,
            'due_at' => $dueAt,
            'blocks_room' => $blocksRoom ? 1 : 0,
            'reported_by' => $reporterId,
            'assigned_to' => $assigneeId,
        ]);

        return (int) $this->pdo->lastInsertId();
    }

    public function lockMaintenanceIssue(int $issueId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, room_id, description, priority, status, assigned_to, due_at, blocks_room, technician_notes, resolved_at FROM maintenance_issues WHERE id = :id FOR UPDATE',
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

    public function updateMaintenanceDetails(int $issueId, string $priority, string $dueAt, ?int $assigneeId, bool $blocksRoom): void
    {
        $statement = $this->pdo->prepare('UPDATE maintenance_issues SET priority = :priority, due_at = :due_at, assigned_to = :assigned_to, blocks_room = :blocks_room WHERE id = :id');
        $statement->execute(['priority' => $priority, 'due_at' => $dueAt, 'assigned_to' => $assigneeId, 'blocks_room' => $blocksRoom ? 1 : 0, 'id' => $issueId]);
    }

    public function updateTechnicianNotes(int $issueId, ?string $notes): void
    {
        $statement = $this->pdo->prepare('UPDATE maintenance_issues SET technician_notes = :notes WHERE id = :id');
        $statement->execute(['notes' => $notes, 'id' => $issueId]);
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

    public function recordMaintenanceDetailsChange(int $issueId, int $actorId, string $event, array $before, array $after): void
    {
        $statement = $this->pdo->prepare('INSERT INTO maintenance_issue_history (issue_id, changed_by, previous_status, new_status, event_type, details) VALUES (:issue, :actor, :previous, :next, :event, :details)');
        $statement->execute(['issue' => $issueId, 'actor' => $actorId, 'previous' => $before['status'], 'next' => $after['status'], 'event' => $event, 'details' => json_encode(['before' => $before, 'after' => $after], JSON_THROW_ON_ERROR)]);
    }
}
