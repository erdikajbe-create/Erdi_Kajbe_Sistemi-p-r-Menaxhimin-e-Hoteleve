<?php

declare(strict_types=1);

namespace HotelHub\Services;

use DateTimeImmutable;
use DateTimeZone;
use HotelHub\Core\Input;
use HotelHub\Core\Money;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Core\Locale;

final readonly class EventManagementService
{
    public function __construct(private EventManagementRepository $events,private EventSpaceImageStorage $images,private string $timezone='Europe/Belgrade',private ?EventSpaceOperationsService $eventSpaceOperations=null,private ?EmailSender $mailer=null){}

    public function saveSpace(array $input,?array $file,?int $id,int $actor): int
    {
        $code=strtoupper(trim(Input::string($input,'code')));$name=trim(Input::string($input,'name'));$desc=trim(Input::string($input,'description'));$location=trim(Input::string($input,'location'));
        $min=filter_var(Input::string($input,'min_capacity'),FILTER_VALIDATE_INT);$max=filter_var(Input::string($input,'max_capacity'),FILTER_VALIDATE_INT);$setup=filter_var(Input::string($input,'setup_minutes'),FILTER_VALIDATE_INT);$cleanup=filter_var(Input::string($input,'cleanup_minutes'),FILTER_VALIDATE_INT);
        $hourly=$this->money(Input::string($input,'hourly_rate'));$half=$this->money(Input::string($input,'half_day_rate'));$full=$this->money(Input::string($input,'full_day_rate'));$weekend=Input::string($input,'weekend_multiplier')?:'1';$status=Input::string($input,'status');$errors=[];
        if(preg_match('/^[A-Z0-9-]{2,30}$/',$code)!==1||$name===''||mb_strlen($name)>120)$errors['name']='Shkruaj kod unik dhe emër të vlefshëm.';
        if($min===false||$max===false||$min<1||$max<$min||$max>2000)$errors['capacity']='Kapaciteti duhet të jetë 1–2000 dhe maksimumi jo më i vogël se minimumi.';
        foreach(['setup_minutes'=>$setup,'cleanup_minutes'=>$cleanup] as $k=>$v)if($v===false||$v<0||$v>1440)$errors[$k]='Koha duhet të jetë 0–1440 minuta.';
        if($hourly===null||$half===null||$full===null)$errors['rates']='Çmimet duhet të jenë shuma jo negative me deri në dy shifra dhjetore.';
        if(!preg_match('/^(?:[1-4](?:\.\d{1,2})?|5(?:\.0{1,2})?)$/',$weekend))$errors['weekend_multiplier']='Koeficienti i fundjavës duhet të jetë nga 1 deri 5.';
        if(!in_array($status,['active','inactive','maintenance'],true))$errors['status']='Statusi i sallës nuk është i vlefshëm.';
        if(mb_strlen($desc)>4000||mb_strlen($location)>160)$errors['description']='Përshkrimi ose lokacioni është shumë i gjatë.';
        if($errors)throw new ValidationException($errors);
        $currentPath=trim(Input::string($input,'image_path'));$upload=$this->images->store($file);if($upload!==null)$currentPath=$upload;if($currentPath!==''&&!$this->images->validPath($currentPath))throw new ValidationException(['image_path'=>'Rruga e fotografisë nuk është e vlefshme.']);
        $layoutName=trim(Input::string($input,'layout_name'));$layoutType=Input::string($input,'layout_type')?:'custom';$layoutCapacity=filter_var(Input::string($input,'layout_capacity'),FILTER_VALIDATE_INT);$layoutInstructions=trim(Input::string($input,'layout_instructions'));
        if($layoutName!==''&&($layoutCapacity===false||$layoutCapacity<1||$layoutCapacity>(int)$max||!in_array($layoutType,['theatre','classroom','round_tables','u_shape','banquet','custom'],true)))throw new ValidationException(['layout'=>'Konfigurimi dhe kapaciteti i planit nuk janë të vlefshëm.']);
        return $this->events->saveSpace(['code'=>$code,'name'=>$name,'description'=>$desc?:null,'image'=>$currentPath?:null,'location'=>$location?:null,'min'=>$min,'max'=>$max,'hourly'=>$hourly,'half'=>$half,'full'=>$full,'weekend'=>$weekend,'setup'=>$setup,'cleanup'=>$cleanup,'status'=>$status],$id,$actor,['name'=>$layoutName,'type'=>$layoutType,'capacity'=>$layoutCapacity?:1,'instructions'=>$layoutInstructions?:null,'default'=>Input::string($input,'layout_default')==='1'?1:0]);
    }

    public function createResource(array $in,int $actor): void
    {$code=strtoupper(trim(Input::string($in,'code')));$name=trim(Input::string($in,'name'));$category=Input::string($in,'category');$qty=filter_var(Input::string($in,'quantity'),FILTER_VALIDATE_INT);$cost=$this->money(Input::string($in,'unit_cost'));$location=trim(Input::string($in,'location'));$notes=trim(Input::string($in,'notes'));if(preg_match('/^[A-Z0-9-]{2,40}$/',$code)!==1||$name===''||mb_strlen($name)>120||!in_array($category,['audio_visual','furniture','catering','accessibility','other'],true)||$qty===false||$qty<0||$qty>5000||$cost===null||mb_strlen($location)>160||mb_strlen($notes)>1000)throw new ValidationException(['resource'=>'Kontrollo kodin, kategorinë, sasinë dhe koston e pajisjes.']);$this->events->createResource(['code'=>$code,'name'=>$name,'category'=>$category,'quantity'=>$qty,'cost'=>$cost,'location'=>$location?:null,'notes'=>$notes?:null],$actor);}

    public function createPackage(array $in,int $actor): void
    {$name=trim(Input::string($in,'name'));$description=trim(Input::string($in,'description'));$price=$this->money(Input::string($in,'price'));$cost=$this->money(Input::string($in,'cost'));$min=filter_var(Input::string($in,'min_people'),FILTER_VALIDATE_INT);$lead=filter_var(Input::string($in,'lead_hours'),FILTER_VALIDATE_INT);if($name===''||mb_strlen($name)>120||$description===''||mb_strlen($description)>2000||$price===null||$cost===null||$min===false||$min<1||$min>2000||$lead===false||$lead<0||$lead>720)throw new ValidationException(['package'=>'Kontrollo emrin, çmimet, numrin minimal dhe afatin e paketës.']);$this->events->createPackage(['name'=>$name,'description'=>$description,'price'=>$price,'cost'=>$cost,'minimum'=>$min,'lead'=>$lead],$actor);}

    public function createVendor(array $in,int $actor): void
    {$name=trim(Input::string($in,'name'));$type=trim(Input::string($in,'service_type'));$email=trim(Input::string($in,'email'));$phone=trim(Input::string($in,'phone'));$lead=filter_var(Input::string($in,'lead_days'),FILTER_VALIDATE_INT);if($name===''||mb_strlen($name)>150||$type===''||mb_strlen($type)>100||($email!==''&&filter_var($email,FILTER_VALIDATE_EMAIL)===false)||mb_strlen($phone)>40||$lead===false||$lead<0||$lead>365)throw new ValidationException(['vendor'=>'Të dhënat e furnitorit nuk janë të vlefshme.']);$this->events->createVendor(['name'=>$name,'contact'=>trim(Input::string($in,'contact_name'))?:null,'email'=>$email?:null,'phone'=>$phone?:null,'type'=>$type,'terms'=>trim(Input::string($in,'payment_terms'))?:null,'lead'=>$lead,'notes'=>trim(Input::string($in,'notes'))?:null],$actor);}

    public function createPublicInquiry(array $input): int
    {
        $allowed = [
            'space_id' => Input::string($input, 'space_id'),
            'attendees' => Input::string($input, 'attendees'),
            'starts_at' => Input::string($input, 'starts_at'),
            'ends_at' => Input::string($input, 'ends_at'),
            'title' => Input::string($input, 'title'),
            'event_type' => Input::string($input, 'event_type'),
            'organizer_name' => Input::string($input, 'organizer_name'),
            'organization' => Input::string($input, 'organization'),
            'organizer_email' => Input::string($input, 'organizer_email'),
            'organizer_phone' => Input::string($input, 'organizer_phone'),
            'access_requirements' => Input::string($input, 'access_requirements'),
            'price_mode' => 'hourly',
            'tax_percent' => '0',
            'status' => 'pending',
        ];

        return $this->createBooking($allowed, null);
    }

    public function createBooking(array $in,?int $actor): int
    {
        $space=filter_var(Input::string($in,'space_id'),FILTER_VALIDATE_INT);$attendees=filter_var(Input::string($in,'attendees'),FILTER_VALIDATE_INT);$start=$this->dateTime(Input::string($in,'starts_at'));$end=$this->dateTime(Input::string($in,'ends_at'));$title=trim(Input::string($in,'title'));$eventType=trim(Input::string($in,'event_type'));$organizer=trim(Input::string($in,'organizer_name'));$email=trim(Input::string($in,'organizer_email'));$phone=trim(Input::string($in,'organizer_phone'));$access=trim(Input::string($in,'access_requirements'));$mode=Input::string($in,'price_mode');$tax=Input::string($in,'tax_percent')?:'0';$status=Input::string($in,'status')?:'offered';$expires=$this->dateTimeOptional(Input::string($in,'quote_expires_at'));$layouts=$this->events->layouts($space===false?0:(int)$space);$layoutId=Input::string($in,'layout_id');$layout=null;foreach($layouts as $l)if((string)$l['id']===$layoutId)$layout=$l;
        $errors=[];if(mb_strlen($access)>1500)$errors['access_requirements']='Detajet e eventit janë tepër të gjata.';if($space===false||$space<1)$errors['space_id']='Zgjidh sallën.';if($attendees===false||$attendees<1||$attendees>2000)$errors['attendees']='Numri i pjesëmarrësve nuk është i vlefshëm.';if($start===null||$end===null||$start>=$end||$start<new DateTimeImmutable('now',new DateTimeZone($this->timezone))||($end->getTimestamp()-$start->getTimestamp()>7*86400))$errors['starts_at']='Datat dhe orari i eventit nuk janë të vlefshme.';if($title===''||mb_strlen($title)>180)$errors['title']='Shkruaj titullin e eventit (maksimumi 180 karaktere).';if($eventType===''||mb_strlen($eventType)>80)$errors['event_type']='Zgjidh llojin e eventit.';if($organizer===''||mb_strlen($organizer)>120)$errors['organizer_name']='Shkruaj emrin e personit kontaktues.';if(($actor===null&&$email==='')||($email!==''&&filter_var($email,FILTER_VALIDATE_EMAIL)===false))$errors['organizer_email']='Email-i nuk është i vlefshëm.';if(mb_strlen($phone)>40)$errors['organizer_phone']='Numri i telefonit është shumë i gjatë.';if(!in_array($mode,['hourly','half_day','full_day'],true)||!preg_match('/^(?:0|[1-9]\d?)(?:\.\d{1,2})?$/',$tax)||bccomp($tax,'30',2)>0)$errors['tax_percent']='Zgjidh tarifim dhe taksë të vlefshme (0–30%).';if(($actor===null&&$status!=='pending')||($actor!==null&&!in_array($status,['offered','pending'],true)))$errors['status']='Zgjidh status fillestar të vlefshëm.';if($status==='offered'&&($expires===null||$expires<=new DateTimeImmutable('now')))$errors['quote_expires_at']='Oferta duhet të ketë afat skadimi në të ardhmen.';if($layoutId!==''&&!$layout)$errors['layout_id']='Konfigurimi nuk i përket sallës së zgjedhur.';if($errors)throw new ValidationException($errors);
        $resourceQuantities=[];$raw=$in['resources']??[];if(is_array($raw))foreach($raw as $rid=>$quantity){$q=filter_var(is_scalar($quantity)?(string)$quantity:'',FILTER_VALIDATE_INT);if($q!==false&&$q>0)$resourceQuantities[(int)$rid]=$q;}
        $catering=null;$packageId=filter_var(Input::string($in,'package_id'),FILTER_VALIDATE_INT);if($packageId!==false&&$packageId>0){foreach($this->events->packages() as $p)if((int)$p['id']===$packageId&&(int)$p['active']===1)$catering=$p;if(!$catering)throw new ValidationException(['package_id'=>'Paketa catering nuk është aktive.']);if($attendees<(int)$catering['min_people'])throw new ValidationException(['attendees'=>'Numri i pjesëmarrësve është nën minimumin e paketës së ushqimit.']);$deadline=$start->modify('-'.(int)$catering['lead_hours'].' hours');if(new DateTimeImmutable('now')>$deadline)throw new ValidationException(['package_id'=>'Afati i porosisë së kësaj pakete ka kaluar.']);$catering['deadline']=$deadline->format('Y-m-d H:i:s');}
        $extraName=trim(Input::string($in,'extra_name'));$extraPrice=$this->money(Input::string($in,'extra_price'));$extraCost=$this->money(Input::string($in,'extra_cost'));$extraQty=Input::string($in,'extra_quantity')?:'1';$extra=null;if($extraName!==''){if(mb_strlen($extraName)>160||$extraPrice===null||$extraCost===null||filter_var($extraQty,FILTER_VALIDATE_INT)===false||(int)$extraQty<1||(int)$extraQty>500)throw new ValidationException(['extra_name'=>'Shërbimi shtesë nuk është i vlefshëm.']);$extra=['name'=>$extraName,'unit_price'=>$extraPrice,'unit_cost'=>$extraCost,'quantity'=>(int)$extraQty];}
        $spaceRow=null;foreach($this->events->spaces() as $s)if((int)$s['id']===$space)$spaceRow=$s;if(!$spaceRow)throw new ValidationException(['space_id'=>'Salla nuk u gjet.']);$setup=(int)$spaceRow['setup_minutes'];$cleanup=(int)$spaceRow['cleanup_minutes'];
        return $this->events->createBooking(['booking_language'=>Locale::current(),'code'=>'EVT-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(3))),'space_id'=>$space,'reservation_id'=>null,'guest_id'=>null,'title'=>$title,'event_type'=>$eventType,'organization'=>trim(Input::string($in,'organization'))?:null,'organizer_name'=>$organizer,'organizer_email'=>$email?:null,'organizer_phone'=>$phone?:null,'starts_at'=>$start->format('Y-m-d H:i:s'),'ends_at'=>$end->format('Y-m-d H:i:s'),'timezone'=>$this->timezone,'attendees'=>$attendees,'layout_id'=>$layout?(int)$layout['id']:null,'access_requirements'=>trim(Input::string($in,'access_requirements'))?:null,'dietary_notes'=>trim(Input::string($in,'dietary_notes'))?:null,'setup_minutes'=>$setup,'cleanup_minutes'=>$cleanup,'price_mode'=>$mode,'quote_expires_at'=>$expires?->format('Y-m-d H:i:s'),'status'=>$status,'tax_percent'=>$tax,'layout_snapshot'=>$layout['name']??trim(Input::string($in,'layout_snapshot'))],$resourceQuantities,$catering,$extra,$actor);
    }

    public function updateStatus(int $id, array $in, int $actor): bool
    {
        $status = Input::string($in, 'status');
        if (!in_array($status, ['offered', 'pending', 'confirmed', 'in_progress', 'completed', 'cancelled', 'rejected'], true)) {
            throw new ValidationException(['status' => 'Statusi nuk është i vlefshëm.']);
        }
        $reason = trim(Input::string($in, $status === 'rejected' ? 'reason' : 'cancellation_reason'));
        if ($status === 'rejected' && !preg_match('/\S/u', $reason)) {
            throw new ValidationException(['reason' => 'Shkruani arsyen e refuzimit.']);
        }
        if (mb_strlen($reason) > 500) {
            throw new ValidationException(['reason' => 'Arsyeja nuk mund të kalojë 500 karaktere.']);
        }
        $this->events->updateStatus($id, $status, $reason === '' ? null : $reason, $actor);
        if (!in_array($status, ['confirmed', 'rejected', 'cancelled'], true)) return true;
        return HallNotification::send($this->events, $this->mailer, $id, $status);
    }

    public function payment(int $id,array $in,int $actor): void
    {$amount=str_replace(',','.',trim(Input::string($in,'amount')));$method=Input::string($in,'method');$reference=trim(Input::string($in,'reference'));if(!Money::isValid($amount)||!in_array($method,['cash','card','bank_transfer'],true)||mb_strlen($reference)>100)throw new ValidationException(['payment'=>'Shuma, metoda ose referenca e pagesës nuk janë të vlefshme.']);$this->events->payment($id,Money::normalize($amount),$method,$reference?:null,$actor);}
    public function addTask(int $id,array $in,int $actor): void
    {$title=trim(Input::string($in,'title'));$details=trim(Input::string($in,'details'));$assignee=Input::string($in,'assigned_to');$uid=$assignee===''?null:filter_var($assignee,FILTER_VALIDATE_INT);$due=$this->dateTimeOptional(Input::string($in,'due_at'));if($title===''||mb_strlen($title)>160||mb_strlen($details)>1500||($assignee!==''&&($uid===false||$uid<1))||($assignee!==''&&$due===null&&Input::string($in,'due_at')!==''))throw new ValidationException(['task'=>'Kontrollo detyrën, përgjegjësin dhe afatin.']);$this->events->addTask($id,$title,$details?:null,$uid===false?null:$uid,$due?->format('Y-m-d H:i:s'),$actor);}
    public function assignStaff(int $id,array $in,int $actor): void
    {$uid=filter_var(Input::string($in,'user_id'),FILTER_VALIDATE_INT);$type=Input::string($in,'assignment_type');$start=$this->dateTime(Input::string($in,'starts_at'));$end=$this->dateTime(Input::string($in,'ends_at'));if($uid===false||$uid<1||!in_array($type,['setup','service','kitchen','cleaning','technical','security','other'],true)||$start===null||$end===null||$start>=$end)throw new ValidationException(['staff'=>'Punonjësi, lloji dhe intervali i caktimit nuk janë të vlefshëm.']);$this->events->assignStaff($id,$uid,$type,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),trim(Input::string($in,'notes'))?:null,$actor);}
    public function vendorOrder(int $id,array $in,int $actor): void
    {$vendor=filter_var(Input::string($in,'vendor_id'),FILTER_VALIDATE_INT);$desc=trim(Input::string($in,'description'));$due=$this->dateTimeOptional(Input::string($in,'due_at'));$cost=$this->money(Input::string($in,'cost'));$user=Input::string($in,'responsible_user_id');$uid=$user===''?null:filter_var($user,FILTER_VALIDATE_INT);if($vendor===false||$vendor<1||$desc===''||mb_strlen($desc)>1000||$cost===null||($user!==''&&($uid===false||$uid<1)))throw new ValidationException(['order'=>'Porosia ose kostoja e furnitorit nuk janë të vlefshme.']);$this->events->addOrder($id,$vendor,$desc,$due?->format('Y-m-d H:i:s'),$cost,$uid===false?null:$uid,$actor);}
    public function cost(int $id,array $in,int $actor,bool $admin): void
    {$category=Input::string($in,'category');$desc=trim(Input::string($in,'description'));$amount=$this->money(Input::string($in,'amount'));$vendor=Input::string($in,'vendor_id');$vid=$vendor===''?null:filter_var($vendor,FILTER_VALIDATE_INT);$billable=Input::string($in,'billable')==='1';if(!in_array($category,['food','staff','equipment','vendor','damage','other'],true)||$desc===''||mb_strlen($desc)>500||$amount===null||($vendor!==''&&($vid===false||$vid<1))||($billable&&!$admin))throw new ValidationException(['cost'=>'Kostoja nuk është e vlefshme ose dëmi nuk është miratuar nga administratori.']);$this->events->addCost($id,$category,$desc,$amount,$vid===false?null:$vid,$billable,$actor);}
    public function postEvent(int $id,array $in,int $actor): void
    {$condition=trim(Input::string($in,'condition'));$damage=trim(Input::string($in,'damage_notes'));$lost=trim(Input::string($in,'lost_items'));if($condition===''||mb_strlen($condition)>2000||mb_strlen($damage)>2000||mb_strlen($lost)>1500)throw new ValidationException(['post_event'=>'Shënimet e kontrollit pas eventit janë të pavlefshme.']);$this->events->postEvent($id,$condition,$damage,$lost,$actor);$this->eventSpaceOperations?->markNeedsCleaningAfterPostEvent($id,$actor);}
    public function block(array $in,int $actor): void
    {$space=filter_var(Input::string($in,'space_id'),FILTER_VALIDATE_INT);$start=$this->dateTime(Input::string($in,'starts_at'));$end=$this->dateTime(Input::string($in,'ends_at'));$reason=trim(Input::string($in,'reason'));if($space===false||$space<1||$start===null||$end===null||$start>=$end||$reason===''||mb_strlen($reason)>500)throw new ValidationException(['block'=>'Bllokimi duhet të ketë sallë, periudhë dhe arsye të vlefshme.']);$this->events->blockSpace($space,$start->format('Y-m-d H:i:s'),$end->format('Y-m-d H:i:s'),$reason,$actor);}
    public function taskStatus(int $task,string $status,int $actor): void {if(!in_array($status,['open','in_progress','done','cancelled'],true))throw new ValidationException(['status'=>'Statusi i detyrës nuk është i vlefshëm.']);$this->events->taskStatus($task,$status,$actor);}

    private function money(string $value): ?string {$value=str_replace(',','.',$value);return Money::isValid($value)&&bccomp($value,'0',2)>=0?Money::normalize($value):null;}
    private function dateTime(string $value): ?DateTimeImmutable {$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value,new DateTimeZone($this->timezone));return $d!==false&&$d->format('Y-m-d\TH:i')===$value?$d:null;}
    private function dateTimeOptional(string $value): ?DateTimeImmutable {return $value===''?null:$this->dateTime($value);}
}


