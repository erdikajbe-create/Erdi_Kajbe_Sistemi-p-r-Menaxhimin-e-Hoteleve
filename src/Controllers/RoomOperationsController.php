<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Services\RoomOperationsService;

final readonly class RoomOperationsController
{
    public function __construct(
        private RoomOperationsService $operations,
        private RoomOperationsRepository $repository,
        private UserRepository $users,
    ) {
    }

    public function index(): void
    {
        Auth::requirePermission('operations.view');
        Response::html(View::render('operations/index', [
            'title' => 'Operacionet e dhomave',
            'rooms' => $this->repository->rooms(),
            'issues' => $this->repository->maintenanceIssues(),
            'history' => $this->repository->housekeepingHistory(),
            'staff' => Auth::can('maintenance.report') ? $this->users->listOperationalStaff() : [],
            'canViewHousekeeping' => Auth::can('housekeeping.view'),
            'canManageHousekeeping' => Auth::can('housekeeping.manage'),
            'canViewMaintenance' => Auth::can('maintenance.view'),
            'canReportMaintenance' => Auth::can('maintenance.report'),
            'canManageMaintenance' => Auth::can('maintenance.manage'),
        ]));
    }

    public function changeHousekeepingStatus(string $id): void
    {
        $user = Auth::requirePermission('housekeeping.manage');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->operations->changeHousekeepingStatus(
                (int) $id,
                Input::string($_POST, 'status'),
                (int) $user['id'],
            );
            Flash::add('success', 'Statusi i pastrimit u përditësua.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/operations');
    }

    public function createMaintenanceIssue(): void
    {
        $user = Auth::requirePermission('maintenance.report');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->operations->createMaintenanceIssue($_POST, (int) $user['id']);
            Flash::add('success', 'Raportimi i mirëmbajtjes u regjistrua.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/operations');
    }

    public function changeMaintenanceStatus(string $id): void
    {
        $user = Auth::requirePermission('maintenance.manage');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->operations->changeMaintenanceStatus(
                (int) $id,
                Input::string($_POST, 'status'),
                (int) $user['id'],
            );
            Flash::add('success', 'Statusi i mirëmbajtjes u përditësua.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/operations');
    }
}
