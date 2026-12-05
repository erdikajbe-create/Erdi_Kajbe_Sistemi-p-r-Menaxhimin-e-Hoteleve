<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Exceptions\AppException;

final class ParkingChargeCalculator
{
    public static function calculate(string $start,string $end,string $unit,float $rate): array
    {
        try{$a=new \DateTimeImmutable($start);$b=new \DateTimeImmutable($end);}catch(\Throwable){throw new AppException('Koha e parkimit nuk është valide.',422);}
        $seconds=$b->getTimestamp()-$a->getTimestamp();if($seconds<=0||$rate<0||!in_array($unit,['free','night','day','hour','flat'],true))throw new AppException('Tarifa ose periudha e parkingut nuk është valide.',422);
        $quantity=match($unit){'hour'=>max(1,(int)ceil($seconds/3600)),'day'=>max(1,(int)ceil($seconds/86400)),'night'=>max(1,$a->setTime(0,0)->diff($b->setTime(0,0))->days),'flat'=>1,default=>0};
        return ['amount'=>round($quantity*$rate,2),'unit'=>$unit,'rate'=>$rate,'quantity'=>$quantity];
    }
}
