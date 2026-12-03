<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use DateTimeImmutable;
use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Enums\ReservationStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\AppointmentRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Services\ReservationService;

final readonly class AppointmentController
{
    public function __construct(private AppointmentRepository $appointments, private ServiceRepository $services, private ReservationService $reservations)
    {
    }

    public function index(): void
    {
        Auth::requireRole('admin', 'receptionist');
        Response::html(View::render('operations/appointments', [
            'title' => 'Terminet e shërbimeve', 'slots' => $this->appointments->slots(),
            'appointments' => $this->appointments->all(), 'services' => $this->services->all(true),
        ]));
    }

    public function createSlot(): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $serviceId = filter_var(Input::string($_POST, 'service_id'), FILTER_VALIDATE_INT);
        $starts = Input::string($_POST, 'starts_at');
        $ends = Input::string($_POST, 'ends_at');
        $capacity = filter_var(Input::string($_POST, 'capacity'), FILTER_VALIDATE_INT);
        $start = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $starts);
        $end = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $ends);
        $serviceExists = $serviceId !== false && array_filter($this->services->all(true), static fn (array $service): bool => (int) $service['id'] === $serviceId) !== [];
        if (!$serviceExists || $start === false || $end === false || $end <= $start || $capacity === false || $capacity < 1 || $capacity > 500) {
            Flash::add('error', 'Zgjidhni shërbim, orar dhe kapacitet të vlefshëm.');
        } else {
            $this->appointments->createSlot((int) $serviceId, $start->format('Y-m-d H:i:s'), $end->format('Y-m-d H:i:s'), $capacity, (int) $user['id']);
            Flash::add('success', 'Termini u hap për rezervim.');
        }
        Response::redirect('/operations/appointments');
    }

    public function book(string $id): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservation = $this->reservations->findVisible((int) $id, $user);
        if (!in_array($reservation['status'], [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value], true)) {
            throw new AppException('Terminet mund të rezervohen vetëm për qëndrime të konfirmuara.', 422);
        }
        $slotId = filter_var(Input::string($_POST, 'slot_id'), FILTER_VALIDATE_INT);
        $people = filter_var(Input::string($_POST, 'people'), FILTER_VALIDATE_INT);
        $notes = trim(Input::string($_POST, 'notes'));
        $slots = $this->appointments->slots($reservation['check_in'], $reservation['check_out']);
        $slot = null;
        foreach ($slots as $candidate) if ($slotId !== false && (int) $candidate['id'] === $slotId) $slot = $candidate;
        if ($slot === null || $people === false || $people < 1 || $people > 20 || mb_strlen($notes) > 500
            || $slot['starts_at'] < $reservation['check_in'] . ' 14:00:00'
            || $slot['ends_at'] > $reservation['check_out'] . ' 11:00:00') {
            Flash::add('error', 'Termini, numri i personave ose periudha nuk është e vlefshme për këtë qëndrim.');
        } elseif (!$this->appointments->book((int) $slotId, (int) $id, (int) $people, $notes ?: null)) {
            Flash::add('error', 'Termini u mbush para se të përfundonit kërkesën. Zgjidhni një tjetër.');
        } else {
            Flash::add('success', 'Kërkesa për termin iu dërgua stafit.');
        }
        Response::redirect('/reservations/' . (int) $id);
    }

    public function updateStatus(string $id): void
    {
        Auth::requireRole('admin', 'receptionist');
        Csrf::verifyRequest();
        $status = Input::string($_POST, 'status');
        if (!in_array($status, ['requested','confirmed','cancelled','completed'], true)) {
            Flash::add('error', 'Statusi nuk është i vlefshëm.');
        } else {
            $ok = $this->appointments->updateStatus((int) $id, $status);
            Flash::add($ok ? 'success' : 'error', $ok ? 'Termini u përditësua.' : 'Termini nuk u gjet.');
        }
        Response::redirect('/operations/appointments');
    }
}
