<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Core\SqlScript;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Repositories\GuestExperienceRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\RoomTypeRepository;

final class GuestExperienceRepositoryTest extends DatabaseTestCase
{
    public function testVipSeedIsIdempotentAndPublicTypesRequirePhysicalRooms(): void
    {
        $seedFile = dirname(__DIR__, 2) . '/database/seed_vip_room.sql';
        SqlScript::runFile(self::$pdo, $seedFile);
        SqlScript::runFile(self::$pdo, $seedFile);

        $types = new RoomTypeRepository(self::$pdo);
        $vip = null;
        foreach ($types->all() as $type) {
            if (strtoupper($type['name']) === 'VIP') {
                $vip = $type;
            }
        }

        self::assertNotNull($vip);
        self::assertSame('250.00', (string) $vip['base_price']);
        self::assertSame('VIP', $vip['name_en']);
        self::assertSame(0, (int) self::value('SELECT COUNT(*) FROM rooms WHERE room_type_id=:id', ['id' => $vip['id']]));
        self::assertSame(
            1,
            (int) self::value('SELECT COUNT(*) FROM room_types WHERE UPPER(name)=\'VIP\''),
        );
        self::assertSame(
            0,
            count(array_filter($types->publicAll(), static fn (array $type): bool => strtoupper($type['name']) === 'VIP')),
        );
        self::assertSame(
            [],
            (new AvailabilityRepository(self::$pdo))->search(self::day(10), self::day(12), 1, (int) $vip['id']),
        );

        self::$pdo->prepare(
            "INSERT INTO rooms(room_type_id,number,floor,status) VALUES(:type,'V900',9,'available')",
        )->execute(['type' => $vip['id']]);
        self::assertCount(
            1,
            array_filter($types->publicAll(), static fn (array $type): bool => strtoupper($type['name']) === 'VIP'),
        );

        $availability = (new AvailabilityRepository(self::$pdo))->search(
            self::day(10),
            self::day(12),
            1,
            (int) $vip['id'],
        );
        self::assertCount(1, $availability);
        self::assertTrue($availability[0]['is_available']);
        self::assertSame(1, $availability[0]['available_count']);
        self::assertSame('500.00', (string) $availability[0]['total_amount']);
    }

