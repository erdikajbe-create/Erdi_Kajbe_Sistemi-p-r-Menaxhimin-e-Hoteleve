<?php

declare(strict_types=1);

namespace HotelHub\Services;

/** Computes cumulative-meter deltas without crossing replacement generations. */
final class UtilityConsumptionCalculator
{
    /**
     * @param list<array{id:int,read_at:string,value:string|float|int,generation:int,reading_type:string,superseded_at:?string}> $readings
     * @return array{consumption:string,complete:bool,formula:string,intervals:int,reasons:list<string>}
     */
    public function calculate(array $readings,string $from,string $to,string $multiplier='1.00000'): array
    {
        $start=new \DateTimeImmutable($from.' 00:00:00');$end=new \DateTimeImmutable($to.' 23:59:59');
        $readings=array_values(array_filter($readings,static fn(array $r):bool=>($r['superseded_at']??null)===null));
        usort($readings,static fn(array $a,array $b):int=>[$a['read_at'],(int)$a['generation'],(int)$a['id']]<=>[$b['read_at'],(int)$b['generation'],(int)$b['id']]);
        $groups=[];foreach($readings as $r)$groups[(int)$r['generation']][]=$r;
        $total='0.0000';$intervals=0;$reasons=[];$hasStart=false;$hasEnd=false;
        foreach($groups as $group){$previous=null;foreach($group as $reading){$at=new \DateTimeImmutable($reading['read_at']);$age=$start->getTimestamp()-$at->getTimestamp();if($age>=0&&$age<=45*86400)$hasStart=true;if($at>=$end)$hasEnd=true;
                if($reading['reading_type']==='baseline'){$previous=$reading;continue;}
                if($previous!==null){$delta=bcsub((string)$reading['value'],(string)$previous['value'],4);if(bccomp($delta,'0',4)<0){$reasons[]='counter_decreased';$previous=$reading;continue;}if($at>$start&&$at<=$end){$total=bcadd($total,bcmul($delta,$multiplier,4),4);$intervals++;}}
                $previous=$reading;
            }}
        if(!$hasStart)$reasons[]='no_boundary_reading_at_period_start';
        if(!$hasEnd)$reasons[]='no_boundary_reading_at_period_end';
        if($intervals===0)$reasons[]='no_intervals_in_period';
        return ['consumption'=>$total,'complete'=>$reasons===[],'formula'=>'sum((current reading - previous reading) × meter multiplier); intervals assigned to the current reading timestamp; generations are never compared across a meter reset/replacement.','intervals'=>$intervals,'reasons'=>array_values(array_unique($reasons))];
    }

    /** @param list<array{up_to?:string|float,unit_price:string|float}> $tiers */
    public function tieredCost(string $consumption,array $tiers): string
    {
        $remaining=$consumption;$previous='0.0000';$cost='0.00';
        foreach($tiers as $tier){$limit=isset($tier['up_to'])?(string)$tier['up_to']:null;$available=$limit===null?$remaining:bcsub($limit,$previous,4);if(bccomp($available,'0',4)<0)$available='0.0000';$slice=bccomp($remaining,$available,4)<0?$remaining:$available;$cost=bcadd($cost,bcmul($slice,(string)$tier['unit_price'],2),2);$remaining=bcsub($remaining,$slice,4);if($limit!==null)$previous=$limit;if(bccomp($remaining,'0',4)<=0)break;}
        if(bccomp($remaining,'0',4)>0){$last=$tiers?end($tiers):null;if($last!==false&&$last!==null)$cost=bcadd($cost,bcmul($remaining,(string)$last['unit_price'],2),2);}
        return $cost;
    }
}
