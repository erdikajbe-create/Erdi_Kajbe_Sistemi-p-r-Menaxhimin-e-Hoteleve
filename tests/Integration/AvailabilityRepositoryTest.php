<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

require_once dirname(__DIR__, 2) . '/src/Core/helpers.php';

use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Services\AvailabilityService;
use HotelHub\Services\PricingService;
use HotelHub\Repositories\PricingRuleRepository;
use HotelHub\Repositories\PromotionRepository;

final class AvailabilityRepositoryTest extends DatabaseTestCase
{
    public function testAvailabilityCountsFutureUnreservedRoomsAndHonorsTypeFilter(): void
    {
        $roomType = (int) self::value('SELECT id FROM room_types WHERE capacity >= 2 ORDER BY id LIMIT 1');
        $guestId = (int) self::value('SELECT id FROM guests ORDER BY id LIMIT 1');
        $from = self::day(220);
        $to = self::day(222);
        $repository = new AvailabilityRepository(self::$pdo);
        $baseline = $this->availabilityCount($repository->search($from, $to, 2, $roomType), $roomType);

        $availableRoom = $this->addRoom($roomType, 'AT' . random_int(100000, 999999), 'available', 'ready');
        $reservedRoom = $this->addRoom($roomType, 'RT' . random_int(100000, 999999), 'available', 'ready');
        $cleaningRoom = $this->addRoom($roomType, 'CT' . random_int(100000, 999999), 'cleaning', 'in_cleaning');
        $insert = self::$pdo->prepare("INSERT INTO reservations (code, guest_id, room_id, check_in, check_out, adults, status, total_amount) VALUES (?, ?, ?, ?, ?, 2, 'confirmed', 100.00)");
        $insert->execute(['AV' . strtoupper(bin2hex(random_bytes(3))), $guestId, $reservedRoom, $from, $to]);

        $row = $this->availabilityRow($repository->search($from, $to, 2, $roomType), $roomType);
        self::assertSame($baseline + 2, (int) $row['available_count']);
        self::assertTrue((bool) $row['is_available']);
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM reservations WHERE room_id = ? AND check_in < ? AND check_out > ?', [$availableRoom, $to, $from]));
        self::assertSame(1, (int) self::value('SELECT COUNT(*) FROM reservations WHERE room_id = ? AND check_in < ? AND check_out > ?', [$reservedRoom, $to, $from]));
        self::assertSame('in_cleaning', self::value('SELECT status FROM room_housekeeping WHERE room_id = ?', [$cleaningRoom]));
        self::assertSame([], $repository->search($from, $to, 2, $roomType + 9999), 'Filtri për lloj dhome nuk duhet të kthejë tipe tjera.');
    }

    public function testFreeRoomsReturnsOnlyBookableRoomsAndNeverOperationalFields(): void
    {
        $typeInsert = self::$pdo->prepare('INSERT INTO room_types (name, description, base_price, capacity) VALUES (?, ?, 125.00, 2)');
        $typeInsert->execute(['Free Rooms ' . bin2hex(random_bytes(4)), 'test']);
        $typeId = (int) self::$pdo->lastInsertId();
        $smallTypeInsert = self::$pdo->prepare('INSERT INTO room_types (name, description, base_price, capacity) VALUES (?, ?, 90.00, 1)');
        $smallTypeInsert->execute(['Small Free Rooms ' . bin2hex(random_bytes(4)), 'test']);
        $smallTypeId = (int) self::$pdo->lastInsertId();
        $from = self::day(230);
        $to = self::day(232);
        $guestId = (int) self::value('SELECT id FROM guests ORDER BY id LIMIT 1');
        $free = $this->addRoom($typeId, 'F' . random_int(100000, 999999), 'available', 'ready');
        $this->addRoom($typeId, 'M' . random_int(100000, 999999), 'maintenance', 'ready');
        $cleaning = $this->addRoom($typeId, 'C' . random_int(100000, 999999), 'cleaning', 'ready');
        $notReady = $this->addRoom($typeId, 'H' . random_int(100000, 999999), 'available', 'in_cleaning');
        $reserved = $this->addRoom($typeId, 'R' . random_int(100000, 999999), 'available', 'ready');
        $tooSmall = $this->addRoom($smallTypeId, 'S' . random_int(100000, 999999), 'available', 'ready');
        $insert = self::$pdo->prepare("INSERT INTO reservations (code, guest_id, room_id, check_in, check_out, adults, status, total_amount) VALUES (?, ?, ?, ?, ?, 2, 'confirmed', 100.00)");
        $insert->execute(['FR' . strtoupper(bin2hex(random_bytes(3))), $guestId, $reserved, $from, $to]);

        $repo = new AvailabilityRepository(self::$pdo);
        $rows = $repo->freeRooms($from, $to, 2, $typeId);
        $today = array_column($repo->freeRooms(self::day(0), self::day(1), 2, $typeId), 'room_id');
        self::assertContains($free, $today);
        self::assertNotContains($cleaning, $today);
        self::assertEqualsCanonicalizing([$free,$cleaning,$notReady], array_column($rows, 'room_id'));
        self::assertNotContains($notReady, $today);
        self::assertNotContains($reserved, array_column($rows, 'room_id'));
        self::assertNotContains($tooSmall, array_column($repo->freeRooms($from, $to, 2), 'room_id'));
        self::assertSame([
            'room_id', 'number', 'floor', 'room_type_id', 'room_type_name', 'room_type_name_en', 'capacity', 'base_price', 'image_path',
        ], array_keys($rows[0]));

        $service = new AvailabilityService($repo, new PricingService(new PricingRuleRepository(self::$pdo), new PromotionRepository(self::$pdo)));
        $groups = $service->freeRooms(['check_in' => $from, 'check_out' => $to, 'guests' => '2', 'room_type_id' => (string) $typeId]);
        $group = array_values(array_filter($groups, static fn (array $item): bool => (int) $item['room_type_id'] === $typeId))[0];
        self::assertSame(count($group['rooms']), (int) $group['available_count']);
        self::assertEqualsCanonicalizing([$free,$cleaning,$notReady], array_column($group['rooms'], 'room_id'));
        self::assertSame(['room_id', 'number', 'floor'], array_keys($group['rooms'][0]));
        self::assertArrayNotHasKey('status', $group['rooms'][0]);
        self::assertArrayNotHasKey('housekeeping_status', $group['rooms'][0]);
        self::assertArrayNotHasKey('reservation_id', $group['rooms'][0]);
        self::assertArrayNotHasKey('guest_id', $group['rooms'][0]);
    }

    private function addRoom(int $roomType, string $number, string $roomStatus, string $housekeepingStatus): int
    {
        $insert = self::$pdo->prepare('INSERT INTO rooms (room_type_id, number, floor, status) VALUES (?, ?, 1, ?)');
        $insert->execute([$roomType, $number, $roomStatus]);
        $id = (int) self::$pdo->lastInsertId();
        self::$pdo->prepare('INSERT INTO room_housekeeping (room_id, status) VALUES (?, ?)')->execute([$id, $housekeepingStatus]);
        return $id;
    }

    /** @param list<array<string,mixed>> $rows @return array<string,mixed> */
    private function availabilityRow(array $rows, int $roomType): array
    {
        foreach ($rows as $row) if ((int) $row['room_type_id'] === $roomType) return $row;
        self::fail('Lloji i filtruar i dhomës duhej të kthehej.');
    }

    /** @param list<array<string,mixed>> $rows */
    private function availabilityCount(array $rows, int $roomType): int
    {
        return (int) $this->availabilityRow($rows, $roomType)['available_count'];
    }
}
