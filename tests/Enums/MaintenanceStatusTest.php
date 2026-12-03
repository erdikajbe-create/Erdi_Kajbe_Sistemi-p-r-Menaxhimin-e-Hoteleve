<?php

declare(strict_types=1);

namespace HotelHub\Tests\Enums;

use HotelHub\Enums\MaintenanceStatus;
use PHPUnit\Framework\TestCase;

final class MaintenanceStatusTest extends TestCase
{
    public function testOnlyActiveIssuesCanTransitionAndOnlyForward(): void
    {
        self::assertTrue(MaintenanceStatus::Open->canTransitionTo(MaintenanceStatus::InProgress));
        self::assertTrue(MaintenanceStatus::Open->canTransitionTo(MaintenanceStatus::Resolved));
        self::assertTrue(MaintenanceStatus::InProgress->canTransitionTo(MaintenanceStatus::Cancelled));
        self::assertFalse(MaintenanceStatus::InProgress->canTransitionTo(MaintenanceStatus::Open));
        self::assertFalse(MaintenanceStatus::Resolved->canTransitionTo(MaintenanceStatus::Open));
        self::assertFalse(MaintenanceStatus::Cancelled->canTransitionTo(MaintenanceStatus::Resolved));
    }
}
