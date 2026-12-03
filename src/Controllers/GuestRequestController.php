<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Enums\ReservationStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Repositories\GuestRequestRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Services\ReservationService;

final readonly class GuestRequestController
{
    public function __construct(
        private GuestRequestRepository $requests,
        private ReservationService $reservations,
        private UserRepository $users,
    ) {
    }

    public function index(): void
    {
        $user = Auth::requireLogin();
        $staff = in_array($user['role'], ['admin', 'receptionist'], true);
        if (!$staff && $user['role'] !== 'guest') throw new AppException('Nuk keni leje për kërkesat.', 403);
        Response::html(View::render('requests/index', [
            'title' => 'Kërkesat e mysafirëve',
            'requests' => $this->requests->all($staff ? null : (int) $user['id']),
            'staff' => $staff ? $this->users->listOperationalStaff() : [],
            'canManage' => $staff,
        ]));
    }

    public function store(): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservationId = filter_var(Input::string($_POST, 'reservation_id'), FILTER_VALIDATE_INT);
        $category = Input::string($_POST, 'category');
        $message = trim(Input::string($_POST, 'message'));
        if ($reservationId === false || $reservationId < 1 || !in_array($category, ['housekeeping','maintenance','food','other'], true)
            || $message === '' || mb_strlen($message) > 3000) {
            Flash::add('error', 'Kontrolloni kategorinë, rezervimin dhe përshkrimin e kërkesës.');
            Response::redirect('/account');
        }
        $reservation = $this->reservations->findVisible($reservationId, $user);
        if (!in_array($reservation['status'], [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value], true)) {
            Flash::add('error', 'Kërkesat lejohen për rezervime të konfirmuara ose gjatë qëndrimit.');
            Response::redirect('/reservations/' . $reservationId);
        }
        $this->requests->create((int) $user['id'], $reservationId, $category, $message);
        Flash::add('success', 'Kërkesa juaj iu dërgua stafit.');
        Response::redirect('/requests');
    }

    public function update(string $id): void
    {
        Auth::requireRole('admin', 'receptionist');
        Csrf::verifyRequest();
        $status = Input::string($_POST, 'status');
        $response = trim(Input::string($_POST, 'staff_response'));
        $assignee = trim(Input::string($_POST, 'assigned_to'));
        if (!in_array($status, ['open','in_progress','resolved','cancelled'], true) || mb_strlen($response) > 3000) {
            Flash::add('error', 'Të dhënat e përditësimit nuk janë të vlefshme.');
            Response::redirect('/requests');
        }
        $assigneeId = null;
        if ($assignee !== '') {
            foreach ($this->users->listOperationalStaff() as $person) {
                if ((string) $person['id'] === $assignee) $assigneeId = (int) $person['id'];
            }
            if ($assigneeId === null) {
                Flash::add('error', 'Punonjësi i zgjedhur nuk ekziston.');
                Response::redirect('/requests');
            }
        }
        $updated = $this->requests->update((int) $id, $status, $response, $assigneeId);
        Flash::add($updated ? 'success' : 'error', $updated ? 'Kërkesa u përditësua.' : 'Kërkesa nuk u gjet.');
        Response::redirect('/requests');
    }
}
