<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\GuestIncidentRepository;
use HotelHub\Repositories\UserRepository;

final readonly class GuestIncidentController
{
    private const CATEGORIES=['room','cleanliness','noise','staff','safety','billing','service_other'];
    private const PRIORITIES=['low','normal','high','urgent'];
    private const STATUSES=['new','in_review','waiting','resolved','closed'];

    public function __construct(private GuestIncidentRepository $incidents,private UserRepository $users,private AuditLogRepository $audit) {}

    public function index(): void
    {
        $user=Auth::requireLogin(); $isGuest=$user['role']==='guest';
        $canManage=Auth::can('incidents.manage');
        if(!$isGuest&&!Auth::can('incidents.view')) throw new AppException('Nuk keni leje për rastet.',403);
        $filters=[];
        if(!$isGuest){
            $filters=['status'=>Input::string($_GET,'status'),'category'=>Input::string($_GET,'category'),'priority'=>Input::string($_GET,'priority'),'date'=>Input::string($_GET,'date')];
            foreach(['status'=>self::STATUSES,'category'=>self::CATEGORIES,'priority'=>self::PRIORITIES] as $key=>$allowed)if($filters[$key]!==''&&!in_array($filters[$key],$allowed,true))$filters[$key]='';
            if($filters['date']!==''&&!preg_match('/^\d{4}-\d{2}-\d{2}$/',$filters['date']))$filters['date']='';
        }
        $rows=$this->incidents->all($isGuest?(int)$user['id']:null,$filters);
        foreach($rows as &$row){$row['messages']=$this->incidents->messages((int)$row['id']);$row['history']=$this->incidents->history((int)$row['id']);}unset($row);
        Response::html(View::render('incidents/index',['title'=>$isGuest?'Ankesat e mia':'Ankesat dhe incidentet','incidents'=>$rows,'isGuest'=>$isGuest,'canManage'=>$canManage,'reservations'=>$isGuest?$this->incidents->reservationOptions((int)$user['id']):[],'staff'=>$canManage?$this->users->listOperationalStaff():[],'filters'=>$filters]));
    }

    public function store(): void
    {
        $user=Auth::requireRole('guest');Csrf::verifyRequest();
        $reservationId=filter_var(Input::string($_POST,'reservation_id'),FILTER_VALIDATE_INT);$category=Input::string($_POST,'category');$priority=Input::string($_POST,'priority');$title=trim(Input::string($_POST,'title'));$description=trim(Input::string($_POST,'description'));
        if(!$reservationId||!in_array($category,self::CATEGORIES,true)||!in_array($priority,self::PRIORITIES,true)||$title===''||mb_strlen($title)>160||$description===''||mb_strlen($description)>5000){Flash::add('error','Kontrolloni fushat e ankesës dhe provoni përsëri.');Response::redirect('/incidents');}
        $reservation=$this->incidents->reservation((int)$reservationId,(int)$user['id']);if(!$reservation){Flash::add('error','Rezervimi nuk është i vlefshëm për këtë llogari.');Response::redirect('/incidents');}
        $hours=['urgent'=>2,'high'=>8,'normal'=>24,'low'=>72][$priority];$code='INC-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3)));
        $id=$this->incidents->create($code,(int)$user['id'],(int)$reservationId,Input::string($_POST,'include_room')==='1'?(int)$reservation['room_id']:null,$category,$title,$description,$priority,$hours);
        $this->audit->record((int)$user['id'],'incident.created','guest_incident',$id,null,['code'=>$code,'category'=>$category,'priority'=>$priority]);Flash::add('success','Rasti u regjistrua me kodin '.$code.'.');Response::redirect('/incidents');
    }

    public function comment(string $id): void
    {
        $user=Auth::requireLogin();Csrf::verifyRequest();$incident=$this->incidents->visible((int)$id,$user['role']==='guest'?(int)$user['id']:null);
        if(!$incident||($user['role']!=='guest'&&!Auth::can('incidents.manage')))throw new AppException('Rasti nuk u gjet ose nuk keni leje.',403);
        if(in_array($incident['status'],['closed'],true)) { Flash::add('error','Rasti i mbyllur nuk pranon më përgjigje.'); Response::redirect('/incidents'); }
        $message=trim(Input::string($_POST,'message'));if($message===''||mb_strlen($message)>3000){Flash::add('error','Përgjigjja duhet të jetë 1 deri në 3000 karaktere.');Response::redirect('/incidents');}
        $this->incidents->comment((int)$id,(int)$user['id'],$message);$this->audit->record((int)$user['id'],'incident.comment_added','guest_incident',(int)$id,null,null);Flash::add('success','Përgjigjja u shtua.');Response::redirect('/incidents');
    }

    public function update(string $id): void
    {
        $user=Auth::requirePermission('incidents.manage');Csrf::verifyRequest();$status=Input::string($_POST,'status');$assigned=Input::string($_POST,'assigned_to');
        if(!in_array($status,self::STATUSES,true)){Flash::add('error','Statusi nuk është i vlefshëm.');Response::redirect('/incidents');}
        $assignee=null;if($assigned!==''){foreach($this->users->listOperationalStaff() as $person)if((string)$person['id']===$assigned)$assignee=(int)$person['id'];if($assignee===null){Flash::add('error','Punonjësi nuk është i vlefshëm.');Response::redirect('/incidents');}}
        $before=$this->incidents->visible((int)$id,null);$updated=$this->incidents->update((int)$id,(int)$user['id'],$status,$assignee);
        if($updated)$this->audit->record((int)$user['id'],'incident.updated','guest_incident',(int)$id,['status'=>$before['status'],'assigned_to'=>$before['assigned_to']],['status'=>$status,'assigned_to'=>$assignee]);
        Flash::add($updated?'success':'error',$updated?'Rasti u përditësua.':'Rasti nuk u gjet.');Response::redirect('/incidents');
    }
}
