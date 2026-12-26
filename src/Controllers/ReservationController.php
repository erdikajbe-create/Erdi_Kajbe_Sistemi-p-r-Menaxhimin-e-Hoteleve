<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\StayRules;
use HotelHub\Core\View;
use HotelHub\Enums\ReservationStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\RoomNotAvailableException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Repositories\ReviewRepository;
use HotelHub\Repositories\GuestFacilitiesRepository;
use HotelHub\Repositories\AppointmentRepository;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Repositories\AvailabilityRepository;
use HotelHub\Services\InvoiceService;
use HotelHub\Services\ReservationService;

/**
 * Controller-i nuk ka rregulla biznesi: merr input-in, thërret ReservationService
 * dhe vendos ku shkon përdoruesi (Post/Redirect/Get me 303).
 */
final readonly class ReservationController
{
    public function __construct(
        private ReservationService $reservations,
        private InvoiceService $invoices,
        private RoomRepository $rooms,
        private GuestRepository $guests,
        private ServiceRepository $services,
        private ?ReviewRepository $reviews = null,
        private ?GuestFacilitiesRepository $facilities = null,
        private ?AppointmentRepository $appointments = null,
        private ?RoomTypeRepository $roomTypes = null,
        private ?AvailabilityRepository $availability = null,
    ) {
    }

    public function index(): void
    {
        $user = Auth::requireLogin();
        $filters = Input::safeValues($_GET);
        $isStaff = Auth::isStaff();
        $canViewAll = Auth::can('reservations.view_all');
        $canManageVip = Auth::can('guest_experience.manage');
        $canViewEvents = Auth::can('events.manage') || Auth::can('events.financial');
        if (!$canManageVip) unset($filters['vip']);

        Response::html(View::render('reservations/index', [
            'title' => $isStaff ? 'Rezervimet' : ($canViewAll ? 'Rezervime për financa' : 'Rezervimet e mia'),
            ...$this->reservations->pageFor($filters, $user),
            'filters' => $filters,
            'isStaff' => $isStaff,
            'user' => $user,
            'canManageVip' => $canManageVip,
            'canViewEvents' => $canViewEvents,
            'isFinance' => $user['role'] === 'finance',
            'canViewAll' => $canViewAll,
            'statuses' => ReservationStatus::cases(),
            'scripts' => $isStaff ? ['/js/reservations-search.js?v=3'] : [],
        ]));
    }

    public function exportCsv(): never
    {
        $user = Auth::requireRole('admin', 'receptionist');
        $rows = $this->reservations->exportFor(Input::safeValues($_GET), $user);
        header('Content-Type: text/csv; charset=UTF-8');
        header('Content-Disposition: attachment; filename="hotel-erdi-rezervimet-' . date('Y-m-d') . '.csv"');
        header('Cache-Control: no-store');
        $output = fopen('php://output', 'wb');
        if ($output === false) {
            throw new AppException('Nuk u krijua skedari i eksportit.', 500);
        }
        fwrite($output, "\xEF\xBB\xBF");
        fputcsv($output, ['Kodi', 'Mysafiri', 'Telefoni', 'Email', 'Dhoma', 'Mbërritja', 'Largimi', 'Persona', 'Statusi', 'Totali'], ',', '"', '');
        foreach ($rows as $row) {
            $values = [
                $row['code'], $row['first_name'] . ' ' . $row['last_name'], $row['guest_phone'] ?? '',
                $row['guest_email'] ?? '', $row['room_number'], $row['check_in'], $row['check_out'],
                (int) $row['adults'] + (int) $row['children'], $row['rejection_reason'] !== null ? 'rejected' : $row['status'], $row['total_amount'],
            ];
            fputcsv($output, array_map(static function (mixed $value): string {
                $text = (string) $value;
                return preg_match('/^[=+@\\-\\t\\r]/', $text) === 1 ? "'" . $text : $text;
            }, $values), ',', '"', '');
        }
        fclose($output);
        exit;
    }

    public function create(): void
    {
        // Visiting availability is public; submitting a booking requires an account.
        // requireRole also stores this GET URL so login returns to the selected room/dates.
        $user = Auth::requireRole('guest', 'receptionist', 'admin');
        $this->renderCreate(Input::safeValues($_GET), [], null, 200);
    }

    public function store(): void
    {
        Csrf::verifyRequest();
        $user = Auth::requireRole('guest', 'receptionist', 'admin');

        try {
            $id = $this->reservations->create($_POST, $user);
        } catch (ValidationException $exception) {
            $this->renderCreate(Input::safeValues($_POST), $exception->errors(), null, 422);
        } catch (RoomNotAvailableException $exception) {
            $this->renderCreate(Input::safeValues($_POST), [], $exception->getMessage(), 409);
        }

        Flash::add('success', Auth::isStaff()
            ? 'Rezervimi u krijua dhe u konfirmua.'
            : 'Rezervimi u krijua. Recepsioni do ta konfirmojë së shpejti.');
        Response::redirect('/reservations/' . $id);
    }

    public function show(string $id): void
    {
        $this->renderShow((int) $id, [], [], 200);
    }

    public function edit(string $id): void
    {
        Auth::requireRole('receptionist', 'admin');
        $reservation = $this->reservations->findVisible((int) $id, Auth::requireLogin());
        $status = ReservationStatus::tryFrom((string) $reservation['status']);
        if ($status === null || !in_array($status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
            throw new AppException('Rezervimi mund të ndryshohet vetëm para check-in.', 422, null, 'RESERVATION_LOCKED');
        }

        Response::html(View::render('reservations/edit', [
            'title' => 'Ndrysho rezervimin',
            'reservation' => $reservation,
            'rooms' => $this->rooms->all(),
            'old' => [],
            'errors' => [],
            'today' => date('Y-m-d'),
            'conflict' => null,
        ]));
    }

    public function update(string $id): void
    {
        $user = Auth::requireRole('receptionist', 'admin');
        Csrf::verifyRequest();

        try {
            $this->reservations->update((int) $id, $_POST, $user);
        } catch (ValidationException $exception) {
            $this->renderEdit((int) $id, Input::safeValues($_POST), $exception->errors(), null, 422);
        } catch (RoomNotAvailableException $exception) {
            $this->renderEdit((int) $id, Input::safeValues($_POST), [], $exception->getMessage(), 409);
        }

        Flash::add('success', 'Rezervimi u përditësua.');
        Response::redirect('/reservations/' . (int) $id);
    }

    public function confirm(string $id): void
    {
        $this->action($id, fn (array $user) => $this->reservations->confirm((int) $id, $user), 'Rezervimi u konfirmua.');
    }

    public function reject(string $id): void
    {
        $this->action($id, fn (array $user) => $this->reservations->reject((int) $id, $user, Input::string($_POST, 'reason')), 'Kërkesa u refuzua.');
    }

    public function cancel(string $id): void
    {
        $this->action($id, fn (array $user) => $this->reservations->cancel((int) $id, $user, Input::string($_POST, 'reason')), 'Rezervimi u anulua.');
    }

    public function confirmRefund(string $id, string $payment): void
    {
        $this->action($id, fn (array $user) => $this->reservations->confirmRefund((int) $id, (int) $payment, $user), 'Rimbursimi u konfirmua.');
    }

    public function markNoShow(string $id): void
    {
        $this->action($id, fn (array $user) => $this->reservations->markNoShow((int) $id, $user), 'Mosparaqitja u regjistrua.');
    }

    public function checkIn(string $id): void
    {
        $details = [
            'special_requests' => Input::string($_POST, 'special_requests'),
            'room_condition' => Input::string($_POST, 'room_condition'),
        ];
        $this->action($id, fn (array $user) => $this->reservations->checkIn((int) $id, $user, $details), 'Check-in u krye. Dhoma është e zënë.');
    }

    public function checkOut(string $id): void
    {
        $details = [
            'special_requests' => Input::string($_POST, 'special_requests'),
            'room_condition' => Input::string($_POST, 'room_condition'),
        ];
        $this->action($id, fn (array $user) => $this->reservations->checkOut((int) $id, $user, $details), 'Check-out u krye. Dhoma kaloi në pastrim.');
    }

    public function addService(string $id): void
    {
        $this->action($id, fn (array $user) => $this->reservations->addService((int) $id, $_POST, $user), 'Shërbimi u shtua në faturë.');
    }

    public function addPayment(string $id): void
    {
        $this->action($id, fn (array $user) => $this->reservations->addPayment((int) $id, $_POST, $user), 'Pagesa u regjistrua.');
    }

    public function redeemVoucher(string $id): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        try {
            $amount = $this->reservations->redeemGiftVoucher((int) $id, Input::string($_POST, 'voucher_code'), $user);
            Flash::add('success', 'U përdor kuponi për ' . money($amount) . '.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        }
        Response::redirect('/reservations/' . (int) $id);
    }

    /**
     * Veprimet mbi një rezervim: gabimet e validimit dhe të rregullave shfaqen në të njëjtën faqe.
     *
     * @param callable(array): mixed $operation
     */
    private function action(string $id, callable $operation, string $successMessage): void
    {
        $user = Auth::requireLogin();
        Csrf::verifyRequest();

        try {
            if ($operation($user) === false) {
                Flash::add('error', 'Vendimi u ruajt, por emaili nuk u dërgua. Kontrolloni adresën dhe konfigurimin SMTP.');
            }
        } catch (ValidationException $exception) {
            $this->renderShow((int) $id, $exception->errors(), Input::safeValues($_POST), 422);
        } catch (AppException $exception) {
            if (in_array($exception->getStatusCode(), [403, 404], true)) {
                throw $exception;
            }
            $this->renderShow((int) $id, ['_action' => $exception->getMessage()], Input::safeValues($_POST), $exception->getStatusCode());
        }

        Flash::add('success', $successMessage);
        Response::redirect('/reservations/' . (int) $id);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $errors
     */
    private function renderEdit(int $id, array $values, array $errors, ?string $conflict, int $status): never
    {
        Auth::requireRole('receptionist', 'admin');
        $reservation = $this->reservations->findVisible($id, Auth::requireLogin());

        Response::html(View::render('reservations/edit', [
            'title' => 'Ndrysho rezervimin',
            'reservation' => $reservation,
            'rooms' => $this->rooms->all(),
            'old' => $values,
            'errors' => $errors,
            'today' => date('Y-m-d'),
            'conflict' => $conflict,
        ]), $status);
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, mixed> $old
     */
    private function renderShow(int $id, array $errors, array $old, int $status): never
    {
        $user = Auth::requireLogin();
        $reservation = $this->reservations->findVisible($id, $user);
        $isStaff = Auth::isStaff();

        Response::html(View::render('reservations/show', [
            'title' => 'Rezervimi ' . $reservation['code'],
            'user' => $user,
            'reservation' => $reservation,
            'invoice' => $this->invoices->forReservation($reservation),
            'status' => ReservationStatus::from($reservation['status']),
            'isStaff' => $isStaff,
            'canManageVip' => Auth::can('guest_experience.manage'),
            'isFinance' => $user['role'] === 'finance',
            'guestCanCancel' => $user['role'] === 'guest'
                && StayRules::guestCanCancel($reservation['check_in'], new \DateTimeImmutable()),
            'isGuest' => $user['role'] === 'guest',
            'canPay' => Auth::can('payments.record'),
            'paymentIdempotencyKey' => $old['idempotency_key'] ?? bin2hex(random_bytes(32)),
            'noShowDeadline' => $this->reservations->noShowDeadline($reservation['check_in']),
            'canCheckInToday' => StayRules::canCheckInOn($reservation['check_in'], $reservation['check_out'], date('Y-m-d'))
                && $reservation['room_status'] === 'available'
                && ($reservation['housekeeping_status'] ?? 'ready') === 'ready',
            'stayEvents' => $isStaff ? $this->reservations->stayEvents($id) : [],
            'services' => $isStaff ? $this->services->all(true) : [],
            'errors' => $errors,
            'old' => $old,
            'reviewExists' => $this->reviews?->existsForReservation($id) ?? false,
            'stripeEnabled' => trim((string) ($_ENV['STRIPE_SECRET_KEY'] ?? '')) !== '',
            'parkingRequests' => $this->facilities?->parkingRequests($id) ?? [],
            'parkingRates' => $user['role'] === 'guest' ? ($this->facilities?->rates() ?? []) : [],
            'transportRequests' => $this->facilities?->transportRequests($id) ?? [],
            'appointmentSlots' => $this->appointments?->slots($reservation['check_in'], $reservation['check_out']) ?? [],
            'appointments' => $this->appointments?->forReservation($id) ?? [],
        ]), $status);
    }

    /**
     * @param array<string, mixed> $values
     * @param array<string, string> $errors
     */
    private function renderCreate(array $values, array $errors, ?string $conflict, int $status): never
    {
        $isStaff = Auth::isStaff();
        $user = Auth::user();
        $isAnonymous = $user === null;
        $roomId = (int) ($values['room_id'] ?? 0);
        $room = null;
        $roomType = null;
        $roomUnavailable = false;
        if ($isStaff) {
            foreach ($this->rooms->all() as $candidate) {
                if ((int) $candidate['id'] === $roomId) {
                    $room = $candidate;
                    break;
                }
            }
        } else {
            $roomTypeId = (int) ($values['room_type_id'] ?? 0);
            if ($roomTypeId < 1 && $roomId > 0) {
                $legacyRoom = $this->rooms->find($roomId);
                $roomTypeId = (int) ($legacyRoom['room_type_id'] ?? 0);
                if ($roomTypeId > 0) $values['room_type_id'] = (string) $roomTypeId;
            }
            if ($roomTypeId > 0) $roomType = $this->roomTypes?->findPublic($roomTypeId);
            $checkIn = is_string($values['check_in'] ?? null) ? $values['check_in'] : '';
            $checkOut = is_string($values['check_out'] ?? null) ? $values['check_out'] : '';
            $guestCount = (int) ($values['adults'] ?? $values['guests'] ?? 1) + (int) ($values['children'] ?? 0);
            if ($roomType !== null && $this->availability !== null
                && \HotelHub\Core\StayRules::isValidDate($checkIn)
                && \HotelHub\Core\StayRules::isValidDate($checkOut) && $checkOut > $checkIn) {
                if ($roomId > 0) {
                    $matchingRooms = $this->availability->freeRooms($checkIn, $checkOut, max(1, $guestCount), $roomTypeId);
                    $roomUnavailable = !in_array($roomId, array_column($matchingRooms, 'room_id'), true);
                } else {
                    $matchingTypes = $this->availability->search($checkIn, $checkOut, max(1, $guestCount), $roomTypeId);
                    $roomUnavailable = $matchingTypes === [] || !$matchingTypes[0]['is_available'];
                }
            }
        }

        $returningGuest = $user !== null && $user['role'] === 'guest'
            && $this->guests->hasCompletedReservationForUser((int) $user['id']);
        $quote = null;
        $checkIn = is_string($values['check_in'] ?? null) ? $values['check_in'] : '';
        $checkOut = is_string($values['check_out'] ?? null) ? $values['check_out'] : '';
        $pricingType = $isStaff ? $room : $roomType;
        if ($pricingType !== null && \HotelHub\Core\StayRules::isValidDate($checkIn)
            && \HotelHub\Core\StayRules::isValidDate($checkOut) && $checkOut > $checkIn) {
            $pricingTypeId = (int) ($isStaff ? $pricingType['room_type_id'] : $pricingType['id']);
            $quote = $this->reservations->quote($pricingTypeId, (string) $pricingType['base_price'], $checkIn, $checkOut, $returningGuest);
        }

        if (!isset($values['adults']) && isset($values['guests'])) {
            $values['adults'] = $values['guests'];
        }

        Response::html(View::render('reservations/create', [
            'title' => 'Rezervim i ri',
            'room' => $room,
            'roomType' => $roomType,
            'roomUnavailable' => $roomUnavailable,
            'rooms' => $isStaff ? $this->rooms->all() : [],
            'guests' => $isStaff ? $this->guests->all() : [],
            'isStaff' => $isStaff,
            'isAnonymous' => $isAnonymous,
            'old' => $values,
            'errors' => $errors,
            'conflict' => $conflict,
            'today' => date('Y-m-d'),
            'returningGuest' => $returningGuest,
            'quote' => $quote,
        ]), $status);
    }
}
