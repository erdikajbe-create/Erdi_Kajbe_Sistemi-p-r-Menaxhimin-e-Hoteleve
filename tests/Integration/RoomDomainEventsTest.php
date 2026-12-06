<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Core\Application;
use HotelHub\Core\DomainEvents;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Services\RoomImageStorage;
use HotelHub\Services\RoomManagementService;

final class RoomDomainEventsTest extends DatabaseTestCase
{
    public function testRoomCreatedSeedsHousekeepingAuditsAndNotifiesAfterCommit(): void
    {
        $notified = [];
        $service = $this->rooms(static function (int $typeId) use (&$notified): void {
            self::assertFalse(self::$pdo->inTransaction());
            $notified[] = $typeId;
            self::assertSame(1, (int) self::value('SELECT COUNT(*) FROM room_housekeeping WHERE room_id = (SELECT MAX(id) FROM rooms)'));
        });
        $service->createRoom(['room_type_id' => '1', 'number' => 'EVT-CREATE', 'floor' => '9'], (int) self::STAFF['id']);
        $id = (int) self::value("SELECT id FROM rooms WHERE number = 'EVT-CREATE'");
        self::assertSame('ready', self::value('SELECT status FROM room_housekeeping WHERE room_id = ?', [$id]));
        self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE action='room.created' AND entity_id=?", [(string) $id]));
        self::assertContains(1, $notified);
        $availability = (new AvailabilityRepository(self::$pdo))->search(self::day(300), self::day(301), 1, 1);
        self::assertTrue($availability[0]['is_available']);
    }

    public function testRoomUpdatedAuditsBeforeAndAfterAndBlocksTypeChangeWithFutureReservation(): void
    {
        $service = $this->rooms();
        $service->createRoom(['room_type_id' => '1', 'number' => 'EVT-UPDATE', 'floor' => '2'], (int) self::STAFF['id']);
        $id = (int) self::value("SELECT id FROM rooms WHERE number = 'EVT-UPDATE'");
        $service->updateRoom($id, ['room_type_id' => '2', 'number' => 'EVT-UPDATE', 'floor' => '3'], (int) self::STAFF['id']);
        self::assertSame('2', (string) self::value('SELECT room_type_id FROM rooms WHERE id=?', [$id]));
        $audit = self::$pdo->prepare("SELECT before_data,after_data FROM audit_logs WHERE action='room.updated' AND entity_id=?");
        $audit->execute([(string) $id]);
        $row = $audit->fetch();
        self::assertSame(1, (int) json_decode($row['before_data'], true)['room_type_id']);
        self::assertSame(2, (int) json_decode($row['after_data'], true)['room_type_id']);

        try {
            $service->updateRoom(3, ['room_type_id' => '1', 'number' => '201', 'floor' => '2'], (int) self::STAFF['id']);
            self::fail('Ndryshimi i tipit me rezervim të ardhshëm duhej bllokuar.');
        } catch (AppException $exception) {
            self::assertStringContainsString('rezervim aktiv ose të ardhshëm', $exception->getMessage());
            self::assertSame(409, $exception->getStatusCode());
        }
        foreach (['room' => fn () => $service->deleteRoom(3, (int) self::STAFF['id']), 'type' => fn () => $service->deleteType(2, (int) self::STAFF['id'])] as $kind => $delete) {
            try {
                $delete();
                self::fail('Fshirja e ' . $kind . ' me rezervime duhej bllokuar.');
            } catch (AppException $exception) {
                self::assertSame(409, $exception->getStatusCode());
                self::assertStringContainsString('rezervime', $exception->getMessage());
            }
        }
    }

    public function testRoomDeletedAuditsAndCleansOperationalDependents(): void
    {
        $service = $this->rooms();
        $service->createRoom(['room_type_id' => '1', 'number' => 'EVT-DELETE', 'floor' => '2'], (int) self::STAFF['id']);
        $id = (int) self::value("SELECT id FROM rooms WHERE number = 'EVT-DELETE'");
        self::$pdo->prepare("INSERT INTO maintenance_issues (room_id,description) VALUES (?, 'Test cleanup')")->execute([$id]);
        self::$pdo->prepare("INSERT INTO room_inventory_items (room_id,room_number_snapshot,item_name) VALUES (?, 'EVT-DELETE','Llambë')")->execute([$id]);
        self::$pdo->prepare("INSERT INTO staff_tasks (room_id,task_type,title,status) VALUES (?,'custom','Detyrë e mbyllur','done')")->execute([$id]);

        $service->deleteRoom($id, (int) self::STAFF['id']);
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM rooms WHERE id=?', [$id]));
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM room_housekeeping WHERE room_id=?', [$id]));
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM maintenance_issues WHERE room_id=?', [$id]));
        self::assertNull(self::value("SELECT room_id FROM room_inventory_items WHERE item_name='Llambë'"));
        self::assertNull(self::value("SELECT room_id FROM staff_tasks WHERE title='Detyrë e mbyllur'"));
        self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE action='room.deleted' AND entity_id=?", [(string) $id]));
    }

