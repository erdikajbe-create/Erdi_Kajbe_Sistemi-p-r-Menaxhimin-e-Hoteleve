<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;
use HotelHub\Exceptions\AppException;
use HotelHub\Services\ParkingAvailability;
use HotelHub\Services\ParkingChargeCalculator;
use Throwable;

final readonly class GuestFacilitiesRepository
{
    public function __construct(private PDO $pdo, private ?AuditLogRepository $audit = null)
    {
    }

    public function spaces(): array
    {
        return $this->pdo->query('SELECT * FROM parking_spaces ORDER BY zone,floor_label,sector,code')->fetchAll();
    }

    public function parkingRequests(?int $reservationId = null,string $search='',int $page=1): array
    {
        $sql = 'SELECT p.*, ps.code AS space_code, r.code AS reservation_code, g.first_name, g.last_name '
            . 'FROM parking_requests p LEFT JOIN parking_spaces ps ON ps.id = p.parking_space_id '
            . 'JOIN reservations r ON r.id = p.reservation_id JOIN guests g ON g.id = r.guest_id ';
        $where=[];$params=[];if($reservationId!==null){$where[]='p.reservation_id=:reservation_id';$params['reservation_id']=$reservationId;}if(trim($search)!==''){$where[]='(p.license_plate LIKE :plate OR r.code LIKE :code OR g.first_name LIKE :first OR g.last_name LIKE :last OR ps.code LIKE :space)';$term='%'.trim($search).'%';$params+=['plate'=>$term,'code'=>$term,'first'=>$term,'last'=>$term,'space'=>$term];}if($where)$sql.='WHERE '.implode(' AND ',$where).' ';$page=max(1,$page);$sql .= 'ORDER BY p.starts_at DESC LIMIT 50 OFFSET '.(($page-1)*50);
        $statement = $this->pdo->prepare($sql);
        $statement->execute($params);
        return $statement->fetchAll();
    }
    public function parkingRequestCount(string $search=''): int {$sql='SELECT COUNT(*) FROM parking_requests p JOIN reservations r ON r.id=p.reservation_id JOIN guests g ON g.id=r.guest_id LEFT JOIN parking_spaces ps ON ps.id=p.parking_space_id';$params=[];if(trim($search)!==''){$sql.=' WHERE p.license_plate LIKE :plate OR r.code LIKE :code OR g.first_name LIKE :first OR g.last_name LIKE :last OR ps.code LIKE :space';$term='%'.trim($search).'%';$params=['plate'=>$term,'code'=>$term,'first'=>$term,'last'=>$term,'space'=>$term];}$q=$this->pdo->prepare($sql);$q->execute($params);return (int)$q->fetchColumn();}
    public function exportParking(string $from,string $to): array {$q=$this->pdo->prepare('SELECT p.id,p.license_plate,p.plate_country,p.vehicle_model,p.starts_at,p.ends_at,p.actual_entry_at,p.actual_exit_at,p.status,p.fee_amount,p.fee_unit,r.code reservation_code,g.first_name,g.last_name,s.code space_code FROM parking_requests p JOIN reservations r ON r.id=p.reservation_id JOIN guests g ON g.id=r.guest_id LEFT JOIN parking_spaces s ON s.id=p.parking_space_id WHERE p.starts_at>=:from AND p.starts_at<DATE_ADD(:to,INTERVAL 1 DAY) ORDER BY p.starts_at LIMIT 5000');$q->execute(['from'=>$from.' 00:00:00','to'=>$to]);return $q->fetchAll();}

    public function transportRequests(?int $reservationId = null): array
    {
        $sql = 'SELECT t.*, r.code AS reservation_code, g.first_name, g.last_name '
            . 'FROM transport_requests t JOIN reservations r ON r.id = t.reservation_id JOIN guests g ON g.id = r.guest_id ';
        if ($reservationId !== null) $sql .= 'WHERE t.reservation_id = :reservation_id ';
        $sql .= 'ORDER BY t.pickup_at DESC';
        $statement = $this->pdo->prepare($sql);
        $statement->execute($reservationId === null ? [] : ['reservation_id' => $reservationId]);
        return $statement->fetchAll();
    }

    public function createParking(int $reservationId, string $starts, string $ends, ?string $model, ?string $plate,?string $country=null,?string $color=null,string $type='standard'): void
    {
        $this->pdo->beginTransaction();try{$statement=$this->pdo->prepare("INSERT INTO parking_requests(reservation_id,starts_at,ends_at,expected_entry_at,expected_exit_at,vehicle_model,license_plate,plate_country,vehicle_color,requested_space_type) VALUES(:reservation,:starts,:ends,:entry,:exit,:model,:plate,:country,:color,:type)");$statement->execute(['reservation'=>$reservationId,'starts'=>$starts,'ends'=>$ends,'entry'=>$starts,'exit'=>$ends,'model'=>$model,'plate'=>$plate,'country'=>$country,'color'=>$color,'type'=>$type]);$request=(int)$this->pdo->lastInsertId();$q=$this->pdo->prepare("SELECT COUNT(*) FROM parking_spaces s WHERE s.active=1 AND s.space_type=:type AND s.space_status<>'out_of_service' AND s.reserved_for='guest' AND NOT EXISTS(SELECT 1 FROM parking_requests p WHERE p.parking_space_id=s.id AND p.status='confirmed' AND p.starts_at<:ends AND p.ends_at>:starts)");$q->execute(['type'=>$type,'starts'=>$starts,'ends'=>$ends]);if((int)$q->fetchColumn()===0)$this->pdo->prepare("INSERT INTO parking_waitlist(reservation_id,requested_start,requested_end,space_type) VALUES(:reservation,:start,:end,:type)")->execute(['reservation'=>$reservationId,'start'=>$starts,'end'=>$ends,'type'=>$type]);$this->pdo->commit();}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function createTransport(array $data): void
    {
        $statement = $this->pdo->prepare(
            'INSERT INTO transport_requests (reservation_id, direction, pickup_at, pickup_location, flight_number, passengers, notes) '
            . "VALUES (:reservation_id, :direction, :pickup_at, :pickup_location, :flight_number, :passengers, :notes)",
        );
        $statement->execute($data);
    }

    public function createSpace(string $code, ?string $notes): void
    {
        $statement = $this->pdo->prepare('INSERT INTO parking_spaces (code, notes) VALUES (:code, :notes)');
        $statement->execute(['code' => $code, 'notes' => $notes]);
    }

    public function assignParking(int $id, ?int $spaceId, string $status, int $actorId): bool
    {
        $this->pdo->beginTransaction();
        try {
            $spaceRow = null;
            $request = $this->pdo->prepare('SELECT * FROM parking_requests WHERE id = :id FOR UPDATE');
            $request->execute(['id' => $id]);
            $row = $request->fetch();
            if ($row === false) { $this->pdo->commit(); return false; }
            if (!in_array($status,['confirmed','cancelled'],true) || ($status==='confirmed' && $spaceId===null)) { $this->pdo->rollBack(); return false; }
            if($status==='cancelled'&&$row['actual_entry_at']!==null&&$row['actual_exit_at']===null)throw new AppException('Automjeti duhet të dalë para anulimit.',409);
            if ($status === 'confirmed' && $spaceId !== null) {
                $space = $this->pdo->prepare('SELECT * FROM parking_spaces WHERE id = :id FOR UPDATE');
                $space->execute(['id' => $spaceId]);
                $spaceRow=$space->fetch();
                if (!$spaceRow || !(bool)$spaceRow['active'] || in_array($spaceRow['space_status'],['occupied','out_of_service'],true) || $spaceRow['reserved_for']==='staff') { $this->pdo->commit(); return false; }
                $conflict = $this->pdo->prepare(
                    "SELECT starts_at,ends_at FROM parking_requests WHERE parking_space_id = :space_id AND status = 'confirmed' "
                    . 'AND id <> :id AND starts_at < :ends_at AND ends_at > :starts_at',
                );
                $conflict->execute(['space_id' => $spaceId, 'id' => $id, 'starts_at' => $row['starts_at'], 'ends_at' => $row['ends_at']]);
                foreach($conflict->fetchAll() as $booked){if(ParkingAvailability::overlaps($row['starts_at'],$row['ends_at'],$booked['starts_at'],$booked['ends_at'])){$this->pdo->commit();return false;}}
            }
            $fee=['amount'=>0.0,'unit'=>'free','rate'=>0.0];
            if($status==='confirmed'&&$spaceId!==null){if($spaceRow===null){$this->pdo->rollBack();return false;}$fee=$this->parkingFee($row['starts_at'],$row['ends_at'],$spaceRow['space_type']);}
            $assignedSpace=$status==='confirmed'?$spaceId:null;$update = $this->pdo->prepare('UPDATE parking_requests SET parking_space_id = :space, status = :status, assigned_by = :actor, approved_by=:actor2, fee_amount=:fee, fee_unit=:unit, fee_rate=:rate WHERE id = :id');
            $update->execute(['space'=>$assignedSpace,'status'=>$status,'actor'=>$actorId,'actor2'=>$actorId,'fee'=>$fee['amount'],'unit'=>$fee['unit'],'rate'=>$fee['rate'],'id'=>$id]);
            if($row['parking_space_id']!==null&&(int)$row['parking_space_id']!==$spaceId&&$row['actual_entry_at']===null)$this->pdo->prepare("UPDATE parking_spaces SET space_status='free' WHERE id=:id AND space_status='reserved'")->execute(['id'=>$row['parking_space_id']]);
            if($status==='confirmed'){$this->pdo->prepare("UPDATE parking_spaces SET space_status='reserved' WHERE id=:id AND space_status='free'")->execute(['id'=>$spaceId]);$this->syncInvoiceParkingLine((int)$row['reservation_id'],$id,$fee['amount'],$fee['unit']);}
            else $this->pdo->prepare('DELETE FROM reservation_service WHERE parking_request_id=:id')->execute(['id'=>$id]);
            $this->history($id,$assignedSpace,$actorId,'assigned',['space_id'=>$row['parking_space_id'],'status'=>$row['status']],['space_id'=>$assignedSpace,'status'=>$status,'fee'=>$fee]);
            $this->audit?->record($actorId,'parking.assigned','parking_request',$id,['space_id'=>$row['parking_space_id'],'status'=>$row['status']],['space_id'=>$assignedSpace,'status'=>$status,'fee'=>$fee]);
            $this->pdo->commit();
            return true;
        } catch (\Throwable $exception) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $exception;
        }
    }

    public function dashboard(): array
    {
        return [
            'requests'=>$this->parkingRequests(),
            'waitlist'=>$this->pdo->query("SELECT w.*,r.code reservation_code,g.first_name,g.last_name FROM parking_waitlist w JOIN reservations r ON r.id=w.reservation_id JOIN guests g ON g.id=r.guest_id WHERE w.status IN ('waiting','offered') ORDER BY w.created_at LIMIT 100")->fetchAll(),
            'incidents'=>$this->pdo->query("SELECT i.*,s.code space_code,u.name reporter_name FROM parking_incidents i LEFT JOIN parking_spaces s ON s.id=i.parking_space_id LEFT JOIN users u ON u.id=i.reported_by WHERE i.status IN ('open','in_progress') ORDER BY i.created_at DESC LIMIT 100")->fetchAll(),
            'counts'=>$this->pdo->query("SELECT COUNT(*) total,SUM(space_status='free' AND active=1) free,SUM(space_status='reserved') reserved,SUM(space_status='occupied') occupied,SUM(space_status='out_of_service' OR active=0) unavailable FROM parking_spaces")->fetch() ?: [],
            'rates'=>$this->rates(),
        ];
    }

    public function createOrUpdateSpace(array $data,int $actor): void
    {
        $q=$this->pdo->prepare('SELECT * FROM parking_spaces WHERE id=:id FOR UPDATE');$this->pdo->beginTransaction();
        try{$before=null;if((int)($data['id']??0)>0){$q->execute(['id'=>(int)$data['id']]);$before=$q->fetch();if(!$before)throw new AppException('Vendi nuk u gjet.',404);$sql='UPDATE parking_spaces SET code=:code,zone=:zone,floor_label=:floor,sector=:sector,space_type=:type,space_status=:status,reserved_for=:reserved,capacity=:capacity,max_length_cm=:length,max_width_cm=:width,max_height_cm=:height,maintenance_reason=:reason,maintenance_until=:until,charger_connector=:connector,charger_power_kw=:power,charger_status=:charger,active=:active,notes=:notes WHERE id=:id';$data['id']=(int)$data['id'];}
        else{$sql='INSERT INTO parking_spaces(code,zone,floor_label,sector,space_type,space_status,reserved_for,capacity,max_length_cm,max_width_cm,max_height_cm,maintenance_reason,maintenance_until,charger_connector,charger_power_kw,charger_status,active,notes) VALUES(:code,:zone,:floor,:sector,:type,:status,:reserved,:capacity,:length,:width,:height,:reason,:until,:connector,:power,:charger,:active,:notes)';}
        $params=['code'=>$data['code'],'zone'=>$data['zone'],'floor'=>$data['floor']?:null,'sector'=>$data['sector']?:null,'type'=>$data['type'],'status'=>$data['status'],'reserved'=>$data['reserved'],'capacity'=>$data['capacity'],'length'=>$data['length']?:null,'width'=>$data['width']?:null,'height'=>$data['height']?:null,'reason'=>$data['reason']?:null,'until'=>$data['until']?:null,'connector'=>$data['connector']?:null,'power'=>$data['power']?:null,'charger'=>$data['charger'],'active'=>$data['active'],'notes'=>$data['notes']?:null];if(isset($data['id']))$params['id']=$data['id'];$this->pdo->prepare($sql)->execute($params);$id=$data['id']??(int)$this->pdo->lastInsertId();$this->history(null,(int)$id,$actor,'space_updated',$before,$data);$this->audit?->record($actor,'parking.space_updated','parking_space',(int)$id,$before,$data);$this->pdo->commit();}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }
    public function updateSpaceStatus(int $id,string $status,?string $reason,?string $until,int $actor): void {$this->pdo->beginTransaction();try{$q=$this->pdo->prepare('SELECT space_status,maintenance_reason,maintenance_until FROM parking_spaces WHERE id=:id FOR UPDATE');$q->execute(['id'=>$id]);$before=$q->fetch();if(!$before)throw new AppException('Vendi nuk u gjet.',404);if($before['space_status']==='occupied'&&$status!=='occupied')throw new AppException('Automjeti duhet të dalë para ndryshimit të statusit.',409);$this->pdo->prepare('UPDATE parking_spaces SET space_status=:status,maintenance_reason=:reason,maintenance_until=:until WHERE id=:id')->execute(['status'=>$status,'reason'=>$reason,'until'=>$until,'id'=>$id]);$after=['space_status'=>$status,'maintenance_reason'=>$reason,'maintenance_until'=>$until];$this->history(null,$id,$actor,'space_status_changed',$before,$after);$this->audit?->record($actor,'parking.space_status_changed','parking_space',$id,$before,$after);$this->pdo->commit();}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}}

    public function registerMovement(int $id,string $action,int $actor): void
    {
        $this->pdo->beginTransaction();try{$q=$this->pdo->prepare('SELECT p.*,s.space_status,s.id space_id FROM parking_requests p LEFT JOIN parking_spaces s ON s.id=p.parking_space_id WHERE p.id=:id FOR UPDATE');$q->execute(['id'=>$id]);$r=$q->fetch();if(!$r||$r['status']!=='confirmed'||!$r['space_id'])throw new AppException('Kërkesa nuk ka vend të konfirmuar.',409);
        if($action==='entry'){if($r['actual_entry_at']!==null||$r['actual_exit_at']!==null)throw new AppException('Hyrja nuk mund të regjistrohet në këtë gjendje.',409);$this->pdo->prepare('UPDATE parking_requests SET actual_entry_at=NOW() WHERE id=:id')->execute(['id'=>$id]);$this->pdo->prepare("UPDATE parking_spaces SET space_status='occupied' WHERE id=:id")->execute(['id'=>$r['space_id']]);}
        elseif($action==='exit'){if($r['actual_entry_at']===null||$r['actual_exit_at']!==null)throw new AppException('Dalja nuk mund të regjistrohet në këtë gjendje.',409);$this->pdo->prepare('UPDATE parking_requests SET actual_exit_at=NOW() WHERE id=:id')->execute(['id'=>$id]);$this->pdo->prepare("UPDATE parking_spaces SET space_status='free' WHERE id=:id AND space_status='occupied'")->execute(['id'=>$r['space_id']]);}
        else throw new AppException('Veprimi nuk është valid.',422);$this->history($id,(int)$r['space_id'],$actor,$action,['space_status'=>$r['space_status']],['action'=>$action]);$this->audit?->record($actor,'parking.'.$action,'parking_request',$id,null,['action'=>$action]);$this->pdo->commit();}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function createWaitlist(int $reservation,string $start,string $end,string $type): void {$this->pdo->prepare("INSERT INTO parking_waitlist(reservation_id,requested_start,requested_end,space_type) VALUES(:reservation,:start,:end,:type)")->execute(['reservation'=>$reservation,'start'=>$start,'end'=>$end,'type'=>$type]);}
    public function reportParkingIncident(?int $space,?int $request,int $actor,string $type,string $description): void {$this->pdo->prepare('INSERT INTO parking_incidents(parking_space_id,parking_request_id,reported_by,incident_type,description) VALUES(:space,:request,:actor,:type,:description)')->execute(['space'=>$space,'request'=>$request,'actor'=>$actor,'type'=>$type,'description'=>$description]);$id=(int)$this->pdo->lastInsertId();$this->audit?->record($actor,'parking.incident_created','parking_incident',$id,null,['space_id'=>$space,'type'=>$type]);}
    public function saveRates(array $r,int $actor): void {$this->pdo->prepare('INSERT INTO parking_rate_settings(id,rate_unit,standard_rate,family_rate,electric_rate,accessible_rate,vip_rate,updated_by) VALUES(1,:unit,:standard,:family,:electric,:accessible,:vip,:actor) ON DUPLICATE KEY UPDATE rate_unit=VALUES(rate_unit),standard_rate=VALUES(standard_rate),family_rate=VALUES(family_rate),electric_rate=VALUES(electric_rate),accessible_rate=VALUES(accessible_rate),vip_rate=VALUES(vip_rate),updated_by=VALUES(updated_by)')->execute($r+['actor'=>$actor]);$this->audit?->record($actor,'parking.rates_updated','parking_rates',1,null,$r);}
    public function rates(): array {return $this->pdo->query('SELECT * FROM parking_rate_settings WHERE id=1')->fetch()?:['rate_unit'=>'free','standard_rate'=>0,'family_rate'=>0,'electric_rate'=>0,'accessible_rate'=>0,'vip_rate'=>0];}
    private function parkingFee(string $start,string $end,string $type): array {$rates=$this->rates();$key=match($type){'family'=>'family_rate','electric'=>'electric_rate','accessible'=>'accessible_rate','vip'=>'vip_rate',default=>'standard_rate'};return ParkingChargeCalculator::calculate($start,$end,$rates['rate_unit'],(float)$rates[$key]);}
    private function syncInvoiceParkingLine(int $reservation,int $request,float $amount,string $unit): void {if($amount<=0)return;$service=$this->pdo->prepare("SELECT id FROM services WHERE name='Parking' LIMIT 1");$service->execute();$serviceId=$service->fetchColumn();if(!$serviceId)return;$q=$this->pdo->prepare('INSERT INTO reservation_service(reservation_id,service_id,quantity,unit_price,parking_request_id) VALUES(:reservation,:service,1,:price,:request) ON DUPLICATE KEY UPDATE unit_price=VALUES(unit_price),quantity=1');$q->execute(['reservation'=>$reservation,'service'=>$serviceId,'price'=>$amount,'request'=>$request]);}
    private function history(?int $request,?int $space,int $actor,string $action,?array $before,?array $after): void {$this->pdo->prepare('INSERT INTO parking_space_history(parking_request_id,parking_space_id,actor_id,action,details) VALUES(:request,:space,:actor,:action,:details)')->execute(['request'=>$request,'space'=>$space,'actor'=>$actor,'action'=>$action,'details'=>json_encode(['before'=>$before,'after'=>$after],JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);}

    public function updateTransport(int $id, string $status, ?string $vehicle, ?string $driver): bool
    {
        $statement = $this->pdo->prepare('UPDATE transport_requests SET status = :status, vehicle = :vehicle, driver_name = :driver WHERE id = :id');
        $statement->execute(['status' => $status, 'vehicle' => $vehicle, 'driver' => $driver, 'id' => $id]);
        if ($statement->rowCount() > 0) return true;
        $check = $this->pdo->prepare('SELECT EXISTS(SELECT 1 FROM transport_requests WHERE id = :id)');
        $check->execute(['id' => $id]);
        return (bool) $check->fetchColumn();
    }
}
