<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\EmailDeliveryRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\MessageDeliveryRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\SurveyRepository;
use HotelHub\Services\EmailSender;
use HotelHub\Services\GuestMessageSender;
use HotelHub\Services\ReservationNotificationService;
use HotelHub\Services\RoomOperationsService;

final class RoomReadinessNotificationTest extends DatabaseTestCase
{
    public function testReadyArrivalUsesPreferredLanguageConsentAndDedupe(): void
    {
        $reservationId=$this->arrival(1,true,'sms','en');
        self::$pdo->prepare("UPDATE rooms SET status='available' WHERE id=1")->execute();
        self::$pdo->prepare("UPDATE room_housekeeping SET status='ready' WHERE room_id=1")->execute();
        $email=new class implements EmailSender { public array $sent=[]; public function send(string $to,string $subject,string $body):void{$this->sent[]=compact('to','subject','body');} };
        $messenger=new class implements GuestMessageSender { public array $sent=[]; public function isConfigured(string $channel):bool{return true;} public function send(string $channel,string $to,string $body):array{$this->sent[]=compact('channel','to','body');return ['ok'=>true,'id'=>'fake-message-1'];} };
        $notifications=$this->notifications($email,$messenger);

        $notifications->roomBecameReady(1);
        $notifications->roomBecameReady(1);

        $code=(string)self::value('SELECT code FROM reservations WHERE id=?',[$reservationId]);
        self::assertCount(1,$email->sent);
        self::assertSame('besa@example.test',$email->sent[0]['to']);
        self::assertStringContainsString('Your room is ready',$email->sent[0]['body']);
        self::assertStringContainsString($code,$email->sent[0]['body']);
        self::assertCount(1,$messenger->sent);
        self::assertStringContainsString('room 101',$messenger->sent[0]['body']);
        self::assertSame('sent',self::value("SELECT status FROM email_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$reservationId]));
        self::assertSame('sent',self::value("SELECT status FROM message_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$reservationId]));
    }

    public function testNoMessageWithoutConsentAndNoNotificationForNonArrival(): void
    {
        $reservationId=$this->arrival(10,false,'whatsapp','sq');
        self::$pdo->prepare("UPDATE rooms SET status='available' WHERE id=10")->execute();
        self::$pdo->prepare("UPDATE room_housekeeping SET status='ready' WHERE room_id=10")->execute();
        $email=new class implements EmailSender { public array $sent=[]; public function send(string $to,string $subject,string $body):void{$this->sent[]=compact('to','subject','body');} };
        $messenger=new class implements GuestMessageSender { public array $sent=[]; public function isConfigured(string $channel):bool{return true;} public function send(string $channel,string $to,string $body):array{$this->sent[]=compact('channel','to','body');return ['ok'=>true];} };
        $notifications=$this->notifications($email,$messenger);

        $notifications->roomBecameReady(10);
        self::assertCount(1,$email->sent);
        self::assertStringContainsString('Dhoma juaj është gati',$email->sent[0]['body']);
        self::assertCount(0,$messenger->sent);
        self::assertSame(0,(int)self::value("SELECT COUNT(*) FROM message_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$reservationId]));

        $pendingId=$this->arrival(11,true,'sms','en','pending');
        $notifications->roomBecameReady(11);
        self::assertCount(1,$email->sent);
        self::assertSame(0,(int)self::value("SELECT COUNT(*) FROM email_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$pendingId]));
    }

    public function testProviderFailuresAreLoggedAndDoNotUndoHousekeepingChange(): void
    {
        $reservationId=$this->arrival(12,true,'sms','en');
        $email=new class implements EmailSender { public function send(string $to,string $subject,string $body):void{throw new \RuntimeException('SMTP test failure');} };
        $messenger=new class implements GuestMessageSender { public function isConfigured(string $channel):bool{return true;} public function send(string $channel,string $to,string $body):array{return ['ok'=>false,'error'=>'Twilio test failure'];} };
        $repo=new RoomOperationsRepository(self::$pdo);
        $service=new RoomOperationsService(self::$pdo,$repo,new AuditLogRepository(self::$pdo),$this->notifications($email,$messenger));

        $service->changeHousekeepingStatus(12,'ready',(int)self::STAFF['id']);

        self::assertSame('ready',self::value('SELECT status FROM room_housekeeping WHERE room_id=12'));
        self::assertSame('available',self::value('SELECT status FROM rooms WHERE id=12'));
        self::assertSame('failed',self::value("SELECT status FROM email_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$reservationId]));
        self::assertSame('failed',self::value("SELECT status FROM message_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$reservationId]));

        $service->changeHousekeepingStatus(12,'in_cleaning',(int)self::STAFF['id']);
        $service->changeHousekeepingStatus(12,'ready',(int)self::STAFF['id']);
        self::assertSame(2,(int)self::value("SELECT attempts FROM email_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$reservationId]));
        self::assertSame(2,(int)self::value("SELECT attempts FROM message_delivery_logs WHERE reservation_id=? AND event='room_ready'",[$reservationId]));
    }

    private function notifications(EmailSender $email,GuestMessageSender $messenger): ReservationNotificationService
    {
        return new ReservationNotificationService(new ReservationRepository(self::$pdo),$email,new GuestPreferenceRepository(self::$pdo),$messenger,new MessageDeliveryRepository(self::$pdo),new SurveyRepository(self::$pdo),'https://example.test',new EmailDeliveryRepository(self::$pdo));
    }

    private function arrival(int $roomId,bool $consent,string $channel,string $language,string $status='confirmed'): int
    {
        self::$pdo->prepare("UPDATE rooms SET status='cleaning' WHERE id=?")->execute([$roomId]);
        self::$pdo->prepare("UPDATE room_housekeeping SET status='needs_cleaning' WHERE room_id=?")->execute([$roomId]);
        $code=strtoupper(substr(bin2hex(random_bytes(4)),0,8));
        if (!in_array($status,['confirmed','pending','cancelled','checked_out'],true)) throw new \InvalidArgumentException('Invalid test status.');
        $q=self::$pdo->prepare('INSERT INTO reservations(code,guest_id,room_id,created_by,check_in,check_out,adults,children,status,total_amount) VALUES(?,?,?,2,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 1 DAY),1,0,?,40)');
        $q->execute([$code,1,$roomId,$status]);$id=(int)self::$pdo->lastInsertId();
        $guestUserId=(int)self::value('SELECT user_id FROM guests WHERE id=1');
        $pref=self::$pdo->prepare('INSERT INTO guest_preferences(user_id,messaging_consent,messaging_channel,email_language) VALUES(?,?,?,?) ON DUPLICATE KEY UPDATE messaging_consent=VALUES(messaging_consent),messaging_channel=VALUES(messaging_channel),email_language=VALUES(email_language)');
        $pref->execute([$guestUserId,$consent?1:0,$channel,$language]);
        // Seed guest one is linked to the demo guest account and has a verified-format phone/email.
        return $id;
    }
}
