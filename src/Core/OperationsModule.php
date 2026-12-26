<?php
declare(strict_types=1);

namespace HotelHub\Core;

use HotelHub\Controllers\Api\DashboardApiController;
use HotelHub\Controllers\Api\RoomApiController;
use HotelHub\Controllers\DashboardController;
use HotelHub\Controllers\RoomController;
use HotelHub\Controllers\RoomOperationsController;
use HotelHub\Controllers\RoomTypeController;
use HotelHub\Controllers\ServiceController;
use HotelHub\Controllers\LocaleController;
use HotelHub\Controllers\GuestRequestController;
use HotelHub\Controllers\GuestIncidentController;
use HotelHub\Controllers\HotelOperationsController;
use HotelHub\Controllers\GuestFacilitiesController;
use HotelHub\Controllers\HotelMapController;
use HotelHub\Controllers\AppointmentController;
use HotelHub\Controllers\UtilityController;
use HotelHub\Controllers\StockController;
use HotelHub\Repositories\DashboardRepository;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Repositories\StaffTaskRepository;
use HotelHub\Repositories\GuestRequestRepository;
use HotelHub\Repositories\GuestIncidentRepository;
use HotelHub\Repositories\HotelOperationsRepository;
use HotelHub\Repositories\GuestFacilitiesRepository;
use HotelHub\Repositories\HotelMapRepository;
use HotelHub\Repositories\AppointmentRepository;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use HotelHub\Repositories\UtilityRepository;
use HotelHub\Repositories\StockRepository;
use HotelHub\Services\RoomManagementService;
use HotelHub\Services\RoomOperationsService;
use HotelHub\Services\ServiceCatalogService;
use HotelHub\Services\StaffTaskService;
use HotelHub\Services\RoomImageStorage;
use HotelHub\Services\EventSpaceOperationsService;
use HotelHub\Services\UtilityConsumptionCalculator;
use HotelHub\Services\UtilityManagementService;

