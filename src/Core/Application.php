<?php

declare(strict_types=1);

namespace HotelHub\Core;

use HotelHub\Controllers\Api\AuthApiController;
use HotelHub\Controllers\Api\AssistantApiController;
use HotelHub\Controllers\Api\StripeWebhookController;
use HotelHub\Controllers\Api\DashboardApiController;
use HotelHub\Controllers\Api\ReservationApiController;
use HotelHub\Controllers\Api\RoomApiController;
use HotelHub\Controllers\AuthController;
use HotelHub\Controllers\AvailabilityController;
use HotelHub\Controllers\BookingController;
use HotelHub\Controllers\DashboardController;
use HotelHub\Controllers\RoomController;
use HotelHub\Controllers\RoomOperationsController;
use HotelHub\Controllers\RoomTypeController;
use HotelHub\Controllers\PublicRoomTypeController;
use HotelHub\Controllers\ReservationController;
use HotelHub\Controllers\ServiceController;
use HotelHub\Controllers\AccountController;
use HotelHub\Controllers\AuditLogController;
use HotelHub\Controllers\LocaleController;
use HotelHub\Controllers\ReportController;
use HotelHub\Controllers\EventFinancialReportController;
use HotelHub\Repositories\EventFinancialRepository;
use HotelHub\Controllers\ReviewController;
use HotelHub\Controllers\StripePaymentController;
use HotelHub\Controllers\PromotionController;
use HotelHub\Controllers\PricingRuleController;
use HotelHub\Controllers\WaitlistController;
use HotelHub\Controllers\GuestRequestController;
use HotelHub\Controllers\GuestIncidentController;
use HotelHub\Controllers\GuestHistoryController;
use HotelHub\Controllers\GuestExperienceController;
use HotelHub\Controllers\HotelOperationsController;
use HotelHub\Controllers\GuestFacilitiesController;
use HotelHub\Controllers\HotelMapController;
use HotelHub\Controllers\AppointmentController;
use HotelHub\Controllers\GiftVoucherController;
use HotelHub\Controllers\SurveyController;
use HotelHub\Controllers\UtilityController;
use HotelHub\Controllers\StockController;
use HotelHub\Controllers\StaffSchedulingController;
use HotelHub\Controllers\EventManagementController;
use HotelHub\Controllers\EventSpaceOperationsController;
use HotelHub\Repositories\DashboardRepository;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Repositories\ReportRepository;
use HotelHub\Repositories\ReviewRepository;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Repositories\PromotionRepository;
use HotelHub\Repositories\WaitlistRepository;
use HotelHub\Repositories\StaffTaskRepository;
use HotelHub\Repositories\GuestRequestRepository;
use HotelHub\Repositories\GuestIncidentRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\GuestExperienceRepository;
use HotelHub\Repositories\HotelOperationsRepository;
use HotelHub\Repositories\GuestFacilitiesRepository;
use HotelHub\Repositories\HotelMapRepository;
use HotelHub\Repositories\AppointmentRepository;
use HotelHub\Repositories\GiftVoucherRepository;
use HotelHub\Repositories\StayEventRepository;
use HotelHub\Repositories\PricingRuleRepository;
use HotelHub\Repositories\MessageDeliveryRepository;
use HotelHub\Repositories\EmailDeliveryRepository;
use HotelHub\Repositories\SurveyRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use HotelHub\Repositories\EventOfferRepository;
use HotelHub\Repositories\UtilityRepository;
use HotelHub\Repositories\StockRepository;
use HotelHub\Repositories\StaffSchedulingRepository;
use HotelHub\Services\AuthService;
use HotelHub\Services\AvailabilityService;
use HotelHub\Services\RoomManagementService;
use HotelHub\Services\RoomOperationsService;
use HotelHub\Services\ReservationService;
use HotelHub\Services\InvoiceService;
use HotelHub\Services\ServiceCatalogService;
use HotelHub\Services\HotelAssistantService;
use HotelHub\Services\ReservationNotificationService;
use HotelHub\Services\WaitlistService;
use HotelHub\Services\WaitlistNotificationService;
use HotelHub\Services\StaffTaskService;
use HotelHub\Services\SmtpMailer;
use HotelHub\Services\TwilioMessagingService;
use HotelHub\Services\PricingRuleService;
use HotelHub\Services\PricingService;
use HotelHub\Services\RoomImageStorage;
use HotelHub\Services\EventManagementService;
use HotelHub\Services\EventSpaceOperationsService;
use HotelHub\Services\EventSpaceImageStorage;
use HotelHub\Services\EventOfferService;
use HotelHub\Services\PrivateEventDocumentStorage;
use HotelHub\Services\UtilityConsumptionCalculator;
use HotelHub\Services\UtilityManagementService;
use HotelHub\Services\StaffSchedulingService;
use HotelHub\Services\StaffShiftRules;
use PDO;

