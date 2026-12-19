<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\SimplePdf;
use HotelHub\Core\Input;
use HotelHub\Core\Locale;
use HotelHub\Core\Money;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Repositories\EventOfferRepository;
use DateTimeImmutable;

final readonly class EventOfferService
{
    public function __construct(private EventOfferRepository $offers,private EventManagementRepository $events,private PrivateEventDocumentStorage $storage,private EmailSender $mailer,private string $appUrl='',private string $hotelName='Hotel Erdi',private string $hotelAddress='Hotel Erdi'){}

    public function create(int $bookingId,array $in,int $actor): int
    {$b=$this->events->booking($bookingId);if(!$b||!in_array($b['status'],['inquiry','offered','pending'],true))throw new AppException('Ky event nuk mund të ketë ofertë të re.',409);$templateId=trim((string)($in['template_id']??''));$template=$templateId!==''?filter_var($templateId,FILTER_VALIDATE_INT):null;$templates=$this->offers->templates();$chosen=null;if($template!==null&&$template!==false)foreach($templates as $t)if((int)$t['id']===(int)$template&&(int)$t['active']===1)$chosen=$t;if($templateId!==''&&!$chosen)throw new ValidationException(['template_id'=>'Modeli i ofertës nuk është aktiv.']);$expires=$this->date(Input::string($in,'expires_at'));if(!$expires||$expires<=new DateTimeImmutable('now'))throw new ValidationException(['expires_at'=>'Vendos afat skadimi në të ardhmen.']);$terms=trim(Input::string($in,'terms'))?:($chosen['terms']??'');$payment=trim(Input::string($in,'payment_terms'))?:($chosen['payment_terms']??'');$cancel=trim(Input::string($in,'cancellation_terms'))?:($chosen['cancellation_terms']??'');if($terms===''||mb_strlen($terms)>6000||mb_strlen($payment)>3000||mb_strlen($cancel)>3000)throw new ValidationException(['terms'=>'Plotëso kushtet dhe kufijtë e tekstit të ofertës.']);$snapshot=['hotel'=>$this->hotelName,'booking_id'=>$bookingId,'code'=>$b['code'],'title'=>$b['title'],'event_type'=>$b['event_type'],'organization'=>$b['organization'],'organizer_name'=>$b['organizer_name'],'organizer_email'=>$b['organizer_email'],'organizer_phone'=>$b['organizer_phone'],'space'=>$b['space_name'],'starts_at'=>$b['starts_at'],'ends_at'=>$b['ends_at'],'attendees'=>$b['attendees'],'layout'=>$b['layout_snapshot'],'items'=>$b['items'],'resources'=>$b['resources'],'catering'=>$b['catering'],'subtotal'=>$b['subtotal'],'tax_percent'=>$b['tax_percent'],'tax_amount'=>$b['tax_amount'],'total_amount'=>$b['total_amount'],'currency'=>'EUR'];$quoteAmount=str_replace(',','.',trim(Input::string($in,'quote_amount')));if($quoteAmount!==''){if(!Money::isValid($quoteAmount)||Money::compare($quoteAmount,'0')<=0)throw new ValidationException(['quote_amount'=>'Shkruaj çmim pozitiv dhe të vlefshëm pas konsultimit.']);$snapshot['subtotal']=Money::normalize($quoteAmount);$snapshot['tax_percent']='0.00';$snapshot['tax_amount']='0.00';$snapshot['total_amount']=$snapshot['subtotal'];}elseif(Money::compare((string)$snapshot['total_amount'],'0')<=0)throw new ValidationException(['quote_amount'=>'Përcakto çmimin me agjentin para se ta dërgosh ofertën.']);$id=$this->offers->create($bookingId,$chosen?(int)$chosen['id']:null,$snapshot,['terms'=>$terms,'payment'=>$payment?:null,'cancellation'=>$cancel?:null],$expires->format('Y-m-d H:i:s'),$actor);$stored=$this->storage->saveBytes(SimplePdf::generate($this->lines($snapshot+['terms'=>$terms,'payment_terms'=>$payment,'cancellation_terms'=>$cancel],'OFERT? EVENTI')));$this->offers->addFile(['booking'=>$bookingId,'offer'=>$id,'contract'=>null,'type'=>'offer_pdf','original'=>'oferta-'.$id.'.pdf','stored'=>$stored,'mime'=>'application/pdf','size'=>filesize(dirname(__DIR__,2).'/storage/private/event-documents/'.$stored.'.pdf')],$actor);return $id;}

    public function send(int $id,int $actor): void
    {$this->offers->expireDue();$o=$this->offers->offer($id);if(!$o||$o['status']!=='draft')throw new AppException('Vetëm draftet e ofertës mund të dërgohen.',409);$email=trim((string)$o['organizer_email']);if(filter_var($email,FILTER_VALIDATE_EMAIL)===false)throw new ValidationException(['email'=>'Eventi nuk ka email të vlefshëm të organizatorit.']);if(!$this->offers->claimEmail($id,$email))throw new AppException('Email-i është dërguar ose po dërgohet tashmë.',409);$url=rtrim($this->appUrl,'/').'/events/offers/'.$id;$snapshot=json_decode((string)($o['snapshot']??''),true);$totalAmount=is_array($snapshot)&&is_scalar($snapshot['total_amount']??null)?(string)$snapshot['total_amount']:'0.00';$english=($o['booking_language']??'sq')==='en';$subject=($english?'Event offer ':'Oferta e eventit ').$o['document_number'];$body=$english?"Hello {$o['organizer_name']},

Your offer {$o['document_number']} for {$o['title']} is ready.
Expires: {$o['expires_at']}
Total: {$totalAmount} EUR
Review and respond here: {$url}

{$this->hotelName}":"Pershendetje {$o['organizer_name']},

Oferta {$o['document_number']} per eventin {$o['title']} eshte gati.
Skadon: {$o['expires_at']}
Totali: {$totalAmount} EUR
Shikoni dhe pergjigjuni ketu: {$url}

{$this->hotelName}";try{$this->mailer->send($email,$subject,$body);$this->offers->emailResult($id,true);$this->offers->markSent($id,$actor);}catch(\Throwable $e){$this->offers->emailResult($id,false,$e->getMessage());throw new AppException('Email-i nuk u dërgua; oferta mbeti draft dhe mund të provohet sërish.',502,$e);}}

    public function viewForUser(int $id,array $user): array
    {$this->offers->expireDue();$o=$this->offers->offer($id);if(!$o||!in_array($o['status'],['sent','accepted','rejected','expired'],true))throw new AppException('Oferta nuk është në dispozicion.',404);if(!in_array($user['role'],['admin','receptionist'],true)&&strcasecmp((string)$user['email'],(string)$o['organizer_email'])!==0)throw new AppException('Nuk keni qasje në këtë ofertë.',403);$o['snapshot']=json_decode($o['snapshot'],true,512,JSON_THROW_ON_ERROR);return $o;}
    public function respond(int $id,string $decision,array $user): void
    {if(!in_array($decision,['accepted','rejected'],true))throw new ValidationException(['decision'=>'Zgjedh prano ose refuzo.']);$o=$this->viewForUser($id,$user);$this->offers->respond($id,$decision,(int)$user['id'],(string)$user['name']);
        if ($decision === 'accepted') {
            HallNotification::send($this->events, $this->mailer, (int) $o['booking_id'], 'confirmed');
        }
    }

    public function createContract(int $offerId,array $in,int $actor): int
    {$o=$this->offers->offer($offerId);if(!$o||$o['status']!=='accepted')throw new AppException('Kontrata krijohet vetëm pas pranimit të ofertës.',409);$snapshot=json_decode($o['snapshot'],true,512,JSON_THROW_ON_ERROR);$snapshot['contract_number']='CTR-'.date('ymd').'-'.strtoupper(bin2hex(random_bytes(4)));$snapshot['offer_number']=$o['document_number'];$snapshot['contract_terms']=trim(Input::string($in,'contract_terms'))?:$o['terms'];$snapshot['payment_terms']=trim(Input::string($in,'payment_terms'))?:$o['payment_terms'];$snapshot['cancellation_terms']=trim(Input::string($in,'cancellation_terms'))?:$o['cancellation_terms'];$snapshot['created_at']=date('Y-m-d H:i:s');if(mb_strlen($snapshot['contract_terms'])>6000||mb_strlen((string)$snapshot['payment_terms'])>3000||mb_strlen((string)$snapshot['cancellation_terms'])>3000)throw new ValidationException(['contract_terms'=>'Kushtet e kontratës janë tepër të gjata.']);$stored=$this->storage->saveBytes(SimplePdf::generate($this->lines($snapshot,'KONTRATË EVENTI')));$id=$this->offers->contract($offerId,$snapshot,$stored.'.pdf',$actor);$this->offers->addFile(['booking'=>$o['booking_id'],'offer'=>$offerId,'contract'=>$id,'type'=>'contract_pdf','original'=>$snapshot['contract_number'].'.pdf','stored'=>$stored,'mime'=>'application/pdf','size'=>filesize(dirname(__DIR__,2).'/storage/private/event-documents/'.$stored.'.pdf')],$actor);return $id;}

    public function pdf(int $offerId,string $kind='offer'): never
    {$o=$this->offers->offer($offerId);if(!$o)throw new AppException('Dokumenti nuk u gjet.',404);if($kind==='contract'){$contracts=$this->offers->contracts($offerId);$c=$contracts[0]??null;if(!$c||!$c['pdf_path'])throw new AppException('Kontrata nuk është krijuar.',404);$path=basename($c['pdf_path']);$stored=substr($path,0,64);$bytes=$this->storage->read($stored,'pdf');if($bytes===null)throw new AppException('Skedari nuk u gjet.',404);header('Content-Type: application/pdf');header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9_.-]/','-',$c['document_number']).'.pdf"');echo $bytes;exit;}if(!in_array($o['status'],['draft','sent','accepted','rejected','expired'],true))throw new AppException('Oferta nuk është e vlefshme.',404);$snapshot=json_decode($o['snapshot'],true,512,JSON_THROW_ON_ERROR);$snapshot['terms']=$o['terms'];$snapshot['payment_terms']=$o['payment_terms'];$snapshot['cancellation_terms']=$o['cancellation_terms'];SimplePdf::download($o['document_number'].'.pdf',$this->lines($snapshot,'OFERTË EVENTI'));
    }

    public function confirmationPdf(int $bookingId): never
    {$b=$this->events->booking($bookingId);if(!$b)throw new AppException('Eventi nuk u gjet.',404);$snapshot=['contract_number'=>'CONF-'.$b['code'],'code'=>$b['code'],'organizer_name'=>$b['organizer_name'],'organization'=>$b['organization'],'title'=>$b['title'],'space'=>$b['space_name'],'starts_at'=>$b['starts_at'],'ends_at'=>$b['ends_at'],'attendees'=>$b['attendees'],'subtotal'=>$b['subtotal'],'tax_percent'=>$b['tax_percent'],'tax_amount'=>$b['tax_amount'],'total_amount'=>$b['total_amount'],'items'=>$b['items'],'resources'=>$b['resources'],'catering'=>$b['catering']];SimplePdf::download('konfirmimi-'.$b['code'].'.pdf',$this->lines($snapshot,Locale::current()==='en'?'EVENT CONFIRMATION':'KONFIRMIM EVENTI'));}
    public function downloadContractVersion(int $versionId): never
    {$c=$this->offers->contractVersion($versionId);if(!$c||$c['offer_status']!=='accepted')throw new AppException('Versioni i kontrat?s nuk u gjet.',404);$stored=substr(basename((string)$c['pdf_path']),0,64);$bytes=$this->storage->read($stored,'pdf');if($bytes===null)throw new AppException('Skedari i kontrat?s mungon.',404);header('Content-Type: application/pdf');header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9_.-]/','-',$c['document_number']).'.pdf"');header('Content-Length: '.strlen($bytes));echo $bytes;exit;}
    public function upload(int $booking,array $file,int $actor): void
    {$data=$this->storage->upload($file);$this->offers->addFile(['booking'=>$booking,'offer'=>null,'contract'=>null,'type'=>'attachment','original'=>$data['original'],'stored'=>$data['stored'],'mime'=>$data['mime'],'size'=>$data['size']],$actor);}
    public function downloadFile(int $id): never
    {$f=$this->offers->file($id);if(!$f)throw new AppException('Dokumenti nuk u gjet.',404);$ext=match($f['mime_type']){'application/pdf'=>'pdf','image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp',default=>throw new AppException('Formati i dokumentit nuk lejohet.',404)};$bytes=$this->storage->read($f['stored_name'],$ext);if($bytes===null)throw new AppException('Dokumenti nuk u gjet.',404);header('Content-Type: '.$f['mime_type']);header('X-Content-Type-Options: nosniff');header('Content-Disposition: attachment; filename="'.preg_replace('/[^A-Za-z0-9_.-]/','-',$f['original_name']).'"');header('Content-Length: '.strlen($bytes));echo $bytes;exit;}
    public function createInstallment(int $booking,array $in,int $actor): void
    {$label=trim(Input::string($in,'label'));$amount=str_replace(',','.',Input::string($in,'amount'));$due=Input::string($in,'due_date');$date=DateTimeImmutable::createFromFormat('!Y-m-d',$due);$event=$this->events->booking($booking);if(!$event||$label===''||mb_strlen($label)>120||!\HotelHub\Core\Money::isValid($amount)||bccomp($amount,'0',2)<=0||!$date||$date->format('Y-m-d')!==$due||$due<date('Y-m-d'))throw new ValidationException(['installment'=>'Plotëso eventin, emrin, shumën pozitive dhe datën e ardhshme të këstit.']);$scheduled=$this->offers->installments($booking);$sum='0.00';foreach($scheduled as $item)if($item['status']!=='cancelled')$sum=bcadd($sum,(string)$item['amount'],2);if(bccomp(bcadd($sum,$amount,2),(string)$event['total_amount'],2)>0)throw new ValidationException(['amount'=>'Këstet nuk mund të kalojnë totalin e rezervimit.']);$this->offers->addInstallment($booking,$label,\HotelHub\Core\Money::normalize($amount),$due,$actor);}
    public function accessibleBooking(int $booking): bool {return $this->events->booking($booking)!==null;}
    private function lines(array $s,string $title): array
    {
        $en=Locale::current()==='en';
        $label=fn(string $sq,string $english): string=>$en?$english:$sq;
        $lines=[$this->hotelName,$this->hotelAddress,$title,
            $label('Dokumenti','Document').': '.($s['contract_number']??$s['offer_number']??$s['code']??''),
            $label('Klienti','Client').': '.($s['organizer_name']??''),
            $label('Organizata','Organization').': '.($s['organization']??'-'),
            $label('Eventi','Event').': '.($s['title']??''),$label('Salla','Hall').': '.($s['space']??''),
            $label('Data','Starts').': '.($s['starts_at']??''),$label('Deri','Ends').': '.($s['ends_at']??''),
            $label('Pjesemarresit','Attendees').': '.($s['attendees']??''),
            $label('Nentotali','Subtotal').': '.($s['subtotal']??'0').' EUR',
            $label('Taksa','Tax').' ('.($s['tax_percent']??0).' %): '.($s['tax_amount']??'0').' EUR',
            $label('Totali','Total').': '.($s['total_amount']??'0').' EUR',
            $label('Kushtet','Terms').': '.($s['contract_terms']??$s['terms']??''),
            $label('Pagesa','Payment').': '.($s['payment_terms']??''),
            $label('Anulimi','Cancellation').': '.($s['cancellation_terms']??'')];
        foreach(($s['items']??[]) as $item)$lines[]=$label('Sherbim','Service').': '.($item['name_snapshot']??'').' x '.($item['quantity']??1).' = '.($item['unit_price']??'').' EUR';
        foreach(($s['resources']??[]) as $resource)$lines[]=$label('Pajisje','Equipment').': '.($resource['name']??'').' x '.($resource['quantity']??1);
        foreach(($s['catering']??[]) as $catering)$lines[]='Catering: '.($catering['name_snapshot']??'').' - '.($catering['people']??0).' '.$label('persona','people');
        return $lines;
    }
    private function date(string $value): ?DateTimeImmutable {$d=DateTimeImmutable::createFromFormat('!Y-m-d\TH:i',$value);return $d!==false&&$d->format('Y-m-d\TH:i')===$value?$d:null;}
}
