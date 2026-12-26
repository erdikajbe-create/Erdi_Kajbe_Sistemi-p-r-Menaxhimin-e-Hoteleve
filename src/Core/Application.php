<?php

declare(strict_types=1);

namespace HotelHub\Core;

use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Repositories\ReviewRepository;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\GuestExperienceRepository;
use HotelHub\Repositories\GuestFacilitiesRepository;
use HotelHub\Repositories\UtilityRepository;
use HotelHub\Repositories\StockRepository;
use HotelHub\Repositories\StaffSchedulingRepository;
use HotelHub\Services\AuthService;
use HotelHub\Services\AvailabilityService;
use HotelHub\Services\RoomManagementService;
use HotelHub\Services\RoomImageStorage;
use HotelHub\Services\SmtpMailer;
use PDO;

/**
 * Lidh rrugët me controller-ët dhe ndërton objektet (një container i vogël manual).
 * Objektet krijohen vetëm kur nevojiten, që faqet pa databazë të mos hapin lidhje.
 */
final class Application
{
    use ReservationsModule;
    use FinanceModule;
    use EventsModule;
    use StaffModule;
    use OperationsModule;

    /** @var array<class-string, \Closure():object> */
    private array $factories = [];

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
        if (isset($_SESSION['user']) && session_status() === PHP_SESSION_ACTIVE) {
            $this->authService()->refreshSession();
        }
        $router = new Router();
        $router->get('/', function (): void {
            $pdo = $this->pdo();
            Response::html(View::render('home', [
                'title' => 'Hotel Erdi',
                'user' => Auth::user(),
                'roomTypes' => (new RoomTypeRepository($pdo))->publicAll(),
                'services' => (new ServiceRepository($pdo))->all(true),
                'reviews' => (new ReviewRepository($pdo))->all(true, 6),
                'hotelLocation' => $this->appConfig['hotel'] ?? [],
            ]));
        });

        $this->registerReservations($router);
        $this->registerFinance($router);
        $this->registerEvents($router);
        $this->registerStaff($router);
        $this->registerOperations($router);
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
                ($this->factories[$controller])()->{$action}(...$parameters);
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

    private function mailer(): SmtpMailer
    {
        return $this->instances[SmtpMailer::class] ??= new SmtpMailer($this->smtpConfig + [
            'host' => '', 'port' => 587, 'username' => '', 'password' => '',
            'encryption' => 'tls', 'from' => '', 'from_name' => 'Hotel Erdi',
        ]);
    }

    private function pdo(): PDO
    {
        return $this->pdo ??= Database::connect($this->databaseConfig);
    }
}
