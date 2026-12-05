<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\UtilityRepository;
use HotelHub\Repositories\StaffTaskRepository;
use HotelHub\Exceptions\AppException;

final readonly class UtilityManagementService
{
    public function __construct(private UtilityRepository $repository, private UtilityConsumptionCalculator $calculator,private ?EmailSender $mailer=null,private ?StaffTaskRepository $tasks=null) {}

    public function calculate(string $from,string $to,int $actor,array $filter=[]): array
    {
        if (!$this->date($from) || !$this->date($to) || $from>$to) throw new AppException('Periudha e raportit nuk është valide.',422);
        $meters=$this->repository->meters($filter);$results=[];
        foreach($meters as $meter){
            if($meter['status']!=='active'||$meter['meter_type']==='virtual')continue;
            $reading=$this->calculator->calculate($this->repository->readingSeries((int)$meter['id'],$to),$from,$to,(string)$meter['multiplier']);
            $tariff=$this->repository->tariff($meter['source'],$meter['zone'],$from,$to);
            $amount=null;$currency=null;
            if($tariff!==null){$tiers=$tariff['tiers']?json_decode($tariff['tiers'],true):null;$cost=$tiers?$this->calculator->tieredCost($reading['consumption'],$tiers):bcmul($reading['consumption'],(string)$tariff['unit_price'],2);$subtotal=bcadd($cost,(string)$tariff['fixed_fee'],2);$amount=bcadd($subtotal,bcmul($subtotal,bcdiv((string)$tariff['tax_percent'],'100',6),2),2);$currency=$tariff['currency'];}
            $row=['meter_id'=>(int)$meter['id'],'from'=>$from,'to'=>$to,'consumption'=>$reading['consumption'],'unit'=>$meter['unit'],'amount'=>$amount,'currency'=>$currency,'tariff'=>$tariff,'formula'=>$reading['formula'],'completeness'=>$reading['complete']?'complete':'partial'];
            $this->repository->saveCalculation($row,$actor);
            foreach($reading['complete']?$this->repository->thresholds():[] as $threshold){
                if($threshold['meter_id']!==null&&(int)$threshold['meter_id']!==(int)$meter['id'])continue;
                if($threshold['source']!==null&&$threshold['source']!==$meter['source'])continue;
                if($threshold['zone']!==null&&$threshold['zone']!==$meter['zone'])continue;
                $checks=[['high_consumption',$reading['consumption'],$threshold['max_period_consumption'],$meter['unit']],['high_cost',$amount,$threshold['max_period_cost'],$currency??'EUR']];
                foreach($checks as [$type,$value,$limit,$unit]){
                    if($value===null||$limit===null||(float)$value<=(float)$limit)continue;
                    $alertId=$this->repository->alert(['key'=>hash('sha256',$meter['id'].'|'.$from.'|'.$to.'|'.$type.'|'.$threshold['id']),'meter'=>(int)$meter['id'],'type'=>$type,'severity'=>$threshold['severity'],'location'=>$meter['location'],'value'=>$value,'threshold'=>$limit,'unit'=>$unit,'message'=>sprintf('%s tejkaloi pragun për %s (%s–%s).',$meter['name'],$type,$from,$to)],$actor);
                    if($alertId!==null){
                        $this->notify($alertId,sprintf('%s: %s tejkaloi pragun. Vlera %s %s; pragu %s. Periudha %s – %s.',$meter['name'],$type,$value,$unit,$limit,$from,$to));
                        if($this->tasks!==null){try{$task=$this->tasks->createTask(['room_id'=>null,'task_type'=>'maintenance','title'=>mb_substr('Kontrollo alarm: '.$meter['name'],0,120),'details'=>mb_substr($meter['name'].' · '.$type.' · vlera '.$value.' '.$unit.' · prag '.$limit.' · periudha '.$from.' – '.$to,0,2000),'priority'=>in_array($threshold['severity'],['low','normal','high','urgent'],true)?$threshold['severity']:'normal','due_at'=>date('Y-m-d H:i:s',time()+(['urgent'=>2,'high'=>8,'normal'=>24,'low'=>72][$threshold['severity']]*3600)),'assigned_to'=>null,'created_by'=>$actor]);$this->repository->linkTask($alertId,$task);}catch(\Throwable){/* Utility logging must not be blocked by task service availability. */}}
                    }
                }
            }
            $results[]=$row;
        }
        return $results;
    }

    private function date(string $date): bool { $d=\DateTimeImmutable::createFromFormat('!Y-m-d',$date);return $d!==false&&$d->format('Y-m-d')===$date; }

    private function notify(int $alertId,string $message): void
    {
        foreach($this->repository->recipients() as $recipient){if(!$this->repository->notificationClaim($alertId,(int)$recipient['id']))continue;try{if($this->mailer===null)throw new \RuntimeException('SMTP is not configured.');$this->mailer->send((string)$recipient['email'],'HotelHub: alarm për shërbimet komunale',$message);$this->repository->notificationResult($alertId,(int)$recipient['id'],true);}catch(\Throwable $error){$this->repository->notificationResult($alertId,(int)$recipient['id'],false,$error->getMessage());}}
    }
}
