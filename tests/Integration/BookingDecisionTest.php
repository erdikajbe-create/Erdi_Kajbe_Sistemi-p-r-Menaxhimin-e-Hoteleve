<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\EmailDeliveryRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Services\EventManagementService;
use HotelHub\Services\EventSpaceImageStorage;
use HotelHub\Services\HtmlEmailSender;
use HotelHub\Services\ReservationNotificationService;
use HotelHub\Services\ReservationService;

final class BookingDecisionTest extends DatabaseTestCase
{
    private RecordingBookingMailer $mail;
    private ReservationService $rooms;
    private EventManagementService $halls;

    protected function setUp(): void
    {
        $this->mail = new RecordingBookingMailer();
        $repo = new ReservationRepository(self::$pdo);
        $notifications = new ReservationNotificationService($repo, $this->mail, emailLogs: new EmailDeliveryRepository(self::$pdo));
        $this->rooms = new ReservationService(self::$pdo, $repo, new RoomRepository(self::$pdo), new GuestRepository(self::$pdo),
            new ServiceRepository(self::$pdo), notifications: $notifications);
        $this->halls = new EventManagementService(new EventManagementRepository(self::$pdo, new AuditLogRepository(self::$pdo)),
            new EventSpaceImageStorage(), mailer: $this->mail);
    }

    protected function tearDown(): void
    {
        unset($_SESSION['_locale']);
    }

    private function requestRoom(int $offset): int
    {
        return $this->rooms->create(['room_type_id' => '2', 'check_in' => self::day($offset),
            'check_out' => self::day($offset + 1), 'adults' => '1'], self::GUEST);
    }

