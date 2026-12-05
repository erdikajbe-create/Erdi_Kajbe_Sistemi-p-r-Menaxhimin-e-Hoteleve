<?php

declare(strict_types=1);

namespace HotelHub\Tests\Services;

use HotelHub\Services\ParkingAvailability;
use HotelHub\Services\ParkingChargeCalculator;
use PHPUnit\Framework\TestCase;

final class ParkingAvailabilityTest extends TestCase
{
    public function testOverlappingIntervalsConflict(): void
    {
        self::assertTrue(ParkingAvailability::overlaps('2026-12-01 10:00:00','2026-12-01 12:00:00','2026-12-01 11:00:00','2026-12-01 13:00:00'));
        self::assertTrue(ParkingAvailability::overlaps('2026-12-01 10:00:00','2026-12-02 02:00:00','2026-12-02 01:00:00','2026-12-02 04:00:00'));
    }

    public function testAdjacentStaysDoNotConflict(): void
    {
        self::assertFalse(ParkingAvailability::overlaps('2026-12-01 10:00:00','2026-12-01 12:00:00','2026-12-01 12:00:00','2026-12-01 14:00:00'));
    }

    public function testParkingRatesAreCalculatedForConfiguredUnit(): void
    {
        self::assertSame(250.0,ParkingChargeCalculator::calculate('2026-12-01 10:00:00','2026-12-02 10:00:01','hour',10.0)['amount']);
        self::assertSame(15.0,ParkingChargeCalculator::calculate('2026-12-01 14:00:00','2026-12-03 11:00:00','night',7.5)['amount']);
        self::assertSame(0.0,ParkingChargeCalculator::calculate('2026-12-01 14:00:00','2026-12-02 11:00:00','free',99.0)['amount']);
    }
}
