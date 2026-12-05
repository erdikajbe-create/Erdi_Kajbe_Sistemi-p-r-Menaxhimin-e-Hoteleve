<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Repositories\AvailabilityRepository;

final class AvailabilityRepositoryTest extends DatabaseTestCase
{
    public function testAvailabilityCountsOnlyReadyUnreservedRoomsAndHonorsTypeFilter(): void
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
        self::assertSame($baseline + 1, (int) $row['available_count'], 'Vetëm dhoma e pastër dhe e lirë duhet të shtojë kapacitet.');
        self::assertTrue((bool) $row['is_available']);
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM reservations WHERE room_id = ? AND check_in < ? AND check_out > ?', [$availableRoom, $to, $from]));
        self::assertSame(1, (int) self::value('SELECT COUNT(*) FROM reservations WHERE room_id = ? AND check_in < ? AND check_out > ?', [$reservedRoom, $to, $from]));
        self::assertSame('in_cleaning', self::value('SELECT status FROM room_housekeeping WHERE room_id = ?', [$cleaningRoom]));
        self::assertSame([], $repository->search($from, $to, 2, $roomType + 9999), 'Filtri për lloj dhome nuk duhet të kthejë tipe tjera.');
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
