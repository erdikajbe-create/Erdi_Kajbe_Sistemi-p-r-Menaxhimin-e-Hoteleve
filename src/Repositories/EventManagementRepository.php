<?php

declare(strict_types=1);

namespace HotelHub\Repositories;

use HotelHub\Exceptions\AppException;
use PDO;
use Throwable;

final readonly class EventManagementRepository
{
    // Only temporary holds expire. A confirmed booking keeps its space and equipment.
    public const BLOCKS_AVAILABILITY = "(b.status IN ('confirmed','in_progress') OR "
        . "(b.status IN ('offered','pending') AND (b.quote_expires_at IS NULL OR b.quote_expires_at > CURRENT_TIMESTAMP)))";

    public function __construct(private PDO $pdo, private AuditLogRepository $audit) {}

    public function spaces(): array { return $this->pdo->query('SELECT s.*,(SELECT COUNT(*) FROM event_space_layouts l WHERE l.space_id=s.id) layout_count FROM event_spaces s ORDER BY s.name')->fetchAll(); }
    public function spaceDateAvailability(int $spaceId,string $startsAt,string $endsAt): ?string
    {
        $space=$this->pdo->prepare("SELECT status,setup_minutes,cleanup_minutes FROM event_spaces WHERE id=:id");
        $space->execute(['id'=>$spaceId]);
        $spaceRow=$space->fetch();
        if(!$spaceRow||$spaceRow['status']!=='active')return 'inactive';
        $event=$this->pdo->prepare("SELECT id FROM event_bookings b WHERE space_id=:space AND " . self::BLOCKS_AVAILABILITY . " AND DATE(starts_at)<=DATE(:ends) AND DATE(ends_at)>=DATE(:starts) LIMIT 1");
        $event->execute(['space'=>$spaceId,'ends'=>$endsAt,'starts'=>$startsAt]);
        if($event->fetch())return 'occupied';
        $block=$this->pdo->prepare('SELECT id FROM event_space_blocks WHERE space_id=:space AND starts_at<DATE_ADD(:ends,INTERVAL :cleanup MINUTE) AND ends_at>DATE_SUB(:starts,INTERVAL :setup MINUTE) LIMIT 1');
        $block->execute(['space'=>$spaceId,'ends'=>$endsAt,'cleanup'=>$spaceRow['cleanup_minutes'],'starts'=>$startsAt,'setup'=>$spaceRow['setup_minutes']]);
        if($block->fetch())return 'blocked';
        return null;
    }
    public function resources(): array { return $this->pdo->query('SELECT * FROM event_resources ORDER BY category,name')->fetchAll(); }
    public function packages(): array { return $this->pdo->query('SELECT * FROM event_catering_packages ORDER BY name')->fetchAll(); }
    public function vendors(): array { return $this->pdo->query('SELECT * FROM event_vendors ORDER BY name')->fetchAll(); }

    public function bookings(array $filters=[]): array
    {
        $where=[];$params=[];
        if(($filters['status']??'')!==''){$where[]='b.status=:status';$params['status']=$filters['status'];}
        if(($filters['from']??'')!==''){$where[]='b.starts_at>=:from_date';$params['from_date']=$filters['from'].' 00:00:00';}
        if(($filters['to']??'')!==''){$where[]='b.starts_at<:to_date';$params['to_date']=(new \DateTimeImmutable($filters['to']))->modify('+1 day')->format('Y-m-d 00:00:00');}
        $sql='SELECT b.*,s.name AS space_name,s.code AS space_code,u.name AS creator_name,(SELECT COALESCE(SUM(p.amount),0) FROM event_booking_payments p WHERE p.booking_id=b.id) paid_total,(SELECT COUNT(*) FROM event_tasks t WHERE t.booking_id=b.id AND t.status NOT IN (\'done\',\'cancelled\')) open_tasks FROM event_bookings b JOIN event_spaces s ON s.id=b.space_id LEFT JOIN users u ON u.id=b.created_by'.($where?' WHERE '.implode(' AND ',$where):'').' ORDER BY b.starts_at DESC,b.id DESC LIMIT 300';
        $q=$this->pdo->prepare($sql);$q->execute($params);return $q->fetchAll();
    }

    public function booking(int $id): ?array
    {
        $q=$this->pdo->prepare('SELECT b.*,s.name AS space_name,s.code AS space_code,l.name AS layout_name,l.instructions AS layout_instructions FROM event_bookings b JOIN event_spaces s ON s.id=b.space_id LEFT JOIN event_space_layouts l ON l.id=b.layout_id WHERE b.id=:id');$q->execute(['id'=>$id]);$row=$q->fetch();if(!$row)return null;
        foreach(['items'=>'SELECT * FROM event_booking_items WHERE booking_id=:id ORDER BY id','resources'=>'SELECT br.*,r.name,r.code,r.category FROM event_booking_resources br JOIN event_resources r ON r.id=br.resource_id WHERE br.booking_id=:id','catering'=>'SELECT * FROM event_booking_catering WHERE booking_id=:id','tasks'=>'SELECT t.*,u.name assignee_name FROM event_tasks t LEFT JOIN users u ON u.id=t.assigned_to WHERE t.booking_id=:id ORDER BY (t.status IN (\'done\',\'cancelled\')),t.due_at,t.id','staff'=>'SELECT a.*,u.name staff_name,u.role FROM event_staff_assignments a JOIN users u ON u.id=a.user_id WHERE a.booking_id=:id ORDER BY a.starts_at','orders'=>'SELECT o.*,v.name vendor_name,u.name responsible_name FROM event_vendors_orders o JOIN event_vendors v ON v.id=o.vendor_id LEFT JOIN users u ON u.id=o.responsible_user_id WHERE o.booking_id=:id ORDER BY o.due_at','costs'=>'SELECT c.*,v.name vendor_name,u.name approver_name FROM event_costs c LEFT JOIN event_vendors v ON v.id=c.vendor_id LEFT JOIN users u ON u.id=c.approved_by WHERE c.booking_id=:id ORDER BY c.created_at DESC','payments'=>'SELECT p.*,u.name receiver_name FROM event_booking_payments p LEFT JOIN users u ON u.id=p.received_by WHERE p.booking_id=:id ORDER BY p.paid_at,p.id','history'=>'SELECT h.*,u.name actor_name FROM event_booking_history h LEFT JOIN users u ON u.id=h.actor_id WHERE h.booking_id=:id ORDER BY h.created_at,h.id'] as $key=>$sql){$st=$this->pdo->prepare($sql);$st->execute(['id'=>$id]);$row[$key]=$st->fetchAll();}
        return $row;
    }

    public function notificationDetails(int $id): array
    {
        $q = $this->pdo->prepare('SELECT b.*, s.name AS space_name FROM event_bookings b JOIN event_spaces s ON s.id=b.space_id WHERE b.id=:id');
        $q->execute(['id' => $id]);
        return $q->fetch() ?: throw new AppException('Eventi nuk u gjet.', 404);
    }

    public function recordNotification(int $id, string $event, string $language, bool $sent): void
    {
        $this->history($id, null, $sent ? 'email_sent' : 'email_failed', null, compact('event', 'language'));
    }

    public function layouts(int $spaceId): array { $q=$this->pdo->prepare('SELECT * FROM event_space_layouts WHERE space_id=:id ORDER BY is_default DESC,name');$q->execute(['id'=>$spaceId]);return $q->fetchAll(); }
    public function blocks(string $from,string $to): array {$q=$this->pdo->prepare('SELECT b.*,s.name space_name FROM event_space_blocks b JOIN event_spaces s ON s.id=b.space_id WHERE b.starts_at<:to AND b.ends_at>=:from ORDER BY b.starts_at');$q->execute(['from'=>$from.' 00:00:00','to'=>(new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d 00:00:00')]);return $q->fetchAll();}

    public function saveSpace(array $data,?int $id,int $actorId,array $layout): int
    {
        $this->pdo->beginTransaction();try{
            if($id===null){$q=$this->pdo->prepare('INSERT INTO event_spaces(code,name,description,image_path,location,min_capacity,max_capacity,hourly_rate,half_day_rate,full_day_rate,weekend_multiplier,setup_minutes,cleanup_minutes,status,created_by) VALUES(:code,:name,:description,:image,:location,:min,:max,:hourly,:half,:full,:weekend,:setup,:cleanup,:status,:actor)');$q->execute($data+['actor'=>$actorId]);$id=(int)$this->pdo->lastInsertId();$this->history($id,$actorId,'space_created',null,['name'=>$data['name'],'status'=>$data['status']]);}
            else{$q=$this->pdo->prepare('SELECT name,status FROM event_spaces WHERE id=:id FOR UPDATE');$q->execute(['id'=>$id]);$before=$q->fetch();if(!$before)throw new AppException('Salla nuk u gjet.',404);if($data['status']!=='active'){$active=$this->pdo->prepare("SELECT id FROM event_bookings b WHERE space_id=:id AND " . self::BLOCKS_AVAILABILITY . " AND ends_at>CURRENT_TIMESTAMP LIMIT 1 FOR UPDATE");$active->execute(['id'=>$id]);if($active->fetch())throw new AppException('Salla nuk mund të çaktivizohet kur ka evente aktive ose të ardhshme.',409);}$q=$this->pdo->prepare('UPDATE event_spaces SET name=:name,description=:description,image_path=:image,location=:location,min_capacity=:min,max_capacity=:max,hourly_rate=:hourly,half_day_rate=:half,full_day_rate=:full,weekend_multiplier=:weekend,setup_minutes=:setup,cleanup_minutes=:cleanup,status=:status WHERE id=:id');$q->execute($data+['id'=>$id]);$this->history($id,$actorId,'space_updated',$before,['name'=>$data['name'],'status'=>$data['status']]);}
            if($layout['name']!==''){$l=$this->pdo->prepare('INSERT INTO event_space_layouts(space_id,name,layout_type,capacity,instructions,is_default) VALUES(:space,:name,:type,:capacity,:instructions,:default) ON DUPLICATE KEY UPDATE layout_type=VALUES(layout_type),capacity=VALUES(capacity),instructions=VALUES(instructions),is_default=VALUES(is_default)');$l->execute(['space'=>$id]+$layout);}
            $this->audit->record($actorId,$id>0?'event.space_saved':'event.space_created','event_space',$id,null,['name'=>$data['name'],'status'=>$data['status']]);$this->pdo->commit();return $id;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    public function createResource(array $data,int $actor): int
    {$q=$this->pdo->prepare('INSERT INTO event_resources(code,name,category,total_quantity,unit_cost,location,notes) VALUES(:code,:name,:category,:quantity,:cost,:location,:notes)');$q->execute($data);$id=(int)$this->pdo->lastInsertId();$this->audit->record($actor,'event.resource_created','event_resource',$id,null,['code'=>$data['code'],'quantity'=>$data['quantity']]);return $id;}
    public function createPackage(array $data,int $actor): int
    {$q=$this->pdo->prepare('INSERT INTO event_catering_packages(name,description,price_per_person,internal_cost_per_person,min_people,lead_hours) VALUES(:name,:description,:price,:cost,:minimum,:lead)');$q->execute($data);$id=(int)$this->pdo->lastInsertId();$this->audit->record($actor,'event.catering_created','event_catering_package',$id,null,['name'=>$data['name']]);return $id;}
    public function createVendor(array $data,int $actor): int
    {$q=$this->pdo->prepare('INSERT INTO event_vendors(name,contact_name,email,phone,service_type,payment_terms,lead_days,notes) VALUES(:name,:contact,:email,:phone,:type,:terms,:lead,:notes)');$q->execute($data);$id=(int)$this->pdo->lastInsertId();$this->audit->record($actor,'event.vendor_created','event_vendor',$id,null,['name'=>$data['name']]);return $id;}

    public function createBooking(array $data,array $resourceQty,?array $catering,?array $extra,?int $actorId): int
    {
        $this->pdo->beginTransaction();try{
            $spaceQ=$this->pdo->prepare('SELECT * FROM event_spaces WHERE id=:id FOR UPDATE');$spaceQ->execute(['id'=>$data['space_id']]);$space=$spaceQ->fetch();if(!$space||$space['status']!=='active')throw new AppException('Salla nuk është aktive.',409);
            if($data['attendees']<(int)$space['min_capacity']||$data['attendees']>(int)$space['max_capacity'])throw new AppException('Numri i pjesëmarrësve është jashtë kapacitetit të sallës.',422);
            $this->assertSpaceAvailable($data);
            $resourceIds=array_keys($resourceQty);sort($resourceIds,SORT_NUMERIC);
            foreach($resourceIds as $rid){$lock=$this->pdo->prepare('SELECT id,total_quantity,status,unit_cost FROM event_resources WHERE id=:id FOR UPDATE');$lock->execute(['id'=>$rid]);$resource=$lock->fetch();if(!$resource||$resource['status']!=='active')throw new AppException('Një pajisje e zgjedhur nuk është e disponueshme.',409);$used=$this->resourceBooked((int)$rid,$data);if($used+(int)$resourceQty[$rid]>(int)$resource['total_quantity'])throw new AppException('Nuk ka sasi të mjaftueshme të lirë për pajisjen '.$resource['id'].'.',409);$resourceQty[$rid]=['quantity'=>(int)$resourceQty[$rid],'cost'=>(string)$resource['unit_cost']];}
            $layoutSnapshot=$data['layout_snapshot'];$data['space_rate_snapshot']=$this->spaceRate($space,$data['starts_at'],$data['ends_at'],$data['price_mode']);$data['weekend_multiplier_snapshot']=$this->weekend($data['starts_at'])?(string)$space['weekend_multiplier']:'1.00';
            $subtotal= bcmul($data['space_rate_snapshot'],$data['weekend_multiplier_snapshot'],2);
            if($catering!==null){$catering['unit_price_snapshot']=(string)$catering['price_per_person'];$catering['unit_cost_snapshot']=(string)$catering['internal_cost_per_person'];$subtotal=bcadd($subtotal,bcmul($catering['unit_price_snapshot'],(string)$data['attendees'],2),2);}
            if($extra!==null)$subtotal=bcadd($subtotal,bcmul($extra['unit_price'],$extra['quantity'],2),2);
            $data['subtotal']=$subtotal;$data['tax_amount']=bcdiv(bcmul($subtotal,$data['tax_percent'],2),'100',2);$data['total_amount']=bcadd($subtotal,$data['tax_amount'],2);
            $q=$this->pdo->prepare('INSERT INTO event_bookings(code,space_id,reservation_id,guest_id,title,event_type,organization,organizer_name,organizer_email,organizer_phone,starts_at,ends_at,timezone,attendees,layout_id,layout_snapshot,access_requirements,dietary_notes,setup_minutes,cleanup_minutes,price_mode,space_rate_snapshot,weekend_multiplier_snapshot,subtotal,tax_percent,tax_amount,total_amount,quote_expires_at,status,created_by,booking_language) VALUES(:code,:space_id,:reservation_id,:guest_id,:title,:event_type,:organization,:organizer_name,:organizer_email,:organizer_phone,:starts_at,:ends_at,:timezone,:attendees,:layout_id,:layout_snapshot,:access_requirements,:dietary_notes,:setup_minutes,:cleanup_minutes,:price_mode,:space_rate_snapshot,:weekend_multiplier_snapshot,:subtotal,:tax_percent,:tax_amount,:total_amount,:quote_expires_at,:status,:created_by,:booking_language)');$q->execute($data+['created_by'=>$actorId,'booking_language'=>null]);$id=(int)$this->pdo->lastInsertId();
            foreach($resourceQty as $rid=>$v){$q=$this->pdo->prepare('INSERT INTO event_booking_resources(booking_id,resource_id,quantity,unit_cost_snapshot) VALUES(:booking,:resource,:quantity,:cost)');$q->execute(['booking'=>$id,'resource'=>$rid,'quantity'=>$v['quantity'],'cost'=>$v['cost']]);}
            if($catering!==null){$q=$this->pdo->prepare('INSERT INTO event_booking_catering(booking_id,package_id,name_snapshot,people,unit_price_snapshot,unit_cost_snapshot,order_deadline,dietary_notes) VALUES(:booking,:package,:name,:people,:price,:cost,:deadline,:notes)');$q->execute(['booking'=>$id,'package'=>$catering['id'],'name'=>$catering['name'],'people'=>$data['attendees'],'price'=>$catering['unit_price_snapshot'],'cost'=>$catering['unit_cost_snapshot'],'deadline'=>$catering['deadline'],'notes'=>$data['dietary_notes']]);$q=$this->pdo->prepare("INSERT INTO event_booking_items(booking_id,item_type,name_snapshot,quantity,unit_price,unit_cost) VALUES(:booking,'catering',:name,:quantity,:price,:cost)");$q->execute(['booking'=>$id,'name'=>$catering['name'],'quantity'=>$data['attendees'],'price'=>$catering['unit_price_snapshot'],'cost'=>$catering['unit_cost_snapshot']]);}
            if($extra!==null){$q=$this->pdo->prepare("INSERT INTO event_booking_items(booking_id,item_type,name_snapshot,quantity,unit_price,unit_cost) VALUES(:booking,'service',:name,:quantity,:price,:cost)");$q->execute(['booking'=>$id,'name'=>$extra['name'],'quantity'=>$extra['quantity'],'price'=>$extra['unit_price'],'cost'=>$extra['unit_cost']]);}
            $this->history($id,$actorId,'booking_created',null,['code'=>$data['code'],'status'=>$data['status'],'total'=>$data['total_amount']]);$this->audit->record($actorId,'event.booking_created','event_booking',$id,null,['code'=>$data['code'],'status'=>$data['status'],'total'=>$data['total_amount']]);$this->pdo->commit();return $id;
        }catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}
    }

    private function assertBookingResourcesAvailable(array $booking,int $exceptId): void
    {
        $q=$this->pdo->prepare('SELECT br.resource_id,br.quantity,r.total_quantity,r.status FROM event_booking_resources br JOIN event_resources r ON r.id=br.resource_id WHERE br.booking_id=:booking ORDER BY br.resource_id FOR UPDATE');$q->execute(['booking'=>$exceptId]);
        foreach ($q->fetchAll() as $resource) {
            if ($resource['status']!=='active') throw new AppException('Një pajisje e eventit nuk është aktive.',409);
            $used=$this->pdo->prepare("SELECT COALESCE(SUM(br.quantity),0) FROM event_booking_resources br JOIN event_bookings b ON b.id=br.booking_id WHERE br.resource_id=:resource AND b.id<>:booking AND " . self::BLOCKS_AVAILABILITY . " AND DATE_SUB(b.starts_at,INTERVAL b.setup_minutes MINUTE)<DATE_ADD(:ends,INTERVAL :cleanup MINUTE) AND DATE_ADD(b.ends_at,INTERVAL b.cleanup_minutes MINUTE)>DATE_SUB(:starts,INTERVAL :setup MINUTE)");
            $used->execute(['resource'=>$resource['resource_id'],'booking'=>$exceptId,'ends'=>$booking['ends_at'],'cleanup'=>$booking['cleanup_minutes'],'starts'=>$booking['starts_at'],'setup'=>$booking['setup_minutes']]);
            if ((int)$used->fetchColumn()+(int)$resource['quantity']>(int)$resource['total_quantity']) throw new AppException('Nuk ka sasi të mjaftueshme pajisjesh për këtë event.',409);
        }
    }
    private function assertSpaceAvailable(array $d,?int $exceptId=null): void
    {
        $sql="SELECT id FROM event_bookings b WHERE space_id=:space AND " . self::BLOCKS_AVAILABILITY . " AND DATE(starts_at)<=DATE(:ends) AND DATE(ends_at)>=DATE(:starts)".($exceptId?' AND id<>:except':'').' LIMIT 1 FOR UPDATE';
        $q=$this->pdo->prepare($sql);$p=['space'=>$d['space_id'],'ends'=>$d['ends_at'],'starts'=>$d['starts_at']];if($exceptId)$p['except']=$exceptId;$q->execute($p);if($q->fetch())throw new AppException('Kjo sallë ka tashmë një event në datën e zgjedhur. Zgjidh një datë tjetër ose një sallë tjetër.',409);
        $b=$this->pdo->prepare('SELECT id FROM event_space_blocks WHERE space_id=:space AND starts_at<DATE_ADD(:ends,INTERVAL :cleanup MINUTE) AND ends_at>DATE_SUB(:starts,INTERVAL :setup MINUTE) LIMIT 1 FOR UPDATE');$b->execute(['space'=>$d['space_id'],'ends'=>$d['ends_at'],'cleanup'=>$d['cleanup_minutes'],'starts'=>$d['starts_at'],'setup'=>$d['setup_minutes']]);if($b->fetch())throw new AppException('Salla është bllokuar për mirëmbajtje në këtë interval.',409);
    }

    private function resourceBooked(int $resourceId,array $d): int
    {$q=$this->pdo->prepare("SELECT COALESCE(SUM(br.quantity),0) FROM event_booking_resources br JOIN event_bookings b ON b.id=br.booking_id WHERE br.resource_id=:resource AND " . self::BLOCKS_AVAILABILITY . " AND DATE_SUB(b.starts_at,INTERVAL b.setup_minutes MINUTE)<DATE_ADD(:ends,INTERVAL :cleanup MINUTE) AND DATE_ADD(b.ends_at,INTERVAL b.cleanup_minutes MINUTE)>DATE_SUB(:starts,INTERVAL :setup MINUTE)");$q->execute(['resource'=>$resourceId,'ends'=>$d['ends_at'],'cleanup'=>$d['cleanup_minutes'],'starts'=>$d['starts_at'],'setup'=>$d['setup_minutes']]);return (int)$q->fetchColumn();}
    private function spaceRate(array $s,string $start,string $end,string $mode): string
    {$hours=max(1,(int)ceil((strtotime($end)-strtotime($start))/3600));return match($mode){'half_day'=>(string)$s['half_day_rate'],'full_day'=>(string)$s['full_day_rate'],default=>bcmul((string)$s['hourly_rate'],(string)$hours,2)};}
    private function weekend(string $start): bool {return (int)(new \DateTimeImmutable($start))->format('N')>=6;}

    public function updateStatus(int $id, string $status, ?string $reason, int $actor): void
    {
        $this->pdo->beginTransaction();
        try {
            $q = $this->pdo->prepare('SELECT * FROM event_bookings WHERE id = :id FOR UPDATE');
            $q->execute(['id' => $id]);
            $b = $q->fetch();
            if (!$b) throw new AppException('Eventi nuk u gjet.', 404);
            $allowed = match ($b['status']) {
                'inquiry' => ['offered', 'pending', 'confirmed', 'rejected'],
                'offered' => ['pending', 'confirmed', 'rejected'],
                'pending' => ['confirmed', 'rejected'],
                'confirmed' => ['in_progress', 'cancelled'],
                'in_progress' => ['completed'],
                default => [],
            };
            if (!in_array($status, $allowed, true)) throw new AppException('Ky ndryshim i statusit nuk lejohet.', 409);
            if ($status === 'confirmed') {
                $publicRequest = $b['created_by'] === null && in_array($b['status'], ['inquiry', 'pending'], true);
                if (!$publicRequest && bccomp((string) $b['total_amount'], '0', 2) <= 0) {
                    throw new AppException('Konfirmimi kërkon çmim pozitiv të regjistruar nga oferta.', 409);
                }
                $space = $this->pdo->prepare('SELECT status FROM event_spaces WHERE id=:id FOR UPDATE');
                $space->execute(['id' => $b['space_id']]);
                if ($space->fetchColumn() !== 'active') throw new AppException('Salla nuk është aktive.', 409);
                $this->assertSpaceAvailable($b, $id);
                $this->assertBookingResourcesAvailable($b, $id);
            }
            $storedStatus = $status === 'rejected' ? 'cancelled' : $status;
            $q = $this->pdo->prepare('UPDATE event_bookings SET status=:status, cancellation_reason=:cancel, rejection_reason=:reject WHERE id=:id');
            $q->execute([
                'status' => $storedStatus, 'id' => $id,
                'cancel' => $status === 'cancelled' ? $reason : null,
                'reject' => $status === 'rejected' ? $reason : null,
            ]);
            $this->history($id, $actor, 'status_changed', ['status' => $b['status']], ['status' => $status]);
            $this->audit->record($actor, 'event.booking_status_changed', 'event_booking', $id, ['status' => $b['status']], ['status' => $status]);
            $this->pdo->commit();
        } catch (Throwable $e) {
            if ($this->pdo->inTransaction()) $this->pdo->rollBack();
            throw $e;
        }
    }

    public function payment(int $id,string $amount,string $method,?string $reference,int $actor): int
    {$this->pdo->beginTransaction();try{$q=$this->pdo->prepare('SELECT total_amount,status FROM event_bookings WHERE id=:id FOR UPDATE');$q->execute(['id'=>$id]);$b=$q->fetch();if(!$b||in_array($b['status'],['cancelled','inquiry'],true))throw new AppException('Pagesa nuk mund të lidhet me këtë event.',409);$q=$this->pdo->prepare('SELECT COALESCE(SUM(amount),0) FROM event_booking_payments WHERE booking_id=:id');$q->execute(['id'=>$id]);$paid=(string)$q->fetchColumn();$balance=bcsub((string)$b['total_amount'],$paid,2);if(bccomp($amount,'0',2)<=0||bccomp($amount,$balance,2)>0)throw new AppException('Shuma duhet të jetë pozitive dhe jo më e madhe se bilanci.',422);$q=$this->pdo->prepare('INSERT INTO event_booking_payments(booking_id,amount,method,reference,received_by) VALUES(:id,:amount,:method,:reference,:actor)');$q->execute(['id'=>$id,'amount'=>$amount,'method'=>$method,'reference'=>$reference,'actor'=>$actor]);$pid=(int)$this->pdo->lastInsertId();$this->history($id,$actor,'payment_recorded',null,['amount'=>$amount,'method'=>$method]);$this->audit->record($actor,'event.payment_recorded','event_booking_payment',$pid,null,['booking_id'=>$id,'amount'=>$amount,'method'=>$method,'balance'=>bcsub($balance,$amount,2)]);$paidNow=bcadd($paid,$amount,2);$q=$this->pdo->prepare('SELECT id,amount,status FROM event_payment_installments WHERE booking_id=:booking AND status<>\'cancelled\' ORDER BY due_date,id FOR UPDATE');$q->execute(['booking'=>$id]);$threshold='0.00';foreach($q->fetchAll() as $installment){$threshold=bcadd($threshold,(string)$installment['amount'],2);$state=bccomp($paidNow,$threshold,2)>=0?'paid':'due';$u=$this->pdo->prepare('UPDATE event_payment_installments SET status=:status WHERE id=:id');$u->execute(['status'=>$state,'id'=>$installment['id']]);if($installment['status']!==$state){$this->history($id,$actor,'installment_status_changed',['installment_id'=>(int)$installment['id'],'status'=>$installment['status']],['status'=>$state]);$this->audit->record($actor,'event.installment_status_changed','event_payment_installment',(int)$installment['id'],['status'=>$installment['status']],['status'=>$state,'payment_id'=>$pid]);}}$this->pdo->commit();return $pid;}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}}

    public function addTask(int $bookingId,string $title,?string $details,?int $assignee,?string $due,int $actor): int
    {$q=$this->pdo->prepare('INSERT INTO event_tasks(booking_id,title,details,assigned_to,due_at,created_by) VALUES(:booking,:title,:details,:assignee,:due,:actor)');$q->execute(['booking'=>$bookingId,'title'=>$title,'details'=>$details,'assignee'=>$assignee,'due'=>$due,'actor'=>$actor]);$id=(int)$this->pdo->lastInsertId();$this->audit->record($actor,'event.task_created','event_task',$id,null,['booking_id'=>$bookingId,'title'=>$title]);return $id;}
    public function taskStatus(int $id,string $status,int $actor): void
    {$q=$this->pdo->prepare("UPDATE event_tasks SET status=:status,completed_at=IF(:done=1,CURRENT_TIMESTAMP,NULL) WHERE id=:id");$q->execute(['status'=>$status,'done'=>$status==='done'?1:0,'id'=>$id]);if(!$q->rowCount())throw new AppException('Detyra nuk u gjet.',404);$this->audit->record($actor,'event.task_status_changed','event_task',$id,null,['status'=>$status]);}
    public function assignStaff(int $bookingId,int $userId,string $type,string $start,string $end,?string $notes,int $actor): void
    {$this->pdo->beginTransaction();try{$q=$this->pdo->prepare('SELECT id FROM users WHERE id=:id FOR UPDATE');$q->execute(['id'=>$userId]);if(!$q->fetch())throw new AppException('Punonjësi nuk u gjet.',404);$q=$this->pdo->prepare('SELECT id FROM event_staff_assignments WHERE user_id=:user AND starts_at<:end AND ends_at>:start LIMIT 1 FOR UPDATE');$q->execute(['user'=>$userId,'start'=>$start,'end'=>$end]);if($q->fetch())throw new AppException('Punonjësi është caktuar në një event që mbivendoset.',409);$q=$this->pdo->prepare('SELECT id FROM staff_shifts WHERE user_id=:user AND starts_at<=:start AND ends_at>=:end LIMIT 1 FOR UPDATE');$q->execute(['user'=>$userId,'start'=>$start,'end'=>$end]);if(!$q->fetch())throw new AppException('Caktimi duhet të jetë brenda një turni të regjistruar të punonjësit.',409);$q=$this->pdo->prepare('INSERT INTO event_staff_assignments(booking_id,user_id,assignment_type,starts_at,ends_at,notes,created_by) VALUES(:booking,:user,:type,:start,:end,:notes,:actor)');$q->execute(['booking'=>$bookingId,'user'=>$userId,'type'=>$type,'start'=>$start,'end'=>$end,'notes'=>$notes,'actor'=>$actor]);$id=(int)$this->pdo->lastInsertId();$this->audit->record($actor,'event.staff_assigned','event_staff_assignment',$id,null,['booking_id'=>$bookingId,'user_id'=>$userId]);$this->pdo->commit();}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}}
    public function addOrder(int $booking,int $vendor,string $description,?string $due,string $cost,?int $responsible,int $actor): int
    {$q=$this->pdo->prepare('INSERT INTO event_vendors_orders(booking_id,vendor_id,description,due_at,cost,responsible_user_id,created_by) VALUES(:booking,:vendor,:description,:due,:cost,:responsible,:actor)');$q->execute(['booking'=>$booking,'vendor'=>$vendor,'description'=>$description,'due'=>$due,'cost'=>$cost,'responsible'=>$responsible,'actor'=>$actor]);$id=(int)$this->pdo->lastInsertId();$this->audit->record($actor,'event.vendor_order_created','event_vendor_order',$id,null,['booking_id'=>$booking,'vendor_id'=>$vendor,'cost'=>$cost]);return $id;}
    public function orderStatus(int $id,string $status,int $actor): void {$q=$this->pdo->prepare('UPDATE event_vendors_orders SET status=:status WHERE id=:id');$q->execute(['status'=>$status,'id'=>$id]);if(!$q->rowCount())throw new AppException('Porosia nuk u gjet.',404);$this->audit->record($actor,'event.vendor_order_status_changed','event_vendor_order',$id,null,['status'=>$status]);}
    public function addCost(int $booking,string $category,string $description,string $amount,?int $vendor,bool $billable,int $actor): int
    {$this->pdo->beginTransaction();try{$q=$this->pdo->prepare('SELECT subtotal,tax_percent FROM event_bookings WHERE id=:id FOR UPDATE');$q->execute(['id'=>$booking]);$b=$q->fetch();if(!$b)throw new AppException('Eventi nuk u gjet.',404);$q=$this->pdo->prepare('INSERT INTO event_costs(booking_id,vendor_id,category,description,amount,is_billable,approved_by,approved_at,created_by) VALUES(:booking,:vendor,:category,:description,:amount,:billable,:actor,CURRENT_TIMESTAMP,:actor)');$q->execute(['booking'=>$booking,'vendor'=>$vendor,'category'=>$category,'description'=>$description,'amount'=>$amount,'billable'=>$billable?1:0,'actor'=>$actor]);$id=(int)$this->pdo->lastInsertId();if($billable){$q=$this->pdo->prepare("INSERT INTO event_booking_items(booking_id,item_type,name_snapshot,quantity,unit_price,unit_cost,approved) VALUES(:booking,'damage',:name,1,:amount,0,1)");$q->execute(['booking'=>$booking,'name'=>$description,'amount'=>$amount]);$subtotal=bcadd((string)$b['subtotal'],$amount,2);$tax=bcdiv(bcmul($subtotal,(string)$b['tax_percent'],2),'100',2);$total=bcadd($subtotal,$tax,2);$q=$this->pdo->prepare('UPDATE event_bookings SET total_amount=:total,subtotal=:subtotal,tax_amount=:tax WHERE id=:id');$q->execute(['total'=>$total,'subtotal'=>$subtotal,'tax'=>$tax,'id'=>$booking]);}
        $this->audit->record($actor,'event.cost_recorded','event_cost',$id,null,['booking_id'=>$booking,'category'=>$category,'amount'=>$amount,'billable'=>$billable]);$this->pdo->commit();return $id;}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}}
    public function postEvent(int $id,string $condition,string $damage,string $lost,int $actor): void
    {$q=$this->pdo->prepare("UPDATE event_bookings SET post_event_condition=:condition,post_event_damage_notes=:damage,post_event_lost_items=:lost,post_event_completed_by=:actor,post_event_completed_at=CURRENT_TIMESTAMP WHERE id=:id AND status IN ('in_progress','completed')");$q->execute(['condition'=>$condition,'damage'=>$damage?:null,'lost'=>$lost?:null,'actor'=>$actor,'id'=>$id]);if(!$q->rowCount())throw new AppException('Kontrolli pas eventit mund të ruhet gjatë ose pas eventit.',409);$this->audit->record($actor,'event.post_event_completed','event_booking',$id,null,['damage'=>$damage!=='' ,'lost_items'=>$lost!=='']);}

    public function blockSpace(int $space,string $start,string $end,string $reason,int $actor): void
    {$this->pdo->beginTransaction();try{$q=$this->pdo->prepare('SELECT id FROM event_spaces WHERE id=:id FOR UPDATE');$q->execute(['id'=>$space]);if(!$q->fetch())throw new AppException('Salla nuk u gjet.',404);$q=$this->pdo->prepare("SELECT id FROM event_bookings b WHERE space_id=:space AND " . self::BLOCKS_AVAILABILITY . " AND starts_at<:end AND ends_at>:start LIMIT 1 FOR UPDATE");$q->execute(['space'=>$space,'start'=>$start,'end'=>$end]);if($q->fetch())throw new AppException('Salla ka event aktiv në atë interval.',409);$q=$this->pdo->prepare('INSERT INTO event_space_blocks(space_id,starts_at,ends_at,reason,created_by) VALUES(:space,:start,:end,:reason,:actor)');$q->execute(['space'=>$space,'start'=>$start,'end'=>$end,'reason'=>$reason,'actor'=>$actor]);$id=(int)$this->pdo->lastInsertId();$this->audit->record($actor,'event.space_blocked','event_space_block',$id,null,['space_id'=>$space,'start'=>$start,'end'=>$end]);$this->pdo->commit();}catch(Throwable $e){if($this->pdo->inTransaction())$this->pdo->rollBack();throw $e;}}

    public function report(string $from,string $to): array
    {$q=$this->pdo->prepare("SELECT s.name space_name,COUNT(b.id) event_count,SUM(TIMESTAMPDIFF(MINUTE,b.starts_at,b.ends_at))/60 used_hours,SUM(b.total_amount) booked_revenue,SUM((SELECT COALESCE(SUM(p.amount),0) FROM event_booking_payments p WHERE p.booking_id=b.id)) paid_revenue FROM event_spaces s LEFT JOIN event_bookings b ON b.space_id=s.id AND b.starts_at>=:from AND b.starts_at<:to AND b.status NOT IN ('cancelled','inquiry') GROUP BY s.id ORDER BY s.name");$q->execute(['from'=>$from.' 00:00:00','to'=>(new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d 00:00:00')]);$spaces=$q->fetchAll();$q=$this->pdo->prepare('SELECT COALESCE(SUM(amount),0) cost_total FROM event_costs ec JOIN event_bookings b ON b.id=ec.booking_id WHERE b.starts_at>=:from AND b.starts_at<:to');$q->execute(['from'=>$from.' 00:00:00','to'=>(new \DateTimeImmutable($to))->modify('+1 day')->format('Y-m-d 00:00:00')]);return ['spaces'=>$spaces,'cost_total'=>(string)$q->fetchColumn()];}

    private function history(int $id,?int $actor,string $action,?array $before,?array $after): void
    {$q=$this->pdo->prepare('INSERT INTO event_booking_history(booking_id,actor_id,action,before_data,after_data) VALUES(:id,:actor,:action,:before,:after)');$q->execute(['id'=>$id,'actor'=>$actor,'action'=>$action,'before'=>$before===null?null:json_encode($before,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),'after'=>$after===null?null:json_encode($after,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE)]);}
}
