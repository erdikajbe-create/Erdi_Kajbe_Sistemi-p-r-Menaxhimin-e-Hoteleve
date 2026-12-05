<?php

declare(strict_types=1);

namespace HotelHub\Tests\Enums;

use HotelHub\Enums\RolePermissions;
use PHPUnit\Framework\TestCase;

final class RolePermissionsTest extends TestCase
{
    public function testHousekeepingCanOnlyManageHousekeepingOperations(): void
    {
        self::assertTrue(RolePermissions::allows('housekeeping', 'housekeeping.manage'));
        self::assertTrue(RolePermissions::allows('housekeeping', 'operations.view'));
        self::assertFalse(RolePermissions::allows('housekeeping', 'maintenance.manage'));
        self::assertFalse(RolePermissions::allows('housekeeping', 'reservations.manage'));
    }

    public function testMaintenanceCanManageIssuesButNotRoomCleaningOrReservations(): void
    {
        self::assertTrue(RolePermissions::allows('maintenance', 'maintenance.manage'));
        self::assertFalse(RolePermissions::allows('maintenance', 'housekeeping.manage'));
        self::assertFalse(RolePermissions::allows('maintenance', 'reservations.manage'));
    }

    public function testFinanceCanViewReportsAndRecordPaymentsWithoutManagingReservations(): void
    {
        self::assertTrue(RolePermissions::allows('finance', 'reports.financial'));
        self::assertTrue(RolePermissions::allows('finance', 'payments.record'));
        self::assertTrue(RolePermissions::allows('finance', 'reservations.view_all'));
        self::assertFalse(RolePermissions::allows('finance', 'reservations.manage'));
    }

    public function testReceptionCanReportMaintenanceButCannotResolveIssues(): void
    {
        self::assertTrue(RolePermissions::allows('receptionist', 'maintenance.report'));
        self::assertTrue(RolePermissions::allows('receptionist', 'housekeeping.manage'));
        self::assertFalse(RolePermissions::allows('receptionist', 'maintenance.manage'));
        self::assertFalse(RolePermissions::allows('guest', 'payments.record'));
    }

    public function testGuestIncidentAccessIsLimitedToGuestsAndOperationalStaff(): void
    {
        self::assertTrue(RolePermissions::allows('admin', 'incidents.manage'));
        self::assertTrue(RolePermissions::allows('receptionist', 'incidents.manage'));
        self::assertTrue(RolePermissions::allows('housekeeping', 'incidents.view'));
        self::assertTrue(RolePermissions::allows('maintenance', 'incidents.view'));
        self::assertFalse(RolePermissions::allows('finance', 'incidents.view'));
        self::assertFalse(RolePermissions::allows('guest', 'incidents.manage'));
    }

    public function testOnlyAuthorizedFinanceAndFrontDeskRolesCanRecordPayments(): void
    {
        self::assertTrue(RolePermissions::allows('admin', 'payments.record'));
        self::assertTrue(RolePermissions::allows('receptionist', 'payments.record'));
        self::assertTrue(RolePermissions::allows('finance', 'payments.record'));
        self::assertFalse(RolePermissions::allows('housekeeping', 'payments.record'));
        self::assertFalse(RolePermissions::allows('maintenance', 'payments.record'));
        self::assertFalse(RolePermissions::allows('guest', 'payments.record'));
    }

    public function testUtilityManagementIsLimitedToOperationalRoles(): void
    {
        self::assertTrue(RolePermissions::allows('admin', 'utilities.manage'));
        self::assertTrue(RolePermissions::allows('maintenance', 'utilities.manage'));
        self::assertTrue(RolePermissions::allows('housekeeping', 'utilities.manage'));
        self::assertTrue(RolePermissions::allows('receptionist', 'utilities.view'));
        self::assertTrue(RolePermissions::allows('finance', 'utilities.view'));
        self::assertFalse(RolePermissions::allows('receptionist', 'utilities.manage'));
        self::assertFalse(RolePermissions::allows('finance', 'utilities.manage'));
        self::assertFalse(RolePermissions::allows('guest', 'utilities.view'));
    }

    public function testStockRolesSeparateOperationsFromFinancialApproval(): void
    {
        self::assertTrue(RolePermissions::allows('admin', 'stock.manage'));
        self::assertTrue(RolePermissions::allows('housekeeping', 'stock.manage'));
        self::assertTrue(RolePermissions::allows('maintenance', 'stock.receive'));
        self::assertTrue(RolePermissions::allows('finance', 'stock.orders.approve'));
        self::assertTrue(RolePermissions::allows('finance', 'stock.reports'));
        self::assertFalse(RolePermissions::allows('finance', 'stock.manage'));
        self::assertFalse(RolePermissions::allows('guest', 'stock.view'));
    }

    public function testStaffSchedulePermissionsKeepStaffOnTheirOwnRoster(): void
    {
        self::assertTrue(RolePermissions::allows('admin', 'staff_schedule.publish'));
        self::assertTrue(RolePermissions::allows('receptionist', 'staff_schedule.view_all'));
        self::assertTrue(RolePermissions::allows('housekeeping', 'staff_schedule.view_own'));
        self::assertTrue(RolePermissions::allows('maintenance', 'staff_schedule.requests.create'));
        self::assertFalse(RolePermissions::allows('housekeeping', 'staff_schedule.view_all'));
        self::assertFalse(RolePermissions::allows('housekeeping', 'staff_schedule.publish'));
        self::assertFalse(RolePermissions::allows('finance', 'staff_schedule.view_all'));
        self::assertFalse(RolePermissions::allows('guest', 'staff_schedule.view_own'));
    }

    public function testParkingOperationsAndIncidentsRequireOperationalPermissions(): void
    {
        self::assertTrue(RolePermissions::allows('admin', 'parking.manage'));
        self::assertTrue(RolePermissions::allows('receptionist', 'parking.operations'));
        self::assertTrue(RolePermissions::allows('receptionist', 'parking.incidents.manage'));
        self::assertFalse(RolePermissions::allows('guest', 'parking.operations'));
        self::assertFalse(RolePermissions::allows('finance', 'parking.incidents.manage'));
    }

    public function testGuestExperiencePermissionsSeparateVipAdministrationFromPreparation(): void
    {
        self::assertTrue(RolePermissions::allows('receptionist','guest_experience.manage'));
        self::assertTrue(RolePermissions::allows('housekeeping','guest_experience.view'));
        self::assertTrue(RolePermissions::allows('housekeeping','guest_experience.preparation.view'));
        self::assertTrue(RolePermissions::allows('housekeeping','guest_experience.preparation.update'));
        self::assertFalse(RolePermissions::allows('housekeeping','guest_experience.manage'));
        self::assertFalse(RolePermissions::allows('finance','guest_experience.preparation.view'));
        self::assertFalse(RolePermissions::allows('guest','guest_experience.view'));
    }
}
