<?php

declare(strict_types=1);

namespace HotelHub\Enums;

final class RolePermissions
{
    private const PERMISSIONS = [
        'admin' => ['*'],
        'receptionist' => [
            'reservations.view_all',
            'reservations.manage',
            'payments.record',
            'housekeeping.view',
            'housekeeping.manage',
            'maintenance.view',
            'maintenance.report',
            'operations.view',
            'operations.tasks.manage',
            'guest_requests.manage',
            'incidents.view',
            'incidents.manage',
            'lost_found.manage',
            'facilities.manage',
            'parking.manage',
            'parking.operations',
            'parking.incidents.manage',
            'events.manage',
            'events.payments',
            'utilities.view',
            'stock.view',
            'staff_schedule.view_all',
            'staff_schedule.manage',
            'staff_schedule.publish',
            'staff_schedule.requests.approve',
            'staff_schedule.attendance.manage',
            'staff_schedule.settings',
            'staff_schedule.reports',
            'guest_experience.view',
            'guest_experience.manage',
            'guest_experience.preparation.view',
            'guest_experience.preparation.manage',
            'guest_experience.preparation.update',
        ],
        'housekeeping' => [
            'housekeeping.view',
            'housekeeping.manage',
            'operations.view',
            'incidents.view',
            'incidents.manage',
            'operations.tasks.update_own',
            'lost_found.manage',
            'utilities.view',
            'utilities.manage',
            'stock.view',
            'stock.manage',
            'staff_schedule.view_own',
            'staff_schedule.requests.create',
            'staff_schedule.attendance.self',
            'guest_experience.view',
            'guest_experience.preparation.view',
            'guest_experience.preparation.update',
        ],
        'maintenance' => [
            'maintenance.view',
            'maintenance.report',
            'maintenance.manage',
            'operations.view',
            'incidents.view',
            'incidents.manage',
            'operations.tasks.update_own',
            'lost_found.manage',
            'utilities.view',
            'utilities.manage',
            'stock.view',
            'stock.manage',
            'stock.receive',
            'stock.orders.create',
            'staff_schedule.view_own',
            'staff_schedule.requests.create',
            'staff_schedule.attendance.self',
        ],
        'finance' => [
            'reservations.view_all',
            'payments.view',
            'payments.record',
            'reports.financial',
            'events.financial',
            'events.payments',
            'utilities.view',
            'stock.view',
            'stock.orders.approve',
            'stock.reports',
        ],
    ];

    public static function allows(string $role, string $permission): bool
    {
        $permissions = self::PERMISSIONS[$role] ?? [];

        return in_array('*', $permissions, true) || in_array($permission, $permissions, true);
    }

    /**
     * @return list<string>
     */
    public static function roles(): array
    {
        return array_keys(self::PERMISSIONS);
    }
}
