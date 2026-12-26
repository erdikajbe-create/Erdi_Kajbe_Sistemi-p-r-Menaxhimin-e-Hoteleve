<?php
declare(strict_types=1);

namespace HotelHub\Core;

use HotelHub\Controllers\Api\StripeWebhookController;
use HotelHub\Controllers\ReportController;
use HotelHub\Controllers\EventFinancialReportController;
use HotelHub\Repositories\EventFinancialRepository;
use HotelHub\Controllers\StripePaymentController;
use HotelHub\Controllers\PromotionController;
use HotelHub\Controllers\PricingRuleController;
use HotelHub\Controllers\GiftVoucherController;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Repositories\ReportRepository;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Repositories\PromotionRepository;
use HotelHub\Repositories\GiftVoucherRepository;
use HotelHub\Repositories\PricingRuleRepository;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Services\InvoiceService;
use HotelHub\Services\PricingRuleService;
use HotelHub\Services\PricingService;

trait FinanceModule
{
    private function registerFinance(Router $router): void
    {
        $this->factories += [
            StripePaymentController::class => fn () => new StripePaymentController(
                $this->stripeConfig, (string) ($this->appConfig['url'] ?? 'http://localhost'),
                $this->reservationService(), $this->invoiceService(), $this->get(StripePaymentRepository::class),
            ),
            StripeWebhookController::class => fn () => new StripeWebhookController(
                $this->stripeConfig, $this->get(StripePaymentRepository::class),
                $this->reservationNotifications(),
            ),
            ReportController::class => fn () => new ReportController($this->get(ReportRepository::class)),
            EventFinancialReportController::class => fn () => new EventFinancialReportController(
                new EventFinancialRepository($this->pdo()),
                new EventManagementRepository($this->pdo(), $this->get(AuditLogRepository::class)),
            ),
            GiftVoucherController::class => fn () => new GiftVoucherController($this->get(GiftVoucherRepository::class)),
            PricingRuleController::class => fn () => new PricingRuleController(
                new PricingRuleService($this->pdo(), $this->get(PricingRuleRepository::class), $this->get(RoomTypeRepository::class), $this->get(AuditLogRepository::class)),
                $this->get(PricingRuleRepository::class), $this->get(RoomTypeRepository::class),
            ),
            PromotionController::class => fn () => new PromotionController(
                $this->get(PromotionRepository::class), $this->get(RoomTypeRepository::class),
            ),
        ];

        $this->routes($router, StripePaymentController::class, [['POST', '/payments/stripe/checkout', 'checkout']]);
        $this->routes($router, StripeWebhookController::class, [['POST', '/webhooks/stripe', 'handle']]);
        $this->routes($router, ReportController::class, [
            ['GET', '/admin/reports', 'index'], ['GET', '/admin/reports.csv', 'exportCsv'], ['GET', '/admin/reports.pdf', 'exportPdf'],
        ]);
        $this->routes($router, EventFinancialReportController::class, [
            ['GET', '/admin/reports/events', 'index'],
            ['GET', '/admin/reports/events.csv', 'exportCsv'],
            ['GET', '/admin/reports/events/print', 'printable'],
        ]);
        $this->routes($router, GiftVoucherController::class, [
            ['GET', '/admin/vouchers', 'index'], ['POST', '/admin/vouchers', 'create'],
        ]);
        $this->routes($router, PricingRuleController::class, [
            ['GET', '/admin/pricing', 'index'],
            ['POST', '/admin/pricing', 'create'],
            ['POST', '/admin/pricing/{id}', 'update'],
            ['POST', '/admin/pricing/{id}/toggle', 'toggle'],
        ]);
        $this->routes($router, PromotionController::class, [
            ['GET', '/admin/promotions', 'index'],
            ['POST', '/admin/promotions', 'create'],
            ['POST', '/admin/promotions/{id}/toggle', 'toggle'],
        ]);
    }

    private function pricingService(): PricingService
    {
        return new PricingService($this->get(PricingRuleRepository::class), $this->get(PromotionRepository::class));
    }

    private function invoiceService(): InvoiceService
    {
        return $this->instances[InvoiceService::class] ??= new InvoiceService($this->get(ReservationRepository::class), $this->get(PricingRuleRepository::class));
    }
}
