<?php
declare(strict_types=1);

namespace HotelHub\Core;

use HotelHub\Controllers\Api\AssistantApiController;
use HotelHub\Controllers\Api\ReservationApiController;
use HotelHub\Controllers\AvailabilityController;
use HotelHub\Controllers\BookingController;
use HotelHub\Controllers\PublicRoomTypeController;
use HotelHub\Controllers\ReservationController;
use HotelHub\Controllers\AccountController;
use HotelHub\Controllers\ReviewController;
use HotelHub\Controllers\WaitlistController;
use HotelHub\Controllers\GuestHistoryController;
use HotelHub\Controllers\GuestExperienceController;
use HotelHub\Controllers\SurveyController;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Repositories\ReviewRepository;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Repositories\PromotionRepository;
use HotelHub\Repositories\WaitlistRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\GuestExperienceRepository;
use HotelHub\Repositories\GuestFacilitiesRepository;
use HotelHub\Repositories\AppointmentRepository;
use HotelHub\Repositories\GiftVoucherRepository;
use HotelHub\Repositories\StayEventRepository;
use HotelHub\Repositories\MessageDeliveryRepository;
use HotelHub\Repositories\EmailDeliveryRepository;
use HotelHub\Repositories\SurveyRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Services\AvailabilityService;
use HotelHub\Services\ReservationService;
use HotelHub\Services\HotelAssistantService;
use HotelHub\Services\AssistantUsage;
use HotelHub\Services\ReservationNotificationService;
use HotelHub\Services\WaitlistService;
use HotelHub\Services\WaitlistNotificationService;
use HotelHub\Services\TwilioMessagingService;
use HotelHub\Services\EventManagementService;
use HotelHub\Services\EventSpaceImageStorage;

