<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Enums\RolePermissions;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Repositories\EventFinancialRepository;
use HotelHub\Repositories\WaitlistRepository;
use HotelHub\Services\SmtpMailer;
use HotelHub\Services\WaitlistNotificationService;

final class BookingRegressionTest extends DatabaseTestCase
{
    public function testReceptionCanOpenIncidentsAndFilterBothVipGroups(): void
    {
        self::assertTrue(RolePermissions::allows('receptionist', 'incidents.view'));
        $service = $this->reservations();
        $data = ['room_id' => '3', 'guest_id' => '2', 'adults' => '1'];
        $vip = $service->create($data + ['check_in' => self::day(171), 'check_out' => self::day(172)], self::STAFF);
        $regular = $service->create($data + ['check_in' => self::day(173), 'check_out' => self::day(174)], self::STAFF);
        self::$pdo->prepare('UPDATE reservations SET is_vip = 1 WHERE id = ?')->execute([$vip]);
        foreach (['1', '0'] as $filter) {
            $ids = array_column($service->listFor(['vip' => $filter], self::STAFF), 'id');
            self::assertContains($filter === '1' ? $vip : $regular, $ids);
            self::assertNotContains($filter === '1' ? $regular : $vip, $ids);
        }
    }

    public function testShorteningPaidStayCannotMakeBalanceNegative(): void
    {
        $service = $this->reservations();
        $data = ['room_id' => '3', 'guest_id' => '2', 'adults' => '1', 'check_in' => self::day(180)];
        $id = $service->create($data + ['check_out' => self::day(182)], self::STAFF);
        $service->addPayment($id, ['amount' => $this->invoice($id)['grand_total'], 'method' => 'cash'], self::STAFF);
        try {
            $service->update($id, $data + ['check_out' => self::day(181)], self::STAFF);
            self::fail('A shorter stay would leave an overpayment.');
        } catch (ValidationException $exception) {
            self::assertArrayHasKey('room_id', $exception->errors());
            self::assertSame(self::day(182), self::value('SELECT check_out FROM reservations WHERE id=?', [$id]));
            self::assertSame('0.00', $this->invoice($id)['balance']);
        }
    }

    public function testExpiredQuoteReleasesOnlyUnconfirmedHall(): void
    {
        $events = new EventManagementRepository(self::$pdo, new AuditLogRepository(self::$pdo));
        $start = self::day(155) . ' 09:00:00';
        $end = self::day(155) . ' 11:00:00';
        $insert = self::$pdo->prepare("INSERT INTO event_bookings
            (code,space_id,title,event_type,organizer_name,starts_at,ends_at,attendees,total_amount,status,created_by,quote_expires_at)
            VALUES (?,1,'Test','meeting','Guest',?,?,10,100,'offered',1,DATE_SUB(NOW(), INTERVAL 1 DAY))");
        $insert->execute(['EXPIRE1', $start, $end]);
        $id = (int) self::$pdo->lastInsertId();
        self::assertNull($events->spaceDateAvailability(1, $start, $end));
        $events->updateStatus($id, 'confirmed', null, 1);
        self::assertSame('occupied', $events->spaceDateAvailability(1, $start, $end));
        $events->updateStatus($id, 'in_progress', null, 1);
        self::assertSame('occupied', $events->spaceDateAvailability(1, $start, $end));
        $insert->execute(['EXPIRE2', $start, $end]);
        $this->expectException(AppException::class);
        $events->updateStatus((int) self::$pdo->lastInsertId(), 'confirmed', null, 1);
    }

    public function testEventReportFiltersRevenueAndCountsCancellationsOnce(): void
    {
        $date = self::day(167);
        $insert = self::$pdo->prepare("INSERT INTO event_bookings
            (code,space_id,title,event_type,organizer_name,starts_at,ends_at,attendees,total_amount,status,created_by)
            VALUES (?,1,'Report','meeting','Guest',?,?,10,100,?,1)");
        foreach (['cancelled', 'confirmed'] as $i => $status) {
            $insert->execute(['REPORT' . $i, $date . ' 08:00:00', $date . ' 10:00:00', $status]);
        }
        $reports = new EventFinancialRepository(self::$pdo);
        $period = ['from' => $date, 'to' => $date, 'event_type' => 'meeting', 'space_id' => 1];
        $result = $reports->report($period);
        self::assertSame(1, $result['summary']['cancellations']);
        self::assertSame('100.00', $result['summary']['revenue']);
        self::assertSame('100.00', $result['summary']['open_balance']);
        self::assertCount(1, $result['open_balances']);
        self::assertSame(1, $reports->report($period + ['status' => 'confirmed'])['summary']['event_count']);
    }

    public function testUndeliveredOfferKeepsItsPlaceInTheQueue(): void
    {
        $queue = new WaitlistRepository(self::$pdo);
        $id = $queue->create(6, 2, self::day(191), self::day(193), 1);
        $service = new WaitlistNotificationService($queue, new SmtpMailer(['host' => '']), new AvailabilityRepository(self::$pdo));
        self::assertFalse($service->roomBecameAvailable(self::day(191), self::day(193), 2));
        self::assertSame('waiting', self::value('SELECT status FROM waitlist_entries WHERE id=?', [$id]));
    }

    public function testWaitlistSkipsOversizedGroupsAndUnavailableRooms(): void
    {
        $queue = new WaitlistRepository(self::$pdo);
        $from = self::day(190);
        $to = self::day(192);
        $large = $queue->create(6, null, $from, $to, 3);
        $small = $queue->create(6, 1, $from, $to, 1);
        $waiting = $queue->create(6, null, $from, $to, 1);
        self::assertSame($small, (int) $queue->offerFirstFor($from, $to, 1)['id']);
        self::$pdo->prepare('UPDATE waitlist_entries SET expires_at = DATE_SUB(NOW(),INTERVAL 1 HOUR) WHERE id=?')->execute([$small]);
        self::$pdo->exec("UPDATE rooms SET status='occupied' WHERE room_type_id=1");
        $service = new WaitlistNotificationService($queue, new SmtpMailer(['host' => '']), new AvailabilityRepository(self::$pdo));
        self::assertSame(0, $service->advanceExpiredOffers());
        foreach ([$large, $waiting] as $id) {
            self::assertSame('waiting', self::value('SELECT status FROM waitlist_entries WHERE id=?', [$id]));
        }
    }
}
