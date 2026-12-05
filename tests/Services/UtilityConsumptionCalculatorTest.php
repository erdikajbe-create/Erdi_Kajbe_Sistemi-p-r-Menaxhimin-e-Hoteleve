<?php

declare(strict_types=1);

namespace HotelHub\Tests\Services;

use HotelHub\Services\UtilityConsumptionCalculator;
use PHPUnit\Framework\TestCase;

final class UtilityConsumptionCalculatorTest extends TestCase
{
    public function testDoesNotCompareReadingsAcrossReplacementGenerations(): void
    {
        $calculator=new UtilityConsumptionCalculator();
        $result=$calculator->calculate([
            ['id'=>1,'read_at'=>'2026-01-01 00:00:00','value'=>'900','generation'=>0,'reading_type'=>'baseline','superseded_at'=>null],
            ['id'=>2,'read_at'=>'2026-01-31 23:59:00','value'=>'1000','generation'=>0,'reading_type'=>'reading','superseded_at'=>null],
            ['id'=>3,'read_at'=>'2026-01-31 23:59:00','value'=>'12','generation'=>1,'reading_type'=>'baseline','superseded_at'=>null],
            ['id'=>4,'read_at'=>'2026-02-28 23:59:00','value'=>'32','generation'=>1,'reading_type'=>'reading','superseded_at'=>null],
        ],'2026-01-01','2026-02-28','2');

        self::assertSame('240.0000',$result['consumption']);
        self::assertSame(2,$result['intervals']);
    }

    public function testExcludesSupersededReadingsAndReportsMissingBoundary(): void
    {
        $calculator=new UtilityConsumptionCalculator();
        $result=$calculator->calculate([
            ['id'=>1,'read_at'=>'2026-02-01 00:00:00','value'=>'50','generation'=>0,'reading_type'=>'baseline','superseded_at'=>null],
            ['id'=>2,'read_at'=>'2026-02-10 00:00:00','value'=>'90','generation'=>0,'reading_type'=>'reading','superseded_at'=>'2026-02-11 00:00:00'],
            ['id'=>3,'read_at'=>'2026-02-15 00:00:00','value'=>'70','generation'=>0,'reading_type'=>'reading','superseded_at'=>null],
        ],'2026-02-01','2026-02-28');

        self::assertSame('20.0000',$result['consumption']);
        self::assertFalse($result['complete']);
        self::assertContains('no_boundary_reading_at_period_end',$result['reasons']);
    }

    public function testCalculatesTieredTariff(): void
    {
        $calculator=new UtilityConsumptionCalculator();
        self::assertSame('13.00',$calculator->tieredCost('12.0000',[
            ['up_to'=>'10','unit_price'=>'1.00'],['unit_price'=>'1.50'],
        ]));
    }
}