    public function testRoomStatusChangedAuditsAndAvailabilityTracksMaintenance(): void
    {
        $service = $this->rooms();
        $service->changeRoomStatus(1, 'cleaning', (int) self::STAFF['id']);
        self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE action='room.status_changed' AND entity_id='1'"));
        self::assertSame('needs_cleaning', self::value('SELECT status FROM room_housekeeping WHERE room_id=1'));
        self::assertSame(1, (int) self::value('SELECT COUNT(*) FROM housekeeping_history WHERE room_id=1'));
        $publicIds = array_map('intval', array_column((new RoomTypeRepository(self::$pdo))->publicAll(), 'id'));
        self::assertContains(1, $publicIds); // Other Single rooms remain public.
        $availability = (new AvailabilityRepository(self::$pdo))->search(self::day(300), self::day(301), 1, 1);
        self::assertGreaterThan(0, $availability[0]['available_count']);
    }

    public function testRoomTypeCreatedUpdatedAndDeletedEventsAuditPublicVisibilityAndImageCleanup(): void
    {
        $service = $this->rooms();
        $types = new RoomTypeRepository(self::$pdo);
        $name = 'Event Type ' . bin2hex(random_bytes(3));
        $oldPath = 'uploads/room-types/' . bin2hex(random_bytes(16)) . '.png';
        $newPath = 'uploads/room-types/' . bin2hex(random_bytes(16)) . '.png';
        $oldFile = dirname(__DIR__, 2) . '/public/' . $oldPath;
        file_put_contents($oldFile, 'test image');
        file_put_contents(dirname(__DIR__, 2) . '/public/' . $newPath, 'test image');
        $service->createType(['name' => $name, 'base_price' => '77.00', 'capacity' => '2', 'amenities' => []], $oldPath, (int) self::STAFF['id']);
        $typeId = (int) self::value('SELECT id FROM room_types WHERE name=?', [$name]);
        self::assertNotContains($typeId, array_map('intval', array_column($types->publicAll(), 'id')));

        $service->createRoom(['room_type_id' => (string) $typeId, 'number' => 'EVT-TYPE', 'floor' => '4'], (int) self::STAFF['id']);
        self::assertContains($typeId, array_map('intval', array_column($types->publicAll(), 'id')));
        $roomId = (int) self::value("SELECT id FROM rooms WHERE number='EVT-TYPE'");
        $service->changeRoomStatus($roomId, 'maintenance', (int) self::STAFF['id']);
        self::assertNotContains($typeId, array_map('intval', array_column($types->publicAll(), 'id')));
        self::assertNull($types->findPublic($typeId));
        $service->changeRoomStatus($roomId, 'available', (int) self::STAFF['id']);
        self::assertContains($typeId, array_map('intval', array_column($types->publicAll(), 'id')));
        $service->updateType($typeId, ['name' => $name, 'base_price' => '88.00', 'capacity' => '3', 'amenities' => []], $newPath, false, (int) self::STAFF['id']);
        self::assertFileDoesNotExist($oldFile); // after-commit listener removed the unused old path.
        self::assertSame('88.00', (string) self::value('SELECT base_price FROM room_types WHERE id=?', [$typeId]));
        self::assertSame('88.00', (string) array_values(array_filter($types->publicAll(), static fn (array $type): bool => (int) $type['id'] === $typeId))[0]['base_price']);
        self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE action='room_type.created' AND entity_id=?", [(string) $typeId]));
        self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE action='room_type.updated' AND entity_id=?", [(string) $typeId]));

        self::$pdo->prepare("INSERT INTO pricing_rules (name,room_type_id,starts_on,ends_on,weekdays_mask,pricing_mode,price_value) VALUES ('Delete impact',?,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 7 DAY),127,'fixed',80)")->execute([$typeId]);
        $ruleId = (int) self::$pdo->lastInsertId();
        self::$pdo->prepare("INSERT INTO promotions (name,discount_type,discount_value,starts_on,ends_on,room_type_id) VALUES ('Delete impact','percent',5,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 7 DAY),?)")->execute([$typeId]);
        $promotionId = (int) self::$pdo->lastInsertId();
        self::$pdo->prepare("INSERT INTO waitlist_entries (user_id,room_type_id,check_in,check_out,adults) VALUES (6,?,DATE_ADD(CURDATE(),INTERVAL 20 DAY),DATE_ADD(CURDATE(),INTERVAL 22 DAY),1)")->execute([$typeId]);
        $waitlistId = (int) self::$pdo->lastInsertId();

        $service->deleteType($typeId, (int) self::STAFF['id']);
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM room_types WHERE id=?', [$typeId]));
        self::assertSame(0, (int) self::value("SELECT COUNT(*) FROM rooms WHERE number='EVT-TYPE'"));
        self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM audit_logs WHERE action='room_type.deleted' AND entity_id=?", [(string) $typeId]));
        self::assertSame('0', (string) self::value('SELECT active FROM pricing_rules WHERE id=?', [$ruleId]));
        self::assertNull(self::value('SELECT room_type_id FROM pricing_rules WHERE id=?', [$ruleId]));
        self::assertSame('0', (string) self::value('SELECT active FROM promotions WHERE id=?', [$promotionId]));
        self::assertNull(self::value('SELECT room_type_id FROM promotions WHERE id=?', [$promotionId]));
        self::assertSame('cancelled', self::value('SELECT status FROM waitlist_entries WHERE id=?', [$waitlistId]));
        $typeAudit = self::$pdo->prepare("SELECT before_data FROM audit_logs WHERE action='room_type.deleted' AND entity_id=?");
        $typeAudit->execute([(string) $typeId]);
        $impact = json_decode($typeAudit->fetchColumn(), true);
        self::assertSame([$ruleId], $impact['pricing_rule_ids']);
        self::assertSame([$promotionId], $impact['promotion_ids']);
        self::assertSame([$waitlistId], $impact['waitlist_ids']);
        self::assertFileDoesNotExist(dirname(__DIR__, 2) . '/public/' . $newPath);
    }

