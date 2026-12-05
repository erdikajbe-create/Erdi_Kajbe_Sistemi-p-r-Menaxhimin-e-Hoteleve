<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Enums\RolePermissions;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\StaffSchedulingRepository;
use HotelHub\Repositories\StaffTaskRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Services\StaffSchedulingService;
use HotelHub\Services\EmailSender;

final readonly class StaffSchedulingController
{
    public function __construct(private StaffSchedulingRepository $scheduling,private StaffSchedulingService $service,private UserRepository $users,private string $timezone='Europe/Belgrade',private ?EmailSender $mailer=null,private ?StaffTaskRepository $tasks=null){}

    public function index(): void
    {
        $user=Auth::requireLogin();$all=RolePermissions::allows($user['role'],'staff_schedule.view_all');if(!$all&&!RolePermissions::allows($user['role'],'staff_schedule.view_own'))throw new AppException('Nuk ke leje për orarin e stafit.',403);
        $today=(new \DateTimeImmutable('now',new \DateTimeZone($this->scheduling->settings()['timezone']??$this->timezone)))->format('Y-m-d');$from=Input::string($_GET,'from');$to=Input::string($_GET,'to');if(!$this->validDate($from))$from=$today;if(!$this->validDate($to))$to=(new \DateTimeImmutable($from))->modify('+6 days')->format('Y-m-d');
        $filter=['department'=>Input::string($_GET,'department'),'role_snapshot'=>Input::string($_GET,'role'),'shift_status'=>Input::string($_GET,'status'),'from'=>$from,'to'=>$to,'staff'=>Input::string($_GET,'staff')];
        $schedules=$all?$this->scheduling->schedules():[];$coverage=[];foreach($schedules as $s)$coverage[(int)$s['id']]=$this->scheduling->coverageWarnings((int)$s['id']);
        Response::html(View::render('staff/schedule',['title'=>'Orari i stafit','user'=>$user,'currentUser'=>$user,'currentUserRole'=>$user['role'],'canViewAll'=>$all,'canManage'=>RolePermissions::allows($user['role'],'staff_schedule.manage'),'canPublish'=>RolePermissions::allows($user['role'],'staff_schedule.publish'),'canApprove'=>RolePermissions::allows($user['role'],'staff_schedule.requests.approve'),'canAttend'=>RolePermissions::allows($user['role'],'staff_schedule.attendance.manage'),'shifts'=>$this->scheduling->shifts($filter,$all?null:(int)$user['id']),'tasks'=>$this->tasks?->tasks($all?null:(int)$user['id'])??[],'schedules'=>$schedules,'coverageWarnings'=>$coverage,'requests'=>$this->scheduling->requests($all?null:(int)$user['id']),'notifications'=>$this->scheduling->notifications((int)$user['id']),'staff'=>$this->users->listOperationalStaff(),'settings'=>$this->scheduling->settings(),'templates'=>$all?$this->scheduling->templates():[],'filter'=>$filter,'from'=>$from,'to'=>$to]));
    }

    public function createSchedule(): void {$u=Auth::requirePermission('staff_schedule.manage');Csrf::verifyRequest();$id=$this->service->createSchedule($_POST,$u);$this->done('Drafti i orarit u krijua (#'.$id.').');}
    public function addShift(string $id): void {$u=Auth::requirePermission('staff_schedule.manage');Csrf::verifyRequest();$result=$this->service->addShift((int)$id,$_POST,$u);Flash::add('success','Ndërrimi u shtua në draft.');foreach($result['warnings'] as $warning)Flash::add('error',$warning);Response::redirect('/staff/schedule');}
    public function cancelShift(string $id): void {$u=Auth::requirePermission('staff_schedule.manage');Csrf::verifyRequest();$this->scheduling->cancelShift((int)$id,(int)$u['id']);$this->done('Ndërrimi u anulua në draft dhe mbeti në histori.');}
    public function copyWeek(): void {$u=Auth::requirePermission('staff_schedule.manage');Csrf::verifyRequest();$n=$this->scheduling->copyWeek((int)Input::string($_POST,'source_schedule'),(int)Input::string($_POST,'target_schedule'),(int)$u['id']);$this->done($n.' ndërrime u kopjuan; konfliktet u lanë jashtë.');}
    public function publish(string $id): void {$u=Auth::requirePermission('staff_schedule.publish');Csrf::verifyRequest();$scheduleId=(int)$id;$this->scheduling->publish($scheduleId,(int)$u['id']);foreach($this->scheduling->recipients($scheduleId) as $person){$message='Orari i punës për '.$person['period_start'].' – '.$person['period_end'].' u publikua.';$notification=$this->scheduling->queueEmail($scheduleId,(int)$person['id'],$message);if($notification===null)continue;try{if($this->mailer===null||(method_exists($this->mailer,'isConfigured')&&!$this->mailer->isConfigured()))throw new \RuntimeException('SMTP nuk është konfiguruar.');$this->mailer->send((string)$person['email'],'HotelHub: orari i ri i stafit',$message);$this->scheduling->notificationResult($notification,true);}catch(\Throwable $error){$this->scheduling->notificationResult($notification,false,$error->getMessage());}}$this->done('Orari u publikua dhe njoftimet u regjistruan.');}
    public function createRequest(): void {$u=Auth::requirePermission('staff_schedule.requests.create');Csrf::verifyRequest();$id=$this->service->createRequest($_POST,$u);$this->done('Kërkesa u regjistrua (#'.$id.').');}
    public function decideRequest(string $id): void {$u=Auth::requireLogin();Csrf::verifyRequest();$manager=RolePermissions::allows($u['role'],'staff_schedule.requests.approve');if(!$manager&&!RolePermissions::allows($u['role'],'staff_schedule.requests.create'))throw new AppException('Nuk ke leje për këtë veprim.',403);$decision=Input::string($_POST,'decision');if(!in_array($decision,['approve','reject'],true))throw new AppException('Vendimi nuk është valid.',422);$this->scheduling->decideRequest((int)$id,$decision,(int)$u['id'],$manager,trim(Input::string($_POST,'note')));$this->done('Vendimi për kërkesën u ruajt.');}
    public function clock(string $id): void {$u=Auth::requireLogin();Csrf::verifyRequest();$manager=RolePermissions::allows($u['role'],'staff_schedule.attendance.manage');if(!$manager&&!RolePermissions::allows($u['role'],'staff_schedule.attendance.self'))throw new AppException('Nuk ke leje për regjistrimin e pranisë.',403);$action=Input::string($_POST,'action');$zone=new \DateTimeZone($this->scheduling->settings()['timezone']??$this->timezone);$now=(new \DateTimeImmutable('now',$zone))->format('Y-m-d H:i:s');$break=(int)Input::string($_POST,'break_minutes');if($break<0||$break>240)throw new AppException('Pushimi i regjistruar nuk është valid.',422);$this->scheduling->clock((int)$id,(int)$u['id'],$action,$now,$break,$manager?null:(int)$u['id']);$this->done($action==='in'?'Hyrja u regjistrua.':'Dalja u regjistrua për shqyrtim.');}
    public function saveSettings(): void {$u=Auth::requirePermission('staff_schedule.settings');Csrf::verifyRequest();$this->service->saveSettings($_POST,$u);$this->done('Rregullat e orarit u ruajtën.');}
    public function saveTemplate(): void {$u=Auth::requirePermission('staff_schedule.manage');Csrf::verifyRequest();$this->service->saveTemplate($_POST,$u);$this->done('Modeli i orarit u ruajt.');}
    public function applyTemplate(): void {$u=Auth::requirePermission('staff_schedule.manage');Csrf::verifyRequest();$result=$this->service->applyTemplate((int)Input::string($_POST,'schedule_id'),(int)Input::string($_POST,'template_id'),(int)Input::string($_POST,'template_shift'),Input::string($_POST,'shift_date'),(int)Input::string($_POST,'user_id'),trim(Input::string($_POST,'location')),$u);Flash::add('success','Ndërrimi nga modeli u shtua në draft.');foreach($result['warnings'] as $warning)Flash::add('error',$warning);Response::redirect('/staff/schedule');}
    public function acknowledgeNotification(string $id): void {$u=Auth::requireLogin();Csrf::verifyRequest();$this->scheduling->acknowledgeNotification((int)$id,(int)$u['id']);Response::redirect('/staff/schedule');}
    public function exportHours(): void {$u=Auth::requirePermission('staff_schedule.reports');$from=Input::string($_GET,'from');$to=Input::string($_GET,'to');if(!$this->validDate($from)||!$this->validDate($to)||$from>$to||(new \DateTimeImmutable($from))->diff(new \DateTimeImmutable($to))->days>366)throw new AppException('Periudha e eksportit nuk është valide.',422);$userFilter=RolePermissions::allows($u['role'],'staff_schedule.view_all')?null:(int)$u['id'];$rows=$this->scheduling->exportHours($from,$to,$userFilter);header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="staff-hours-'.$from.'-'.$to.'.csv"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Staff ID','Name','Department','Shift start','Shift end','Planned minutes','Clock in','Clock out','Actual minutes','Late minutes']);foreach($rows as $r)fputcsv($out,array_map(static function($v):string{$s=(string)($v??'');return preg_match('/^[=+@\-\t\r]/',$s)?"'".$s:$s;},[$r['user_id'],$r['name'],$r['department'],$r['starts_at'],$r['ends_at'],$r['planned_minutes'],$r['clock_in'],$r['clock_out'],$r['actual_minutes'],$r['late_minutes']]));fclose($out);}
    private function validDate(string $s): bool {$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d!==false&&$d->format('Y-m-d')===$s;}
    private function done(string $message): never {Flash::add('success',$message);Response::redirect('/staff/schedule');}
}
