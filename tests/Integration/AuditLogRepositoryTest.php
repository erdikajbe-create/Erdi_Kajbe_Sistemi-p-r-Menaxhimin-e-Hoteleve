<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Repositories\AuditLogRepository;

final class AuditLogRepositoryTest extends DatabaseTestCase
{
    public function testAuditEntryStoresActorAndBeforeAfterSnapshots(): void
    {
        $repository = new AuditLogRepository(self::$pdo);
        $entityId = 'audit-test-' . bin2hex(random_bytes(6));
        $repository->record(2, 'reservation.status_changed', 'reservation', $entityId, [
            'status' => 'pending',
        ], [
            'status' => 'confirmed',
        ]);

        $statement = self::$pdo->prepare(
            'SELECT actor_id, before_data, after_data FROM audit_logs WHERE entity_id = :entity_id',
        );
        $statement->execute(['entity_id' => $entityId]);
        $entry = $statement->fetch();

        self::assertIsArray($entry);
        self::assertSame(2, (int) $entry['actor_id']);
        self::assertSame(['status' => 'pending'], json_decode($entry['before_data'], true, flags: JSON_THROW_ON_ERROR));
        self::assertSame(['status' => 'confirmed'], json_decode($entry['after_data'], true, flags: JSON_THROW_ON_ERROR));
    }
}
