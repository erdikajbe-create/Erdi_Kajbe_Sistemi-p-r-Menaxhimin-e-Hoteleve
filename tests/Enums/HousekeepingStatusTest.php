<?php

declare(strict_types=1);

namespace HotelHub\Tests\Enums;

use HotelHub\Enums\HousekeepingStatus;
use PHPUnit\Framework\TestCase;

final class HousekeepingStatusTest extends TestCase
{
    public function testValuesMatchDatabaseStatuses(): void
    {
        self::assertSame(
            ['needs_cleaning', 'in_cleaning', 'ready'],
            array_column(HousekeepingStatus::cases(), 'value'),
        );
    }
}
