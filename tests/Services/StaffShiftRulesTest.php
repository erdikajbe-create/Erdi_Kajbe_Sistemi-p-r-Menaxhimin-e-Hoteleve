<?php

declare(strict_types=1);

namespace HotelHub\Tests\Services;

use DateTimeImmutable;
use DateTimeZone;
use HotelHub\Exceptions\AppException;
use HotelHub\Services\StaffShiftRules;
use PHPUnit\Framework\TestCase;

final class StaffShiftRulesTest extends TestCase
{
    public function testResolvesOvernightShiftInHotelTimezone(): void
    {
        $interval=(new StaffShiftRules())->localInterval('2026-12-10','22:00','06:00','Europe/Berlin',30);
        self::assertSame('2026-12-10 22:00:00',$interval['starts_at']);
        self::assertSame('2026-12-11 06:00:00',$interval['ends_at']);
        self::assertSame(450,$interval['duration_minutes']);
    }

    public function testRejectsBreakLongerThanShiftAndInvalidTimezone(): void
    {
        $rules=new StaffShiftRules();
        try{$rules->localInterval('2026-12-10','09:00','10:00','Europe/Berlin',61);self::fail('Overlong break should fail.');}catch(AppException $e){self::assertSame(422,$e->getStatusCode());}
        try{$rules->localInterval('2026-12-10','09:00','17:00','Not/AZone',30);self::fail('Unknown timezone should fail.');}catch(\Exception) {self::assertTrue(true);}
    }

    public function testRejectsOverlappingShiftAndWarnsOnInsufficientRestAndWeeklyLimits(): void
    {
        $rules=new StaffShiftRules();$tz=new DateTimeZone('Europe/Berlin');$start=new DateTimeImmutable('2026-12-11 06:00:00',$tz);$end=new DateTimeImmutable('2026-12-11 14:00:00',$tz);
        $overlap=[['starts_at'=>'2026-12-11 05:00:00','ends_at'=>'2026-12-11 07:00:00','break_minutes'=>0]];
        try{$rules->warnings($overlap,$start,$end,30,12.0,40.0,1);self::fail('Overlaps must be rejected.');}catch(AppException $e){self::assertSame(409,$e->getStatusCode());}
        $existing=[['starts_at'=>'2026-12-10 16:00:00','ends_at'=>'2026-12-10 20:00:00','break_minutes'=>0],['starts_at'=>'2026-12-12 06:00:00','ends_at'=>'2026-12-12 20:00:00','break_minutes'=>0]];
        $warnings=$rules->warnings($existing,$start,$end,30,12.0,12.0,5);
        self::assertCount(3,$warnings);
        self::assertStringContainsString('pushimit',$warnings[0]);
        self::assertStringContainsString('maksimumin',$warnings[1]);
        self::assertStringContainsString('Ditët e lira',$warnings[2]);
    }
}
