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
use HotelHub\Repositories\GuestFacilitiesRepository;
use HotelHub\Services\ReservationService;

final readonly class GuestFacilitiesController
{
    public function __construct(private GuestFacilitiesRepository $facilities, private ReservationService $reservations)
    {
    }

    public function requestParking(string $id): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservation = $this->activeReservation((int) $id, $user);
        $model = trim(Input::string($_POST, 'vehicle_model'));
        $plate = strtoupper(trim(Input::string($_POST, 'license_plate')));
        if (mb_strlen($model) > 80 || mb_strlen($plate) > 20) {
            Flash::add('error', 'Modeli ose targa janë shumë të gjata.');
            Response::redirect('/reservations/' . (int) $id);
        }
        try {
            $this->facilities->createParking((int) $id, $reservation['check_in'] . ' 14:00:00', $reservation['check_out'] . ' 11:00:00', $model ?: null, $plate ?: null);
            Flash::add('success', 'Kërkesa për parking iu dërgua recepsionit.');
        } catch (\PDOException) {
            Flash::add('error', 'Kjo rezervim ka tashmë kërkesë për parking.');
        }
        Response::redirect('/reservations/' . (int) $id);
    }

    public function requestTransport(string $id): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $reservation = $this->activeReservation((int) $id, $user);
        $direction = Input::string($_POST, 'direction');
        $pickup = Input::string($_POST, 'pickup_at');
        $location = trim(Input::string($_POST, 'pickup_location'));
        $flight = trim(Input::string($_POST, 'flight_number'));
        $passengers = filter_var(Input::string($_POST, 'passengers'), FILTER_VALIDATE_INT);
        $notes = trim(Input::string($_POST, 'notes'));
        $date = DateTimeImmutable::createFromFormat('Y-m-d\TH:i', $pickup);
        if (!in_array($direction, ['airport_pickup','airport_dropoff','other'], true) || $date === false
            || $date < new DateTimeImmutable($reservation['check_in'] . ' 14:00:00')
            || $date > new DateTimeImmutable($reservation['check_out'] . ' 11:00:00')
            || $location === '' || mb_strlen($location) > 200 || mb_strlen($flight) > 30
            || $passengers === false || $passengers < 1 || $passengers > 9 || mb_strlen($notes) > 1000) {
            Flash::add('error', 'Kontrolloni kohën, lokacionin, fluturimin dhe numrin e udhëtarëve.');
            Response::redirect('/reservations/' . (int) $id);
        }
        $this->facilities->createTransport([
            'reservation_id' => (int) $id, 'direction' => $direction,
            'pickup_at' => $date->format('Y-m-d H:i:s'), 'pickup_location' => $location,
            'flight_number' => $flight ?: null, 'passengers' => $passengers,
            'notes' => $notes ?: null,
        ]);
        Flash::add('success', 'Kërkesa për transport iu dërgua recepsionit.');
        Response::redirect('/reservations/' . (int) $id);
    }

    public function index(): void
    {
        Auth::requireRole('admin', 'receptionist');
        Response::html(View::render('operations/facilities', [
            'title' => 'Parking dhe transport', 'spaces' => $this->facilities->spaces(),
            'parking' => $this->facilities->parkingRequests(), 'transport' => $this->facilities->transportRequests(),
        ]));
    }

    public function createSpace(): void
    {
        Auth::requireRole('admin');
        Csrf::verifyRequest();
        $code = strtoupper(trim(Input::string($_POST, 'code')));
        $notes = trim(Input::string($_POST, 'notes'));
        if (!preg_match('/^[A-Z0-9-]{1,20}$/', $code) || mb_strlen($notes) > 250) {
            Flash::add('error', 'Kodi i parkingut nuk është i vlefshëm.');
        } else {
            try { $this->facilities->createSpace($code, $notes ?: null); Flash::add('success', 'Vendi i parkingut u shtua.'); }
            catch (\PDOException) { Flash::add('error', 'Ky kod parkingu ekziston tashmë.'); }
        }
        Response::redirect('/operations/facilities');
    }

    public function assignParking(string $id): void
    {
        $user = Auth::requireRole('admin', 'receptionist');
        Csrf::verifyRequest();
        $space = trim(Input::string($_POST, 'parking_space_id'));
        $status = Input::string($_POST, 'status');
        $spaceId = $space === '' ? null : filter_var($space, FILTER_VALIDATE_INT);
        if (!in_array($status, ['confirmed','cancelled'], true) || ($space !== '' && ($spaceId === false || $spaceId < 1))) {
            Flash::add('error', 'Zgjidhni vend të vlefshëm ose anuloni kërkesën.');
        } else {
            $ok = $this->facilities->assignParking((int) $id, $spaceId === false ? null : $spaceId, $status, (int) $user['id']);
            Flash::add($ok ? 'success' : 'error', $ok ? 'Kërkesa e parkingut u përditësua.' : 'Vendi i parkingut nuk është i lirë në këto data.');
        }
        Response::redirect('/operations/facilities');
    }

    public function updateTransport(string $id): void
    {
        Auth::requireRole('admin', 'receptionist');
        Csrf::verifyRequest();
        $status = Input::string($_POST, 'status');
        $vehicle = trim(Input::string($_POST, 'vehicle'));
        $driver = trim(Input::string($_POST, 'driver_name'));
        if (!in_array($status, ['requested','confirmed','in_progress','completed','cancelled'], true) || mb_strlen($vehicle) > 80 || mb_strlen($driver) > 120) {
            Flash::add('error', 'Të dhënat e transportit nuk janë të vlefshme.');
        } else {
            $ok = $this->facilities->updateTransport((int) $id, $status, $vehicle ?: null, $driver ?: null);
            Flash::add($ok ? 'success' : 'error', $ok ? 'Transporti u përditësua.' : 'Kërkesa nuk u gjet.');
        }
        Response::redirect('/operations/facilities');
    }

    private function activeReservation(int $id, array $user): array
    {
        $reservation = $this->reservations->findVisible($id, $user);
        if (!in_array($reservation['status'], [ReservationStatus::Confirmed->value, ReservationStatus::CheckedIn->value], true)) {
            throw new AppException('Kërkesa shtesë lejohen për qëndrime të konfirmuara ose aktive.', 422);
        }
        return $reservation;
    }
}
