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
use HotelHub\Services\StaffTaskService;
use HotelHub\Repositories\StaffTaskRepository;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use HotelHub\Services\EventSpaceOperationsService;

final readonly class RoomOperationsController
{
    public function __construct(
        private RoomOperationsService $operations,
        private RoomOperationsRepository $repository,
        private UserRepository $users,
        private ?StaffTaskService $staffTaskService = null,
        private ?StaffTaskRepository $staffTasks = null,
        private ?EventSpaceOperationsService $eventSpaceService = null,
        private ?EventSpaceOperationsRepository $eventSpaceOperations = null,
    ) {
    }

    public function index(): void
    {
        $user = Auth::requirePermission('operations.view');
        $manageTasks = Auth::can('operations.tasks.manage');
        $filters = $this->operations->maintenanceFilters($_GET);
        $maintenanceScope = $user['role'] === 'maintenance' ? (int) $user['id'] : null;
        $housekeepingFilters = [
            'housekeeping_status' => Input::string($_GET, 'housekeeping_status'),
            'floor' => Input::string($_GET, 'floor'),
            'search' => mb_substr(trim(Input::string($_GET, 'room_search')), 0, 30),
            'arrivals_today' => Input::string($_GET, 'arrivals_today') === '1' ? '1' : '',
        ];
        if (!in_array($housekeepingFilters['housekeeping_status'], ['', 'needs_cleaning', 'in_cleaning', 'ready'], true)) {
            $housekeepingFilters['housekeeping_status'] = '';
        }
        if ($housekeepingFilters['floor'] !== '' && filter_var($housekeepingFilters['floor'], FILTER_VALIDATE_INT) === false) {
            $housekeepingFilters['floor'] = '';
        }
        $rooms = $this->repository->rooms($housekeepingFilters);
        $notReadyRooms = array_values(array_filter($rooms, static fn (array $room): bool =>
            in_array($room['status'], ['maintenance', 'cleaning'], true) || $room['housekeeping_status'] !== 'ready'));
        $eventSpaceFilters = $this->eventSpaceService?->defectFilters($_GET) ?? [];
        $canViewEventHousekeeping = Auth::can('housekeeping.view');
        $canViewEventDefects = Auth::can('maintenance.view');
        Response::html(View::render('operations/index', [
            'title' => 'Operacionet e dhomave',
            'rooms' => $rooms,
            'issues' => $this->repository->maintenanceIssues($filters, $maintenanceScope),
            'maintenanceMetrics' => $this->repository->maintenanceMetrics($filters, $maintenanceScope),
            'maintenanceHistory' => $this->repository->maintenanceHistory($maintenanceScope),
            'maintenanceFilters' => $filters,
            'notReadyRooms' => $notReadyRooms,
            'maintenanceStaff' => array_values(array_filter($this->users->listMaintenanceStaff(), static fn (array $person): bool =>
                $user['role'] !== 'maintenance' || (int) $person['id'] === (int) $user['id'])),
            'history' => $this->repository->housekeepingHistory(),
            'housekeepingFilters' => $housekeepingFilters,
            'staff' => Auth::can('maintenance.report') ? $this->users->listOperationalStaff() : [],
            'canViewHousekeeping' => Auth::can('housekeeping.view'),
            'canManageHousekeeping' => Auth::can('housekeeping.manage'),
            'canViewMaintenance' => Auth::can('maintenance.view'),
            'canReportMaintenance' => Auth::can('maintenance.report'),
            'canManageMaintenance' => Auth::can('maintenance.manage'),
            'canConfigureMaintenance' => $user['role'] === 'admin',
            'tasks' => $this->staffTasks?->tasks($manageTasks ? null : (int) $user['id']) ?? [],
            'shifts' => $this->staffTasks?->shifts($user['role'] === 'admin' ? null : (int) $user['id']) ?? [],
            'canManageTasks' => $manageTasks,
            'canManageShifts' => $user['role'] === 'admin',
            'eventSpaces' => ($canViewEventHousekeeping || $canViewEventDefects) ? ($this->eventSpaceOperations?->spacesWithOperations() ?? []) : [],
            'eventSpaceHousekeepingHistory' => $canViewEventHousekeeping ? ($this->eventSpaceOperations?->housekeepingHistory() ?? []) : [],
            'eventSpaceDefects' => $canViewEventDefects ? ($this->eventSpaceOperations?->defects($eventSpaceFilters) ?? []) : [],
            'eventSpaceDefectMetrics' => $canViewEventDefects ? ($this->eventSpaceOperations?->defectMetrics() ?? []) : [],
            'eventSpaceDefectHistory' => $canViewEventDefects ? ($this->eventSpaceOperations?->defectHistory() ?? []) : [],
            'eventSpaceBookings' => $canViewEventDefects ? ($this->eventSpaceOperations?->recentBookings() ?? []) : [],
            'eventSpaceDefectFilters' => $eventSpaceFilters,
            'eventSpaceMaintenanceStaff' => Auth::can('maintenance.report') ? $this->users->listMaintenanceStaff() : [],
            'canViewEventHousekeeping' => $canViewEventHousekeeping,
            'canManageEventHousekeeping' => Auth::can('housekeeping.manage'),
            'canViewEventDefects' => $canViewEventDefects,
            'canReportEventDefects' => Auth::can('maintenance.report'),
            'canManageEventDefects' => Auth::can('maintenance.manage'),
        ]));
    }

    public function createTask(): void
    {
        $user = Auth::requirePermission('operations.tasks.manage');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->staffTaskService?->createTask($_POST, $user);
            Flash::add('success', 'Detyra u caktua.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/operations');
    }

    public function createShift(): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->staffTaskService?->createShift($_POST, $user);
            Flash::add('success', 'Turni u planifikua.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/operations');
    }

    public function changeTaskStatus(string $id): void
    {
        $user = Auth::requirePermission('operations.view');
        Csrf::verify($_POST['_csrf'] ?? null);
        $updated = $this->staffTasks?->changeStatus(
            (int) $id, Input::string($_POST, 'status'), (int) $user['id'],
            Auth::can('operations.tasks.manage') ? null : (int) $user['id'],
        ) ?? false;
        Flash::add($updated ? 'success' : 'error', $updated ? 'Statusi i detyrës u përditësua.' : 'Detyra nuk mund të përditësohej.');
        Response::redirect('/operations');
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
            $this->operations->createMaintenanceIssue($_POST, (int) $user['id'], $user['role'] === 'admin', $user['role'] === 'maintenance' ? (int) $user['id'] : null);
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
                $user['role'] === 'maintenance' ? (int) $user['id'] : null,
                is_string($_POST['technician_notes'] ?? null) ? trim($_POST['technician_notes']) : null,
            );
            Flash::add('success', 'Statusi i mirëmbajtjes u përditësua.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/operations');
    }

    public function updateMaintenanceIssue(string $id): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verify($_POST['_csrf'] ?? null);
        try {
            $this->operations->updateMaintenanceIssue((int) $id, $_POST, (int) $user['id']);
            Flash::add('success', 'Detajet e raportimit u ruajten.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/operations#maintenance');
    }
}
