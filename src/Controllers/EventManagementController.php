<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use DateTimeImmutable;
use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use HotelHub\Repositories\EventOfferRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Services\EventManagementService;
use HotelHub\Services\EventOfferService;
use Throwable;

final readonly class EventManagementController
{
    public function __construct(private EventManagementService $service,private EventManagementRepository $events,private UserRepository $users,private EventOfferService $offerService,private EventOfferRepository $offerDocs,private ?EventSpaceOperationsRepository $spaceOperations=null){}

    public function index(): void
    {
        $user=Auth::requireLogin();$manage=Auth::can('events.manage');$financial=Auth::can('events.financial');if(!$manage&&!$financial)throw new AppException('Nuk keni leje për eventet.',403);
        $this->offerDocs->expireDue();$period=$this->period($_GET);$filters=['from'=>$period['from'],'to'=>$period['to'],'status'=>Input::string($_GET,'status')];if(!in_array($filters['status'],['inquiry','offered','pending','confirmed','in_progress','completed','cancelled'],true))$filters['status']='';
        $bookings=$this->events->bookings($filters);
        if($filters['status']===''){
            $requests=$this->events->bookings(['status'=>'inquiry']);
            $requests=array_merge($requests,$this->events->bookings(['status'=>'pending']));
            $byId=[];foreach(array_merge($bookings,$requests) as $booking)$byId[(int)$booking['id']]=$booking;
            $bookings=array_values($byId);
            usort($bookings,static function(array $a,array $b):int {
                $rank=static fn(array $row):int=>in_array($row['status'],['inquiry','pending'],true)?0:1;
                return ($rank($a)<=>$rank($b)) ?: strcmp($a['starts_at'],$b['starts_at']) ?: ((int)$a['id']<=>(int)$b['id']);
            });
        }
        $pendingEventRequests=count(array_filter($bookings,static fn(array $booking):bool=>in_array($booking['status'],['inquiry','pending'],true)));
        $selectedId=filter_var(Input::string($_GET,'id'),FILTER_VALIDATE_INT);$selected=$selectedId?$this->events->booking((int)$selectedId):null;
        $spaces=$this->events->spaces();$layouts=[];foreach($spaces as $space)$layouts[$space['id']]=$this->events->layouts((int)$space['id']);$offerContracts=[];$offerEmails=[];if($selected)foreach($this->offerDocs->offers((int)$selected['id']) as $item){$offerContracts[$item['id']]=$this->offerDocs->contracts((int)$item['id']);$offerEmails[$item['id']]=$this->offerDocs->emailLog((int)$item['id']);}
        Response::html(View::render('events/index',['title'=>'Rezervimet e sallave dhe eventeve','user'=>$user,'canManage'=>$manage,'canFinancial'=>$financial,'canPayment'=>Auth::can('events.payments'),'spaces'=>$spaces,'resources'=>$this->events->resources(),'packages'=>$this->events->packages(),'vendors'=>$this->events->vendors(),'bookings'=>$bookings,'pendingEventRequests'=>$pendingEventRequests,'selected'=>$selected,'layouts'=>$layouts,'staff'=>$manage?$this->users->listOperationalStaff():[],'filters'=>$filters,'period'=>$period,'blocks'=>$this->events->blocks($period['from'],$period['to']),'offers'=>$selected?$this->offerDocs->offers((int)$selected['id']):[],'documents'=>$selected?$this->offerDocs->files((int)$selected['id']):[],'installments'=>$selected?$this->offerDocs->installments((int)$selected['id']):[],'offerTemplates'=>$manage?$this->offerDocs->templates():[],'offerContracts'=>$offerContracts,'offerEmails'=>$offerEmails,'isAdmin'=>$user['role']==='admin','urgentEventDefects'=>$this->spaceOperations?->urgentOpenDefectsBySpace()??[]]));
    }

    public function createOffer(string $booking): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->offerService->create((int)$booking,$_POST,(int)$u['id']),'Draft i ofertës u krijua me dokument PDF.');Response::redirect('/admin/events?id='.(int)$booking.'#offers');}
    public function sendOffer(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->offerService->send((int)$id,(int)$u['id']),'Oferta u dërgua me email.');$o=$this->offerDocs->offer((int)$id);Response::redirect('/admin/events?id='.(int)($o['booking_id']??0).'#offers');}
    public function respondToOffer(string $id): void {$u=Auth::requireLogin();Csrf::verifyRequest();$this->run(fn()=>$this->offerService->respond((int)$id,Input::string($_POST,'decision'),$u),'Përgjigjja për ofertën u regjistrua.');Response::redirect('/events/offers/'.(int)$id);}
    public function viewOffer(string $id): void {$u=Auth::requireLogin();$offer=$this->offerService->viewForUser((int)$id,$u);Response::html(View::render('events/respond',['title'=>'Oferta '.$offer['document_number'],'offer'=>$offer,'user'=>$u]));}
    public function offerPdf(string $id): never {$u=Auth::requireLogin();if(!Auth::can('events.manage')&&!Auth::can('events.financial'))$this->offerService->viewForUser((int)$id,$u);$this->offerService->pdf((int)$id);}
    public function contractVersionPdf(string $id): never {$u=Auth::requireLogin();if(!Auth::can('events.manage')&&!Auth::can('events.financial'))throw new AppException('Nuk keni leje p?r kontratat.',403);$this->offerService->downloadContractVersion((int)$id);}
    public function contractPdf(string $id): never {$u=Auth::requireLogin();if(!Auth::can('events.manage')&&!Auth::can('events.financial'))throw new AppException('Nuk keni leje për dokumentet financiare.',403);$this->offerService->pdf((int)$id,'contract');}
    public function createContract(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->offerService->createContract((int)$id,$_POST,(int)$u['id']),'Versioni i kontratës u krijua.');$o=$this->offerDocs->offer((int)$id);Response::redirect('/admin/events?id='.(int)($o['booking_id']??0).'#offers');}
    public function uploadEventDocument(string $booking): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->offerService->upload((int)$booking,$_FILES['document']??[] ,(int)$u['id']),'Dokumenti u ngarkua privatisht.');Response::redirect('/admin/events?id='.(int)$booking.'#documents');}
    public function downloadEventDocument(string $id): never {$u=Auth::requireLogin();if(!Auth::can('events.manage')&&!Auth::can('events.financial'))throw new AppException('Nuk keni leje për dokumentet e eventit.',403);$this->offerService->downloadFile((int)$id);}
    public function updateOfferTemplate(string $id): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(function()use($u,$id):void{if(!$this->offerDocs->template((int)$id))throw new AppException('Offer template not found.',404);$name=trim(Input::string($_POST,'name'));$type=trim(Input::string($_POST,'event_type'));$terms=trim(Input::string($_POST,'terms'));if($name===''||$type===''||$terms===''||mb_strlen($name)>120||mb_strlen($type)>80||mb_strlen($terms)>6000)throw new ValidationException(['template'=>'Plotëso të dhënat e modelit të ofertës.']);$this->offerDocs->saveTemplate(['name'=>$name,'type'=>$type,'terms'=>$terms,'payment'=>trim(Input::string($_POST,'payment_terms'))?:null,'cancellation'=>trim(Input::string($_POST,'cancellation_terms'))?:null],(int)$id,(int)$u['id']);},'Modeli i ofertës u përditësua.');Response::redirect('/admin/events#offers');}
    public function createInstallment(string $booking): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->offerService->createInstallment((int)$booking,$_POST,(int)$u['id']),'Kësti u regjistrua.');Response::redirect('/admin/events?id='.(int)$booking.'#installments');}
    public function saveOfferTemplate(): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(function()use($u):void{$name=trim(Input::string($_POST,'name'));$type=trim(Input::string($_POST,'event_type'));$terms=trim(Input::string($_POST,'terms'));if($name===''||$type===''||$terms===''||mb_strlen($name)>120||mb_strlen($type)>80||mb_strlen($terms)>6000)throw new ValidationException(['template'=>'Plotëso të dhënat e modelit të ofertës.']);$this->offerDocs->saveTemplate(['name'=>$name,'type'=>$type,'terms'=>$terms,'payment'=>trim(Input::string($_POST,'payment_terms'))?:null,'cancellation'=>trim(Input::string($_POST,'cancellation_terms'))?:null],null,(int)$u['id']);},'Modeli i ofertës u ruajt.');Response::redirect('/admin/events#offers');}

    public function createSpace(): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(fn()=>$this->service->saveSpace($_POST,$_FILES['image']??null,null,(int)$u['id']),'Salla u krijua.');Response::redirect('/admin/events#spaces');}
    public function updateSpace(string $id): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(fn()=>$this->service->saveSpace($_POST,$_FILES['image']??null,(int)$id,(int)$u['id']),'Salla u përditësua.');Response::redirect('/admin/events#spaces');}
    public function createResource(): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(fn()=>$this->service->createResource($_POST,(int)$u['id']),'Pajisja u regjistrua.');Response::redirect('/admin/events#resources');}
    public function createPackage(): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(fn()=>$this->service->createPackage($_POST,(int)$u['id']),'Paketa catering u krijua.');Response::redirect('/admin/events#catering');}
    public function createVendor(): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(fn()=>$this->service->createVendor($_POST,(int)$u['id']),'Furnitori u regjistrua.');Response::redirect('/admin/events#vendors');}
    public function createBooking(): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$id=null;try{$id=$this->service->createBooking($_POST,(int)$u['id']);Flash::add('success','Oferta/rezervimi u krijua.');}catch(ValidationException $e){$this->error($e);}catch(AppException $e){Flash::add('error',$e->getMessage());}catch(Throwable){Flash::add('error','Eventi nuk mund të ruhej. Kontrolloni disponueshmërinë dhe provoni përsëri.');}Response::redirect('/admin/events'.($id?'?id='.$id:''));}
    public function updateStatus(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(function () use ($id, $u) {
        if (!$this->service->updateStatus((int) $id, $_POST, (int) $u['id'])) {
            Flash::add('error', 'Vendimi u ruajt, por emaili nuk u dërgua. Kontrolloni adresën dhe konfigurimin SMTP.');
        }
    }, 'Statusi i eventit u ndryshua.');Response::redirect('/admin/events?id='.(int)$id.'#event-detail');}
    public function payment(string $id): void {$u=Auth::requirePermission('events.payments');Csrf::verifyRequest();$this->run(fn()=>$this->service->payment((int)$id,$_POST,(int)$u['id']),'Pagesa u regjistrua.');Response::redirect('/admin/events?id='.(int)$id.'#payments');}
    public function addTask(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->service->addTask((int)$id,$_POST,(int)$u['id']),'Detyra u caktua.');Response::redirect('/admin/events?id='.(int)$id.'#tasks');}
    public function taskStatus(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->service->taskStatus((int)$id,Input::string($_POST,'status'),(int)$u['id']),'Statusi i detyrës u përditësua.');Response::redirect('/admin/events#tasks');}
    public function assignStaff(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->service->assignStaff((int)$id,$_POST,(int)$u['id']),'Punonjësi u caktua.');Response::redirect('/admin/events?id='.(int)$id.'#staff');}
    public function vendorOrder(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->service->vendorOrder((int)$id,$_POST,(int)$u['id']),'Porosia e furnitorit u regjistrua.');Response::redirect('/admin/events?id='.(int)$id.'#event-orders');}
    public function orderStatus(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$status=Input::string($_POST,'status');if(!in_array($status,['requested','confirmed','ordered','delivered','cancelled'],true))Flash::add('error','Statusi i porosisë nuk është i vlefshëm.');else $this->run(fn()=>$this->events->orderStatus((int)$id,$status,(int)$u['id']),'Statusi i porosisë u përditësua.');
        $bookingId = (int) Input::string($_POST, 'booking_id');
        Response::redirect($bookingId > 0 ? '/admin/events?id=' . $bookingId . '#event-orders' : '/admin/events#vendors');
    }
    public function cost(string $id): void {$u=Auth::requirePermission('events.financial');Csrf::verifyRequest();$this->run(fn()=>$this->service->cost((int)$id,$_POST,(int)$u['id'],$u['role']==='admin'),'Kostoja u regjistrua.');Response::redirect('/admin/events?id='.(int)$id.'#costs');}
    public function postEvent(string $id): void {$u=Auth::requirePermission('events.manage');Csrf::verifyRequest();$this->run(fn()=>$this->service->postEvent((int)$id,$_POST,(int)$u['id']),'Kontrolli pas eventit u ruajt.');Response::redirect('/admin/events?id='.(int)$id.'#post-event');}
    public function blockSpace(): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$this->run(fn()=>$this->service->block($_POST,(int)$u['id']),'Salla u bllokua për mirëmbajtje.');Response::redirect('/admin/events#calendar');}

    public function exportCsv(): void
    {
        Auth::requirePermission('events.financial');$period=$this->period($_GET);$from=is_string($_GET['from']??null)?DateTimeImmutable::createFromFormat('!Y-m-d',$_GET['from']):false;$to=is_string($_GET['to']??null)?DateTimeImmutable::createFromFormat('!Y-m-d',$_GET['to']):false;if($from&&$to&&$from<=$to&&$from->diff($to)->days<=366){$period['from']=$from->format('Y-m-d');$period['to']=$to->format('Y-m-d');}$report=$this->events->report($period['from'],$period['to']);header('Content-Type: text/csv; charset=UTF-8');header('Content-Disposition: attachment; filename="hotelhub-eventet-'.$period['from'].'-'.$period['to'].'.csv"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Salla','Evente','Ore te zena','Te ardhura te rezervuara','Te ardhura te pranuara','Valuta'],';');foreach($report['spaces'] as $row)fputcsv($out,[$row['space_name'],$row['event_count'],$row['used_hours'],$row['booked_revenue'],$row['paid_revenue'],'EUR'],';');fputcsv($out,['Kosto totale','',$report['cost_total'],'','','EUR'],';');fclose($out);exit;
    }

    public function confirmationPdf(string $id): never {$u=Auth::requireLogin();if(!Auth::can('events.manage')&&!Auth::can('events.financial'))throw new AppException('Nuk keni leje p?r konfirmimin.',403);Response::redirect('/admin/events/'.(int)$id.'/print');}
    public function printable(string $id): void
    {$u=Auth::requireLogin();if(!Auth::can('events.manage')&&!Auth::can('events.financial'))throw new AppException('Nuk keni leje për konfirmimin.',403);$booking=$this->events->booking((int)$id);if(!$booking)throw new AppException('Eventi nuk u gjet.',404);Response::html(View::render('events/print',['title'=>'Konfirmimi '.$booking['code'],'booking'=>$booking,'canFinancial'=>Auth::can('events.financial')],false));}

    private function run(callable $action,string $success): void {try{$action();Flash::add('success',$success);}catch(ValidationException $e){$this->error($e);}catch(AppException $e){Flash::add('error',$e->getMessage());}catch(Throwable){Flash::add('error','Veprimi nuk mund të ruhej. Kontrolloni të dhënat dhe provoni përsëri.');}}
    private function error(ValidationException $e): void {$errors=$e->errors();Flash::add('error',(string)reset($errors));}
    private function period(array $query): array
    {
        $today = (new DateTimeImmutable('today'))->format('Y-m-d');
        $requestedView = $query['view'] ?? 'week';
        $view = in_array($requestedView, ['day', 'week', 'month'], true) ? $requestedView : 'week';
        $raw = is_string($query['date'] ?? null) ? $query['date'] : $today;
        $date = DateTimeImmutable::createFromFormat('!Y-m-d', $raw);
        if (!$date || $date->format('Y-m-d') !== $raw) {
            $date = new DateTimeImmutable($today);
        }

        $from = match ($view) {
            'day' => $date->format('Y-m-d'),
            'month' => $date->modify('first day of this month')->format('Y-m-d'),
            default => $date->modify('monday this week')->format('Y-m-d'),
        };
        $to = match ($view) {
            'day' => $from,
            'month' => $date->modify('last day of this month')->format('Y-m-d'),
            default => (new DateTimeImmutable($from))->modify('+6 days')->format('Y-m-d'),
        };

        return ['view' => $view, 'date' => $date->format('Y-m-d'), 'from' => $from, 'to' => $to];
    }
}
