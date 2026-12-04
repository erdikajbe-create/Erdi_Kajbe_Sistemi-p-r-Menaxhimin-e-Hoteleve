<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Repositories\GuestIncidentRepository;

final class GuestIncidentRepositoryTest extends DatabaseTestCase
{
    public function testIncidentKeepsGuestPrivacySlaConversationAndStatusHistory(): void
    {
        $suffix=bin2hex(random_bytes(4));
        $staff=self::insert("INSERT INTO users(name,email,password_hash,role) VALUES('Incident Staff',:email,'hash','receptionist')",['email'=>'incident-staff-'.$suffix.'@example.test']);
        $guest=self::insert("INSERT INTO users(name,email,password_hash,role) VALUES('Incident Guest',:email,'hash','guest')",['email'=>'incident-'.$suffix.'@example.test']);
        $type=self::insert("INSERT INTO room_types(name,description,base_price,capacity) VALUES(:name,'test',50,2)",['name'=>'Incident-'.$suffix]);
        $room=self::insert("INSERT INTO rooms(room_type_id,number,floor,status) VALUES(:type,:number,1,'available')",['type'=>$type,'number'=>'T'.$suffix]);
        $guestRow=self::insert("INSERT INTO guests(user_id,first_name,last_name) VALUES(:uid,'Incident','Guest')",['uid'=>$guest]);
        $reservation=self::insert("INSERT INTO reservations(code,guest_id,room_id,check_in,check_out,adults,status,total_amount) VALUES(:code,:guest,:room,CURDATE(),DATE_ADD(CURDATE(),INTERVAL 1 DAY),1,'checked_in',50)",['code'=>strtoupper(substr($suffix,0,8)),'guest'=>$guestRow,'room'=>$room]);

        $repository=new GuestIncidentRepository(self::$pdo);$incidentId=$repository->create('INC-'.$suffix,$guest,$reservation,$room,'noise','Noise at night','Guest report','high',8);
        self::assertNotNull($repository->visible($incidentId,$guest));
        self::assertNull($repository->visible($incidentId,999999));
        $incident=$repository->visible($incidentId,null);self::assertIsArray($incident);
        self::assertGreaterThanOrEqual(7.9,(strtotime($incident['response_due_at'])-time())/3600);
        $repository->comment($incidentId,$guest,'Please help.');
        self::assertSame('Please help.',$repository->messages($incidentId)[0]['message']);
        self::assertTrue($repository->update($incidentId,$staff,'in_review',$staff));
        self::assertSame('in_review',$repository->visible($incidentId,$guest)['status']);
        self::assertGreaterThanOrEqual(3,count($repository->history($incidentId)));
    }

    private static function insert(string $sql,array $params): int
    {
        $statement=self::$pdo->prepare($sql);$statement->execute($params);return (int)self::$pdo->lastInsertId();
    }
}
