<?php

declare(strict_types=1);

namespace HotelHub\Services;

use DateTimeImmutable;
use DateTimeZone;
use HotelHub\Core\Input;
use HotelHub\Enums\RolePermissions;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\StaffSchedulingRepository;
use HotelHub\Repositories\UserRepository;

final readonly class StaffSchedulingService
{
    private const DEPARTMENTS=['reception','housekeeping','maintenance','kitchen','security','spa','events','general'];
    public function __construct(private StaffSchedulingRepository $repository,private UserRepository $users,private StaffShiftRules $rules,private string $defaultTimezone='Europe/Belgrade'){}

    public function createSchedule(array $input,array $actor): int
    {
        $this->requireManager($actor);$department=Input::string($input,'department');$from=Input::string($input,'period_start');$to=Input::string($input,'period_end');$settings=$this->repository->settings();$timezone=Input::string($input,'timezone')?:$settings['timezone']?:$this->defaultTimezone;$notes=trim(Input::string($input,'notes'));
        if(!in_array($department,self::DEPARTMENTS,true)||!$this->date($from)||!$this->date($to)||$to<$from||((new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days)>30||!in_array($timezone,DateTimeZone::listIdentifiers(),true)||mb_strlen($notes)>1000)throw new AppException('Të dhënat e orarit nuk janë valide.',422);
        return $this->repository->createSchedule($department,$from,$to,$timezone,$notes,(int)$actor['id']);
    }

    public function addShift(int $scheduleId,array $input,array $actor): array
    {
        $this->requireManager($actor);$schedule=$this->repository->schedule($scheduleId);if(!$schedule||$schedule['status']!=='draft')throw new AppException('Ndryshimet lejohen vetëm në orar draft.',409);
        $userId=filter_var(Input::string($input,'user_id'),FILTER_VALIDATE_INT);$staffIds=array_map(static fn(array $u):int=>(int)$u['id'],$this->users->listOperationalStaff());if(!$userId||!in_array($userId,$staffIds,true))throw new AppException('Zgjidh një punonjës operacional.',422);
        $date=Input::string($input,'shift_date');$startTime=Input::string($input,'start_time');$endTime=Input::string($input,'end_time');$break=(int)Input::string($input,'break_minutes');$timezone=$schedule['timezone'];$interval=$this->rules->localInterval($date,$startTime,$endTime,$timezone,$break);
        if($date<$schedule['period_start']||substr($interval['ends_at'],0,10)>$schedule['period_end'])throw new AppException('Ndërrimi duhet të jetë brenda periudhës së orarit.',422);
        $staff=$this->users->listOperationalStaff();$person=null;foreach($staff as $p)if((int)$p['id']===$userId)$person=$p;if(!$person)throw new AppException('Punonjësi nuk u gjet.',404);
        $settings=$this->repository->settings();$existing=$this->repository->shiftsForRules($userId,$interval['start']->modify('-7 days')->format('Y-m-d H:i:s'),$interval['end']->modify('+7 days')->format('Y-m-d H:i:s'));
        $availability=$this->repository->approvedAvailability($userId,$interval['start']->format('Y-m-d H:i:s'),$interval['end']->format('Y-m-d H:i:s'));$availableWindows=array_values(array_filter($availability,static fn(array $a):bool=>$a['availability_type']==='available'));foreach($availability as $window)if($window['availability_type']==='unavailable')throw new AppException('Punonjësi ka shënuar mungesë në këtë interval.',409);if($availableWindows){$fits=false;foreach($availableWindows as $window)if($window['requested_start']<=$interval['start']->format('Y-m-d H:i:s')&&$window['requested_end']>=$interval['end']->format('Y-m-d H:i:s'))$fits=true;if(!$fits)throw new AppException('Ndërrimi është jashtë disponueshmërisë së miratuar.',409);}
        $warnings=$this->rules->warnings($existing,$interval['start'],$interval['end'],$break,$settings['min_rest_hours']!==null?(float)$settings['min_rest_hours']:null,$settings['max_weekly_hours']!==null?(float)$settings['max_weekly_hours']:null,$settings['min_days_off_per_week']!==null?(int)$settings['min_days_off_per_week']:null);
        $d=['schedule_id'=>$scheduleId,'user_id'=>$userId,'department'=>$schedule['department'],'location'=>trim(Input::string($input,'location'))?:null,'starts_at'=>$interval['starts_at'],'ends_at'=>$interval['ends_at'],'break_minutes'=>$break,'timezone'=>$timezone,'notes'=>trim(Input::string($input,'notes'))?:null];
        $id=$this->repository->createShift($d,(int)$actor['id']);return ['id'=>$id,'warnings'=>$warnings];
    }

    public function createRequest(array $input,array $actor): int
    {
        if(!RolePermissions::allows($actor['role'],'staff_schedule.requests.create'))throw new AppException('Nuk ke leje për kërkesa të orarit.',403);$type=Input::string($input,'request_type');$reason=trim(Input::string($input,'reason'));$shift=Input::string($input,'shift_id');$replacement=Input::string($input,'replacement_user_id');$start=Input::string($input,'requested_start');$end=Input::string($input,'requested_end');
        if(!in_array($type,['availability','time_off','swap'],true)||$reason===''||mb_strlen($reason)>1000)throw new AppException('Lloji ose arsyeja e kërkesës nuk është valide.',422);
        if($type==='swap'){if(!$shift||!$replacement||(int)$replacement===(int)$actor['id'])throw new AppException('Për ndërrim zgjidh ndërrimin dhe kolegun zëvendësues.',422);$shifts=$this->repository->shifts([], (int)$actor['id']);$found=false;foreach($shifts as $row)if((int)$row['id']===(int)$shift)$found=true;if(!$found)throw new AppException('Mund të kërkosh ndërrim vetëm për turnin tënd.',403);$staffIds=array_map(static fn($u)=>(int)$u['id'],$this->users->listOperationalStaff());if(!in_array((int)$replacement,$staffIds,true))throw new AppException('Zëvendësuesi nuk është staf operacional.',422);}
        if(in_array($type,['time_off','availability'],true)&&(!$this->validDateTime($start)||!$this->validDateTime($end)||$end<=$start))throw new AppException('Periudha e kërkuar nuk është valide.',422);$availabilityType=Input::string($input,'availability_type');if($type==='availability'&&!in_array($availabilityType,['available','unavailable'],true))throw new AppException('Zgjidh nëse je i disponueshëm apo jo.',422);
        return $this->repository->createRequest(['type'=>$type,'availability'=>$type==='availability'?$availabilityType:null,'replacement'=>$replacement===''?null:(int)$replacement,'shift'=>$shift===''?null:(int)$shift,'start'=>$start===''?null:str_replace('T',' ',$start).':00','end'=>$end===''?null:str_replace('T',' ',$end).':00','reason'=>$reason],(int)$actor['id']);
    }

    public function saveSettings(array $input,array $actor): void
    {$this->requireManager($actor);$tz=Input::string($input,'timezone');$hours=Input::string($input,'max_weekly_hours');$rest=Input::string($input,'min_rest_hours');$days=Input::string($input,'min_days_off');$critical=$input['critical_roles']??[];if(!in_array($tz,DateTimeZone::listIdentifiers(),true)||!is_array($critical)||array_diff($critical,['receptionist','housekeeping','maintenance'])||($hours!==''&&(!is_numeric($hours)||(float)$hours<1||(float)$hours>168))||($rest!==''&&(!is_numeric($rest)||(float)$rest<0||(float)$rest>48))||($days!==''&&(!ctype_digit($days)||(int)$days>7)))throw new AppException('Konfigurimi i rregullave nuk është valid.',422);$this->repository->saveSettings(['timezone'=>$tz,'hours'=>$hours===''?null:$hours,'rest'=>$rest===''?null:$rest,'days'=>$days===''?null:(int)$days,'roles'=>json_encode(array_values($critical),JSON_THROW_ON_ERROR)],(int)$actor['id']);}

    public function saveTemplate(array $input,array $actor): int
    {$this->requireManager($actor);$name=trim(Input::string($input,'name'));$department=Input::string($input,'department');$definition=[];for($i=0;$i<3;$i++){$start=Input::string($input,'start_time_'.$i);$end=Input::string($input,'end_time_'.$i);if($start===''&&$end==='')continue;if(!preg_match('/^\d{2}:\d{2}$/',$start)||!preg_match('/^\d{2}:\d{2}$/',$end))throw new AppException('Orari në model nuk janë valide.',422);$definition[]=['start_time'=>$start,'end_time'=>$end,'break_minutes'=>(int)Input::string($input,'break_'.$i),'role'=>Input::string($input,'role_'.$i)];}if($name===''||mb_strlen($name)>120||!in_array($department,self::DEPARTMENTS,true)||!$definition)throw new AppException('Modeli i orarit nuk është valid.',422);return $this->repository->saveTemplate($name,$department,$definition,(int)$actor['id']);}

    public function applyTemplate(int $scheduleId,int $templateId,int $index,string $date,int $userId,string $location,array $actor): array
    {$this->requireManager($actor);$template=$this->repository->template($templateId);if(!$template||!$this->date($date))throw new AppException('Modeli ose data nuk është valid.',422);$definition=json_decode($template['definition'],true);$row=$definition[$index]??null;if(!is_array($row))throw new AppException('Modeli nuk e përmban këtë ndërrim.',422);$schedule=$this->repository->schedule($scheduleId);if(!$schedule||$schedule['department']!==$template['department'])throw new AppException('Modeli dhe departamenti i draftit nuk përputhen.',422);return $this->addShift($scheduleId,['user_id'=>(string)$userId,'shift_date'=>$date,'start_time'=>$row['start_time'],'end_time'=>$row['end_time'],'break_minutes'=>(string)$row['break_minutes'],'location'=>$location,'notes'=>'Nga modeli: '.$template['name']],$actor);}

    private function requireManager(array $actor): void {if(!RolePermissions::allows($actor['role'],'staff_schedule.manage'))throw new AppException('Nuk ke leje për menaxhimin e orareve.',403);}
    private function date(string $s): bool {$d=DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d!==false&&$d->format('Y-m-d')===$s;}
    private function validDateTime(string $s): bool {$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$s);return $d!==false&&$d->format('Y-m-d\TH:i')===$s;}
}
