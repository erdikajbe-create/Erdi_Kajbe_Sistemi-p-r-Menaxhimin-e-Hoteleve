<?php
declare(strict_types=1);
namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Response;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Services\InvoiceService;
use HotelHub\Services\ReservationService;
use HotelHub\Services\StripeCheckoutService;

final readonly class StripePaymentController
{
    public function __construct(private array $config, private string $appUrl, private ReservationService $reservations, private InvoiceService $invoices, private StripePaymentRepository $payments) {}

    public function checkout(string $id = ''): never
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservationId = (int) ($_POST['reservation_id'] ?? $id);
        $reservation = $this->reservations->findVisible($reservationId, $user);
        $url = (new StripeCheckoutService($this->config, $this->appUrl, $this->payments))->checkout($reservation, $this->invoices->forReservation($reservation));
        Response::redirect($url, 303);
    }
}