    private function requestHall(int $offset): int
    {
        self::$pdo->exec("INSERT INTO event_spaces(code,name,min_capacity,max_capacity,hourly_rate,status)
            VALUES ('H$offset','Hall & Garden',1,100,50,'active')");
        return $this->halls->createPublicInquiry([
            'space_id' => self::$pdo->lastInsertId(), 'title' => 'Team retreat', 'attendees' => '20',
            'organizer_name' => 'Erdi', 'organizer_email' => 'organizer@example.test', 'event_type' => 'meeting',
            'starts_at' => self::day($offset) . 'T12:00', 'ends_at' => self::day($offset) . 'T14:00',
        ]);
    }

    public function testBothDecisionsUseOriginalLanguageAndRecipientAfterStaffSwitch(): void
    {
        $offset = 160;
        foreach (['sq', 'en'] as $lang) {
            foreach (['confirmed', 'rejected'] as $event) {
                $_SESSION['_locale'] = $lang;
                $room = $this->requestRoom(++$offset);
                $hall = $this->requestHall($offset);
                $_SESSION['_locale'] = $lang === 'sq' ? 'en' : 'sq';
                $this->mail->messages = [];
                $reason = $lang === 'sq' ? 'Mirëmbajtje <test>' : 'Maintenance <test>';
                $reject = $event === 'rejected';
                self::assertTrue($reject ? $this->rooms->reject($room, self::STAFF, $reason) : $this->rooms->confirm($room, self::STAFF));
                self::assertTrue($this->halls->updateStatus($hall, ['status' => $event, 'reason' => $reason], 2));
                self::assertCount(2, $this->mail->messages);
                self::assertSame('besa@example.test', $this->mail->messages[0]['to']);
                self::assertSame('organizer@example.test', $this->mail->messages[1]['to']);
                foreach ($this->mail->messages as $message) {
                    self::assertStringContainsString('lang="' . $lang . '"', $message['html']);
                    self::assertStringContainsString($lang === 'sq' ? ($reject ? 'u refuzua' : 'u konfirmua') : ($reject ? 'declined' : 'confirmed'), $message['subject']);
                    self::assertStringContainsString($lang === 'sq' ? 'Me respekt' : 'Kind regards', $message['text']);
                    self::assertStringNotContainsString('<test>', $message['html']);
                    if ($reject) {
                        self::assertStringContainsString($reason, $message['text']);
                        self::assertStringContainsString('&lt;test&gt;', $message['html']);
                        self::assertStringNotContainsString(' EUR', $message['text']);
                    } else {
                        self::assertStringNotContainsString($reason, $message['text']);
                    }
                }
                foreach (['reservations' => $room, 'event_bookings' => $hall] as $table => $id) {
                    self::assertSame($reject ? $reason : null, self::value("SELECT rejection_reason FROM $table WHERE id=?", [$id]));
                }
                self::assertSame($lang, self::value("SELECT language FROM email_delivery_logs WHERE reservation_id=? AND event=? AND status='sent'", [$room, $event]));
                self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM event_booking_history WHERE booking_id=? AND action='email_sent'", [$hall]));
            }
        }
    }

    public function testInvalidOrRepeatedDecisionsDoNotSendEmail(): void
    {
        $room = $this->requestRoom(190);
        $hall = $this->requestHall(190);
        $this->mail->messages = [];
        foreach (['   ', str_repeat('ë', 501)] as $reason) {
            try {
                $this->rooms->reject($room, self::STAFF, $reason);
                self::fail('Expected invalid room reason');
            } catch (ValidationException $e) { self::assertArrayHasKey('reason', $e->errors()); }
            try {
                $this->halls->updateStatus($hall, ['status' => 'rejected', 'reason' => $reason], 2);
                self::fail('Expected invalid hall reason');
            } catch (ValidationException $e) { self::assertArrayHasKey('reason', $e->errors()); }
        }
        try {
            $this->rooms->reject($room, self::GUEST, 'Test');
            self::fail('Expected staff access check');
        } catch (AppException $e) { self::assertSame(403, $e->getStatusCode()); }
        self::assertSame([], $this->mail->messages);
        $this->rooms->confirm($room, self::STAFF);
        $this->halls->updateStatus($hall, ['status' => 'confirmed'], 2);
        try {
            $this->rooms->reject($room, self::STAFF, 'Test');
            self::fail('Already confirmed');
        } catch (AppException $e) { self::assertSame(409, $e->getStatusCode()); }
        try {
            $this->halls->updateStatus($hall, ['status' => 'rejected', 'reason' => 'Test'], 2);
            self::fail('Already confirmed');
        } catch (AppException $e) { self::assertSame(409, $e->getStatusCode()); }
        self::assertCount(2, $this->mail->messages);
    }

    public function testTransportFailureDoesNotUndoDecisions(): void
    {
        $room = $this->requestRoom(200);
        $hall = $this->requestHall(200);
        $this->mail->fail = true;
        self::assertFalse($this->rooms->reject($room, self::STAFF, 'Test'));
        self::assertFalse($this->halls->updateStatus($hall, ['status' => 'confirmed'], 2));
        self::assertSame('cancelled', self::value('SELECT status FROM reservations WHERE id=?', [$room]));
        self::assertSame('confirmed', self::value('SELECT status FROM event_bookings WHERE id=?', [$hall]));
        self::assertSame('failed', self::value("SELECT status FROM email_delivery_logs WHERE reservation_id=? AND event='rejected'", [$room]));
        self::assertSame(1, (int) self::value("SELECT COUNT(*) FROM event_booking_history WHERE booking_id=? AND action='email_failed'", [$hall]));
    }
}

final class RecordingBookingMailer implements HtmlEmailSender
{
    public array $messages = [];
    public bool $fail = false;

    public function send(string $to, string $subject, string $body): void
    {
        $this->messages[] = compact('to', 'subject', 'body');
    }

    public function sendHtml(string $to, string $subject, string $text, string $html): void
    {
        if ($this->fail) throw new \RuntimeException('Simulated delivery failure');
        $this->messages[] = compact('to', 'subject', 'text', 'html');
    }
}