trait ReservationsModule
{
    private function registerReservations(Router $router): void
    {
        $this->factories += [
            BookingController::class => fn () => new BookingController(
                new EventManagementService(new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)), new EventSpaceImageStorage(), (string)($this->appConfig['timezone'] ?? 'Europe/Belgrade'), null, $this->mailer()),
                new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)),
            ),
            AvailabilityController::class => fn () => new AvailabilityController($this->availabilityService(), $this->get(RoomTypeRepository::class)),
            WaitlistController::class => fn () => new WaitlistController(
                new WaitlistService($this->get(WaitlistRepository::class), $this->get(RoomTypeRepository::class)),
            ),
            ReservationController::class => fn () => new ReservationController(
                $this->reservationService(), $this->invoiceService(), $this->get(RoomRepository::class),
                $this->get(GuestRepository::class), $this->get(ServiceRepository::class),
                $this->get(ReviewRepository::class),
                $this->get(GuestFacilitiesRepository::class), $this->get(AppointmentRepository::class),
                $this->get(RoomTypeRepository::class),
                $this->get(AvailabilityRepository::class),
            ),
            ReservationApiController::class => fn () => new ReservationApiController($this->reservationService(), $this->invoiceService()),
            GuestHistoryController::class => fn () => new GuestHistoryController(
                $this->get(UserRepository::class), $this->get(ReservationRepository::class), $this->invoiceService(),
                $this->get(ReviewRepository::class), $this->get(GuestPreferenceRepository::class), $this->get(GuestExperienceRepository::class),
            ),
            GuestExperienceController::class => fn () => new GuestExperienceController($this->get(GuestExperienceRepository::class)),
            SurveyController::class => fn () => new SurveyController($this->pdo(), $this->get(SurveyRepository::class), $this->get(ReviewRepository::class)),
            ReviewController::class => fn () => new ReviewController($this->get(ReviewRepository::class), $this->reservationService()),
            AccountController::class => fn () => new AccountController($this->reservationService(), $this->invoiceService(), $this->get(GuestPreferenceRepository::class)),
            PublicRoomTypeController::class => fn () => new PublicRoomTypeController($this->get(RoomTypeRepository::class)),
            AssistantApiController::class => fn () => new AssistantApiController(new HotelAssistantService(
                (string) ($this->openAiConfig['api_key'] ?? ''),
                (string) ($this->openAiConfig['model'] ?? 'gpt-4o-mini'),
                $this->availabilityService(),
                $this->get(ServiceRepository::class),
                $this->get(RoomTypeRepository::class),
                $this->get(AssistantUsage::class),
            ), $this->get(AssistantUsage::class)),
        ];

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
            ['POST', '/reservations/{id}/refunds/{payment}', 'confirmRefund'],
            ['POST', '/reservations/{id}/no-show', 'markNoShow'],
            ['POST', '/reservations/{id}/check-in', 'checkIn'],
            ['POST', '/reservations/{id}/check-out', 'checkOut'],
            ['POST', '/reservations/{id}/services', 'addService'],
            ['POST', '/reservations/{id}/payments', 'addPayment'],
            ['POST', '/reservations/{id}/gift-voucher', 'redeemVoucher'],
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
        $this->routes($router, GuestHistoryController::class, [['GET', '/admin/guests/{id}', 'show']]);
        $this->routes($router, GuestExperienceController::class, [
            ['GET','/operations/guest-experience','index'],
            ['POST','/reservations/{id}/vip','markReservationVip'],
            ['POST','/admin/guests/{id}/vip','markGuestVip'],
            ['GET','/reservations/{id}/preparation','preparation'],
            ['POST','/reservations/{id}/preparation/generate','generatePreparation'],
            ['POST','/operations/guest-preparation/{id}','updateTask'],
        ]);
        $this->routes($router, SurveyController::class, [['GET', '/survey/{token}', 'show'], ['POST', '/survey/{token}', 'submit']]);
        $this->routes($router, ReviewController::class, [
            ['GET', '/admin/reviews', 'index'], ['POST', '/reservations/{id}/review', 'submit'],
            ['POST', '/admin/reviews/{id}/approve', 'approve'],
        ]);
        $this->routes($router, AccountController::class, [['GET', '/account', 'index'], ['POST', '/account/preferences', 'updatePreferences'], ['POST','/account/stay-preferences','updateStayPreferences']]);
        $this->routes($router, PublicRoomTypeController::class, [
            ['GET', '/room-types', 'index'],
            ['GET', '/room-types/{id}', 'show'],
        ]);
        $this->routes($router, AssistantApiController::class, [
            ['POST', '/api/assistant/chat', 'chat'],
        ]);
    }

    private function availabilityService(): AvailabilityService
    {
        return $this->availability ??= new AvailabilityService($this->get(AvailabilityRepository::class), $this->pricingService());
    }

    private function reservationNotifications(): ReservationNotificationService
    {
        return $this->instances[ReservationNotificationService::class] ??= new ReservationNotificationService(
            $this->get(ReservationRepository::class), $this->mailer(),
            $this->get(GuestPreferenceRepository::class), new TwilioMessagingService($this->messagingConfig),
            $this->get(MessageDeliveryRepository::class), $this->get(SurveyRepository::class),
            (string) ($this->appConfig['url'] ?? ''), $this->get(EmailDeliveryRepository::class),
        );
    }

    private function waitlistNotifications(): WaitlistNotificationService
    {
        return $this->instances[WaitlistNotificationService::class] ??= new WaitlistNotificationService(
            $this->get(WaitlistRepository::class), $this->mailer(), $this->get(AvailabilityRepository::class),
        );
    }

    private function reservationService(): ReservationService
    {
        return $this->instances[ReservationService::class] ??= new ReservationService(
            $this->pdo(), $this->get(ReservationRepository::class), $this->get(RoomRepository::class),
            $this->get(GuestRepository::class), $this->get(ServiceRepository::class), null,
            $this->reservationNotifications(), $this->get(StripePaymentRepository::class), $this->get(RoomOperationsRepository::class),
            $this->get(AuditLogRepository::class),
            $this->get(PromotionRepository::class),
            $this->waitlistNotifications(),
            $this->get(GiftVoucherRepository::class),
            $this->get(StayEventRepository::class),
            $this->pricingService(),
        );
    }
}
