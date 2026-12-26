<?php
declare(strict_types=1);

namespace HotelHub\Core;

use HotelHub\Controllers\EventManagementController;
use HotelHub\Controllers\EventSpaceOperationsController;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Repositories\EventSpaceOperationsRepository;
use HotelHub\Repositories\EventOfferRepository;
use HotelHub\Services\EventManagementService;
use HotelHub\Services\EventSpaceOperationsService;
use HotelHub\Services\EventSpaceImageStorage;
use HotelHub\Services\EventOfferService;
use HotelHub\Services\PrivateEventDocumentStorage;

trait EventsModule
{
    private function registerEvents(Router $router): void
    {
        $this->factories += [
            EventManagementController::class => fn () => new EventManagementController(
                new EventManagementService(new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)), new EventSpaceImageStorage(), (string)($this->appConfig['timezone'] ?? 'Europe/Belgrade'), new EventSpaceOperationsService($this->pdo(), $this->get(EventSpaceOperationsRepository::class), $this->get(AuditLogRepository::class)), $this->mailer()),
                new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)),
                $this->get(UserRepository::class),
                new EventOfferService(new EventOfferRepository($this->pdo(), $this->get(AuditLogRepository::class)), new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)), new PrivateEventDocumentStorage(), $this->mailer(), (string)($this->appConfig['url'] ?? ''), (string)($this->appConfig['hotel_name'] ?? 'Hotel Erdi'), (string)($this->appConfig['hotel']['address'] ?? 'Hotel Erdi')),
                new EventOfferRepository($this->pdo(), $this->get(AuditLogRepository::class)),
                $this->get(EventSpaceOperationsRepository::class),
            ),
            EventSpaceOperationsController::class => fn () => new EventSpaceOperationsController(
                new EventSpaceOperationsService($this->pdo(), $this->get(EventSpaceOperationsRepository::class), $this->get(AuditLogRepository::class)),
                $this->get(EventSpaceOperationsRepository::class),
            ),
        ];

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
        $this->routes($router, EventSpaceOperationsController::class, [
            ['POST', '/operations/event-spaces/{id}/housekeeping', 'updateHousekeeping'],
            ['POST', '/operations/event-space-defects', 'createDefect'],
            ['POST', '/operations/event-space-defects/{id}', 'updateDefect'],
            ['GET', '/operations/event-space-defects.csv', 'exportDefects'],
        ]);
    }
}
