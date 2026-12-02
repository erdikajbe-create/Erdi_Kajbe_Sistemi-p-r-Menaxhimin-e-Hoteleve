<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Money;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Enums\ReservationStatus;
use HotelHub\Services\InvoiceService;
use HotelHub\Services\ReservationService;

final readonly class AccountController
{
    public function __construct(private ReservationService $reservations, private InvoiceService $invoices)
    {
    }

    public function index(): void
    {
        $user = Auth::requireRole('guest');
        $rows = $this->reservations->listFor([], $user);
        $today = date('Y-m-d');
        $reservations = [];
        $paid = '0.00';
        $balance = '0.00';
        foreach ($rows as $row) {
            $invoice = $this->invoices->forReservation($row);
            $paid = Money::add($paid, $invoice['paid_total']);
            if (Money::compare($invoice['balance'], '0') > 0) {
                $balance = Money::add($balance, $invoice['balance']);
            }
            $reservations[] = $row + ['invoice' => $invoice];
        }
        Response::html(View::render('account/index', [
            'title' => 'Llogaria ime', 'reservations' => $reservations, 'today' => $today,
            'upcoming' => count(array_filter($rows, static fn (array $row): bool => $row['check_in'] >= $today && $row['status'] !== ReservationStatus::Cancelled->value)),
            'pending' => count(array_filter($rows, static fn (array $row): bool => $row['status'] === ReservationStatus::Pending->value)),
            'paid' => $paid, 'balance' => $balance,
        ]));
    }
}
