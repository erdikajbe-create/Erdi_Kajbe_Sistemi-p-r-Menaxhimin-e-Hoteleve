<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Services\RoomOperationsService;
use HotelHub\Repositories\RoomOperationsRepository;

final class RoomOperationsServiceTest extends DatabaseTestCase
{
    public function testHousekeepingAndMaintenanceKeepRoomReadinessConsistent(): void
    {
        $service = new RoomOperationsService(
            self::$pdo,
            new RoomOperationsRepository(self::$pdo),
            new AuditLogRepository(self::$pdo),
        );

        $service->changeHousekeepingStatus(1, 'in_cleaning', (int) self::STAFF['id']);
        self::assertSame('cleaning', self::value('SELECT status FROM rooms WHERE id = 1'));
        self::assertSame('in_cleaning', self::value('SELECT status FROM room_housekeeping WHERE room_id = 1'));
        $checkIn = self::day(300);
        $checkOut = self::day(301);
        $availableRooms = (new RoomRepository(self::$pdo))->available($checkIn, $checkOut, 1);
        self::assertContains(1, array_map('intval', array_column($availableRooms, 'id')));
        $today = (new RoomRepository(self::$pdo))->available(self::day(0), self::day(1), 1);
        self::assertNotContains(1, array_map('intval', array_column($today, 'id')));

        $service->changeHousekeepingStatus(1, 'ready', (int) self::STAFF['id']);
        self::assertSame('available', self::value('SELECT status FROM rooms WHERE id = 1'));
        $availableRooms = (new RoomRepository(self::$pdo))->available($checkIn, $checkOut, 1);
        self::assertContains(1, array_map('intval', array_column($availableRooms, 'id')));

        self::$pdo->exec("INSERT INTO users (name, email, password_hash, role) VALUES ('Maintenance Tech', 'maintenance@test.local', 'unused', 'maintenance')");
        $maintenanceId = (int) self::$pdo->lastInsertId();
        $service->createMaintenanceIssue([
            'room_id' => '1',
            'description' => 'Kontroll rutinë e rubinetit',
            'priority' => 'normal',
            'assigned_to' => (string) $maintenanceId,
        ], (int) self::STAFF['id']);
        $issueId = (int) self::value('SELECT MAX(id) FROM maintenance_issues WHERE room_id = 1');
        self::assertSame('maintenance', self::value('SELECT status FROM rooms WHERE id = 1'));

        try {
            $service->changeHousekeepingStatus(1, 'ready', (int) self::STAFF['id']);
            self::fail('Dhoma nuk duhet të shënohet gati me mirëmbajtje aktive.');
        } catch (AppException $exception) {
            self::assertSame(409, $exception->getStatusCode());
        }

        $service->changeMaintenanceStatus($issueId, 'in_progress', $maintenanceId, $maintenanceId);
        $service->changeMaintenanceStatus($issueId, 'resolved', $maintenanceId, $maintenanceId);

        self::assertSame('available', self::value('SELECT status FROM rooms WHERE id = 1'));
        self::assertSame('resolved', self::value('SELECT status FROM maintenance_issues WHERE id = ?', [$issueId]));
        self::assertSame(2, (int) self::value('SELECT COUNT(*) FROM housekeeping_history WHERE room_id = 1'));
        self::assertSame(3, (int) self::value('SELECT COUNT(*) FROM maintenance_issue_history WHERE issue_id = ?', [$issueId]));
        self::assertSame(3, (int) self::value(
            "SELECT COUNT(*) FROM audit_logs WHERE entity_type = 'maintenance_issue' AND entity_id = ?",
            [(string) $issueId],
        ));
    }
}
