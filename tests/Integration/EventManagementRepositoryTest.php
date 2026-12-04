<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\EventManagementRepository;

final class EventManagementRepositoryTest extends DatabaseTestCase
{
    public function testEventPaymentTracksStaffAndRejectsOverpayment(): void
    {
        $suffix = bin2hex(random_bytes(4));
        $user = self::insert("INSERT INTO users(name,email,password_hash,role) VALUES('Event Staff',:email,'hash','receptionist')", ['email' => 'event-' . $suffix . '@example.test']);
        $space = self::insert("INSERT INTO event_spaces(code,name,min_capacity,max_capacity,hourly_rate,status) VALUES(:code,'Test Hall',1,100,50,'active')", ['code' => 'H' . strtoupper($suffix)]);
        $booking = self::insert("INSERT INTO event_bookings(code,space_id,title,event_type,organizer_name,starts_at,ends_at,attendees,total_amount,status,created_by) VALUES(:code,:space,'Test event','meeting','Organizer',DATE_ADD(NOW(),INTERVAL 2 DAY),TIMESTAMPADD(HOUR,2,DATE_ADD(NOW(),INTERVAL 2 DAY)),10,100,'confirmed',:user)", ['code' => 'EVT' . strtoupper($suffix), 'space' => $space, 'user' => $user]);
        $repository = new EventManagementRepository(self::$pdo, new AuditLogRepository(self::$pdo));

        $repository->payment($booking, '40.00', 'cash', null, $user);
        self::assertSame('40.00', self::value('SELECT amount FROM event_booking_payments WHERE booking_id=:id', ['id' => $booking]));
        self::assertSame('payment_recorded', self::value('SELECT action FROM event_booking_history WHERE booking_id=:id ORDER BY id DESC LIMIT 1', ['id' => $booking]));
        try {
            $repository->payment($booking, '60.01', 'card', null, $user);
            self::fail('Overpayment should be rejected.');
        } catch (AppException $exception) {
            self::assertSame(422, $exception->getStatusCode());
        }
        self::assertSame(1, (int) self::value('SELECT COUNT(*) FROM event_booking_payments WHERE booking_id=:id', ['id' => $booking]));
    }

    private static function insert(string $sql, array $params): int
    {
        $statement = self::$pdo->prepare($sql);
        $statement->execute($params);
        return (int) self::$pdo->lastInsertId();
    }
}