    public function testGuestConsentVipAuditAndPreparationPrivacy(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $staff = self::insert(
            "INSERT INTO users(name,email,password_hash,role) VALUES('VIP Staff',:email,'hash','receptionist')",
            ['email' => 'vip-staff-' . $suffix . '@example.test'],
        );
        $housekeeper = self::insert(
            "INSERT INTO users(name,email,password_hash,role) VALUES('VIP Housekeeper',:email,'hash','housekeeping')",
            ['email' => 'vip-housekeeper-' . $suffix . '@example.test'],
        );
        $guest = self::insert(
            "INSERT INTO users(name,email,password_hash,role) VALUES('VIP Guest',:email,'hash','guest')",
            ['email' => 'vip-guest-' . $suffix . '@example.test'],
        );
        $guestRow = self::insert(
            "INSERT INTO guests(user_id,first_name,last_name) VALUES(:uid,'VIP','Guest')",
            ['uid' => $guest],
        );
        $type = self::insert(
            "INSERT INTO room_types(name,description,base_price,capacity) VALUES(:name,'test',50,2)",
            ['name' => 'VIPTEST-' . $suffix],
        );
        $room = self::insert(
            "INSERT INTO rooms(room_type_id,number,floor,status) VALUES(:type,:num,1,'available')",
            ['type' => $type, 'num' => 'V' . $suffix],
        );
        $reservation = self::insert(
            "INSERT INTO reservations(code,guest_id,room_id,check_in,check_out,adults,status,total_amount) "
            . "VALUES(:code,:guest,:room,DATE_ADD(CURDATE(),INTERVAL 2 DAY),DATE_ADD(CURDATE(),INTERVAL 4 DAY),1,'confirmed',100)",
            ['code' => strtoupper(substr($suffix, 0, 8)), 'guest' => $guestRow, 'room' => $room],
        );

        $audit = new AuditLogRepository(self::$pdo);
        $preferences = new GuestPreferenceRepository(self::$pdo, $audit);
        $preferences->save(
            $guest,
            'Dairy-free',
            null,
            null,
            false,
            false,
            null,
            'sq',
            ['allergies' => 'Dairy', 'pillow_type' => 'Firm', 'share_preferences' => false],
            $guest,
        );
        self::assertSame([], $preferences->forStaffPreparation($guest));
        $preferences->save(
            $guest,
            'Dairy-free',
            null,
            null,
            false,
            false,
            null,
            'sq',
            ['allergies' => 'Dairy', 'pillow_type' => 'Firm', 'share_preferences' => true],
            $guest,
        );
        self::assertSame('Dairy', $preferences->forStaffPreparation($guest)['allergies']);

        $repository = new GuestExperienceRepository(self::$pdo, $audit, $preferences);
        $repository->setGuestVip($guest, true, 'Frequent guest', $staff);
        $repository->setReservationVip($reservation, true, 'Executive visit', $staff);
        self::assertSame(1, (int) $repository->vipForUser($guest)['vip_status']);
        self::assertSame(2, $repository->generatePreparation($reservation, $staff));
        self::assertSame(2, $repository->generatePreparation($reservation, $staff));

        $tasks = $repository->preparationTasks($reservation);
        self::assertCount(2, $tasks);
        self::assertFalse($repository->hasAssignedPreparationTask($reservation, $housekeeper));
        try {
            $repository->updatePreparationTask((int) $tasks[0]['id'], 'completed', null, null, '', $staff);
            self::fail('A task without an assignee and deadline must not be updated.');
        } catch (AppException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }

        $due = date('Y-m-d H:i:s', strtotime('+1 day'));
        $repository->updatePreparationTask((int) $tasks[0]['id'], 'pending', $housekeeper, $due, '', $staff);
        self::assertTrue($repository->hasAssignedPreparationTask($reservation, $housekeeper));
        self::assertCount(1, $repository->preparationTasks($reservation, $housekeeper));
        self::assertCount(
            1,
            $repository->workQueue(self::day(1), self::day(5), '', $housekeeper),
        );
        $repository->updatePreparationTask((int) $tasks[0]['id'], 'completed', null, null, '', $housekeeper, $housekeeper);
        self::assertGreaterThan(
            0,
            (int) self::value(
                'SELECT COUNT(*) FROM guest_preparation_history WHERE task_id=:id',
                ['id' => $tasks[0]['id']],
            ),
        );

        $preferences->save(
            $guest,
            'Dairy-free',
            null,
            null,
            false,
            false,
            null,
            'sq',
            ['allergies' => 'Peanuts', 'pillow_type' => 'Soft', 'share_preferences' => true],
            $guest,
        );
        self::assertSame(2, $repository->generatePreparation($reservation, $staff));
        self::assertSame(
            'Peanuts',
            $repository->preparationTasks($reservation)[0]['details'],
        );

        $preferences->clearStayPreferences($guest, $guest);
        self::assertSame([], $preferences->forStaffPreparation($guest));
        self::assertCount(0, $repository->preparationTasks($reservation));
        self::assertSame(
            0,
            (int) self::value('SELECT COUNT(*) FROM guest_preparation_history WHERE task_id=:id', ['id' => $tasks[0]['id']]),
        );
        self::assertGreaterThan(
            0,
            (int) self::value(
                "SELECT COUNT(*) FROM audit_logs WHERE actor_id=:id AND action='guest.preparation_preferences_revoked'",
                ['id' => $guest],
            ),
        );
        self::assertGreaterThan(
            0,
            (int) self::value(
                "SELECT COUNT(*) FROM audit_logs WHERE actor_id=:id AND action LIKE 'guest.%'",
                ['id' => $staff],
            ),
        );
    }

    private static function insert(string $sql, array $params): int
    {
        $query = self::$pdo->prepare($sql);
        $query->execute($params);

        return (int) self::$pdo->lastInsertId();
    }
}
