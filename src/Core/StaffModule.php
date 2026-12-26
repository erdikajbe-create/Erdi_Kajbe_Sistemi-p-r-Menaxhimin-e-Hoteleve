<?php
declare(strict_types=1);

namespace HotelHub\Core;

use HotelHub\Controllers\Api\AuthApiController;
use HotelHub\Controllers\AuthController;
use HotelHub\Controllers\AuditLogController;
use HotelHub\Controllers\StaffSchedulingController;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Repositories\StaffTaskRepository;
use HotelHub\Repositories\StaffSchedulingRepository;
use HotelHub\Services\AuthService;
use HotelHub\Services\StaffSchedulingService;
use HotelHub\Services\StaffShiftRules;

trait StaffModule
{
    private function registerStaff(Router $router): void
    {
        $this->factories += [
            AuthController::class => fn () => new AuthController($this->authService(), $this->get(UserRepository::class)),
            AuthApiController::class => fn () => new AuthApiController($this->authService()),
            StaffSchedulingController::class => fn () => new StaffSchedulingController(
                $this->get(StaffSchedulingRepository::class),
                new StaffSchedulingService($this->get(StaffSchedulingRepository::class),$this->get(UserRepository::class),new StaffShiftRules(),(string)($this->appConfig['timezone']??'Europe/Belgrade')),
                $this->get(UserRepository::class),(string)($this->appConfig['timezone']??'Europe/Belgrade'),$this->mailer(),
                $this->get(StaffTaskRepository::class),
            ),
            AuditLogController::class => fn () => new AuditLogController($this->get(AuditLogRepository::class)),
        ];

        $this->routes($router, AuthController::class, [
            ['GET', '/verify-email', 'verifyEmail'],
            ['POST', '/admin/staff/{id}', 'updateStaff'],
            ['GET', '/register', 'registerForm'],
            ['POST', '/register', 'register'],
            ['GET', '/login', 'loginForm'],
            ['POST', '/login', 'login'],
            ['POST', '/logout', 'logout'],
            ['GET', '/admin/staff', 'staffIndex'],
            ['POST', '/admin/staff', 'createStaff'],
        ]);
        $this->routes($router, AuthApiController::class, [
            ['GET', '/api/auth/csrf', 'csrf'],
            ['POST', '/api/auth/register', 'register'],
            ['POST', '/api/auth/login', 'login'],
            ['POST', '/api/auth/logout', 'logout'],
            ['GET', '/api/auth/me', 'me'],
        ]);
        $this->routes($router, StaffSchedulingController::class, [
            ['GET','/staff/schedule','index'], ['GET','/staff/schedule/hours.csv','exportHours'],
            ['POST','/staff/schedule/create','createSchedule'], ['POST','/staff/schedule/shifts','addShift'],
            ['POST','/staff/schedule/shifts/{id}/cancel','cancelShift'],
            ['POST','/staff/schedule/copy-week','copyWeek'], ['POST','/staff/schedule/{id}/publish','publish'],
            ['POST','/staff/schedule/requests','createRequest'], ['POST','/staff/schedule/requests/{id}/decide','decideRequest'],
            ['POST','/staff/schedule/{id}/clock','clock'], ['POST','/staff/schedule/settings','saveSettings'],
            ['POST','/staff/schedule/templates','saveTemplate'], ['POST','/staff/schedule/notifications/{id}/ack','acknowledgeNotification'],
            ['POST','/staff/schedule/templates/apply','applyTemplate'],
        ]);
        $this->routes($router, AuditLogController::class, [
            ['GET', '/admin/audit-logs', 'index'],
        ]);
    }

    private function authService(): AuthService
    {
        return $this->auth ??= new AuthService(
            $this->pdo(), $this->get(UserRepository::class), $this->get(GuestRepository::class),
            $this->get(AuditLogRepository::class), $this->mailer(), (string) ($this->appConfig['url'] ?? ''),
        );
    }
}
