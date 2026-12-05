<?php

declare(strict_types=1);

namespace HotelHub\Tests\Integration;

use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\StockRepository;

final class StockRepositoryTest extends DatabaseTestCase
{
    private function fixture(): array
    {
        $repo=new StockRepository(self::$pdo,new AuditLogRepository(self::$pdo));
        $category=$repo->createCategory('Test supplies '.bin2hex(random_bytes(3)),null,1);
        $warehouse=$repo->createWarehouse(['code'=>'T'.strtoupper(bin2hex(random_bytes(3))),'name'=>'Test Store','building'=>null,'floor'=>null,'sector'=>null],1);
        $supplier=$repo->createSupplier(['name'=>'Test Supplier','contact'=>null,'email'=>null,'phone'=>null,'terms'=>null,'currency'=>'EUR','lead_time'=>2,'notes'=>null],1);
        $item=$repo->createItem(['sku'=>'T'.strtoupper(bin2hex(random_bytes(4))),'barcode'=>null,'name'=>'Test item','category'=>$category,'description'=>null,'unit'=>'copë','cost'=>'2.0000','currency'=>'EUR','tax'=>'0','supplier'=>$supplier,'warehouse'=>$warehouse,'minimum'=>'1','safety'=>'1','reorder'=>'2','perishable'=>0,'storage'=>null],1);
        return [$repo,$item,$warehouse,$supplier];
    }

    public function testStockCannotGoNegativeAndTransfersPreserveTotal(): void
    {
        [$repo,$item,$source]=$this->fixture();
        $repo->move($item,$source,'return_stock','10.000','opening balance',1);
        $destination=$repo->createWarehouse(['code'=>'D'.strtoupper(bin2hex(random_bytes(3))),'name'=>'Destination','building'=>null,'floor'=>null,'sector'=>null],1);
        $repo->transfer($item,$source,$destination,'4.000','department transfer',1);
        self::assertSame('6.000',$this->balance($item,$source));
        self::assertSame('4.000',$this->balance($item,$destination));
        try{$repo->move($item,$source,'consumption','-7.000','invalid issue',1);self::fail('Negative stock must be rejected.');}catch(AppException $e){self::assertSame(409,$e->getStatusCode());}
        self::assertSame('6.000',$this->balance($item,$source));
    }

    public function testPartialReceiptOnlyAddsActuallyReceivedQuantityAndApprovalNeedsSecondPerson(): void
    {
        [$repo,$item,$warehouse,$supplier]=$this->fixture();
        $order=$repo->createOrder(['supplier_id'=>$supplier,'warehouse_id'=>$warehouse,'currency'=>'EUR','shipping'=>'0','delivery'=>null,'department'=>'kitchen','notes'=>null],[['item_id'=>$item,'quantity'=>'8.000','unit_cost'=>'2.5000']],2);
        $repo->changeOrderStatus($order,'pending_approval',2);
        try{$repo->changeOrderStatus($order,'approved',2);self::fail('Creator cannot approve own order.');}catch(AppException $e){self::assertSame(409,$e->getStatusCode());}
        $repo->changeOrderStatus($order,'approved',1);
        $repo->changeOrderStatus($order,'sent',2);
        $line=(int)self::value('SELECT id FROM stock_purchase_order_lines WHERE order_id=:id',['id'=>$order]);
        $repo->receive($order,$line,'3.000',2,'LOT-A',null);
        self::assertSame('3.000',$this->balance($item,$warehouse));
        self::assertSame('partially_received',self::value('SELECT status FROM stock_purchase_orders WHERE id=:id',['id'=>$order]));
        try{$repo->receive($order,$line,'6.000',2);self::fail('Receiving over the outstanding quantity must be rejected.');}catch(AppException $e){self::assertSame(422,$e->getStatusCode());}
        self::assertSame('3.000',$this->balance($item,$warehouse));
    }

    public function testPhysicalCountRecordsDifferenceAsAnImmutableMovement(): void
    {
        [$repo,$item,$warehouse]=$this->fixture();
        $repo->move($item,$warehouse,'return_stock','12.000','count fixture',1);
        $repo->physicalCount($item,$warehouse,'9.000','Quarterly physical count',1);
        self::assertSame('9.000',$this->balance($item,$warehouse));
        self::assertSame('-3.000',(string)self::value("SELECT quantity_delta FROM stock_movements WHERE item_id=:item AND movement_type='count' ORDER BY id DESC LIMIT 1",['item'=>$item]));
        self::assertSame('completed',(string)self::value('SELECT status FROM stock_counts ORDER BY id DESC LIMIT 1'));
    }

    private function balance(int $item,int $warehouse): string
    {return (string)self::value('SELECT quantity FROM stock_balances WHERE item_id=:item AND warehouse_id=:warehouse',['item'=>$item,'warehouse'=>$warehouse]);}
}
