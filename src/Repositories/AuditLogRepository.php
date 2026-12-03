<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use InvalidArgumentException;
use PDO;

final readonly class AuditLogRepository
{
    public function __construct(private PDO $pdo)
    {
    }

    public function record(
        ?int $actorId,
        string $action,
        string $entityType,
        int|string $entityId,
        ?array $before,
        ?array $after,
    ): void {
        if (preg_match('/^[a-z][a-z0-9_.-]{0,79}$/', $action) !== 1
            || preg_match('/^[a-z][a-z0-9_]{0,49}$/', $entityType) !== 1
            || (string) $entityId === '') {
            throw new InvalidArgumentException('Të dhënat e auditimit nuk janë të vlefshme.');
        }

        $statement = $this->pdo->prepare(
            'INSERT INTO audit_logs (actor_id, action, entity_type, entity_id, before_data, after_data) '
            . 'VALUES (:actor_id, :action, :entity_type, :entity_id, :before_data, :after_data)',
        );
        $statement->execute([
            'actor_id' => $actorId,
            'action' => $action,
            'entity_type' => $entityType,
            'entity_id' => (string) $entityId,
            'before_data' => $before === null ? null : json_encode($before, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
            'after_data' => $after === null ? null : json_encode($after, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
        ]);
    }

    public function recent(): array
    {
        return $this->pdo->query(
            'SELECT a.id, a.action, a.entity_type, a.entity_id, a.before_data, a.after_data, a.occurred_at, '
            . 'u.name AS actor_name '
            . 'FROM audit_logs a LEFT JOIN users u ON u.id = a.actor_id '
            . 'ORDER BY a.occurred_at DESC, a.id DESC LIMIT 200',
        )->fetchAll();
    }
}
