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
use HotelHub\Repositories\UtilityRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Services\UtilityManagementService;
use Throwable;

final readonly class UtilityController
{
    private const SOURCES=['energy','water','gas','heating','other'];
    public function __construct(private UtilityRepository $repository,private UtilityManagementService $service,private UserRepository $users){}

    public function index(): void
    {
        $user=Auth::requirePermission('utilities.view');$manage=RolePermissions::allows($user['role'],'utilities.manage');
        $filter=['source'=>Input::string($_GET,'source'),'status'=>Input::string($_GET,'status'),'building'=>Input::string($_GET,'building'),'zone'=>Input::string($_GET,'zone'),'q'=>Input::string($_GET,'q')];
        $from=$this->validDate(Input::string($_GET,'from'))?Input::string($_GET,'from'):date('Y-m-01');$to=$this->validDate(Input::string($_GET,'to'))?Input::string($_GET,'to'):date('Y-m-d');
        $meters=$this->repository->meters($filter);foreach($meters as &$meter)$meter['recent_readings']=$this->repository->readings((int)$meter['id'],5);unset($meter);
        $token=Input::string($_GET,'import');$import=null;if($token!==''&&preg_match('/^[a-f0-9]{48}$/',$token)){$candidate=$_SESSION['utility_csv_'.$token]??null;if(is_array($candidate)&&(int)$candidate['actor']===(int)$user['id']&&(int)$candidate['expires']>=time())$import=['token'=>$token,'rows'=>$candidate['rows']];}
        Response::html(View::render('utilities/index',['title'=>'Energjia dhe uji','meters'=>$meters,'summary'=>$this->repository->dashboardSummary(),'calculations'=>$this->repository->latestCalculations($from,$to,$filter),'alerts'=>$this->repository->alerts(['status'=>Input::string($_GET,'alert_status')]),'budgets'=>$this->repository->budgets(substr($from,0,7).'-01'),'thresholds'=>$this->repository->thresholds(),'filter'=>$filter,'from'=>$from,'to'=>$to,'manage'=>$manage,'user'=>$user,'staff'=>$this->users->listOperationalStaff(),'import'=>$import,'csrf'=>Csrf::token()]));
    }

    public function saveMeter(): void
    {
        $user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$d=['code'=>trim(Input::string($_POST,'code')),'name'=>trim(Input::string($_POST,'name')),'source'=>Input::string($_POST,'source'),'unit'=>trim(Input::string($_POST,'unit')),'type'=>Input::string($_POST,'type'),'parent'=>Input::string($_POST,'parent')?:null,'building'=>trim(Input::string($_POST,'building'))?:null,'floor'=>trim(Input::string($_POST,'floor'))?:null,'zone'=>trim(Input::string($_POST,'zone'))?:null,'asset'=>trim(Input::string($_POST,'asset'))?:null,'location'=>trim(Input::string($_POST,'location')),'active_from'=>Input::string($_POST,'active_from'),'initial'=>Input::string($_POST,'initial'),'multiplier'=>Input::string($_POST,'multiplier'),'zone_status'=>Input::string($_POST,'zone_status'),'status'=>'active'];
        if(!preg_match('/^[A-Za-z0-9._-]{2,40}$/',$d['code'])||$d['name']===''||!in_array($d['source'],self::SOURCES,true)||!preg_match('/^[A-Za-z0-9³²._-]{1,16}$/u',$d['unit'])||!in_array($d['type'],['main','submeter','virtual'],true)||$d['location']===''||!$this->validDate($d['active_from'])||!is_numeric($d['initial'])||(float)$d['initial']<0||!is_numeric($d['multiplier'])||(float)$d['multiplier']<=0||!in_array($d['zone_status'],['open','closed'],true))throw new AppException('Të dhënat e matësit nuk janë valide.',422);
        $d['parent']=$d['parent']!==null?(int)$d['parent']:null;$id=$this->repository->saveMeter($d,null,(int)$user['id']);Flash::add('success','Matësi u regjistrua (#'.$id.').');Response::redirect('/utilities');
    }

    public function addReading(): void
    {
        $user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$meter=(int)Input::string($_POST,'meter_id');$at=Input::string($_POST,'read_at');$value=Input::string($_POST,'value');$source=Input::string($_POST,'source');$notes=trim(Input::string($_POST,'notes'));
        if($meter<1||!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$at)||!is_numeric($value)||(float)$value<0||!in_array($source,['manual','smart_meter'],true))throw new AppException('Leximi nuk është valid.',422);
        $this->repository->reading($meter,str_replace('T',' ',$at).':00',number_format((float)$value,4,'.',''),$source,$notes?:null,(int)$user['id']);Flash::add('success','Leximi u ruajt.');Response::redirect('/utilities');
    }

    public function calculate(): void
    {$user=Auth::requirePermission('utilities.view');Csrf::verifyRequest();$rows=$this->service->calculate(Input::string($_POST,'from'),Input::string($_POST,'to'),(int)$user['id'],[]);Flash::add('success','U ruajtën '.count($rows).' llogaritje periodike.');Response::redirect('/utilities?from='.rawurlencode(Input::string($_POST,'from')).'&to='.rawurlencode(Input::string($_POST,'to')));}

    public function saveTariff(): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$d=['name'=>trim(Input::string($_POST,'name')),'source'=>Input::string($_POST,'source'),'zone'=>trim(Input::string($_POST,'zone'))?:null,'from'=>Input::string($_POST,'from'),'to'=>Input::string($_POST,'to')?:null,'price'=>Input::string($_POST,'price'),'fixed'=>Input::string($_POST,'fixed')?:'0','tax'=>Input::string($_POST,'tax')?:'0','currency'=>strtoupper(Input::string($_POST,'currency')?:'EUR'),'rate_source'=>trim(Input::string($_POST,'rate_source')),'tiers'=>null];if($d['name']===''||!in_array($d['source'],self::SOURCES,true)||!$this->validDate($d['from'])||($d['to']!==null&&!$this->validDate($d['to']))||!is_numeric($d['price'])||(float)$d['price']<0||!is_numeric($d['fixed'])||(float)$d['fixed']<0||!is_numeric($d['tax'])||(float)$d['tax']<0||(float)$d['tax']>100||!preg_match('/^[A-Z]{3}$/',$d['currency'])||$d['rate_source']==='')throw new AppException('Tarifa nuk është valide.',422);$this->repository->saveTariff($d,(int)$user['id']);Flash::add('success','Tarifa u ruajt.');Response::redirect('/utilities');}

    public function saveBudget(): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$month=Input::string($_POST,'month');$d=['source'=>Input::string($_POST,'source'),'zone'=>trim(Input::string($_POST,'zone'))?:null,'month'=>$month.'-01','amount'=>Input::string($_POST,'amount'),'currency'=>strtoupper(Input::string($_POST,'currency')?:'EUR'),'target'=>Input::string($_POST,'target')?:'0','baseline'=>trim(Input::string($_POST,'baseline'))];if(!preg_match('/^\d{4}-\d{2}$/',$month)||!in_array($d['source'],self::SOURCES,true)||!is_numeric($d['amount'])||(float)$d['amount']<0||!is_numeric($d['target'])||(float)$d['target']<0||(float)$d['target']>100||$d['baseline']==='')throw new AppException('Buxheti nuk është valid.',422);$this->repository->saveBudget($d,(int)$user['id']);Flash::add('success','Buxheti u ruajt.');Response::redirect('/utilities');}

    public function saveThreshold(): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$meter=Input::string($_POST,'meter_id');$source=Input::string($_POST,'source');$cons=Input::string($_POST,'consumption');$cost=Input::string($_POST,'cost');$variance=Input::string($_POST,'variance');$missing=Input::string($_POST,'missing_days')?:'14';$severity=Input::string($_POST,'severity');if(($meter===''&& !in_array($source,self::SOURCES,true))||($meter!==''&&(int)$meter<1)||($cons!==''&&(!is_numeric($cons)||(float)$cons<0))||($cost!==''&&(!is_numeric($cost)||(float)$cost<0))||($variance!==''&&(!is_numeric($variance)||(float)$variance<0))||!ctype_digit($missing)||(int)$missing<1||(int)$missing>365||!in_array($severity,['low','normal','high','urgent'],true)||($cons===''&&$cost===''&&$variance===''))throw new AppException('Pragu i alarmit nuk është valid.',422);$this->repository->saveThreshold(['meter'=>$meter===''?null:(int)$meter,'source'=>$source===''?null:$source,'zone'=>trim(Input::string($_POST,'zone'))?:null,'consumption'=>$cons===''?null:$cons,'cost'=>$cost===''?null:$cost,'variance'=>$variance===''?null:$variance,'missing'=>(int)$missing,'severity'=>$severity],(int)$user['id']);Flash::add('success','Pragu u ruajt.');Response::redirect('/utilities');}

    public function previewCsv(): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$file=$_FILES['csv']??null;if(!is_array($file)||($file['error']??UPLOAD_ERR_NO_FILE)!==UPLOAD_ERR_OK||($file['size']??0)>2_000_000)throw new AppException('Zgjidhni CSV deri në 2 MB.',422);$handle=fopen((string)$file['tmp_name'],'rb');if($handle===false)throw new AppException('Skedari nuk mund të lexohet.',422);$header=fgetcsv($handle);$expected=['meter_code','read_at','value','notes'];if($header!==$expected){fclose($handle);throw new AppException('Kolonat duhet të jenë: meter_code, read_at, value, notes.',422);}$codes=[];foreach($this->repository->meters() as $m)$codes[$m['meter_code']]=(int)$m['id'];$rows=[];$errors=[];$line=1;while(($cells=fgetcsv($handle))!==false){$line++;if(count($cells)!==4||!isset($codes[$cells[0]])||!preg_match('/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/',$cells[1])||!is_numeric($cells[2])||(float)$cells[2]<0){$errors[]='Rreshti '.$line.' ka të dhëna të pavlefshme.';continue;}$rows[]=['meter_id'=>$codes[$cells[0]],'meter_code'=>$cells[0],'read_at'=>$cells[1],'value'=>number_format((float)$cells[2],4,'.',''),'notes'=>mb_substr($cells[3],0,1000)];if(count($rows)>1000){$errors[]='Maksimumi është 1000 rreshta.';break;}}fclose($handle);if($errors){Flash::add('error',implode(' ',$errors));Response::redirect('/utilities');}if(!$rows)throw new AppException('CSV nuk ka rreshta leximet.',422);$token=bin2hex(random_bytes(24));$_SESSION['utility_csv_'.$token]=['actor'=>(int)$user['id'],'rows'=>$rows,'expires'=>time()+600];Flash::add('success','Parapamja: '.count($rows).' lexime. Konfirmoni importin vetëm pasi t’i kontrolloni.');Response::redirect('/utilities?import='.$token);}

    public function commitCsv(): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$token=Input::string($_POST,'token');$key='utility_csv_'.$token;$payload=$_SESSION[$key]??null;unset($_SESSION[$key]);if(!preg_match('/^[a-f0-9]{48}$/',$token)||!is_array($payload)||(int)$payload['actor']!==(int)$user['id']||(int)$payload['expires']<time())throw new AppException('Parapamja e importit ka skaduar; ngarkoni CSV përsëri.',409);$count=$this->repository->importRows($payload['rows'],(int)$user['id']);Flash::add('success','U importuan '.$count.' lexime.');Response::redirect('/utilities');}

    public function correctReading(string $id): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$value=Input::string($_POST,'value');$reason=trim(Input::string($_POST,'reason'));if(!is_numeric($value)||(float)$value<0||mb_strlen($reason)<4||mb_strlen($reason)>500)throw new AppException('Vlera ose arsyeja e korrigjimit nuk është valide.',422);$this->repository->correctReading((int)$id,number_format((float)$value,4,'.',''),$reason,(int)$user['id']);Flash::add('success','Korrigjimi u ruajt në histori.');Response::redirect('/utilities');}

    public function replaceMeter(string $id): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$at=Input::string($_POST,'read_at');$old=Input::string($_POST,'final_old');$initial=Input::string($_POST,'initial_new');$reason=trim(Input::string($_POST,'reason'));if(!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/',$at)||!is_numeric($old)||!is_numeric($initial)||(float)$old<0||(float)$initial<0||mb_strlen($reason)<4)throw new AppException('Të dhënat e ndërrimit të matësit nuk janë valide.',422);$this->repository->replaceMeter((int)$id,str_replace('T',' ',$at).':00',number_format((float)$old,4,'.',''),number_format((float)$initial,4,'.',''),$reason,(int)$user['id']);Flash::add('success','Matësi u zëvendësua dhe gjenerata e re u nis.');Response::redirect('/utilities');}

    public function updateAlert(string $id): void
    {$user=Auth::requirePermission('utilities.manage');Csrf::verifyRequest();$status=Input::string($_POST,'status');$assigned=Input::string($_POST,'assigned_to');$assignee=$assigned===''?null:(int)$assigned;if($assignee!==null&&!in_array($assignee,array_map(static fn($p)=>(int)$p['id'],$this->users->listOperationalStaff()),true))throw new AppException('Përdoruesi nuk është staf operacional.',422);$this->repository->updateAlert((int)$id,$status,$assignee,trim(Input::string($_POST,'note')),(int)$user['id']);Flash::add('success','Alarmi u përditësua.');Response::redirect('/utilities#alerts');}

    public function exportCsv(): void
    {$user=Auth::requirePermission('utilities.view');$from=Input::string($_GET,'from');$to=Input::string($_GET,'to');if(!$this->validDate($from)||!$this->validDate($to)||$from>$to)throw new AppException('Periudha nuk është valide.',422);$rows=$this->repository->latestCalculations($from,$to);header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="hotelhub-utilities-'.$from.'-'.$to.'.csv"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['Meter','Source','Zone','Period from','Period to','Consumption','Unit','Cost','Currency','Completeness']);foreach($rows as $r)fputcsv($out,[$r['meter_code'],$r['source'],$r['zone'],$r['period_from'],$r['period_to'],$r['consumption'],$r['unit'],$r['amount'],$r['currency'],$r['completeness']]);fclose($out);}

    private function validDate(string $s): bool {$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d!==false&&$d->format('Y-m-d')===$s;}
}
