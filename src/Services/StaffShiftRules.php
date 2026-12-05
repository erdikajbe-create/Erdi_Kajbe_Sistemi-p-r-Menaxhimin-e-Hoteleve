<?php

declare(strict_types=1);

namespace HotelHub\Services;

use DateTimeImmutable;
use DateTimeZone;
use HotelHub\Exceptions\AppException;

final class StaffShiftRules
{
    /** Resolves a local shift; an end time earlier than its start crosses midnight. */
    public function localInterval(string $date,string $startTime,string $endTime,string $timezone,int $breakMinutes): array
    {
        $tz=new DateTimeZone($timezone);$start=DateTimeImmutable::createFromFormat('!Y-m-d H:i',trim($date.' '.$startTime),$tz);
        $errors=DateTimeImmutable::getLastErrors();if(!$start||($errors!==false&&($errors['warning_count']||$errors['error_count']))||$start->format('Y-m-d H:i')!==$date.' '.$startTime)throw new AppException('Data ose ora e fillimit nuk është valide.',422);
        $endDate=$date;if($endTime<=$startTime)$endDate=(new DateTimeImmutable($date.' 00:00:00',$tz))->modify('+1 day')->format('Y-m-d');
        $end=DateTimeImmutable::createFromFormat('!Y-m-d H:i',trim($endDate.' '.$endTime),$tz);$errors=DateTimeImmutable::getLastErrors();if(!$end||($errors!==false&&($errors['warning_count']||$errors['error_count']))||$end<=$start)throw new AppException('Data ose ora e përfundimit nuk është valide.',422);
        $duration=($end->getTimestamp()-$start->getTimestamp())/60;if($duration>18*60||$breakMinutes<0||$breakMinutes>floor($duration))throw new AppException('Kohëzgjatja e ndërrimit ose pushimi nuk është valide.',422);
        return ['start'=>$start,'end'=>$end,'starts_at'=>$start->format('Y-m-d H:i:s'),'ends_at'=>$end->format('Y-m-d H:i:s'),'duration_minutes'=>(int)$duration-$breakMinutes];
    }

    /** @return list<string> advisory policy warnings; overlap remains a hard error */
    public function warnings(array $existing,DateTimeImmutable $start,DateTimeImmutable $end,int $breakMinutes,?float $minimumRestHours,?float $maximumWeeklyHours,?int $minimumDaysOff=null): array
    {
        $warnings=[];$newStart=$start->getTimestamp();$newEnd=$end->getTimestamp();$worked=$end->getTimestamp()-$newStart-$breakMinutes*60;
        $weekStart=$start->modify('monday this week')->setTime(0,0);$weekEnd=$weekStart->modify('+7 days');$weekly=$worked;$workedDays=[];
        for($day=$start->setTime(0,0);$day<=$end->setTime(0,0);$day=$day->modify('+1 day'))if($day>=$weekStart&&$day<$weekEnd)$workedDays[$day->format('Y-m-d')]=true;
        foreach($existing as $shift){$s=new DateTimeImmutable($shift['starts_at'],$start->getTimezone());$e=new DateTimeImmutable($shift['ends_at'],$start->getTimezone());if($s->getTimestamp()<$newEnd&&$e->getTimestamp()>$newStart)throw new AppException('Ky punonjës ka ndërrim që mbivendoset.',409);if($minimumRestHours!==null&&$minimumRestHours>0){$before=($newStart-$e->getTimestamp())/3600;$after=($s->getTimestamp()-$newEnd)/3600;if(($before>=0&&$before<$minimumRestHours)||($after>=0&&$after<$minimumRestHours))$warnings[]='Koha e pushimit mes ndërrimeve është më e vogël se kufiri i konfiguruar.';}
            if($s<$weekEnd&&$e>$weekStart){$weekly+=max(0,min($e->getTimestamp(),$weekEnd->getTimestamp())-max($s->getTimestamp(),$weekStart->getTimestamp())-(int)($shift['break_minutes']??0)*60);for($day=$s->setTime(0,0);$day<=$e->setTime(0,0);$day=$day->modify('+1 day'))if($day>=$weekStart&&$day<$weekEnd)$workedDays[$day->format('Y-m-d')]=true;}
        }
        if($maximumWeeklyHours!==null&&$maximumWeeklyHours>0&&$weekly>$maximumWeeklyHours*3600)$warnings[]='Orët e planifikuara tejkalojnë maksimumin javor të konfiguruar.';
        if($minimumDaysOff!==null&&$minimumDaysOff>0&&7-count($workedDays)<$minimumDaysOff)$warnings[]='Ditët e lira janë më pak se minimumi javor i konfiguruar.';
        return array_values(array_unique($warnings));
    }
}
