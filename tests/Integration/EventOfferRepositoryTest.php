<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\EventOfferRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Services\EmailSender;
use HotelHub\Services\EventOfferService;
use HotelHub\Services\PrivateEventDocumentStorage;
use RuntimeException;

final class EventOfferRepositoryTest extends DatabaseTestCase
{
    public function testOfferAcceptanceConfirmsBookingAndContractVersionsAreImmutable(): void
    {
        [$repo,$booking,$guest,$actor]=$this->fixture('offer-flow');
        $offer=$repo->create($booking,null,['title'=>'Conference','subtotal'=>'300.00','tax_percent'=>'0.00','tax_amount'=>'0.00','total_amount'=>'300.00'],['terms'=>'Standard terms','payment'=>null,'cancellation'=>null],date('Y-m-d H:i:s',time()+86400),$actor);
        self::assertTrue($repo->claimEmail($offer,'guest-'.$guest.'@example.test'));
        $repo->emailResult($offer,false,'SMTP offline');
        self::assertSame('draft',self::value('SELECT status FROM event_offers WHERE id=:id',['id'=>$offer]));
        self::assertTrue($repo->claimEmail($offer,'guest-'.$guest.'@example.test'));
        self::assertSame(2,(int)self::value('SELECT attempts FROM event_offer_email_logs WHERE offer_id=:id',['id'=>$offer]));
        $repo->emailResult($offer,true);
        $repo->markSent($offer,$actor);
        $repo->respond($offer,'accepted',$guest,'Offer Guest');
        self::assertSame('confirmed',self::value('SELECT status FROM event_bookings WHERE id=:id',['id'=>$booking]));
        self::assertSame('accepted',self::value('SELECT status FROM event_offers WHERE id=:id',['id'=>$offer]));
        $repo->contract($offer,['contract_number'=>'CTR-TEST-1','total_amount'=>'300.00'],'contract-one.pdf',$actor);
        $repo->contract($offer,['contract_number'=>'CTR-TEST-2','total_amount'=>'310.00'],'contract-two.pdf',$actor);
        self::assertSame(2,(int)self::value('SELECT COUNT(*) FROM event_contract_versions WHERE offer_id=:id',['id'=>$offer]));
        self::assertSame('300.00',json_decode((string)self::value('SELECT snapshot FROM event_contract_versions WHERE offer_id=:id ORDER BY version_no LIMIT 1',['id'=>$offer]),true)['total_amount']);
    }

    public function testOfferAcceptanceRejectsRoomConflictWithoutChangingOfferOrBooking(): void
    {
        [$repo,$booking,$guest,$actor]=$this->fixture('offer-conflict');
        $offer=$repo->create($booking,null,['title'=>'Blocked event'],['terms'=>'Terms','payment'=>null,'cancellation'=>null],date('Y-m-d H:i:s',time()+86400),$actor);
        $repo->claimEmail($offer,'guest-'.$guest.'@example.test');$repo->emailResult($offer,true);$repo->markSent($offer,$actor);
        $space=(int)self::value('SELECT space_id FROM event_bookings WHERE id=:id',['id'=>$booking]);
        self::insert("INSERT INTO event_bookings(code,space_id,title,event_type,organizer_name,starts_at,ends_at,attendees,total_amount,status,created_by) VALUES(:code,:space,'Conflict','meeting','Other',DATE_ADD(NOW(),INTERVAL 3 DAY),TIMESTAMPADD(HOUR,3,DATE_ADD(NOW(),INTERVAL 3 DAY)),10,100,'confirmed',:actor)",['code'=>'CF'.bin2hex(random_bytes(5)),'space'=>$space,'actor'=>$actor]);
        try {$repo->respond($offer,'accepted',$guest,'Offer Guest');self::fail('A room conflict must block acceptance.');}
        catch(AppException $e){self::assertSame(409,$e->getStatusCode());}
        self::assertSame('sent',self::value('SELECT status FROM event_offers WHERE id=:id',['id'=>$offer]));
        self::assertSame('offered',self::value('SELECT status FROM event_bookings WHERE id=:id',['id'=>$booking]));
    }