/**
 * Lidh rrugët me controller-ët dhe ndërton objektet (një container i vogël manual).
 * Objektet krijohen vetëm kur nevojiten, që faqet pa databazë të mos hapin lidhje.
 */
final class Application
{
    private ?PDO $pdo = null;
    private ?AuthService $auth = null;
    private ?AvailabilityService $availability = null;
    private ?RoomManagementService $roomManagement = null;
    private ?DomainEvents $roomDomainEvents = null;
    /** @var array<class-string, object> */
    private array $instances = [];

    /** Register the transactional room-domain listeners in the application's single wiring point. */
    public static function registerRoomDomainListeners(
        DomainEvents $events,
        PDO $pdo,
        ?callable $roomTypeInventoryChanged = null,
        ?RoomImageStorage $images = null,
    ): void {
        $audit = new AuditLogRepository($pdo);
        $rooms = new RoomRepository($pdo);
        $types = new RoomTypeRepository($pdo);
        $images ??= new RoomImageStorage();
        $entities = ['room' => 'room', 'room_type' => 'room_type', 'amenity' => 'amenity'];
        foreach ($entities as $prefix => $entity) {
            foreach (['created', 'updated', 'deleted', 'status_changed'] as $suffix) {
                $event = $prefix . '.' . $suffix;
                if ($prefix === 'amenity' && $suffix === 'status_changed') continue;
                if ($prefix !== 'room' && $suffix === 'status_changed') continue;
                $events->on($event, static function (array $payload) use ($audit, $entity, $event): void {
                    $audit->record(
                        isset($payload['actor_id']) ? (int) $payload['actor_id'] : null,
                        $event,
                        $entity,
                        (int) $payload['id'],
                        $payload['before'] ?? null,
                        $payload['after'] ?? null,
                    );
                });
            }
        }
        $events->on('room.created', static function (array $payload) use ($pdo): void {
            $statement = $pdo->prepare("INSERT IGNORE INTO room_housekeeping (room_id, status) VALUES (:id, 'ready')");
            $statement->execute(['id' => $payload['id']]);
        });
        $events->on('room.deleted', static function (array $payload) use ($rooms): void {
            $rooms->deleteDependents((int) $payload['id']);
        });
        $events->on('room_type.deleted', static function (array $payload) use ($types): void {
            $types->removeTypeAmenityLinks((int) $payload['id']);
            $types->disableTypeDependents((int) $payload['id']);
        });
        $events->on('amenity.deleted', static function (array $payload) use ($types): void {
            $types->removeAmenityLinks((int) $payload['id']);
        });

        foreach (['room.created', 'room.updated', 'room.status_changed', 'room_type.updated'] as $event) {
            $events->onAfterCommit($event, static function (array $payload) use ($roomTypeInventoryChanged, $event): void {
                if ($roomTypeInventoryChanged === null) return;
                $typeIds = [];
                if ($event === 'room.created') $typeIds[] = (int) $payload['after']['room_type_id'];
                elseif ($event === 'room_type.updated') $typeIds[] = (int) $payload['id'];
                elseif ($event === 'room.status_changed') {
                    if (($payload['after']['status'] ?? '') === 'available') $typeIds[] = (int) $payload['after']['room_type_id'];
                } else {
                    $beforeType = (int) ($payload['before']['room_type_id'] ?? 0);
                    $afterType = (int) ($payload['after']['room_type_id'] ?? 0);
                    if ($beforeType !== $afterType) $typeIds = [$beforeType, $afterType];
                }
                foreach (array_unique(array_filter($typeIds)) as $typeId) $roomTypeInventoryChanged($typeId);
            });
        }
        foreach (['room_type.updated', 'room_type.deleted'] as $event) {
            $events->onAfterCommit($event, static function (array $payload) use ($types, $images, $event): void {
                $oldPath = $payload['before']['image_path'] ?? null;
                $newPath = $event === 'room_type.deleted' ? null : ($payload['after']['image_path'] ?? null);
                if (is_string($oldPath) && $oldPath !== '' && $oldPath !== $newPath && !$types->imagePathInUse($oldPath)) {
                    $images->delete($oldPath);
                }
            });
        }
    }