    public function testSharedTypeImageIsKeptUntilItsLastReferenceIsRemoved(): void
    {
        $service = $this->rooms();
        $path = 'uploads/room-types/' . bin2hex(random_bytes(16)) . '.png';
        $absolutePath = dirname(__DIR__, 2) . '/public/' . $path;
        file_put_contents($absolutePath, 'shared test image');
        $firstName = 'Shared Image A ' . bin2hex(random_bytes(3));
        $secondName = 'Shared Image B ' . bin2hex(random_bytes(3));
        $values = static fn (string $name): array => ['name' => $name, 'base_price' => '70.00', 'capacity' => '2', 'amenities' => []];
        $service->createType($values($firstName), $path, (int) self::STAFF['id']);
        $service->createType($values($secondName), $path, (int) self::STAFF['id']);
        $firstId = (int) self::value('SELECT id FROM room_types WHERE name=?', [$firstName]);
        $secondId = (int) self::value('SELECT id FROM room_types WHERE name=?', [$secondName]);
        $service->updateType($firstId, $values($firstName), null, true, (int) self::STAFF['id']);
        self::assertFileExists($absolutePath);
        $service->deleteType($secondId, (int) self::STAFF['id']);
        self::assertFileDoesNotExist($absolutePath);
    }

    public function testMigration051RestoresOnlyMissingHousekeepingRows(): void
    {
        self::$pdo->exec("UPDATE room_housekeeping SET status='in_cleaning' WHERE room_id=1");
        self::$pdo->exec('DELETE FROM room_housekeeping WHERE room_id=2');
        \HotelHub\Core\SqlScript::runFile(self::$pdo, dirname(__DIR__, 2) . '/database/migrations/051_seed_housekeeping_for_rooms.sql');
        self::assertSame('in_cleaning', self::value('SELECT status FROM room_housekeeping WHERE room_id=1'));
        self::assertSame('ready', self::value('SELECT status FROM room_housekeeping WHERE room_id=2'));
    }

    public function testAmenityCreatedUpdatedAndDeletedEventsAuditAndCleanLinks(): void
    {
        $service = $this->rooms();
        $name = 'Test amenity ' . bin2hex(random_bytes(3));
        $service->createAmenity(['name' => $name, 'name_en' => 'Test amenity EN'], (int) self::STAFF['id']);
        $id = (int) self::value('SELECT id FROM amenities WHERE name=?', [$name]);
        self::$pdo->prepare('INSERT INTO amenity_room_type (amenity_id,room_type_id) VALUES (?,1)')->execute([$id]);
        $service->updateAmenity($id, ['name' => $name . ' revised', 'name_en' => 'Revised'], (int) self::STAFF['id']);
        $service->deleteAmenity($id, (int) self::STAFF['id']);
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM amenities WHERE id=?', [$id]));
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM amenity_room_type WHERE amenity_id=?', [$id]));
        foreach (['amenity.created','amenity.updated','amenity.deleted'] as $action) {
            self::assertSame(1, (int) self::value('SELECT COUNT(*) FROM audit_logs WHERE action=? AND entity_id=?', [$action, (string) $id]));
        }
    }

    private function rooms(?callable $waitlistCallback = null): RoomManagementService
    {
        $events = new DomainEvents();
        Application::registerRoomDomainListeners($events, self::$pdo, $waitlistCallback, new RoomImageStorage());
        return new RoomManagementService(
            self::$pdo,
            new RoomRepository(self::$pdo),
            new RoomOperationsRepository(self::$pdo),
            new RoomTypeRepository(self::$pdo),
            $events,
        );
    }
}