    public function testEmailFailureKeepsDraftAndOnlyOrganizerCanViewSentOffer(): void
    {
        [$repo,$booking,$guest,$actor]=$this->fixture('offer-mail');
        $offer=$repo->create($booking,null,['title'=>'Private meeting','total_amount'=>'300.00'],['terms'=>'Terms','payment'=>null,'cancellation'=>null],date('Y-m-d H:i:s',time()+86400),$actor);
        $events=new EventManagementRepository(self::$pdo,new AuditLogRepository(self::$pdo));
        $failing=new EventOfferService($repo,$events,new PrivateEventDocumentStorage(),new FailingOfferMailer(),'https://hotel.example');
        try {$failing->send($offer,$actor);self::fail('SMTP failure should be reported.');}
        catch(AppException $e){self::assertSame(502,$e->getStatusCode());}
        self::assertSame('draft',self::value('SELECT status FROM event_offers WHERE id=:id',['id'=>$offer]));
        self::assertSame('failed',self::value('SELECT status FROM event_offer_email_logs WHERE offer_id=:id',['id'=>$offer]));

        $mailer=new RecordingOfferMailer();$service=new EventOfferService($repo,$events,new PrivateEventDocumentStorage(),$mailer,'https://hotel.example');
        $service->send($offer,$actor);
        self::assertSame('sent',self::value('SELECT status FROM event_offers WHERE id=:id',['id'=>$offer]));
        self::assertStringContainsString('300.00 EUR',$mailer->body);
        self::assertStringContainsString('https://hotel.example/events/offers/'.$offer,$mailer->body);
        try {$service->viewForUser($offer,['id'=>$actor,'name'=>'Staff','role'=>'guest','email'=>'intruder@example.test']);self::fail('A different account must not view the offer.');}
        catch(AppException $e){self::assertSame(403,$e->getStatusCode());}
        self::assertSame($offer,$service->viewForUser($offer,['id'=>$guest,'name'=>'Offer Guest','role'=>'guest','email'=>$this->suffixForBooking($booking)])['id']);
    }

    private function fixture(string $prefix): array
    {
        $suffix=bin2hex(random_bytes(4));
        $actor=self::insert("INSERT INTO users(name,email,password_hash,role) VALUES('Offer Staff',:email,'hash','receptionist')",['email'=>$prefix.'-staff-'.$suffix.'@example.test']);
        $guest=self::insert("INSERT INTO users(name,email,password_hash,role) VALUES('Offer Guest',:email,'hash','guest')",['email'=>'guest-'.$suffix.'@example.test']);
        $space=self::insert("INSERT INTO event_spaces(code,name,min_capacity,max_capacity,hourly_rate,status) VALUES(:code,'Offer Hall',1,100,50,'active')",['code'=>'OF'.strtoupper($suffix)]);
        $booking=self::insert("INSERT INTO event_bookings(code,space_id,title,event_type,organizer_name,organizer_email,starts_at,ends_at,attendees,total_amount,status,created_by) VALUES(:code,:space,'Offer event','meeting','Offer Guest',:email,DATE_ADD(NOW(),INTERVAL 3 DAY),TIMESTAMPADD(HOUR,2,DATE_ADD(NOW(),INTERVAL 3 DAY)),10,300,'offered',:actor)",['code'=>'EV'.strtoupper($suffix),'space'=>$space,'email'=>'guest-'.$suffix.'@example.test','actor'=>$actor]);
        return [new EventOfferRepository(self::$pdo,new AuditLogRepository(self::$pdo)),$booking,$guest,$actor];
    }
    private static function insert(string $sql,array $params): int {$q=self::$pdo->prepare($sql);$q->execute($params);return (int)self::$pdo->lastInsertId();}
    private function suffixForBooking(int $booking): string {return (string)self::value('SELECT organizer_email FROM event_bookings WHERE id=:id',['id'=>$booking]);}
}

final class FailingOfferMailer implements EmailSender
{
    public function send(string $to,string $subject,string $body): void {throw new RuntimeException('SMTP offline');}
}

final class RecordingOfferMailer implements EmailSender
{
    public string $body='';
    public function send(string $to,string $subject,string $body): void {$this->body=$body;}
}
