<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use HotelHub\Services\EventManagementService;
use HotelHub\Services\EventSpaceImageStorage;
use HotelHub\Services\EventSpaceOperationsService;

final class EventSpaceOperationsServiceTest extends DatabaseTestCase
{
    public function testPostEventSetsHousekeepingAndSequentialStatusChangesAreAudited(): void
    {
        $spaceId = (int) self::value('SELECT id FROM event_spaces ORDER BY id LIMIT 1');
        self::assertGreaterThan(0, $spaceId);
        $code = 'OPS' . strtoupper(bin2hex(random_bytes(4)));
        $statement = self::$pdo->prepare(
            "INSERT INTO event_bookings (code,space_id,title,event_type,organizer_name,starts_at,ends_at,attendees,total_amount,status,created_by) "
            . "VALUES (:code,:space,'Hall cleanup test','meeting','Organizer',NOW(),DATE_ADD(NOW(),INTERVAL 2 HOUR),10,100,'in_progress',:actor)",
        );
        $statement->execute(['code' => $code, 'space' => $spaceId, 'actor' => self::STAFF['id']]);
        $bookingId = (int) self::$pdo->lastInsertId();

        $audit = new AuditLogRepository(self::$pdo);
        $operationsRepository = new EventSpaceOperationsRepository(self::$pdo);
        $operations = new EventSpaceOperationsService(self::$pdo, $operationsRepository, $audit);
        $events = new EventManagementRepository(self::$pdo, $audit);
        $eventService = new EventManagementService($events, new EventSpaceImageStorage(), 'Europe/Belgrade', $operations);
        $eventService->postEvent($bookingId, ['condition' => 'Room checked', 'damage_notes' => '', 'lost_items' => ''], (int) self::STAFF['id']);

        self::assertSame('needs_cleaning', self::value('SELECT status FROM event_space_housekeeping WHERE space_id=:id', ['id' => $spaceId]));
        self::assertSame('Pas eventit #' . $code, self::value('SELECT reason FROM event_space_housekeeping_history WHERE space_id=:id ORDER BY id DESC LIMIT 1', ['id' => $spaceId]));

        $operations->changeHousekeeping($spaceId, 'in_cleaning', (int) self::STAFF['id'], 'Pastrimi filloi');
        $operations->changeHousekeeping($spaceId, 'ready', (int) self::STAFF['id'], 'Pastrimi u krye');
        self::assertSame('ready', self::value('SELECT status FROM event_space_housekeeping WHERE space_id=:id', ['id' => $spaceId]));
        self::assertSame(3, (int) self::value('SELECT COUNT(*) FROM event_space_housekeeping_history WHERE space_id=:id', ['id' => $spaceId]));
        self::assertSame(3, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE entity_type='event_space' AND entity_id=:id", ['id' => $spaceId]));
    }

    public function testDefectCreationAssignmentStatusHistoryAndMetrics(): void
    {
        $suffix = strtoupper(bin2hex(random_bytes(4)));
        $space = (int) self::value('SELECT id FROM event_spaces ORDER BY id LIMIT 1');
        self::$pdo->exec("INSERT INTO users(name,email,password_hash,role) VALUES('Hall Maintenance','hall-{$suffix}@example.test','hash','maintenance')");
        $assignee = (int) self::$pdo->lastInsertId();
        $audit = new AuditLogRepository(self::$pdo);
        $repository = new EventSpaceOperationsRepository(self::$pdo);
        $service = new EventSpaceOperationsService(self::$pdo, $repository, $audit);

        $service->createDefect([
            'space_id' => (string) $space, 'event_booking_id' => '', 'category' => 'audio_visual',
            'priority' => 'urgent', 'description' => 'Projector does not power on', 'assigned_to' => '',
        ], (int) self::STAFF['id']);
        $defectId = (int) self::value('SELECT MAX(id) FROM event_space_defects WHERE space_id=:id', ['id' => $space]);
        $service->updateDefect($defectId, 'in_progress', (string) $assignee, (int) self::STAFF['id']);
        $service->updateDefect($defectId, 'resolved', (string) $assignee, (int) self::STAFF['id']);

        self::assertSame('resolved', self::value('SELECT status FROM event_space_defects WHERE id=:id', ['id' => $defectId]));
        self::assertSame((string) $assignee, (string) self::value('SELECT assigned_to FROM event_space_defects WHERE id=:id', ['id' => $defectId]));
        self::assertNotNull(self::value('SELECT resolved_at FROM event_space_defects WHERE id=:id', ['id' => $defectId]));
        self::assertSame(3, (int) self::value('SELECT COUNT(*) FROM event_space_defect_history WHERE defect_id=:id', ['id' => $defectId]));
        self::assertSame(3, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE entity_type='event_space_defect' AND entity_id=:id", ['id' => $defectId]));
        self::assertGreaterThanOrEqual(1, (int) $repository->defectMetrics()['summary']['total']);
    }
}
