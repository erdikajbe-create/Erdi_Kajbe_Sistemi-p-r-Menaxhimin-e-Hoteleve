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
use HotelHub\Repositories\StockRepository;

final readonly class StockController
{
    private const CURRENCIES=['EUR','USD','GBP','CHF','ALL'];
    private const UNITS=['copë','kuti','kg','g','litër','ml','paketë','set','roll','shishe'];
    public function __construct(private StockRepository $stock){}

    public function index(): void
    {
        $user=Auth::requirePermission('stock.view');$manage=RolePermissions::allows($user['role'],'stock.manage');
        $filters=['q'=>Input::string($_GET,'q'),'category'=>Input::string($_GET,'category'),'warehouse'=>Input::string($_GET,'warehouse'),'low'=>Input::string($_GET,'low')];
        $orders=$this->stock->orders();foreach($orders as &$order)$order['lines']=$this->stock->orderLines((int)$order['id']);unset($order);
        Response::html(View::render('stock/index',['title'=>'Furnizimet dhe stoku','user'=>$user,'manage'=>$manage,'summary'=>$this->stock->dashboard(),'items'=>$this->stock->items($filters),'categories'=>$this->stock->categories(),'warehouses'=>$this->stock->warehouses(),'suppliers'=>$this->stock->suppliers(),'orders'=>$orders,'movements'=>$this->stock->movements(),'filters'=>$filters]));
    }

    public function createCategory(): void
    {$u=Auth::requirePermission('stock.manage');Csrf::verifyRequest();$name=trim(Input::string($_POST,'name'));$description=trim(Input::string($_POST,'description'));if($name===''||mb_strlen($name)>100||mb_strlen($description)>500)throw new AppException('Kategoria nuk është valide.',422);$this->stock->createCategory($name,$description?:null,(int)$u['id']);$this->done('Kategoria u ruajt.');}

    public function createWarehouse(): void
    {$u=Auth::requirePermission('stock.manage');Csrf::verifyRequest();$d=['code'=>strtoupper(trim(Input::string($_POST,'code'))),'name'=>trim(Input::string($_POST,'name')),'building'=>trim(Input::string($_POST,'building'))?:null,'floor'=>trim(Input::string($_POST,'floor'))?:null,'sector'=>trim(Input::string($_POST,'sector'))?:null];if(!preg_match('/^[A-Z0-9_-]{2,30}$/',$d['code'])||$d['name']==='')throw new AppException('Depoja nuk është valide.',422);$this->stock->createWarehouse($d,(int)$u['id']);$this->done('Depoja u regjistrua.');}

    public function createSupplier(): void
    {$u=Auth::requirePermission('stock.manage');Csrf::verifyRequest();$d=['name'=>trim(Input::string($_POST,'name')),'contact'=>trim(Input::string($_POST,'contact'))?:null,'email'=>trim(Input::string($_POST,'email'))?:null,'phone'=>trim(Input::string($_POST,'phone'))?:null,'terms'=>trim(Input::string($_POST,'terms'))?:null,'currency'=>strtoupper(Input::string($_POST,'currency')),'lead_time'=>(int)Input::string($_POST,'lead_time'),'notes'=>trim(Input::string($_POST,'notes'))?:null];if($d['name']===''||mb_strlen($d['name'])>160||($d['email']!==null&&!filter_var($d['email'],FILTER_VALIDATE_EMAIL))||!in_array($d['currency'],self::CURRENCIES,true)||$d['lead_time']<0||$d['lead_time']>365)throw new AppException('Të dhënat e furnitorit nuk janë valide.',422);$this->stock->createSupplier($d,(int)$u['id']);$this->done('Furnitori u regjistrua.');}

    public function createItem(): void
    {$u=Auth::requirePermission('stock.manage');Csrf::verifyRequest();$d=['sku'=>strtoupper(trim(Input::string($_POST,'sku'))),'barcode'=>trim(Input::string($_POST,'barcode'))?:null,'name'=>trim(Input::string($_POST,'name')),'category'=>Input::string($_POST,'category')?:null,'description'=>trim(Input::string($_POST,'description'))?:null,'unit'=>Input::string($_POST,'unit'),'cost'=>Input::string($_POST,'cost'),'currency'=>strtoupper(Input::string($_POST,'currency')),'tax'=>Input::string($_POST,'tax')?:'0','supplier'=>Input::string($_POST,'supplier')?:null,'warehouse'=>Input::string($_POST,'warehouse')?:null,'minimum'=>Input::string($_POST,'minimum')?:'0','safety'=>Input::string($_POST,'safety')?:'0','reorder'=>Input::string($_POST,'reorder')?:'0','perishable'=>Input::string($_POST,'perishable')==='1'?1:0,'storage'=>trim(Input::string($_POST,'storage'))?:null];if(!preg_match('/^[A-Z0-9._-]{2,60}$/',$d['sku'])||$d['name']===''||mb_strlen($d['name'])>160||!in_array($d['unit'],self::UNITS,true)||!is_numeric($d['cost'])||(float)$d['cost']<0||!in_array($d['currency'],self::CURRENCIES,true)||!is_numeric($d['tax'])||(float)$d['tax']<0||(float)$d['tax']>100)throw new AppException('Të dhënat e artikullit nuk janë valide.',422);foreach(['minimum','safety','reorder'] as $k)if(!is_numeric($d[$k])||(float)$d[$k]<0)throw new AppException('Pragjet e stokut duhet të jenë zero ose pozitive.',422);$d['category']=$d['category']?(int)$d['category']:null;$d['supplier']=$d['supplier']?(int)$d['supplier']:null;$d['warehouse']=$d['warehouse']?(int)$d['warehouse']:null;$this->stock->createItem($d,(int)$u['id']);$this->done('Artikulli u regjistrua.');}

    public function movement(): void
    {$u=Auth::requirePermission('stock.manage');Csrf::verifyRequest();$type=Input::string($_POST,'type');$qty=Input::string($_POST,'quantity');$negative=['consumption','return_supplier','loss','damage','expiry'];$positive=['return_stock'];if(!in_array($type,array_merge($negative,$positive),true)||!is_numeric($qty)||(float)$qty<=0)throw new AppException('Lëvizja e stokut nuk është valide.',422);$delta=in_array($type,$negative,true)?bcmul(number_format((float)$qty,3,'.',''),'-1',3):number_format((float)$qty,3,'.','');$reason=trim(Input::string($_POST,'reason'));$department=Input::string($_POST,'department');if(mb_strlen($reason)<3||mb_strlen($reason)>500)throw new AppException('Arsyeja është e detyrueshme.',422);$cost=Input::string($_POST,'unit_cost');$this->stock->move((int)Input::string($_POST,'item_id'),(int)Input::string($_POST,'warehouse_id'),$type,$delta,$reason,(int)$u['id'],$department,is_numeric($cost)?(float)$cost:null,trim(Input::string($_POST,'lot_code'))?:null,Input::string($_POST,'expires_on')?:null);$this->done('Lëvizja u regjistrua.');}

    public function transfer(): void
    {$u=Auth::requirePermission('stock.manage');Csrf::verifyRequest();$qty=Input::string($_POST,'quantity');$reason=trim(Input::string($_POST,'reason'));if(!is_numeric($qty)||(float)$qty<=0||mb_strlen($reason)<3)throw new AppException('Të dhënat e transferimit nuk janë valide.',422);$this->stock->transfer((int)Input::string($_POST,'item_id'),(int)Input::string($_POST,'source_warehouse'),(int)Input::string($_POST,'destination_warehouse'),number_format((float)$qty,3,'.',''),$reason,(int)$u['id'],trim(Input::string($_POST,'lot_code'))?:null);$this->done('Transferimi u krye.');}

    public function physicalCount(): void
    {$u=Auth::requirePermission('stock.manage');Csrf::verifyRequest();$qty=Input::string($_POST,'counted_quantity');$reason=trim(Input::string($_POST,'reason'));$expiry=Input::string($_POST,'expires_on')?:null;if(!is_numeric($qty)||(float)$qty<0||mb_strlen($reason)<3||($expiry!==null&&!$this->date($expiry)))throw new AppException('Numërimi fizik nuk është valid.',422);$this->stock->physicalCount((int)Input::string($_POST,'item_id'),(int)Input::string($_POST,'warehouse_id'),number_format((float)$qty,3,'.',''),$reason,(int)$u['id'],trim(Input::string($_POST,'lot_code'))?:null,$expiry);$this->done('Numërimi fizik u regjistrua dhe diferenca u auditua.');}

    public function createOrder(): void
    {$u=Auth::requirePermission('stock.orders.create');Csrf::verifyRequest();$items=$_POST['item_id']??[];$qtys=$_POST['quantity']??[];$costs=$_POST['unit_cost']??[];if(!is_array($items)||!is_array($qtys)||!is_array($costs)||count($items)<1||count($items)>50)throw new AppException('Porosia duhet të ketë 1 deri në 50 rreshta.',422);$lines=[];foreach($items as $i=>$item){$qty=(string)($qtys[$i]??'');$cost=(string)($costs[$i]??'');if((string)$item===''&&$qty===''&&$cost==='')continue;if((int)$item<1||!is_numeric($qty)||(float)$qty<=0||($cost!==''&&(!is_numeric($cost)||(float)$cost<0)))throw new AppException('Rreshti i porosisë nuk është valid.',422);$lines[]=['item_id'=>(int)$item,'quantity'=>number_format((float)$qty,3,'.',''),'unit_cost'=>$cost===''?null:number_format((float)$cost,4,'.','')];}if(!$lines)throw new AppException('Porosia duhet të ketë të paktën një artikull.',422);$currency=strtoupper(Input::string($_POST,'currency'));$ship=Input::string($_POST,'shipping_cost')?:'0';if(!in_array($currency,self::CURRENCIES,true)||!is_numeric($ship)||(float)$ship<0)throw new AppException('Valuta ose transporti nuk është valid.',422);$d=['supplier_id'=>(int)Input::string($_POST,'supplier_id'),'warehouse_id'=>(int)Input::string($_POST,'warehouse_id'),'currency'=>$currency,'shipping'=>$ship,'delivery'=>Input::string($_POST,'expected_delivery')?:null,'department'=>Input::string($_POST,'department')?:null,'notes'=>trim(Input::string($_POST,'notes'))?:null];if($d['supplier_id']<1||$d['warehouse_id']<1)throw new AppException('Zgjidhni furnitorin dhe depon.',422);$id=$this->stock->createOrder($d,$lines,(int)$u['id']);Flash::add('success','Drafti i porosisë #'.$id.' u krijua.');Response::redirect('/stock');}

    public function orderStatus(string $id): void
    {$u=Auth::requireLogin();Csrf::verifyRequest();$status=Input::string($_POST,'status');$permission=$status==='approved'?'stock.orders.approve':'stock.orders.create';if(!RolePermissions::allows($u['role'],$permission))throw new AppException('Nuk keni leje për këtë hap të porosisë.',403);$this->stock->changeOrderStatus((int)$id,$status,(int)$u['id']);$this->done('Statusi i porosisë u ndryshua.');}

    public function receive(string $order,string $line): void
    {$u=Auth::requirePermission('stock.receive');Csrf::verifyRequest();$qty=Input::string($_POST,'quantity');$expiry=Input::string($_POST,'expires_on')?:null;if(!is_numeric($qty)||(float)$qty<=0||($expiry!==null&&!$this->date($expiry)))throw new AppException('Sasia ose skadenca nuk është valide.',422);$this->stock->receive((int)$order,(int)$line,number_format((float)$qty,3,'.',''),(int)$u['id'],trim(Input::string($_POST,'lot_code'))?:null,$expiry);$this->done('Pranimi i mallit u regjistrua dhe stoku u përditësua.');}

    public function exportCsv(): void
    {Auth::requirePermission('stock.reports');$rows=$this->stock->items(['q'=>Input::string($_GET,'q'),'low'=>Input::string($_GET,'low')]);header('Content-Type: text/csv; charset=utf-8');header('Content-Disposition: attachment; filename="hotelhub-stock.csv"');$out=fopen('php://output','wb');fwrite($out,"\xEF\xBB\xBF");fputcsv($out,['SKU','Barcode','Item','Category','Warehouse','Quantity','Unit','Unit cost','Currency','Reorder point']);foreach($rows as $r)fputcsv($out,[$this->csv($r['sku']),$this->csv($r['barcode']??''),$this->csv($r['name']),$this->csv($r['category_name']??''),$this->csv($r['warehouse_name']??''),$r['quantity'],$r['unit'],$r['unit_cost'],$r['currency'],$r['reorder_point']]);fclose($out);}

    private function csv(string $v): string {return preg_match('/^[=+@\-\t\r]/',$v)?"'".$v:$v;}
    private function date(string $s): bool {$d=\DateTimeImmutable::createFromFormat('!Y-m-d',$s);return $d!==false&&$d->format('Y-m-d')===$s;}
    private function done(string $message): never {Flash::add('success',$message);Response::redirect('/stock');}
}
