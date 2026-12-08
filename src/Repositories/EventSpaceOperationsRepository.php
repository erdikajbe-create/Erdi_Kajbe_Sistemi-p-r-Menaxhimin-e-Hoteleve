<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class EventSpaceOperationsRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function spacesWithOperations(): array
    {
        $spaces = $this->pdo->query(
            "SELECT s.id, s.code, s.name, s.min_capacity, s.max_capacity, s.cleanup_minutes, s.status AS space_status, "
            . "COALESCE(h.status, 'ready') AS housekeeping_status, h.updated_at AS housekeeping_updated_at, u.name AS housekeeping_updated_by "
            . 'FROM event_spaces s LEFT JOIN event_space_housekeeping h ON h.space_id = s.id '
            . 'LEFT JOIN users u ON u.id = h.updated_by ORDER BY s.name',
        )->fetchAll();
        if ($spaces === []) {
            return [];
        }

        $events = $this->pdo->query(
            "SELECT b.id, b.space_id, b.code, b.title, b.status, b.starts_at, b.ends_at, b.cleanup_minutes "
            . "FROM event_bookings b WHERE b.status IN ('confirmed','in_progress') AND b.ends_at >= CURRENT_TIMESTAMP "
            . 'ORDER BY b.space_id, b.starts_at LIMIT 500',
        )->fetchAll();
        $eventsBySpace = [];
        foreach ($events as $event) {
            $eventsBySpace[(int) $event['space_id']][] = $event;
        }
        foreach ($spaces as &$space) {
            $spaceEvents = $eventsBySpace[(int) $space['id']] ?? [];
            $space['current_event'] = null;
            $space['next_event'] = null;
            foreach ($spaceEvents as $event) {
                if ($event['status'] === 'in_progress' || ($event['starts_at'] <= date('Y-m-d H:i:s') && $event['ends_at'] >= date('Y-m-d H:i:s'))) {
                    $space['current_event'] ??= $event;
                } elseif ($event['starts_at'] > date('Y-m-d H:i:s')) {
                    $space['next_event'] ??= $event;
                }
            }
        }
        unset($space);

        return $spaces;
    }

    public function recentBookings(): array
    {
        return $this->pdo->query(
            "SELECT b.id, b.space_id, b.code, b.title, s.name AS space_name, b.starts_at, b.status "
            . 'FROM event_bookings b JOIN event_spaces s ON s.id = b.space_id '
            . "WHERE b.status NOT IN ('cancelled') ORDER BY b.starts_at DESC LIMIT 100",
        )->fetchAll();
    }

    public function housekeepingHistory(): array
    {
        return $this->pdo->query(
            'SELECT h.*, u.name AS actor_name FROM event_space_housekeeping_history h '
            . 'LEFT JOIN users u ON u.id = h.changed_by ORDER BY h.changed_at DESC, h.id DESC LIMIT 100',
        )->fetchAll();
    }

    public function lockSpaceHousekeeping(int $spaceId): ?array
    {
        $statement = $this->pdo->prepare(
            "SELECT s.id, s.name, COALESCE(h.status, 'ready') AS housekeeping_status "
            . 'FROM event_spaces s LEFT JOIN event_space_housekeeping h ON h.space_id = s.id WHERE s.id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $spaceId]);
        $space = $statement->fetch();
        return $space === false ? null : $space;
    }

    public function eventSpaceForBooking(int $bookingId): ?array
    {
        $statement = $this->pdo->prepare('SELECT id, space_id, code FROM event_bookings WHERE id = :id');
        $statement->execute(['id' => $bookingId]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function updateHousekeeping(int $spaceId, string $status, int $actorId): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO event_space_housekeeping (space_id, status, updated_by) VALUES (:space, :status, :actor) '
            . 'ON DUPLICATE KEY UPDATE status = VALUES(status), updated_by = VALUES(updated_by)',
        );
        $statement->execute(['space' => $spaceId, 'status' => $status, 'actor' => $actorId]);
    }

    public function recordHousekeepingChange(int $spaceId, string $spaceName, string $previous, string $next, int $actorId, string $reason): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO event_space_housekeeping_history (space_id, space_name, previous_status, new_status, changed_by, reason) '
            . 'VALUES (:space, :name, :previous, :next, :actor, :reason)',
        );
        $statement->execute(['space' => $spaceId, 'name' => $spaceName, 'previous' => $previous, 'next' => $next, 'actor' => $actorId, 'reason' => $reason]);
    }

    public function spaceExists(int $spaceId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM event_spaces WHERE id = :id');
        $statement->execute(['id' => $spaceId]);
        return $statement->fetchColumn() !== false;
    }

    public function bookingBelongsToSpace(int $bookingId, int $spaceId): bool
    {
        $statement = $this->pdo->prepare('SELECT 1 FROM event_bookings WHERE id = :booking AND space_id = :space');
        $statement->execute(['booking' => $bookingId, 'space' => $spaceId]);
        return $statement->fetchColumn() !== false;
    }

    public function validAssignee(int $userId): bool
    {
        $statement = $this->pdo->prepare("SELECT 1 FROM users WHERE id = :id AND role IN ('admin','maintenance')");
        $statement->execute(['id' => $userId]);
        return $statement->fetchColumn() !== false;
    }

    public function createDefect(array $data, int $reporterId): int
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO event_space_defects (space_id, event_booking_id, category, description, priority, reported_by, assigned_to) '
            . 'VALUES (:space, :booking, :category, :description, :priority, :reporter, :assignee)',
        );
        $statement->execute($data + ['reporter' => $reporterId]);
        return (int) $this->pdo->lastInsertId();
    }

    public function lockDefect(int $defectId): ?array
    {
        $statement = $this->pdo->prepare(
            'SELECT id, space_id, status, priority, assigned_to, category FROM event_space_defects WHERE id = :id FOR UPDATE',
        );
        $statement->execute(['id' => $defectId]);
        $row = $statement->fetch();
        return $row === false ? null : $row;
    }

    public function updateDefect(int $defectId, string $status, ?int $assignee): void
    {
        $statement = $this->pdo->prepare(
            "UPDATE event_space_defects SET status = :status, assigned_to = :assignee, "
            . "resolved_at = IF(:resolved = 1, COALESCE(resolved_at, CURRENT_TIMESTAMP), NULL) WHERE id = :id",
        );
        $statement->execute(['status' => $status, 'assignee' => $assignee, 'resolved' => $status === 'resolved' ? 1 : 0, 'id' => $defectId]);
    }

    public function recordDefectHistory(int $defectId, int $actorId, string $event, ?string $previousStatus, ?string $newStatus, array $details): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO event_space_defect_history (defect_id, changed_by, event_type, previous_status, new_status, details) '
            . 'VALUES (:id, :actor, :event, :previous, :next, :details)',
        );
        $statement->execute([
            'id' => $defectId, 'actor' => $actorId, 'event' => $event,
            'previous' => $previousStatus, 'next' => $newStatus,
            'details' => json_encode($details, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function defects(array $filters = [], int $limit = 300): array
    {
        [$where, $params] = $this->defectWhere($filters);
        $limit = max(1, min(10000, $limit));
        $statement = $this->pdo->prepare(
            'SELECT d.*, s.name AS space_name, b.code AS event_code, b.title AS event_title, '
            . 'reporter.name AS reporter_name, assignee.name AS assignee_name, '
            . "(d.status IN ('open','in_progress') AND d.created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 48 HOUR)) AS is_over_sla "
            . 'FROM event_space_defects d JOIN event_spaces s ON s.id = d.space_id '
            . 'LEFT JOIN event_bookings b ON b.id = d.event_booking_id '
            . 'LEFT JOIN users reporter ON reporter.id = d.reported_by LEFT JOIN users assignee ON assignee.id = d.assigned_to '
            . $where . ' ORDER BY FIELD(d.priority, \'urgent\',\'high\',\'normal\',\'low\') , d.created_at DESC LIMIT ' . $limit,
        );
        $statement->execute($params);
        return $statement->fetchAll();
    }

    public function defectMetrics(): array
    {
        $summary = $this->pdo->query(
            "SELECT COUNT(*) total, SUM(status IN ('open','in_progress')) active, "
            . "SUM(status IN ('open','in_progress') AND priority='urgent') urgent, "
            . "SUM(status IN ('open','in_progress') AND created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 48 HOUR)) over_sla, "
            . "AVG(IF(status='resolved' AND resolved_at IS NOT NULL, TIMESTAMPDIFF(MINUTE,created_at,resolved_at), NULL)) avg_resolution_minutes "
            . 'FROM event_space_defects',
        )->fetch() ?: [];
        $bySpace = $this->pdo->query(
            'SELECT s.name, COUNT(*) count FROM event_space_defects d JOIN event_spaces s ON s.id=d.space_id '
            . "WHERE d.status IN ('open','in_progress') GROUP BY s.id ORDER BY count DESC, s.name",
        )->fetchAll();
        $byCategory = $this->pdo->query('SELECT category, COUNT(*) count FROM event_space_defects GROUP BY category ORDER BY count DESC')->fetchAll();
        $byPriority = $this->pdo->query('SELECT priority, COUNT(*) count FROM event_space_defects GROUP BY priority ORDER BY FIELD(priority, \'urgent\',\'high\',\'normal\',\'low\')')->fetchAll();
        $byStatus = $this->pdo->query('SELECT status, COUNT(*) count FROM event_space_defects GROUP BY status ORDER BY status')->fetchAll();
        return ['summary' => $summary, 'by_space' => $bySpace, 'by_category' => $byCategory, 'by_priority' => $byPriority, 'by_status' => $byStatus];
    }

    public function defectHistory(): array
    {
        return $this->pdo->query(
            'SELECT h.*, d.space_id, s.name AS space_name, u.name AS actor_name FROM event_space_defect_history h '
            . 'JOIN event_space_defects d ON d.id = h.defect_id JOIN event_spaces s ON s.id = d.space_id '
            . 'LEFT JOIN users u ON u.id = h.changed_by ORDER BY h.changed_at DESC, h.id DESC LIMIT 100',
        )->fetchAll();
    }

    public function urgentOpenDefectsBySpace(): array
    {
        $rows = $this->pdo->query(
            "SELECT space_id, COUNT(*) AS count FROM event_space_defects WHERE priority = 'urgent' AND status IN ('open','in_progress') GROUP BY space_id",
        )->fetchAll();
        $bySpace = [];
        foreach ($rows as $row) $bySpace[(int) $row['space_id']] = (int) $row['count'];
        return $bySpace;
    }

    private function defectWhere(array $filters): array
    {
        $clauses = [];
        $params = [];
        if (isset($filters['space_id'])) { $clauses[] = 'd.space_id = :space'; $params['space'] = $filters['space_id']; }
        if (isset($filters['status'])) { $clauses[] = 'd.status = :status'; $params['status'] = $filters['status']; }
        if (isset($filters['priority'])) { $clauses[] = 'd.priority = :priority'; $params['priority'] = $filters['priority']; }
        if (isset($filters['category'])) { $clauses[] = 'd.category = :category'; $params['category'] = $filters['category']; }
        if (($filters['over_sla'] ?? '') === '1') $clauses[] = "d.status IN ('open','in_progress') AND d.created_at < DATE_SUB(CURRENT_TIMESTAMP, INTERVAL 48 HOUR)";
        return [$clauses === [] ? '' : 'WHERE ' . implode(' AND ', $clauses), $params];
    }
}