    /**
     * @param array{host: string, port: string, database: string, username: string, password: string} $databaseConfig
     */
    public function __construct(
        private readonly array $databaseConfig,
        private readonly array $openAiConfig = [],
        private readonly array $smtpConfig = [],
        private readonly array $stripeConfig = [],
        private readonly array $appConfig = [],
        private readonly array $messagingConfig = [],
    )
    {
    }

    public function router(): Router
    {
        $router = new Router();
        $router->get('/', static function (): void {
            $config = require dirname(__DIR__, 2) . '/config/config.php';
            $pdo = Database::connect($config['database']);
            Response::html(View::render('home', [
                'title' => 'Hotel Erdi',
                'user' => Auth::user(),
                'roomTypes' => (new RoomTypeRepository($pdo))->publicAll(),
                'services' => (new ServiceRepository($pdo))->all(true),
                'reviews' => (new ReviewRepository($pdo))->all(true, 6),
                'hotelLocation' => $config['hotel'] ?? [],
            ]));
        });

        $this->routes($router, PublicRoomTypeController::class, [
            ['GET', '/room-types', 'index'],
            ['GET', '/room-types/{id}', 'show'],
        ]);

        // ---------------------------------------------------------------- faqet HTML
        $this->routes($router, AuthController::class, [
            ['GET', '/register', 'registerForm'],
            ['POST', '/register', 'register'],
            ['GET', '/login', 'loginForm'],
            ['POST', '/login', 'login'],
            ['POST', '/logout', 'logout'],
            ['GET', '/admin/staff', 'staffIndex'],
            ['POST', '/admin/staff', 'createStaff'],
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
        $this->routes($router, RoomController::class, [
            ['GET', '/rooms', 'index'],
            ['POST', '/rooms', 'create'],
            ['POST', '/rooms/{id}', 'update'],
            ['POST', '/rooms/{id}/status', 'updateStatus'],
            ['POST', '/rooms/{id}/delete', 'delete'],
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
        $this->routes($router, EventSpaceOperationsController::class, [
            ['POST', '/operations/event-spaces/{id}/housekeeping', 'updateHousekeeping'],
            ['POST', '/operations/event-space-defects', 'createDefect'],
            ['POST', '/operations/event-space-defects/{id}', 'updateDefect'],
            ['GET', '/operations/event-space-defects.csv', 'exportDefects'],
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
        $this->routes($router, AppointmentController::class, [
            ['GET', '/operations/appointments', 'index'],
            ['POST', '/operations/appointments/slots', 'createSlot'],
            ['POST', '/operations/appointments/{id}/status', 'updateStatus'],
            ['POST', '/reservations/{id}/appointments', 'book'],
        ]);
        $this->routes($router, EventManagementController::class, [
            ['GET', '/admin/events', 'index'], ['GET', '/admin/events.csv', 'exportCsv'], ['GET', '/admin/events/{id}/print', 'printable'], ['GET', '/admin/events/{id}/confirmation.pdf', 'confirmationPdf'],
            ['POST', '/admin/events/spaces', 'createSpace'], ['POST', '/admin/events/spaces/{id}', 'updateSpace'],
            ['POST', '/admin/events/resources', 'createResource'], ['POST', '/admin/events/catering', 'createPackage'], ['POST', '/admin/events/vendors', 'createVendor'],
            ['POST', '/admin/events/bookings', 'createBooking'], ['POST', '/admin/events/bookings/{id}/status', 'updateStatus'],
            ['POST', '/admin/events/bookings/{id}/payments', 'payment'], ['POST', '/admin/events/bookings/{id}/tasks', 'addTask'],
            ['POST', '/admin/events/tasks/{id}/status', 'taskStatus'], ['POST', '/admin/events/bookings/{id}/staff', 'assignStaff'],
            ['POST', '/admin/events/bookings/{id}/orders', 'vendorOrder'], ['POST', '/admin/events/orders/{id}/status', 'orderStatus'],
            ['POST', '/admin/events/bookings/{id}/costs', 'cost'], ['POST', '/admin/events/bookings/{id}/post-event', 'postEvent'],
            ['POST', '/admin/events/blocks', 'blockSpace'],
            ['POST', '/admin/events/bookings/{id}/offers', 'createOffer'], ['POST', '/admin/events/offers/{id}/send', 'sendOffer'],
            ['POST', '/admin/events/offers/{id}/contracts', 'createContract'], ['POST', '/admin/events/bookings/{id}/documents', 'uploadEventDocument'],
            ['GET', '/admin/events/documents/{id}', 'downloadEventDocument'], ['GET', '/admin/events/offers/{id}/pdf', 'offerPdf'],
            ['GET', '/admin/events/offers/{id}/contract.pdf', 'contractPdf'], ['GET', '/admin/events/contracts/{id}', 'contractVersionPdf'], ['POST', '/admin/events/bookings/{id}/installments', 'createInstallment'],
            ['POST', '/admin/events/offer-templates', 'saveOfferTemplate'], ['POST', '/admin/events/offer-templates/{id}', 'updateOfferTemplate'],
            ['GET', '/events/offers/{id}', 'viewOffer'], ['POST', '/events/offers/{id}/respond', 'respondToOffer'], ['GET', '/events/offers/{id}/pdf', 'offerPdf'],
        ]);
        $this->routes($router, BookingController::class, [
            ['GET', '/book', 'options'],
            ['GET', '/events/request', 'eventRequest'],
            ['GET', '/events/availability', 'checkEventAvailability'],
            ['POST', '/events/request', 'submitEventRequest'],
        ]);
        $this->routes($router, AvailabilityController::class, [
            ['GET', '/availability', 'index'],
            ['GET', '/api/availability/free-rooms', 'freeRooms'],
        ]);
        $this->routes($router, WaitlistController::class, [
            ['POST', '/waitlist', 'store'],
            ['GET', '/admin/waitlist', 'index'],
        ]);
        $this->routes($router, GuestRequestController::class, [
            ['GET', '/requests', 'index'], ['POST', '/requests', 'store'], ['POST', '/requests/{id}', 'update'],
        ]);
        $this->routes($router, GuestIncidentController::class, [
            ['GET', '/incidents', 'index'], ['POST', '/incidents', 'store'],
            ['POST', '/incidents/{id}/comments', 'comment'], ['POST', '/incidents/{id}/update', 'update'],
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
        $this->routes($router, GuestHistoryController::class, [['GET', '/admin/guests/{id}', 'show']]);
        $this->routes($router, GuestExperienceController::class, [
            ['GET','/operations/guest-experience','index'],
            ['POST','/reservations/{id}/vip','markReservationVip'],
            ['POST','/admin/guests/{id}/vip','markGuestVip'],
            ['GET','/reservations/{id}/preparation','preparation'],
            ['POST','/reservations/{id}/preparation/generate','generatePreparation'],
            ['POST','/operations/guest-preparation/{id}','updateTask'],
        ]);
        $this->routes($router, ReservationController::class, [
            ['GET', '/reservations', 'index'],
            ['GET', '/reservations/export.csv', 'exportCsv'],
            ['GET', '/reservations/create', 'create'],
            ['POST', '/reservations', 'store'],
            ['GET', '/reservations/{id}', 'show'],
            ['GET', '/reservations/{id}/edit', 'edit'],
            ['POST', '/reservations/{id}/edit', 'update'],
            ['POST', '/reservations/{id}/confirm', 'confirm'],
            ['POST', '/reservations/{id}/reject', 'reject'],
            ['POST', '/reservations/{id}/cancel', 'cancel'],
            ['POST', '/reservations/{id}/no-show', 'markNoShow'],
            ['POST', '/reservations/{id}/check-in', 'checkIn'],
            ['POST', '/reservations/{id}/check-out', 'checkOut'],
            ['POST', '/reservations/{id}/services', 'addService'],
            ['POST', '/reservations/{id}/payments', 'addPayment'],
            ['POST', '/reservations/{id}/gift-voucher', 'redeemVoucher'],
        ]);
        $this->routes($router, ServiceController::class, [
            ['GET', '/admin/services', 'index'],
            ['POST', '/admin/services', 'create'],
            ['POST', '/admin/services/{id}', 'update'],
        ]);
        $this->routes($router, PromotionController::class, [
            ['GET', '/admin/promotions', 'index'],
            ['POST', '/admin/promotions', 'create'],
            ['POST', '/admin/promotions/{id}/toggle', 'toggle'],
        ]);
        $this->routes($router, PricingRuleController::class, [
            ['GET', '/admin/pricing', 'index'],
            ['POST', '/admin/pricing', 'create'],
            ['POST', '/admin/pricing/{id}', 'update'],
            ['POST', '/admin/pricing/{id}/toggle', 'toggle'],
        ]);
        $this->routes($router, GiftVoucherController::class, [
            ['GET', '/admin/vouchers', 'index'], ['POST', '/admin/vouchers', 'create'],
        ]);
        $this->routes($router, SurveyController::class, [['GET', '/survey/{token}', 'show'], ['POST', '/survey/{token}', 'submit']]);
        $this->routes($router, DashboardController::class, [
            ['GET', '/dashboard', 'index'],
        ]);
        $this->routes($router, AccountController::class, [['GET', '/account', 'index'], ['POST', '/account/preferences', 'updatePreferences'], ['POST','/account/stay-preferences','updateStayPreferences']]);
        $this->routes($router, EventFinancialReportController::class, [
            ['GET', '/admin/reports/events', 'index'],
            ['GET', '/admin/reports/events.csv', 'exportCsv'],
            ['GET', '/admin/reports/events/print', 'printable'],
        ]);
        $this->routes($router, ReportController::class, [
            ['GET', '/admin/reports', 'index'], ['GET', '/admin/reports.csv', 'exportCsv'], ['GET', '/admin/reports.pdf', 'exportPdf'],
        ]);
        $this->routes($router, AuditLogController::class, [
            ['GET', '/admin/audit-logs', 'index'],
        ]);
        $this->routes($router, ReviewController::class, [
            ['GET', '/admin/reviews', 'index'], ['POST', '/reservations/{id}/review', 'submit'],
            ['POST', '/admin/reviews/{id}/approve', 'approve'],
        ]);
        $this->routes($router, LocaleController::class, [['POST', '/language', 'change']]);
        $this->routes($router, StripePaymentController::class, [['POST', '/payments/stripe/checkout', 'checkout']]);

        // ---------------------------------------------------------------- JSON /api
        $this->routes($router, AuthApiController::class, [
            ['GET', '/api/auth/csrf', 'csrf'],
            ['POST', '/api/auth/register', 'register'],
            ['POST', '/api/auth/login', 'login'],
            ['POST', '/api/auth/logout', 'logout'],
            ['GET', '/api/auth/me', 'me'],
        ]);
        $this->routes($router, StripeWebhookController::class, [['POST', '/webhooks/stripe', 'handle']]);
        $this->routes($router, AssistantApiController::class, [
            ['POST', '/api/assistant/chat', 'chat'],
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
        $this->routes($router, ReservationApiController::class, [
            ['GET', '/api/reservations', 'index'],
            ['POST', '/api/reservations', 'store'],
            ['GET', '/api/reservations/{id}', 'show'],
            ['POST', '/api/reservations/{id}/confirm', 'confirm'],
            ['POST', '/api/reservations/{id}/cancel', 'cancel'],
            ['POST', '/api/reservations/{id}/no-show', 'markNoShow'],
            ['POST', '/api/reservations/{id}/check-in', 'checkIn'],
            ['POST', '/api/reservations/{id}/check-out', 'checkOut'],
            ['POST', '/api/reservations/{id}/services', 'addService'],
            ['POST', '/api/reservations/{id}/payments', 'addPayment'],
            ['GET', '/api/reservations/{id}/invoice', 'invoice'],
        ]);
        $this->routes($router, DashboardApiController::class, [
            ['GET', '/api/dashboard/stats', 'stats'],
        ]);


        return $router;
    }

    /**
     * @param class-string $controller
     * @param list<array{0: string, 1: string, 2: string}> $routes
     */
    private function routes(Router $router, string $controller, array $routes): void
    {
        foreach ($routes as [$method, $path, $action]) {
            $handler = function (string ...$parameters) use ($controller, $action): void {
                $this->controller($controller)->{$action}(...$parameters);
            };

            match ($method) {
                'GET' => $router->get($path, $handler),
                'POST' => $router->post($path, $handler),
                'PATCH' => $router->patch($path, $handler),
                'DELETE' => $router->delete($path, $handler),
                default => throw new \InvalidArgumentException('Unsupported route method: ' . $method),
            };
        }
    }

    private function controller(string $class): object
    {
        return match ($class) {
            AuthController::class => new AuthController($this->authService(), $this->get(UserRepository::class)),
            RoomController::class => new RoomController($this->roomManagementService(), $this->get(RoomRepository::class)),
            RoomOperationsController::class => new RoomOperationsController(
                new RoomOperationsService(
                    $this->pdo(),
                    $this->get(RoomOperationsRepository::class),
                    $this->get(AuditLogRepository::class),
                    new ReservationNotificationService(
                        $this->get(ReservationRepository::class),
                        new SmtpMailer($this->smtpConfig + [
                            'host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from' => '', 'from_name' => 'Hotel Erdi',
                        ]),
                        $this->get(GuestPreferenceRepository::class),
                        new TwilioMessagingService($this->messagingConfig),
                        $this->get(MessageDeliveryRepository::class),
                        $this->get(SurveyRepository::class),
                        (string) ($this->appConfig['url'] ?? ''),
                        $this->get(EmailDeliveryRepository::class),
                    ),
                ),
                $this->get(RoomOperationsRepository::class),
                $this->get(UserRepository::class),
                new StaffTaskService($this->get(StaffTaskRepository::class), $this->get(RoomRepository::class), $this->get(UserRepository::class)),
                $this->get(StaffTaskRepository::class),
                new EventSpaceOperationsService($this->pdo(), $this->get(EventSpaceOperationsRepository::class), $this->get(AuditLogRepository::class)),
                $this->get(EventSpaceOperationsRepository::class),
            ),
            EventSpaceOperationsController::class => new EventSpaceOperationsController(
                new EventSpaceOperationsService($this->pdo(), $this->get(EventSpaceOperationsRepository::class), $this->get(AuditLogRepository::class)),
                $this->get(EventSpaceOperationsRepository::class),
            ),
            RoomTypeController::class => new RoomTypeController($this->roomManagementService(), $this->get(RoomTypeRepository::class), new RoomImageStorage()),
            PublicRoomTypeController::class => new PublicRoomTypeController($this->get(RoomTypeRepository::class)),
            AvailabilityController::class => new AvailabilityController($this->availabilityService(), $this->get(RoomTypeRepository::class)),
            BookingController::class => new BookingController(
                new EventManagementService(new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)), new EventSpaceImageStorage(), (string)($this->appConfig['timezone'] ?? 'Europe/Belgrade'), null, new SmtpMailer($this->smtpConfig + ['host'=>'','port'=>587,'username'=>'','password'=>'','encryption'=>'tls','from'=>'','from_name'=>'Hotel Erdi'])),
                new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)),
            ),
            WaitlistController::class => new WaitlistController(
                new WaitlistService($this->get(WaitlistRepository::class), $this->get(RoomTypeRepository::class)),
            ),
            HotelOperationsController::class => new HotelOperationsController(
                $this->get(HotelOperationsRepository::class), $this->get(RoomRepository::class),
            ),
            GuestFacilitiesController::class => new GuestFacilitiesController(
                $this->get(GuestFacilitiesRepository::class), $this->reservationService(),
            ),
            HotelMapController::class => new HotelMapController($this->get(HotelMapRepository::class), $this->appConfig['hotel'] ?? []),
            GuestRequestController::class => new GuestRequestController(
                $this->get(GuestRequestRepository::class), $this->reservationService(), $this->get(UserRepository::class),
            ),
            GuestIncidentController::class => new GuestIncidentController(
                $this->get(GuestIncidentRepository::class), $this->get(UserRepository::class), $this->get(AuditLogRepository::class),
            ),
            GuestHistoryController::class => new GuestHistoryController(
                $this->get(UserRepository::class), $this->get(ReservationRepository::class), $this->invoiceService(),
                $this->get(ReviewRepository::class), $this->get(GuestPreferenceRepository::class), $this->get(GuestExperienceRepository::class),
            ),
            GuestExperienceController::class => new GuestExperienceController($this->get(GuestExperienceRepository::class)),
            ReservationController::class => new ReservationController(
                $this->reservationService(), $this->invoiceService(), $this->get(RoomRepository::class),
                $this->get(GuestRepository::class), $this->get(ServiceRepository::class),
                $this->get(ReviewRepository::class),
                $this->get(GuestFacilitiesRepository::class), $this->get(AppointmentRepository::class),
                $this->get(RoomTypeRepository::class),
                $this->get(AvailabilityRepository::class),
            ),
            AppointmentController::class => new AppointmentController(
                $this->get(AppointmentRepository::class), $this->get(ServiceRepository::class), $this->reservationService(),
            ),
            ServiceController::class => new ServiceController(
                new ServiceCatalogService($this->get(ServiceRepository::class)), $this->get(ServiceRepository::class),
            ),
            PromotionController::class => new PromotionController(
                $this->get(PromotionRepository::class), $this->get(RoomTypeRepository::class),
            ),
            PricingRuleController::class => new PricingRuleController(
                new PricingRuleService($this->pdo(), $this->get(PricingRuleRepository::class), $this->get(RoomTypeRepository::class), $this->get(AuditLogRepository::class)),
                $this->get(PricingRuleRepository::class), $this->get(RoomTypeRepository::class),
            ),
            GiftVoucherController::class => new GiftVoucherController($this->get(GiftVoucherRepository::class)),
            SurveyController::class => new SurveyController($this->pdo(), $this->get(SurveyRepository::class), $this->get(ReviewRepository::class)),
            EventManagementController::class => new EventManagementController(
                new EventManagementService(new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)), new EventSpaceImageStorage(), (string)($this->appConfig['timezone'] ?? 'Europe/Belgrade'), new EventSpaceOperationsService($this->pdo(), $this->get(EventSpaceOperationsRepository::class), $this->get(AuditLogRepository::class)), new SmtpMailer($this->smtpConfig + ['host'=>'','port'=>587,'username'=>'','password'=>'','encryption'=>'tls','from'=>'','from_name'=>'Hotel Erdi'])),
                new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)),
                $this->get(UserRepository::class),
                new EventOfferService(new EventOfferRepository($this->pdo(), $this->get(AuditLogRepository::class)), new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)), new PrivateEventDocumentStorage(), new SmtpMailer($this->smtpConfig + ['host'=>'','port'=>0,'username'=>'','password'=>'','encryption'=>'tls','from'=>'','from_name'=>'HotelHub']), (string)($this->appConfig['url'] ?? ''), (string)($this->appConfig['hotel_name'] ?? 'Hotel Erdi'), (string)($this->appConfig['hotel']['address'] ?? 'Hotel Erdi')),
                new EventOfferRepository($this->pdo(), $this->get(AuditLogRepository::class)),
                $this->get(EventSpaceOperationsRepository::class),
            ),
            UtilityController::class => new UtilityController(
                $this->get(UtilityRepository::class),
                new UtilityManagementService($this->get(UtilityRepository::class), new UtilityConsumptionCalculator(), new SmtpMailer($this->smtpConfig + ['host'=>'','port'=>0,'username'=>'','password'=>'','encryption'=>'tls','from'=>'','from_name'=>'HotelHub']), $this->get(StaffTaskRepository::class)),
                $this->get(UserRepository::class),
            ),
            StockController::class => new StockController($this->get(StockRepository::class)),
            StaffSchedulingController::class => new StaffSchedulingController(
                $this->get(StaffSchedulingRepository::class),
                new StaffSchedulingService($this->get(StaffSchedulingRepository::class),$this->get(UserRepository::class),new StaffShiftRules(),(string)($this->appConfig['timezone']??'Europe/Belgrade')),
                $this->get(UserRepository::class),(string)($this->appConfig['timezone']??'Europe/Belgrade'),new SmtpMailer($this->smtpConfig+['host'=>'','port'=>0,'username'=>'','password'=>'','encryption'=>'tls','from'=>'','from_name'=>'HotelHub']),
                $this->get(StaffTaskRepository::class),
            ),
            DashboardController::class => new DashboardController($this->get(DashboardRepository::class)),
            AuthApiController::class => new AuthApiController($this->authService()),
            AssistantApiController::class => new AssistantApiController(new HotelAssistantService(
                (string) ($this->openAiConfig['api_key'] ?? ''),
                (string) ($this->openAiConfig['model'] ?? 'gpt-4o-mini'),
                $this->availabilityService(),
                $this->get(ServiceRepository::class),
                $this->get(RoomTypeRepository::class),
            )),
            RoomApiController::class => new RoomApiController(
                $this->availabilityService(), $this->roomManagementService(),
                $this->get(RoomRepository::class), $this->get(RoomTypeRepository::class),
            ),
            ReservationApiController::class => new ReservationApiController($this->reservationService(), $this->invoiceService()),
            DashboardApiController::class => new DashboardApiController($this->get(DashboardRepository::class)),
            AccountController::class => new AccountController($this->reservationService(), $this->invoiceService(), $this->get(GuestPreferenceRepository::class)),
            EventFinancialReportController::class => new EventFinancialReportController(
                new EventFinancialRepository($this->pdo()),
                new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)),
            ),
            ReportController::class => new ReportController($this->get(ReportRepository::class)),
            AuditLogController::class => new AuditLogController($this->get(AuditLogRepository::class)),
            ReviewController::class => new ReviewController($this->get(ReviewRepository::class), $this->reservationService()),
            LocaleController::class => new LocaleController(),
            StripePaymentController::class => new StripePaymentController(
                $this->stripeConfig, (string) ($this->appConfig['url'] ?? 'http://localhost'),
                $this->reservationService(), $this->invoiceService(), $this->get(StripePaymentRepository::class),
            ),
            StripeWebhookController::class => new StripeWebhookController(
                $this->stripeConfig, $this->get(StripePaymentRepository::class),
                new ReservationNotificationService($this->get(ReservationRepository::class), new SmtpMailer($this->smtpConfig + [
                    'host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from' => '', 'from_name' => 'Hotel Erdi',
                ]), $this->get(GuestPreferenceRepository::class), new TwilioMessagingService($this->messagingConfig), $this->get(MessageDeliveryRepository::class), $this->get(SurveyRepository::class), (string) ($this->appConfig['url'] ?? ''), $this->get(EmailDeliveryRepository::class)),
            ),
            default => throw new \LogicException('Controller i panjohur: ' . $class),
        };
    }

    private function authService(): AuthService
    {
        return $this->auth ??= new AuthService(
            $this->pdo(), $this->get(UserRepository::class), $this->get(GuestRepository::class),
            $this->get(AuditLogRepository::class),
        );
    }

    private function availabilityService(): AvailabilityService
    {
        return $this->availability ??= new AvailabilityService($this->get(AvailabilityRepository::class), $this->pricingService());
    }

    private function pricingService(): PricingService
    {
        return new PricingService($this->get(PricingRuleRepository::class), $this->get(PromotionRepository::class));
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
        $waitlist = new WaitlistNotificationService(
            $this->get(WaitlistRepository::class),
            new SmtpMailer($this->smtpConfig + [
                'host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from' => '', 'from_name' => 'Hotel Erdi',
            ]),
            $this->get(AvailabilityRepository::class),
        );
        self::registerRoomDomainListeners($events, $this->pdo(), $waitlist->roomTypeInventoryChanged(...), new RoomImageStorage());
        return $this->roomDomainEvents = $events;
    }

    private function reservationService(): ReservationService
    {
        return $this->instances[ReservationService::class] ??= new ReservationService(
            $this->pdo(), $this->get(ReservationRepository::class), $this->get(RoomRepository::class),
            $this->get(GuestRepository::class), $this->get(ServiceRepository::class), null,
            new ReservationNotificationService($this->get(ReservationRepository::class), new SmtpMailer($this->smtpConfig + [
                'host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from' => '', 'from_name' => 'Hotel Erdi',
            ]), $this->get(GuestPreferenceRepository::class), new TwilioMessagingService($this->messagingConfig), $this->get(MessageDeliveryRepository::class), $this->get(SurveyRepository::class), (string) ($this->appConfig['url'] ?? ''), $this->get(EmailDeliveryRepository::class)), $this->get(StripePaymentRepository::class), $this->get(RoomOperationsRepository::class),
            $this->get(AuditLogRepository::class),
            $this->get(PromotionRepository::class),
            new WaitlistNotificationService($this->get(WaitlistRepository::class), new SmtpMailer($this->smtpConfig + [
                'host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from' => '', 'from_name' => 'Hotel Erdi',
            ]), $this->get(AvailabilityRepository::class)),
            $this->get(GiftVoucherRepository::class),
            $this->get(StayEventRepository::class),
            $this->pricingService(),
        );
    }

    private function invoiceService(): InvoiceService
    {
        return $this->instances[InvoiceService::class] ??= new InvoiceService($this->get(ReservationRepository::class), $this->get(PricingRuleRepository::class));
    }

    /**
     * @template T of object
     * @param class-string<T> $repository
     * @return T
     */
    private function get(string $repository): object
    {
        if ($repository === StripePaymentRepository::class) {
            return $this->instances[$repository] ??= new StripePaymentRepository(
                $this->pdo(),
                $this->get(AuditLogRepository::class),
            );
        }
        if ($repository === UtilityRepository::class) {
            return $this->instances[$repository] ??= new UtilityRepository($this->pdo(), $this->get(AuditLogRepository::class));
        }
        if ($repository === StockRepository::class) {
            return $this->instances[$repository] ??= new StockRepository($this->pdo(), $this->get(AuditLogRepository::class));
        }
        if ($repository === StaffSchedulingRepository::class) {
            return $this->instances[$repository] ??= new StaffSchedulingRepository($this->pdo(), $this->get(AuditLogRepository::class));
        }
        if ($repository === GuestFacilitiesRepository::class) {
            return $this->instances[$repository] ??= new GuestFacilitiesRepository($this->pdo(), $this->get(AuditLogRepository::class));
        }
        if ($repository === GuestPreferenceRepository::class) {
            return $this->instances[$repository] ??= new GuestPreferenceRepository($this->pdo(), $this->get(AuditLogRepository::class));
        }
        if ($repository === GuestExperienceRepository::class) {
            return $this->instances[$repository] ??= new GuestExperienceRepository($this->pdo(),$this->get(AuditLogRepository::class),$this->get(GuestPreferenceRepository::class));
        }

        return $this->instances[$repository] ??= new $repository($this->pdo());
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= Database::connect($this->databaseConfig);
    }
}
