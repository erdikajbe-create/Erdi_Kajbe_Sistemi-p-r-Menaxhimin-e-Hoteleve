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
use HotelHub\Controllers\DashboardController;
use HotelHub\Controllers\RoomController;
use HotelHub\Controllers\RoomOperationsController;
use HotelHub\Controllers\RoomTypeController;
use HotelHub\Controllers\ReservationController;
use HotelHub\Controllers\ServiceController;
use HotelHub\Controllers\AccountController;
use HotelHub\Controllers\AuditLogController;
use HotelHub\Controllers\LocaleController;
use HotelHub\Controllers\ReportController;
use HotelHub\Controllers\ReviewController;
use HotelHub\Controllers\StripePaymentController;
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
use HotelHub\Services\AuthService;
use HotelHub\Services\AvailabilityService;
use HotelHub\Services\RoomManagementService;
use HotelHub\Services\RoomOperationsService;
use HotelHub\Services\ReservationService;
use HotelHub\Services\InvoiceService;
use HotelHub\Services\ServiceCatalogService;
use HotelHub\Services\HotelAssistantService;
use HotelHub\Services\ReservationNotificationService;
use HotelHub\Services\SmtpMailer;
use PDO;

/**
 * Lidh rrugÃ«t me controller-Ã«t dhe ndÃ«rton objektet (njÃ« container i vogÃ«l manual).
 * Objektet krijohen vetÃ«m kur nevojiten, qÃ« faqet pa databazÃ« tÃ« mos hapin lidhje.
 */
final class Application
{
    private ?PDO $pdo = null;
    private ?UserRepository $users = null;
    private ?GuestRepository $guests = null;
    private ?AvailabilityRepository $availabilityRepository = null;
    private ?RoomRepository $rooms = null;
    private ?RoomTypeRepository $roomTypes = null;
    private ?AuthService $auth = null;
    private ?AvailabilityService $availability = null;
    private ?RoomManagementService $roomManagement = null;
    /** @var array<class-string, object> */
    private array $instances = [];

    /**
     * @param array{host: string, port: string, database: string, username: string, password: string} $databaseConfig
     */
    public function __construct(
        private readonly array $databaseConfig,
        private readonly array $openAiConfig = [],
        private readonly array $smtpConfig = [],
        private readonly array $stripeConfig = [],
        private readonly array $appConfig = [],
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
                'roomTypes' => (new RoomTypeRepository($pdo))->all(),
                'services' => (new ServiceRepository($pdo))->all(true),
                'reviews' => (new ReviewRepository($pdo))->all(true, 6),
            ]));
        });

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
        ]);
        $this->routes($router, AvailabilityController::class, [
            ['GET', '/availability', 'index'],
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
            ['POST', '/reservations/{id}/cancel', 'cancel'],
            ['POST', '/reservations/{id}/check-in', 'checkIn'],
            ['POST', '/reservations/{id}/check-out', 'checkOut'],
            ['POST', '/reservations/{id}/services', 'addService'],
            ['POST', '/reservations/{id}/payments', 'addPayment'],
        ]);
        $this->routes($router, ServiceController::class, [
            ['GET', '/admin/services', 'index'],
            ['POST', '/admin/services', 'create'],
            ['POST', '/admin/services/{id}', 'update'],
        ]);
        $this->routes($router, DashboardController::class, [
            ['GET', '/dashboard', 'index'],
        ]);
        $this->routes($router, AccountController::class, [['GET', '/account', 'index']]);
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
                ),
                $this->get(RoomOperationsRepository::class),
                $this->get(UserRepository::class),
            ),
            RoomTypeController::class => new RoomTypeController($this->roomManagementService(), $this->get(RoomTypeRepository::class)),
            AvailabilityController::class => new AvailabilityController($this->availabilityService()),
            ReservationController::class => new ReservationController(
                $this->reservationService(), $this->invoiceService(), $this->get(RoomRepository::class),
                $this->get(GuestRepository::class), $this->get(ServiceRepository::class),
                $this->get(ReviewRepository::class),
            ),
            ServiceController::class => new ServiceController(
                new ServiceCatalogService($this->get(ServiceRepository::class)), $this->get(ServiceRepository::class),
            ),
            DashboardController::class => new DashboardController($this->get(DashboardRepository::class)),
            AuthApiController::class => new AuthApiController($this->authService()),
            AssistantApiController::class => new AssistantApiController(new HotelAssistantService(
                (string) ($this->openAiConfig['api_key'] ?? ''),
                (string) ($this->openAiConfig['model'] ?? 'gpt-6.2-astra'),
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
            AccountController::class => new AccountController($this->reservationService(), $this->invoiceService()),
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
                ])),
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
        return $this->availability ??= new AvailabilityService($this->get(AvailabilityRepository::class));
    }

    private function roomManagementService(): RoomManagementService
    {
        return $this->roomManagement ??= new RoomManagementService(
            $this->pdo(), $this->get(RoomRepository::class), $this->get(RoomOperationsRepository::class),
            $this->get(RoomTypeRepository::class), $this->get(AuditLogRepository::class),
        );
    }

    private function reservationService(): ReservationService
    {
        return $this->instances[ReservationService::class] ??= new ReservationService(
            $this->pdo(), $this->get(ReservationRepository::class), $this->get(RoomRepository::class),
            $this->get(GuestRepository::class), $this->get(ServiceRepository::class), null,
            new ReservationNotificationService($this->get(ReservationRepository::class), new SmtpMailer($this->smtpConfig + [
                'host' => '', 'port' => 587, 'username' => '', 'password' => '', 'encryption' => 'tls', 'from' => '', 'from_name' => 'Hotel Erdi',
            ])), $this->get(StripePaymentRepository::class), $this->get(RoomOperationsRepository::class),
            $this->get(AuditLogRepository::class),
        );
    }

    private function invoiceService(): InvoiceService
    {
        return $this->instances[InvoiceService::class] ??= new InvoiceService($this->get(ReservationRepository::class));
    }

    /** @template T of object @param class-string<T> $repository @return T */
    private function get(string $repository): object
    {
        if ($repository === StripePaymentRepository::class) {
            return $this->instances[$repository] ??= new StripePaymentRepository(
                $this->pdo(),
                $this->get(AuditLogRepository::class),
            );
        }

        return $this->instances[$repository] ??= new $repository($this->pdo());
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= Database::connect($this->databaseConfig);
    }
}
