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
use HotelHub\Enums\ReservationStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\GuestFacilitiesRepository;
use HotelHub\Services\ReservationService;

final readonly class GuestFacilitiesController
{
    public function __construct(private GuestFacilitiesRepository $facilities, private ReservationService $reservations)
    {
    }

    public function requestParking(string $id): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservation = $this->activeReservation((int) $id, $user);
        $model = trim(Input::string($_POST, 'vehicle_model'));
        $plate = strtoupper(trim(Input::string($_POST, 'license_plate')));
        if (mb_strlen($model) > 80 || mb_strlen($plate) > 20) {
            Flash::add('error', 'Modeli ose targa janë shumë të gjata.');
            Response::redirect('/reservations/' . (int) $id);
        }
        $country=strtoupper(trim(Input::string($_POST,'plate_country')));$color=trim(Input::string($_POST,'vehicle_color'));
        if(($country!==''&&!preg_match('/^[A-Z]{2}$/',$country))||mb_strlen($color)>40){Flash::add('error','Shteti i targës ose ngjyra nuk është valide.');Response::redirect('/reservations/'.(int)$id);}
        try {
            $type=Input::string($_POST,'space_type')?:'standard';if(!in_array($type,['standard','family','electric','accessible','vip'],true))throw new AppException('Lloji i vendit nuk është valid.',422);
            $this->facilities->createParking((int)$id,$reservation['check_in'].' 14:00:00',$reservation['check_out'].' 11:00:00',$model?:null,$plate?:null,$country?:null,$color?:null,$type);
            Flash::add('success', 'Kërkesa për parking iu dërgua recepsionit.');
        } catch (\PDOException) {
            Flash::add('error', 'Kjo rezervim ka tashmë kërkesë për parking.');
        }
        Response::redirect('/reservations/' . (int) $id);
    }

    public function requestTransport(string $id): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservation = $this->activeReservation((int) $id, $user);
        $direction = Input::string($_POST, 'direction');
        $pickup = Input::string($_POST, 'pickup_at');
        $location = trim(Input::string($_POST, 'pickup_location'));
        $flight = trim(Input::string($_POST, 'flight_number'));
        $passengers = filter_var(Input::string($_POST, 'passengers'), FILTER_VALIDATE_INT);
        $notes = trim(Input::string($_POST, 'notes'));
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $pickup);
        if (!in_array($direction, ['airport_pickup','airport_dropoff','other'], true) || $date === false
            || $date < new DateTimeImmutable($reservation['check_in'] . ' 14:00:00')
            || $date > new DateTimeImmutable($reservation['check_out'] . ' 11:00:00')
            || $location === '' || mb_strlen($location) > 200 || mb_strlen($flight) > 30
            || $passengers === false || $passengers < 1 || $passengers > 9 || mb_strlen($notes) > 1000) {
            Flash::add('error', 'Kontrolloni kohën, lokacionin, fluturimin dhe numrin e udhëtarëve.');
            Response::redirect('/reservations/' . (int) $id);
        }
        $this->facilities->createTransport([
            'reservation_id' => (int) $id, 'direction' => $direction,
            'pickup_at' => $date->format('Y-m-d H:i:s'), 'pickup_location' => $location,
            'flight_number' => $flight ?: null, 'passengers' => $passengers,
            'notes' => $notes ?: null,
        ]);
        Flash::add('success', 'Kërkesa për transport iu dërgua recepsionit.');
        Response::redirect('/reservations/' . (int) $id);
    }

    public function index(): void
    {
        Auth::requireRole('admin', 'receptionist');
        $data=$this->facilities->dashboard();$search=trim(Input::string($_GET,'q'));$page=max(1,(int)Input::string($_GET,'page'));$data['requests']=$this->facilities->parkingRequests(null,$search,$page);Response::html(View::render('operations/facilities', ['title'=>'Parking dhe transport','spaces'=>$this->facilities->spaces(),'parking'=>$data['requests'],'transport'=>$this->facilities->transportRequests(),'parkingData'=>$data,'parkingSearch'=>$search,'parkingPage'=>$page,'parkingPages'=>max(1,(int)ceil($this->facilities->parkingRequestCount($search)/50))]));
    }

    public function createSpace(): void
    {
        $user=Auth::requireRole('admin');
        Csrf::verifyRequest();
        $data=['id'=>(int)Input::string($_POST,'id'),'code'=>strtoupper(trim(Input::string($_POST,'code'))),'zone'=>trim(Input::string($_POST,'zone'))?:'Main','floor'=>trim(Input::string($_POST,'floor')),'sector'=>trim(Input::string($_POST,'sector')),'type'=>Input::string($_POST,'type')?:'standard','status'=>Input::string($_POST,'space_status')?:'free','reserved'=>Input::string($_POST,'reserved_for')?:'guest','capacity'=>(int)Input::string($_POST,'capacity')?:1,'length'=>Input::string($_POST,'max_length_cm'),'width'=>Input::string($_POST,'max_width_cm'),'height'=>Input::string($_POST,'max_height_cm'),'reason'=>trim(Input::string($_POST,'maintenance_reason')),'until'=>Input::string($_POST,'maintenance_until')?str_replace('T',' ',Input::string($_POST,'maintenance_until')).':00':'','connector'=>trim(Input::string($_POST,'charger_connector')),'power'=>Input::string($_POST,'charger_power_kw'),'charger'=>Input::string($_POST,'charger_status')?:'not_applicable','active'=>1,'notes'=>trim(Input::string($_POST,'notes'))];
        if (!preg_match('/^[A-Z0-9-]{1,20}$/',$data['code'])||mb_strlen($data['zone'])>80||mb_strlen($data['floor'])>40||mb_strlen($data['sector'])>40||!in_array($data['type'],['standard','family','electric','accessible','vip'],true)||!in_array($data['status'],['free','reserved','occupied','out_of_service'],true)||!in_array($data['reserved'],['guest','staff','special'],true)||$data['capacity']<1||$data['capacity']>20||mb_strlen($data['notes'])>250||mb_strlen($data['reason'])>500) {
            Flash::add('error', 'Kodi i parkingut nuk është i vlefshëm.');
        } else {
            try { $this->facilities->createOrUpdateSpace($data,(int)$user['id']); Flash::add('success', 'Vendi i parkingut u ruajt.'); }
            catch (\PDOException) { Flash::add('error', 'Ky kod parkingu ekziston tashmë.'); }
        }
        Response::redirect('/operations/facilities');
    }

    public function movement(string $id): void {$u=Auth::requirePermission('parking.operations');Csrf::verifyRequest();$action=Input::string($_POST,'action');$this->facilities->registerMovement((int)$id,$action,(int)$u['id']);Flash::add('success',$action==='entry'?'Hyrja u regjistrua.':'Dalja u regjistrua.');Response::redirect('/operations/facilities');}
    public function updateSpaceStatus(): void {$u=Auth::requirePermission('parking.manage');Csrf::verifyRequest();$id=(int)Input::string($_POST,'space_id');$status=Input::string($_POST,'space_status');$reason=trim(Input::string($_POST,'maintenance_reason'));$until=Input::string($_POST,'maintenance_until');if($id<1||!in_array($status,['free','reserved','out_of_service'],true)||mb_strlen($reason)>500)throw new AppException('Statusi i vendit nuk është valid.',422);$this->facilities->updateSpaceStatus($id,$status,$reason?:null,$until===''?null:str_replace('T',' ',$until).':00',(int)$u['id']);Flash::add('success','Statusi i vendit u ruajt.');Response::redirect('/operations/facilities');}
    public function saveParkingRates(): void {$u=Auth::requireRole('admin');Csrf::verifyRequest();$unit=Input::string($_POST,'rate_unit');$rates=[];foreach(['standard','family','electric','accessible','vip'] as $key){$v=Input::string($_POST,$key.'_rate');if(!is_numeric($v)||(float)$v<0||(float)$v>100000)throw new AppException('Tarifa nuk është valide.',422);$rates[$key]=(float)$v;}if(!in_array($unit,['free','night','day','hour','flat'],true))throw new AppException('Njësia e tarifës nuk është valide.',422);$this->facilities->saveRates(['unit'=>$unit,'standard'=>$rates['standard'],'family'=>$rates['family'],'electric'=>$rates['electric'],'accessible'=>$rates['accessible'],'vip'=>$rates['vip']],(int)$u['id']);Flash::add('success','Tarifat e parkingut u ruajtën.');Response::redirect('/operations/facilities');}
    public function reportIncident(): void {$u=Auth::requirePermission('parking.incidents.manage');Csrf::verifyRequest();$type=Input::string($_POST,'incident_type');$description=trim(Input::string($_POST,'description'));$space=Input::string($_POST,'space_id');$request=Input::string($_POST,'request_id');if(!in_array($type,['damage','accident','obstruction','lost_item','other'],true)||$description===''||mb_strlen($description)>3000)throw new AppException('Raporti i incidentit nuk është valid.',422);$this->facilities->reportParkingIncident($space===''?null:(int)$space,$request===''?null:(int)$request,(int)$u['id'],$type,$description);Flash::add('success','Incidenti u regjistrua.');Response::redirect('/operations/facilities');}
    public function exportParking(): void {Auth::requirePermission('parking.operations');$from=Input::string($_GET,'from');$to=Input::string($_GET,'to');$valid=static fn($d)=>preg_match('/^\d{4}-\d{2}-\d{2}$/',$d)===1;if(!$valid($from)||!$valid($to)||$from>$to)throw new AppException('Periudha nuk është valide.',422);$out=fopen('php://output','wb');header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="parking-'.$from.'-'.$to.'.csv"');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Reservation','Guest','Plate','Country','Vehicle','Space','Start','End','Entry','Exit','Status','Fee','Unit']);foreach($this->facilities->exportParking($from,$to) as $row)fputcsv($out,array_map(static function($v){$v=(string)($v??'');return preg_match('/^[=+@\-\t\r]/',$v)?"'".$v:$v;},[$row['reservation_code'],$row['first_name'].' '.$row['last_name'],$row['license_plate'],$row['plate_country'],$row['vehicle_model'],$row['space_code'],$row['starts_at'],$row['ends_at'],$row['actual_entry_at'],$row['actual_exit_at'],$row['status'],$row['fee_amount'],$row['fee_unit']]));fclose($out);}

    public function assignParking(string $id): void
    {
        $user = Auth::requirePermission('parking.operations');
        Csrf::verifyRequest();
        $space = trim(Input::string($_POST, 'parking_space_id'));
        $status = Input::string($_POST, 'status');
        $spaceId = $space === '' ? null : filter_var($space, FILTER_VALIDATE_INT);
        if (!in_array($status, ['confirmed','cancelled'], true) || ($space !== '' && ($spaceId === false || $spaceId < 1))) {
            Flash::add('error', 'Zgjidhni vend të vlefshëm ose anuloni kërkesën.');
        } else {
            $ok = $this->facilities->assignParking((int) $id, $spaceId === false ? null : $spaceId, $status, (int) $user['id']);
            Flash::add($ok ? 'success' : 'error', $ok ? 'Kërkesa e parkingut u përditësua.' : 'Vendi i parkingut nuk është i lirë në këto data.');
        }
        Response::redirect('/operations/facilities');
    }

    public function updateTransport(string $id): void
    {
        Auth::requirePermission('parking.operations');
        Csrf::verifyRequest();
        $status = Input::string($_POST, 'status');
        $vehicle = trim(Input::string($_POST, 'vehicle'));
        $driver = trim(Input::string($_POST, 'driver_name'));
        if (!in_array($status, ['requested','confirmed','in_progress','completed','cancelled'], true) || mb_strlen($vehicle) > 80 || mb_strlen($driver) > 120) {
            Flash::add('error', 'Të dhënat e transportit nuk janë të vlefshme.');
        } else {
            $ok = $this->facilities->updateTransport((int) $id, $status, $vehicle ?: null, $driver ?: null);
            Flash::add($ok ? 'success' : 'error', $ok ? 'Transporti u përditësua.' : 'Kërkesa nuk u gjet.');
        }
        Response::redirect('/operations/facilities');
    }

    private function activeReservation(int $id, array $user): array
    {
        $reservation = $this->reservations->findVisible($id, $user);
        if (!in_array($reservation['status'], [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value], true)) {
            throw new AppException('Kërkesa shtesë lejohen për qëndrime të konfirmuara ose aktive.', 422);
        }
        return $reservation;
    }
}
