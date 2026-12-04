<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use PDO;

final readonly class GuestIncidentRepository
{
    public function __construct(private PDO $pdo) {}

    public function reservationOptions(int $userId): array
    {
        $q = $this->pdo->prepare("SELECT r.id, r.code, r.check_in, r.check_out, r.status, rm.id AS room_id, rm.number AS room_number FROM reservations r JOIN guests g ON g.id=r.guest_id JOIN rooms rm ON rm.id=r.room_id WHERE g.user_id=:uid AND r.status IN ('confirmed','checked_in','checked_out') ORDER BY r.check_in DESC LIMIT 100");
        $q->execute(['uid'=>$userId]); return $q->fetchAll();
    }

    public function reservation(int $reservationId, int $userId): ?array
    {
        $q=$this->pdo->prepare("SELECT r.id,r.room_id FROM reservations r JOIN guests g ON g.id=r.guest_id WHERE r.id=:id AND g.user_id=:uid AND r.status IN ('confirmed','checked_in','checked_out')");
        $q->execute(['id'=>$reservationId,'uid'=>$userId]); $row=$q->fetch(); return $row ?: null;
    }

    public function create(string $code,int $userId,int $reservationId,?int $roomId,string $category,string $title,string $description,string $priority,int $slaHours): int
    {
        $this->pdo->beginTransaction();
        try {
            $q=$this->pdo->prepare("INSERT INTO guest_incidents(code,user_id,reservation_id,room_id,category,title,description,priority,response_due_at) VALUES(:code,:uid,:rid,:room,:category,:title,:description,:priority,DATE_ADD(CURRENT_TIMESTAMP, INTERVAL :sla HOUR))");
            $q->bindValue('code',$code); $q->bindValue('uid',$userId,PDO::PARAM_INT); $q->bindValue('rid',$reservationId,PDO::PARAM_INT); $q->bindValue('room',$roomId,$roomId===null?PDO::PARAM_NULL:PDO::PARAM_INT); $q->bindValue('category',$category); $q->bindValue('title',$title); $q->bindValue('description',$description); $q->bindValue('priority',$priority); $q->bindValue('sla',$slaHours,PDO::PARAM_INT); $q->execute();
            $id=(int)$this->pdo->lastInsertId();
            $this->recordHistory($id,$userId,'created',null,$code);
            $this->pdo->commit(); return $id;
        } catch (\Throwable $e) { if($this->pdo->inTransaction()) $this->pdo->rollBack(); throw $e; }
    }

    public function all(?int $guestId,array $filters=[]): array
    {
        $where=[]; $params=[];
        if($guestId!==null){$where[]='i.user_id=:guest';$params['guest']=$guestId;}
        foreach(['status','category','priority'] as $key){if(($filters[$key]??'')!==''){$where[]="i.$key=:$key";$params[$key]=$filters[$key];}}
        if(($filters['date']??'')!==''){$where[]='DATE(i.created_at)=:date';$params['date']=$filters['date'];}
        $sql='SELECT i.*,u.name AS guest_name,r.code AS reservation_code,rm.number AS room_number,a.name AS assignee_name FROM guest_incidents i JOIN users u ON u.id=i.user_id JOIN reservations r ON r.id=i.reservation_id LEFT JOIN rooms rm ON rm.id=i.room_id LEFT JOIN users a ON a.id=i.assigned_to'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY (i.status IN (\'resolved\',\'closed\')), (i.response_due_at < CURRENT_TIMESTAMP AND i.status NOT IN (\'resolved\',\'closed\')) DESC, FIELD(i.priority,\'urgent\',\'high\',\'normal\',\'low\'),i.created_at DESC LIMIT 300';
        $q=$this->pdo->prepare($sql);$q->execute($params);return $q->fetchAll();
    }

    public function messages(int $incidentId): array
    {
        $q=$this->pdo->prepare('SELECT m.*,u.name AS author FROM guest_incident_messages m JOIN users u ON u.id=m.user_id WHERE m.incident_id=:id AND m.is_internal=0 ORDER BY m.created_at,m.id');$q->execute(['id'=>$incidentId]);return $q->fetchAll();
    }

    public function history(int $incidentId): array
    {
        $q=$this->pdo->prepare('SELECT h.*,u.name AS actor FROM guest_incident_history h JOIN users u ON u.id=h.actor_id WHERE h.incident_id=:id ORDER BY h.created_at,h.id');$q->execute(['id'=>$incidentId]);return $q->fetchAll();
    }

    public function visible(int $id,?int $guestId): ?array
    {
        $sql='SELECT * FROM guest_incidents WHERE id=:id'.($guestId===null?'':' AND user_id=:guest');$q=$this->pdo->prepare($sql);$q->execute($guestId===null?['id'=>$id]:['id'=>$id,'guest'=>$guestId]);$row=$q->fetch();return $row?:null;
    }

    public function comment(int $id,int $userId,string $message): bool
    {
        $this->pdo->beginTransaction();try{$q=$this->pdo->prepare('INSERT INTO guest_incident_messages(incident_id,user_id,message) VALUES(:id,:uid,:message)');$q->execute(['id'=>$id,'uid'=>$userId,'message'=>$message]);$this->recordHistory($id,$userId,'comment_added',null,null);$this->pdo->commit();return true;}catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function update(int $id,int $actorId,string $status,?int $assignedTo): bool
    {
        $this->pdo->beginTransaction();try{$q=$this->pdo->prepare('SELECT status,assigned_to FROM guest_incidents WHERE id=:id FOR UPDATE');$q->execute(['id'=>$id]);$before=$q->fetch();if(!$before){$this->pdo->rollBack();return false;}
            $q=$this->pdo->prepare("UPDATE guest_incidents SET status=:status,assigned_to=:assignee,resolved_at=IF(:resolved=1,COALESCE(resolved_at,CURRENT_TIMESTAMP),NULL),closed_at=IF(:closed=1,COALESCE(closed_at,CURRENT_TIMESTAMP),NULL) WHERE id=:id");$q->execute(['status'=>$status,'assignee'=>$assignedTo,'resolved'=>in_array($status,['resolved','closed'],true)?1:0,'closed'=>$status==='closed'?1:0,'id'=>$id]);
            if($before['status']!==$status)$this->recordHistory($id,$actorId,'status_changed',$before['status'],$status);
            if((int)($before['assigned_to']??0)!==(int)($assignedTo??0))$this->recordHistory($id,$actorId,'assigned',($before['assigned_to']??null)===null?null:(string)$before['assigned_to'],$assignedTo===null?null:(string)$assignedTo);
            $this->pdo->commit();return true;
        }catch(\Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    private function recordHistory(int $id,int $actor,string $action,?string $before,?string $after): void
    {$q=$this->pdo->prepare('INSERT INTO guest_incident_history(incident_id,actor_id,action,before_value,after_value) VALUES(:id,:actor,:action,:before,:after)');$q->execute(['id'=>$id,'actor'=>$actor,'action'=>$action,'before'=>$before,'after'=>$after]);}
}