trait OperationsModule
{
    private function registerOperations(Router $router): void
    {
        $this->factories += [
            RoomController::class => fn () => new RoomController($this->roomManagementService(), $this->get(RoomRepository::class)),
            RoomTypeController::class => fn () => new RoomTypeController($this->roomManagementService(), $this->get(RoomTypeRepository::class), new RoomImageStorage()),
            RoomOperationsController::class => fn () => new RoomOperationsController(
                new RoomOperationsService(
                    $this->pdo(),
                    $this->get(RoomOperationsRepository::class),
                    $this->get(AuditLogRepository::class),
                    $this->reservationNotifications(),
                ),
                $this->get(RoomOperationsRepository::class),
                $this->get(UserRepository::class),
                new StaffTaskService($this->get(StaffTaskRepository::class), $this->get(RoomRepository::class), $this->get(UserRepository::class)),
                $this->get(StaffTaskRepository::class),
                new EventSpaceOperationsService($this->pdo(), $this->get(EventSpaceOperationsRepository::class), $this->get(AuditLogRepository::class)),
                $this->get(EventSpaceOperationsRepository::class),
            ),
            RoomApiController::class => fn () => new RoomApiController(
                $this->availabilityService(), $this->roomManagementService(),
                $this->get(RoomRepository::class), $this->get(RoomTypeRepository::class),
            ),
            HotelOperationsController::class => fn () => new HotelOperationsController(
                $this->get(HotelOperationsRepository::class), $this->get(RoomRepository::class),
            ),
            GuestFacilitiesController::class => fn () => new GuestFacilitiesController(
                $this->get(GuestFacilitiesRepository::class), $this->reservationService(),
            ),
            HotelMapController::class => fn () => new HotelMapController($this->get(HotelMapRepository::class), $this->appConfig['hotel'] ?? []),
            GuestRequestController::class => fn () => new GuestRequestController(
                $this->get(GuestRequestRepository::class), $this->reservationService(), $this->get(UserRepository::class),
            ),
            GuestIncidentController::class => fn () => new GuestIncidentController(
                $this->get(GuestIncidentRepository::class), $this->get(UserRepository::class), $this->get(AuditLogRepository::class),
            ),
            AppointmentController::class => fn () => new AppointmentController(
                $this->get(AppointmentRepository::class), $this->get(ServiceRepository::class), $this->reservationService(),
            ),
            ServiceController::class => fn () => new ServiceController(
                new ServiceCatalogService($this->get(ServiceRepository::class)), $this->get(ServiceRepository::class),
            ),
            UtilityController::class => fn () => new UtilityController(
                $this->get(UtilityRepository::class),
                new UtilityManagementService($this->get(UtilityRepository::class), new UtilityConsumptionCalculator(), $this->mailer(), $this->get(StaffTaskRepository::class)),
                $this->get(UserRepository::class),
            ),
            StockController::class => fn () => new StockController($this->get(StockRepository::class)),
            DashboardController::class => fn () => new DashboardController($this->get(DashboardRepository::class)),
            DashboardApiController::class => fn () => new DashboardApiController($this->get(DashboardRepository::class)),
            LocaleController::class => fn () => new LocaleController(),
        ];

        $this->routes($router, RoomController::class, [
            ['GET', '/rooms', 'index'],
            ['POST', '/rooms', 'create'],
            ['POST', '/rooms/{id}', 'update'],
            ['POST', '/rooms/{id}/status', 'updateStatus'],
            ['POST', '/rooms/{id}/delete', 'delete'],
        ]);
        $this->routes($router, RoomTypeController::class, [
            ['GET', '/admin/room-types', 'index'],
            ['POST', '/admin/room-types', 'create'],
            ['POST', '/admin/room-types/{id}', 'update'],
            ['POST', '/admin/room-types/{id}/delete', 'delete'],
            ['POST', '/admin/amenities', 'createAmenity'],
            ['POST', '/admin/amenities/{id}', 'updateAmenity'],
            ['POST', '/admin/amenities/{id}/delete', 'deleteAmenity'],
        ]);
        $this->routes($router, RoomOperationsController::class, [
            ['GET', '/operations', 'index'],
            ['POST', '/rooms/{id}/housekeeping', 'changeHousekeepingStatus'],
            ['POST', '/maintenance', 'createMaintenanceIssue'],
            ['POST', '/maintenance/{id}/status', 'changeMaintenanceStatus'],
            ['POST', '/maintenance/{id}/update', 'updateMaintenanceIssue'],
            ['POST', '/staff-tasks', 'createTask'],
            ['POST', '/staff-tasks/{id}/status', 'changeTaskStatus'],
            ['POST', '/staff-shifts', 'createShift'],
        ]);
        $this->routes($router, RoomApiController::class, [
            ['GET', '/api/availability', 'availability'],
            ['GET', '/api/availability/rooms', 'availabilityRooms'],
            ['GET', '/api/room-types', 'types'],
            ['POST', '/api/room-types', 'createType'],
            ['PATCH', '/api/room-types/{id}', 'updateType'],
            ['DELETE', '/api/room-types/{id}', 'deleteType'],
            ['GET', '/api/rooms', 'rooms'],
            ['POST', '/api/rooms', 'createRoom'],
            ['PATCH', '/api/rooms/{id}/status', 'updateStatus'],
        ]);
        $this->routes($router, HotelOperationsController::class, [
            ['GET', '/operations/inventory', 'index'],
            ['POST', '/operations/inventory', 'saveInventory'],
            ['POST', '/operations/lost-found', 'reportLostFound'],
            ['POST', '/operations/lost-found/{id}', 'updateLostFound'],
        ]);
        $this->routes($router, GuestFacilitiesController::class, [
            ['GET', '/operations/facilities', 'index'],
            ['GET', '/operations/facilities/parking.csv', 'exportParking'],
            ['POST', '/operations/facilities/parking-spaces', 'createSpace'],
            ['POST', '/operations/facilities/parking/{id}', 'assignParking'],
            ['POST', '/operations/facilities/parking/{id}/movement', 'movement'],
            ['POST', '/operations/facilities/parking-spaces/status', 'updateSpaceStatus'],
            ['POST', '/operations/facilities/parking-rates', 'saveParkingRates'],
            ['POST', '/operations/facilities/parking-incidents', 'reportIncident'],
            ['POST', '/operations/facilities/transport/{id}', 'updateTransport'],
            ['POST', '/reservations/{id}/parking', 'requestParking'],
            ['POST', '/reservations/{id}/transport', 'requestTransport'],
        ]);
        $this->routes($router, HotelMapController::class, [
            ['GET', '/map', 'index'], ['POST', '/admin/map', 'save'], ['POST', '/admin/map/{id}/delete', 'delete'],
        ]);
        $this->routes($router, GuestRequestController::class, [
            ['GET', '/requests', 'index'], ['POST', '/requests', 'store'], ['POST', '/requests/{id}', 'update'],
        ]);
        $this->routes($router, GuestIncidentController::class, [
            ['GET', '/incidents', 'index'], ['POST', '/incidents', 'store'],
            ['POST', '/incidents/{id}/comments', 'comment'], ['POST', '/incidents/{id}/update', 'update'],
        ]);
        $this->routes($router, AppointmentController::class, [
            ['GET', '/operations/appointments', 'index'],
            ['POST', '/operations/appointments/slots', 'createSlot'],
            ['POST', '/operations/appointments/{id}/status', 'updateStatus'],
            ['POST', '/reservations/{id}/appointments', 'book'],
        ]);
        $this->routes($router, ServiceController::class, [
            ['GET', '/admin/services', 'index'],
            ['POST', '/admin/services', 'create'],
            ['POST', '/admin/services/{id}', 'update'],
        ]);
        $this->routes($router, UtilityController::class, [
            ['GET', '/utilities', 'index'], ['GET', '/utilities/export.csv', 'exportCsv'],
            ['POST', '/utilities/meters', 'saveMeter'], ['POST', '/utilities/readings', 'addReading'],
            ['POST', '/utilities/readings/import/preview', 'previewCsv'], ['POST', '/utilities/readings/import/commit', 'commitCsv'],
            ['POST', '/utilities/readings/{id}/correct', 'correctReading'], ['POST', '/utilities/meters/{id}/replace', 'replaceMeter'],
            ['POST', '/utilities/calculate', 'calculate'], ['POST', '/utilities/tariffs', 'saveTariff'],
            ['POST', '/utilities/budgets', 'saveBudget'], ['POST', '/utilities/alerts/{id}', 'updateAlert'],
            ['POST', '/utilities/thresholds', 'saveThreshold'],
        ]);
        $this->routes($router, StockController::class, [
            ['GET', '/stock', 'index'], ['GET', '/stock/export.csv', 'exportCsv'],
            ['POST', '/stock/categories', 'createCategory'], ['POST', '/stock/warehouses', 'createWarehouse'],
            ['POST', '/stock/suppliers', 'createSupplier'], ['POST', '/stock/items', 'createItem'],
            ['POST', '/stock/movements', 'movement'], ['POST', '/stock/transfers', 'transfer'],
            ['POST', '/stock/counts', 'physicalCount'],
            ['POST', '/stock/orders', 'createOrder'], ['POST', '/stock/orders/{id}/status', 'orderStatus'],
            ['POST', '/stock/orders/{id}/lines/{line}/receive', 'receive'],
        ]);
        $this->routes($router, DashboardController::class, [
            ['GET', '/dashboard', 'index'],
        ]);
        $this->routes($router, DashboardApiController::class, [
            ['GET', '/api/dashboard/stats', 'stats'],
        ]);
        $this->routes($router, LocaleController::class, [['POST', '/language', 'change']]);
    }

    private function roomManagementService(): RoomManagementService
    {
        return $this->roomManagement ??= new RoomManagementService(
            $this->pdo(), $this->get(RoomRepository::class), $this->get(RoomOperationsRepository::class),
            $this->get(RoomTypeRepository::class), $this->roomDomainEvents(),
        );
    }

    private function roomDomainEvents(): DomainEvents
    {
        if ($this->roomDomainEvents !== null) return $this->roomDomainEvents;
        $events = new DomainEvents();
        $waitlist = $this->waitlistNotifications();
        self::registerRoomDomainListeners($events, $this->pdo(), $waitlist->roomTypeInventoryChanged(...), new RoomImageStorage());
        return $this->roomDomainEvents = $events;
    }
}
