<?php

declare(strict_types=1);

namespace HotelHub\Services;

use Closure;
use DateTimeImmutable;
use HotelHub\Core\Input;
use HotelHub\Core\Locale;
use HotelHub\Core\Money;
use HotelHub\Core\StayRules;
use HotelHub\Enums\PaymentMethod;
use HotelHub\Enums\ReservationStatus;
use HotelHub\Enums\RolePermissions;
use HotelHub\Enums\RoomStatus;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\InvalidStatusTransitionException;
use HotelHub\Exceptions\NotFoundException;
use HotelHub\Exceptions\RoomNotAvailableException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\GuestRepository;
use HotelHub\Repositories\AuditLogRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\RoomRepository;
use HotelHub\Repositories\RoomOperationsRepository;
use HotelHub\Repositories\ServiceRepository;
use HotelHub\Repositories\StripePaymentRepository;
use HotelHub\Repositories\PromotionRepository;
use HotelHub\Repositories\GiftVoucherRepository;
use HotelHub\Repositories\StayEventRepository;
use HotelHub\Services\PricingService;
use PDO;
use PDOException;
use Throwable;

/**
 * Rregullat e biznesit për rezervimet (RB01–RB09). Çdo veprim që lexon dhe pastaj shkruan
 * ndodh brenda një transaksioni me rreshtat përkatës të bllokuar (SELECT ... FOR UPDATE).
 *
 * @phpstan-type User array{id: int, name: string, email: string, role: string}
 */
final readonly class ReservationService
{
    /** Fushat që merren nga klienti; statusi, kodi, created_by dhe totali caktohen nga serveri. */
    public const ALLOWED_FIELDS = [
        'room_id', 'room_type_id', 'guest_id', 'check_in', 'check_out', 'adults', 'children', 'notes',
        'first_name', 'last_name', 'email', 'phone', 'document_number',
    ];

    private Closure $clock;

    public function __construct(
        private PDO $pdo,
        private ReservationRepository $reservations,
        private RoomRepository $rooms,
        private GuestRepository $guests,
        private ServiceRepository $services,
        ?Closure $clock = null,
        private ?ReservationNotificationService $notifications = null,
        private ?StripePaymentRepository $stripePayments = null,
        private ?RoomOperationsRepository $roomOperations = null,
        private ?AuditLogRepository $auditLogs = null,
        private ?PromotionRepository $promotions = null,
        private ?WaitlistNotificationService $waitlistNotifications = null,
        private ?GiftVoucherRepository $giftVouchers = null,
        private ?StayEventRepository $stayEvents = null,
        private ?PricingService $pricing = null,
    ) {
        $this->clock = $clock ?? static fn (): DateTimeImmutable => new DateTimeImmutable();
    }

    private function requirePaymentPermission(array $user): void
    {
        if (!RolePermissions::allows($user['role'], 'payments.record')) {
            throw new AppException('Pagesat regjistrohen vetëm nga recepsioni, financa ose administratori.', 403, null, 'FORBIDDEN');
        }
    }

    private static function canViewAllReservations(array $user): bool
    {
        return RolePermissions::allows($user['role'], 'reservations.view_all');
    }

    public function today(): string
    {
        return ($this->clock)()->format('Y-m-d');
    }

    /** @return array<string, mixed> */
    public function quote(int $roomTypeId, string $baseRate, string $checkIn, string $checkOut, bool $returningGuest = false): array
    {
        if ($this->pricing !== null) return $this->pricing->quote($roomTypeId, $baseRate, $checkIn, $checkOut, $returningGuest);
        $nights = StayRules::nights($checkIn, $checkOut);
        $subtotal = Money::mul(Money::normalize($baseRate), $nights);
        $rates = [];
        $date = new DateTimeImmutable($checkIn);
        for ($i = 0; $i < $nights; $i++) {
            $rates[] = ['date' => $date->format('Y-m-d'), 'base_rate' => Money::normalize($baseRate), 'rate' => Money::normalize($baseRate), 'rule_id' => null, 'rule_name' => null, 'rule_mode' => null, 'rule_value' => null, 'rule_priority' => null];
            $date = $date->modify('+1 day');
        }
        $discount = $returningGuest ? bcdiv(bcmul($subtotal, '10.00', 2), '100.00', 2) : '0.00';
        $discountPercent = $returningGuest ? '10.00' : '0.00';
        $label = $returningGuest ? 'Zbritje për mysafir të kthyer (10%)' : null;
        $promotion = $this->promotions?->bestForStay($roomTypeId, $checkIn, $checkOut, $subtotal);
        if ($promotion !== null && Money::compare($promotion['discount_amount'], $discount) > 0) {
            $discount = $promotion['discount_amount'];
            $discountPercent = $promotion['discount_percent'];
            $label = $promotion['name'];
        } else {
            $promotion = null;
        }
        return [
            'nights' => $nights, 'base_subtotal' => $subtotal, 'subtotal' => $subtotal,
            'discount' => Money::normalize($discount), 'percent' => Money::normalize($discountPercent),
            'discount_label' => $label, 'promotion_id' => $promotion['id'] ?? null,
            'promotion_name' => $promotion['name'] ?? null, 'total' => Money::sub($subtotal, $discount),
            'nightly_rates' => $rates,
        ];
    }

    // ------------------------------------------------------------------ krijimi

    /**
     * KF11, KF12, UC1, UC2.
     *
     * @param array<string, mixed> $input
     * @param User $user
     */
    public function create(array $input, array $user): int
    {
        return $this->createFor($input, $user);
    }

    /** @param array<string, mixed> $input @param User $user */
    private function createFor(array $input, array $user): int
    {
        $input = array_intersect_key($input, array_flip(self::ALLOWED_FIELDS));
        $isStaff = self::isStaff($user);
        $data = $this->validateCreate($input, $isStaff);

        $id = $this->transaction(function () use ($data, $user, $isStaff): int {
            $room = $data['room_id'] > 0 && !$isStaff
                ? $this->rooms->lockAvailableRoom($data['room_id'], (int) $data['room_type_id'], $data['check_in'], $data['check_out'], $data['adults'] + $data['children'])
                : ($data['room_id'] > 0
                    ? $this->rooms->lockWithType($data['room_id'])
                : $this->rooms->lockAvailableByType(
                    (int) $data['room_type_id'], $data['check_in'], $data['check_out'], $data['adults'] + $data['children'],
                ));
            if ($room === null) {
                if (!$isStaff) {
                    throw new RoomNotAvailableException($data['room_id'] > 0
                        ? 'Dhoma e zgjedhur nuk është më e disponueshme për datat e zgjedhura.'
                        : 'Ky lloj dhome nuk është më i disponueshëm për datat e zgjedhura.');
                }
                throw new ValidationException(['room_id' => 'Dhoma e zgjedhur nuk ekziston.']);
            }
            if ($room['status'] === RoomStatus::Maintenance->value) {
                throw new RoomNotAvailableException($isStaff
                    ? sprintf('Dhoma %s është në mirëmbajtje.', $room['number'])
                    : 'Ky lloj dhome nuk është më i disponueshëm për datat e zgjedhura.');
            }
            if ($data['adults'] + $data['children'] > (int) $room['capacity']) {
                throw new ValidationException([
                    'adults' => $isStaff
                        ? sprintf('Dhoma %s pranon deri në %d persona.', $room['number'], $room['capacity'])
                        : sprintf('Ky lloj dhome pranon deri në %d persona.', $room['capacity']),
                ]);
            }
            $roomId = (int) $room['id'];
            if ($this->reservations->countOverlaps($roomId, $data['check_in'], $data['check_out']) > 0) {
                throw new RoomNotAvailableException($isStaff
                    ? sprintf('Dhoma %s është e rezervuar për datat e zgjedhura.', $room['number'])
                    : 'Ky lloj dhome nuk është më i disponueshëm për datat e zgjedhura.');
            }

            $guestId = $isStaff ? $this->resolveStaffGuest($data) : $this->resolveOwnGuest($user);
            $returningGuest = !$isStaff && $this->guests->hasCompletedReservationForUser((int) $user['id']);
            $quote = $this->quote((int) $room['room_type_id'], (string) $room['base_price'], $data['check_in'], $data['check_out'], $returningGuest);
            $subtotalAmount = $quote['subtotal'];
            $discountPercent = $quote['percent'];
            $discountAmount = $quote['discount'];
            $promotionId = $quote['promotion_id'];
            $promotionName = $quote['promotion_name'];
            $totalAmount = $quote['total'];

            $reservationId = $this->insertWithUniqueCode([
                'guest_id' => $guestId,
                'room_id' => $roomId,
                'created_by' => (int) $user['id'],
                'booking_language' => $isStaff ? null : Locale::current(),
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'adults' => $data['adults'],
                'children' => $data['children'],
                // rezervimet nga recepsioni krijohen direkt të konfirmuara (11.1, hapi 3)
                'status' => ($isStaff ? ReservationStatus::Confirmed : ReservationStatus::Pending)->value,
                'subtotal_amount' => $subtotalAmount,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'promotion_id' => $promotionId,
                'promotion_name' => $promotionName,
                'total_amount' => $totalAmount,     // RB05
                'notes' => $data['notes'],
            ]);
            if (!$isStaff) {
                $minutes = max(1, (int) ($_ENV['PENDING_CONFIRM_MINUTES'] ?? 1440));
                $deadline = ($this->clock)()->modify("+$minutes minutes")->format('Y-m-d H:i:s');
                $this->pdo->prepare('UPDATE reservations SET confirm_by=? WHERE id=?')->execute([$deadline, $reservationId]);
            }
            $this->pricing?->saveReservationRates($reservationId, $quote['nightly_rates']);
            $this->auditLogs?->record((int) $user['id'], 'reservation.created', 'reservation', $reservationId, null, [
                'guest_id' => $guestId,
                'room_id' => $roomId,
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'status' => ($isStaff ? ReservationStatus::Confirmed : ReservationStatus::Pending)->value,
                'subtotal_amount' => $subtotalAmount,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'promotion_id' => $promotionId,
                'promotion_name' => $promotionName,
                'total_amount' => $totalAmount,
            ]);

            return $reservationId;
        });
        $this->notifications?->reservationChanged($id, $isStaff ? 'confirmed' : 'requested');
        return $id;
    }

    // ------------------------------------------------------------------ ndryshimi

    /**
     * Ndryshon vetëm rezervimet që nuk janë check-in/check-out/anuluar.
     * Fushat dhe çmimi llogariten nga serveri; mbivendosja kontrollohet me përjashtimin e rezervimit aktual.
     */
    public function update(int $id, array $input, array $user): void
    {
        $this->requireStaff($user);

        $this->transaction(function () use ($id, $input, $user): void {
            $reservation = $this->reservations->lock($id);
            if ($reservation === null) {
                throw new NotFoundException('Rezervimi nuk u gjet.', 'RESERVATION_NOT_FOUND');
            }

            $status = ReservationStatus::tryFrom((string) $reservation['status']);
            if ($status === null || !in_array($status, [ReservationStatus::Pending, ReservationStatus::Confirmed], true)) {
                throw new AppException('Rezervimi mund të ndryshohet vetëm para check-in.', 422, null, 'RESERVATION_LOCKED');
            }
            $this->assertWithinDeadline($reservation);
            $this->assertNoPendingOnlinePayment($id);

            $data = $this->validateUpdate($input);
            $room = $this->rooms->lockWithType($data['room_id']);
            if ($room === null) {
                throw new ValidationException(['room_id' => 'Dhoma e zgjedhur nuk ekziston.']);
            }
            if ($room['status'] === RoomStatus::Maintenance->value) {
                throw new RoomNotAvailableException(sprintf('Dhoma %s është në mirëmbajtje.', $room['number']));
            }
            if ($data['adults'] + $data['children'] > (int) $room['capacity']) {
                throw new ValidationException([
                    'adults' => sprintf('Dhoma %s pranon deri në %d persona.', $room['number'], $room['capacity']),
                ]);
            }
            if ($this->reservations->countOverlaps($data['room_id'], $data['check_in'], $data['check_out'], $id) > 0) {
                throw new RoomNotAvailableException(
                    sprintf('Dhoma %s është e zënë për datat e zgjedhura.', $room['number']),
                );
            }

            $pricingChanged = (int) $reservation['room_id'] !== $data['room_id']
                || $reservation['check_in'] !== $data['check_in']
                || $reservation['check_out'] !== $data['check_out'];
            $before = [
                'room_id' => (int) $reservation['room_id'],
                'check_in' => $reservation['check_in'],
                'check_out' => $reservation['check_out'],
                'adults' => (int) $reservation['adults'],
                'children' => (int) $reservation['children'],
                'total_amount' => (string) $reservation['total_amount'],
                'promotion_id' => $reservation['promotion_id'] ?? null,
                'promotion_name' => $reservation['promotion_name'] ?? null,
            ];
            if ($pricingChanged) {
                $guestUserId = (int) ($reservation['guest_user_id'] ?? 0);
                $returningGuest = $guestUserId > 0 && $this->guests->hasCompletedReservationForUser($guestUserId);
                $quote = $this->quote((int) $room['room_type_id'], (string) $room['base_price'], $data['check_in'], $data['check_out'], $returningGuest);
                $subtotalAmount = $quote['subtotal'];
                $discountPercent = $quote['percent'];
                $discountAmount = $quote['discount'];
                $totalAmount = $quote['total'];
                $promotionId = $quote['promotion_id'];
                $promotionName = $quote['promotion_name'];
            } else {
                $quote = null;
                $subtotalAmount = (string) ($reservation['subtotal_amount'] ?? $reservation['total_amount']);
                $discountPercent = (string) ($reservation['discount_percent'] ?? '0.00');
                $discountAmount = (string) ($reservation['discount_amount'] ?? '0.00');
                $totalAmount = (string) $reservation['total_amount'];
                $promotionId = $reservation['promotion_id'] ?? null;
                $promotionName = $reservation['promotion_name'] ?? null;
            }
            if ($pricingChanged && Money::compare($this->balance(['id' => $id, 'total_amount' => $totalAmount]), '0') < 0) {
                throw new ValidationException(['room_id' => 'Totali i ri është më i ulët se shuma e paguar. Kontrolloni dhomën dhe datat.']);
            }
            $this->reservations->update(
                $id,
                $data['room_id'],
                $data['check_in'],
                $data['check_out'],
                $data['adults'],
                $data['children'],
                $subtotalAmount,
                $discountPercent,
                $discountAmount,
                $totalAmount,
                $data['notes'],
                $promotionId,
                $promotionName,
            );
            if ($pricingChanged) $this->pricing?->saveReservationRates($id, $quote['nightly_rates']);
            $this->auditLogs?->record((int) $user['id'], 'reservation.updated', 'reservation', $id, $before, [
                'room_id' => $data['room_id'],
                'check_in' => $data['check_in'],
                'check_out' => $data['check_out'],
                'adults' => $data['adults'],
                'children' => $data['children'],
                'subtotal_amount' => $subtotalAmount,
                'total_amount' => $totalAmount,
                'discount_percent' => $discountPercent,
                'discount_amount' => $discountAmount,
                'promotion_id' => $promotionId,
                'promotion_name' => $promotionName,
                'repriced' => $pricingChanged,
            ]);
        });
    }

    /** @return array{room_id: int, check_in: string, check_out: string, adults: int, children: int, notes: ?string} */
    private function validateUpdate(array $input): array
    {
        $errors = [];

        try {
            $criteria = AvailabilityService::validateCriteria([
                'check_in' => $input['check_in'] ?? '',
                'check_out' => $input['check_out'] ?? '',
                'guests' => '1',
            ], $this->today());
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $criteria = null;
        }

        $roomId = Input::string($input, 'room_id');
        if (filter_var($roomId, FILTER_VALIDATE_INT) === false || (int) $roomId < 1) {
            $errors['room_id'] = 'Zgjidhni dhomën.';
        }

        $adults = trim(Input::string($input, 'adults'));
        $children = trim(Input::string($input, 'children')) === '' ? '0' : trim(Input::string($input, 'children'));
        if (filter_var($adults, FILTER_VALIDATE_INT) === false || (int) $adults < 1 || (int) $adults > 6) {
            $errors['adults'] = 'Numri i të rriturve duhet të jetë 1–6.';
        }
        if (filter_var($children, FILTER_VALIDATE_INT) === false || (int) $children < 0 || (int) $children > 5) {
            $errors['children'] = 'Numri i fëmijëve duhet të jetë 0–5.';
        }

        $notes = trim(Input::string($input, 'notes'));
        if (mb_strlen($notes) > 1000) {
            $errors['notes'] = 'Shënimet nuk mund të kalojnë 1000 karaktere.';
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'room_id' => (int) $roomId,
            'check_in' => $criteria['check_in'],
            'check_out' => $criteria['check_out'],
            'adults' => (int) $adults,
            'children' => (int) $children,
            'notes' => $notes === '' ? null : $notes,
        ];
    }

    // ------------------------------------------------------------------ leximi

    /**
     * KF15: mysafiri sheh vetëm rezervimet e veta; stafi i sheh të gjitha.
     *
     * @param User $user
     */
    public function findVisible(int $id, array $user): array
    {
        $reservation = $this->reservations->find($id);
        if ($reservation === null) {
            throw new NotFoundException('Rezervimi nuk u gjet.', 'RESERVATION_NOT_FOUND');
        }
        if (!self::canViewAllReservations($user) && (int) $reservation['guest_user_id'] !== (int) $user['id']) {
            throw new AppException('Nuk keni qasje në këtë rezervim.', 403, null, 'FORBIDDEN');
        }

        return $reservation;
    }

    /**
     * @param array<string, mixed> $filters
     * @param User $user
     * @return list<array<string, mixed>>
     */
    public function listFor(array $filters, array $user, ?int $limit = null, int $offset = 0): array
    {
        $status = ReservationStatus::tryFrom(Input::string($filters, 'status'));
        $clean = [
            'status' => $status === null ? '' : $status->value,
            'date' => StayRules::isValidDate(Input::string($filters, 'date')) ? Input::string($filters, 'date') : '',
            'q' => mb_substr(trim(Input::string($filters, 'q')), 0, 60),
        ];

        $vip = Input::string($filters, 'vip');
        if (RolePermissions::allows($user['role'], 'guest_experience.manage') && in_array($vip, ['0', '1'], true)) {
            $clean['vip'] = $vip;
        }

        return $this->reservations->search($clean, self::canViewAllReservations($user) ? null : (int) $user['id'], $limit, $offset);
    }

    public function pageFor(array $filters, array $user): array
    {
        $page = max(1, min(10000000, (int) Input::string($filters, 'page')));
        $size = 25;
        $rows = $this->listFor($filters, $user, $size + 1, ($page - 1) * $size);
        return ['page' => $page, 'hasNext' => count($rows) > $size, 'reservations' => array_slice($rows, 0, $size)];
    }

    public function exportFor(array $filters, array $user): \Generator
    {
        for ($offset = 0; ; $offset += 500) {
            $batch = $this->listFor($filters, $user, 500, $offset);
            yield from $batch;
            if (count($batch) < 500) break;
        }
    }

    public function accountStats(int $userId): array
    {
        return $this->reservations->accountStats($userId);
    }

    // ------------------------------------------------------------------ statuset

    /**
     * KF13: recepsionisti konfirmon një rezervim pending.
     *
     * @param User $user
     */
    public function confirm(int $id, array $user): bool
    {
        $this->requireStaff($user);
        $this->transaction(function () use ($id, $user): void {
            $reservation = $this->lockReservation($id);
            $this->assertWithinDeadline($reservation);
            $this->transition($reservation, ReservationStatus::Confirmed, (int) $user['id']);
        });
        return $this->notifications?->reservationChanged($id, 'confirmed') ?? false;
    }

    /**
     * KF14, RB07: mysafiri anulon deri 24 orë para mbërritjes; stafi në çdo kohë para check-in.
     *
     * @param User $user
     */
    public function cancel(int $id, array $user, string $reason = ''): void
    {
        $this->release($id, $user, $reason, false);
    }

    public function reject(int $id, array $user, string $reason): bool
    {
        $this->requireStaff($user);
        return $this->release($id, $user, $reason, true);
    }

    private function release(int $id, array $user, string $reason, bool $rejected): bool
    {
        $reason = trim($reason);
        if ($rejected && !preg_match('/\S/u', $reason)) {
            throw new ValidationException(['reason' => 'Shkruani arsyen e refuzimit.']);
        }
        if (mb_strlen($reason) > 500) {
            throw new ValidationException(['reason' => 'Arsyeja nuk mund të kalojë 500 karaktere.']);
        }
        $vacancy = $this->transaction(function () use ($id, $user, $reason, $rejected): array {
            $reservation = $this->lockReservation($id);
            if ($rejected && $reservation['status'] !== ReservationStatus::Pending->value) {
                throw new AppException('Vetëm kërkesat në pritje mund të refuzohen.', 409);
            }

            if (!self::isStaff($user)) {
                if ((int) $reservation['guest_user_id'] !== (int) $user['id']) {
                    throw new AppException('Nuk keni qasje në këtë rezervim.', 403, null, 'FORBIDDEN');
                }
                if (!StayRules::guestCanCancel($reservation['check_in'], ($this->clock)())) {
                    throw new AppException(
                        'Anulimi online lejohet deri 24 orë para mbërritjes. Kontaktoni recepsionin.',
                        422,
                        null,
                        'CANCELLATION_WINDOW_CLOSED',
                    );
                }
            }

            $this->transition($reservation, ReservationStatus::Cancelled, (int) $user['id'], [
                ($rejected ? 'rejection_reason' : 'cancellation_reason') => $reason === '' ? null : $reason,
            ]);
            (new RefundService($this->pdo))->enqueue($id);
            return $reservation;
        });
        $sent = $this->notifications?->reservationChanged($id, $rejected ? 'rejected' : 'cancelled');
        $this->waitlistNotifications?->roomBecameAvailable(
            (string) $vacancy['check_in'], (string) $vacancy['check_out'], (int) $vacancy['room_type_id'],
        );
        return $sent ?? false;
    }

    private function assertWithinDeadline(array $reservation): void
    {
        if ($reservation['status'] === 'pending' && $reservation['confirm_by'] && $reservation['confirm_by'] <= ($this->clock)()->format('Y-m-d H:i:s')) {
            throw new AppException('Afati i konfirmimit ka skaduar.', 409, null, 'CONFIRMATION_EXPIRED');
        }
    }

    public function expirePending(): int
    {
        $now = ($this->clock)()->format('Y-m-d H:i:s');
        $due = $this->pdo->prepare("SELECT id FROM reservations WHERE status='pending' AND confirm_by<=? ORDER BY confirm_by LIMIT 500");
        $due->execute([$now]);
        $count = 0;
        foreach ($due->fetchAll(PDO::FETCH_COLUMN) as $id) {
            $vacancy = $this->transaction(function () use ($id, $now): ?array {
                $r = $this->lockReservation((int) $id);
                if ($r['status'] !== 'pending' || !$r['confirm_by'] || $r['confirm_by'] > $now) return null;
                $this->transition($r, ReservationStatus::Cancelled, null, ['cancellation_reason' => 'Afati i konfirmimit ka skaduar.']);
                (new RefundService($this->pdo))->enqueue((int) $id);
                return $r;
            });
            if ($vacancy) {
                $this->waitlistNotifications?->roomBecameAvailable($vacancy['check_in'], $vacancy['check_out'], (int) $vacancy['room_type_id']);
                $count++;
            }
        }
        return $count;
    }

    public function confirmRefund(int $id, int $payment, array $user): void
    {
        $this->requirePaymentPermission($user);
        (new RefundService($this->pdo))->confirmManual($id, $payment, (int) $user['id']);
    }

    public function noShowDeadline(string $checkIn): DateTimeImmutable
    {
        $cutoff = $_ENV['NO_SHOW_TIME'] ?? '22:00';
        if (!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $cutoff)) $cutoff = '22:00';
        return new DateTimeImmutable($checkIn . ' ' . $cutoff);
    }

    public function markNoShow(int $id, array $user): void
    {
        $this->requireStaff($user);
        $vacancy = $this->transaction(function () use ($id, $user): array {
            $reservation = $this->lockReservation($id);
            $deadline = $this->noShowDeadline($reservation['check_in']);
            if ($reservation['status'] !== ReservationStatus::Confirmed->value || ($this->clock)() < $deadline) {
                throw new AppException('Mosparaqitja lejohet pas ' . $deadline->format('d.m.Y H:i'), 422, null, 'NO_SHOW_NOT_ALLOWED');
            }
            $this->transition($reservation, ReservationStatus::NoShow, (int) $user['id']);
            return $reservation;
        });
        $this->waitlistNotifications?->roomBecameAvailable($vacancy['check_in'], $vacancy['check_out'], (int) $vacancy['room_type_id']);
        $this->notifications?->reservationChanged($id, 'no_show');
    }

    /**
     * KF16, UC3: vetëm për rezervim confirmed, nga dita e mbërritjes; dhoma → occupied.
     *
     * @param User $user
     */
    public function checkIn(int $id, array $user, array $details = []): void
    {
        $this->requireStaff($user);
        $details = $this->validateStayEventDetails($details);
        $this->transaction(function () use ($id, $user, $details): void {
            $reservation = $this->lockReservation($id);
            $current = ReservationStatus::from($reservation['status']);
            if (!$current->canTransitionTo(ReservationStatus::CheckedIn)) {
                throw new InvalidStatusTransitionException($current, ReservationStatus::CheckedIn);
            }

            $today = $this->today();
            if (!StayRules::canCheckInOn($reservation['check_in'], $reservation['check_out'], $today)) {
                throw new AppException(
                    $today < $reservation['check_in']
                        ? sprintf('Check-in lejohet nga data e mbërritjes (%s).', $reservation['check_in'])
                        : 'Data e planifikuar e mbërritjes ka kaluar; check-in nuk mund të kryhet më.',
                    422,
                    null,
                    'CHECK_IN_NOT_ALLOWED',
                );
            }

            $room = $this->rooms->lockWithType((int) $reservation['room_id']);
            if ($room === null || $room['status'] !== RoomStatus::Available->value
                || ($room['housekeeping_status'] ?? 'ready') !== 'ready') {
                throw new AppException(
                    sprintf(
                        'Dhoma %s nuk është gati (statusi: %s). Shënojeni si të lirë pas pastrimit.',
                        $room['number'] ?? '',
                        $room['status'] ?? '?',
                    ),
                    409,
                    null,
                    'ROOM_NOT_READY',
                );
            }

            $this->transition($reservation, ReservationStatus::CheckedIn, (int) $user['id']);
            $this->rooms->updateStatus((int) $reservation['room_id'], RoomStatus::Occupied->value);
            $this->recordStayEvent($reservation, (int) $user['id'], 'check_in', $details);
        });
    }

    /**
     * KF20, RB08, UC5: vetëm me bilanc 0; dhoma → cleaning.
     *
     * @param User $user
     */
    public function checkOut(int $id, array $user, array $details = []): void
    {
        $this->requireStaff($user);
        $details = $this->validateStayEventDetails($details);
        $this->transaction(function () use ($id, $user, $details): void {
            $reservation = $this->lockReservation($id);
            $current = ReservationStatus::from($reservation['status']);
            if (!$current->canTransitionTo(ReservationStatus::CheckedOut)) {
                throw new InvalidStatusTransitionException($current, ReservationStatus::CheckedOut);
            }

            $balance = $this->balance($reservation);
            if (Money::compare($balance, '0') !== 0) {
                throw new AppException(
                    sprintf('Check-out nuk lejohet: mbeten %s për t\'u paguar.', Money::format($balance)),
                    422,
                    null,
                    'OUTSTANDING_BALANCE',
                );
            }

            $this->rooms->lockWithType((int) $reservation['room_id']);
            $this->transition($reservation, ReservationStatus::CheckedOut, (int) $user['id']);
            if ($this->roomOperations !== null) {
                $roomChange = $this->roomOperations->markNeedsCleaningAfterCheckout(
                    (int) $reservation['room_id'],
                    (int) $user['id'],
                );
                if ($roomChange !== null
                    && ($roomChange['previous_room_status'] !== $roomChange['room_status']
                        || $roomChange['previous_housekeeping_status'] !== $roomChange['housekeeping_status'])) {
                    $this->auditLogs?->record((int) $user['id'], 'room.status_changed', 'room', (int) $reservation['room_id'], [
                        'status' => $roomChange['previous_room_status'],
                        'housekeeping_status' => $roomChange['previous_housekeeping_status'],
                    ], [
                        'status' => $roomChange['room_status'],
                        'housekeeping_status' => $roomChange['housekeeping_status'],
                    ]);
                }
            } else {
                $this->rooms->updateStatus((int) $reservation['room_id'], RoomStatus::Cleaning->value);
            }
            $this->recordStayEvent($reservation, (int) $user['id'], 'check_out', $details);
        });
        $this->notifications?->reservationChanged($id, 'checked_out');
    }

    // ------------------------------------------------------------------ shërbimet dhe pagesat

    /**
     * KF17, RB09, UC4: çmimi i shërbimit ruhet në momentin e shtimit.
     *
     * @param array<string, mixed> $input service_id, quantity
     * @param User $user
     */
    public function addService(int $id, array $input, array $user): void
    {
        $this->requireStaff($user);
        $serviceId = Input::string($input, 'service_id');
        $quantity = Input::string($input, 'quantity') === '' ? '1' : Input::string($input, 'quantity');
        $errors = [];
        if (filter_var($serviceId, FILTER_VALIDATE_INT) === false || (int) $serviceId < 1) {
            $errors['service_id'] = 'Zgjidhni shërbimin.';
        }
        if (filter_var($quantity, FILTER_VALIDATE_INT) === false || (int) $quantity < 1 || (int) $quantity > 99) {
            $errors['quantity'] = 'Sasia duhet të jetë 1–99.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        $this->transaction(function () use ($id, $serviceId, $quantity, $user): void {
            $reservation = $this->lockReservation($id);
            $this->assertWithinDeadline($reservation);
            $this->assertNoPendingOnlinePayment($id);
            $status = ReservationStatus::from($reservation['status']);
            if (!in_array($status, [ReservationStatus::Confirmed, ReservationStatus::CheckedIn], true)) {
                throw new AppException(
                    'Shërbimet shtohen vetëm në rezervime të konfirmuara ose me mysafir brenda.',
                    422,
                    null,
                    'RESERVATION_NOT_ACTIVE',
                );
            }

            $service = $this->services->find((int) $serviceId);
            if ($service === null || !(bool) $service['active']) {
                throw new ValidationException(['service_id' => 'Shërbimi nuk ekziston ose nuk është aktiv.']);
            }

            $totalsBefore = $this->reservations->totals($id);
            $unitPrice = Money::normalize((string) $service['price']);
            $this->reservations->addService(
                $id,
                (int) $service['id'],
                (int) $quantity,
                $unitPrice,
                (int) $user['id'],
            );
            $totalsAfter = $this->reservations->totals($id);
            $this->auditLogs?->record((int) $user['id'], 'reservation.service_added', 'reservation', $id, [
                'services_total' => $totalsBefore['services_total'],
            ], [
                'service_id' => (int) $service['id'],
                'quantity' => (int) $quantity,
                'unit_price' => $unitPrice,
                'services_total' => $totalsAfter['services_total'],
            ]);
        });
    }

    /**
     * KF18: pagesë e pjesshme ose e plotë; shuma > 0 dhe jo më e madhe se bilanci.
     *
     * @param array<string, mixed> $input amount, method, reference
     * @param User $user
     */
    public function addPayment(int $id, array $input, array $user): int
    {
        $this->requirePaymentPermission($user);
        $amount = str_replace(',', '.', trim(Input::string($input, 'amount')));
        $method = PaymentMethod::tryFrom(Input::string($input, 'method'));
        $reference = trim(Input::string($input, 'reference'));
        $idempotencyKey = trim(Input::string($input, 'idempotency_key'));
        if ($idempotencyKey === '') $idempotencyKey = bin2hex(random_bytes(32));
        $errors = [];
        if (!Money::isValid($amount) || Money::compare($amount, '0') <= 0) {
            $errors['amount'] = 'Shkruani një shumë pozitive me deri në dy shifra dhjetore.';
        }
        if ($method === null || $method === PaymentMethod::GiftVoucher) {
            $errors['method'] = 'Zgjidhni metodën e pagesës.';
        }
        if (mb_strlen($reference) > 100) {
            $errors['reference'] = 'Referenca nuk mund të kalojë 100 karaktere.';
        }
        if (preg_match('/^[a-f0-9]{64}$/', $idempotencyKey) !== 1) {
            $errors['idempotency_key'] = 'Invalid payment request token. Refresh the page.';
        }
        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return $this->transaction(function () use ($id, $amount, $method, $reference, $user, $idempotencyKey): int {
            $reservation = $this->lockReservation($id);
            $existing = $this->reservations->paymentByIdempotencyKey($idempotencyKey);
            if ($existing !== null) {
                $samePayment = (int) $existing['reservation_id'] === $id
                    && Money::compare((string) $existing['amount'], Money::normalize($amount)) === 0
                    && $existing['method'] === $method->value
                    && ($existing['reference'] ?? null) === ($reference === '' ? null : $reference)
                    && (int) ($existing['received_by'] ?? 0) === (int) $user['id'];
                if ($samePayment) return (int) $existing['id'];
                throw new AppException('This payment form was already used. Refresh the page.', 409, null, 'PAYMENT_REQUEST_REPLAYED');
            }
            $this->assertWithinDeadline($reservation);
            $this->assertNoPendingOnlinePayment($id);
            if (!ReservationStatus::from($reservation['status'])->isOpen()) {
                throw new AppException(
                    'Pagesat regjistrohen vetëm për rezervime aktive.',
                    422,
                    null,
                    'RESERVATION_NOT_ACTIVE',
                );
            }

            // Pa këtë kontroll, një pagesë më e madhe se bilanci e bën check-out-in të pamundur
            // RB08 kërkon bilanc saktësisht 0.
            $balance = $this->balance($reservation);
            if (Money::compare(Money::normalize($amount), $balance) > 0) {
                throw new ValidationException([
                    'amount' => sprintf('Shuma kalon bilancin e mbetur (%s).', Money::format($balance)),
                ]);
            }

            $paymentId = $this->reservations->addPayment(
                $id,
                Money::normalize($amount),
                $method->value,
                $reference === '' ? null : $reference,
                (int) $user['id'],
                $idempotencyKey,
            );
            $newBalance = $this->balance($reservation);
            $this->auditLogs?->record((int) $user['id'], 'payment.recorded', 'payment', $paymentId, [
                'reservation_id' => $id,
                'balance' => $balance,
            ], [
                'reservation_id' => $id,
                'amount' => Money::normalize($amount),
                'method' => $method->value,
                'balance' => $newBalance,
            ]);

            return $paymentId;
        });
    }

    public function redeemGiftVoucher(int $id, string $code, array $user): string
    {
        if (($user['role'] ?? '') !== 'guest') throw new AppException('Kuponi mund të përdoret nga mysafiri i rezervimit.', 403);
        $code = strtoupper(trim($code));
        if (preg_match('/^[A-F0-9]{32}$/', $code) !== 1) throw new ValidationException(['voucher_code' => 'Kodi i kuponit nuk është i vlefshëm.']);

        $amount = $this->transaction(function () use ($id, $code, $user): string {
            $reservation = $this->lockReservation($id);
            if ((int) $reservation['guest_user_id'] !== (int) $user['id']) throw new AppException('Nuk keni qasje në këtë rezervim.', 403);
            if (!ReservationStatus::from($reservation['status'])->isOpen()) throw new AppException('Kuponi mund të përdoret vetëm për rezervim aktiv.', 422);
            $this->assertWithinDeadline($reservation);
            $this->assertNoPendingOnlinePayment($id);
            $balance = $this->balance($reservation);
            if (Money::compare($balance, '0') <= 0) throw new AppException('Rezervimi nuk ka bilanc të mbetur.', 422);
            if ($this->giftVouchers === null) throw new AppException('Kuponët nuk janë konfiguruar.', 503);
            $voucher = $this->giftVouchers->lockByCode($code);
            if ($voucher === null || $voucher['status'] !== 'active'
                || ($voucher['expires_on'] !== null && $voucher['expires_on'] < $this->today())
                || Money::compare((string) $voucher['balance'], '0') <= 0) {
                throw new ValidationException(['voucher_code' => 'Kuponi nuk ekziston, ka skaduar ose nuk ka më bilanc.']);
            }
            $redeemAmount = Money::compare((string) $voucher['balance'], $balance) < 0
                ? Money::normalize((string) $voucher['balance']) : $balance;
            $paymentId = $this->reservations->addPayment($id, $redeemAmount, PaymentMethod::GiftVoucher->value, 'Kupon dhuratë', (int) $user['id']);
            $remaining = Money::sub((string) $voucher['balance'], $redeemAmount);
            $this->giftVouchers->updateBalance((int) $voucher['id'], $remaining, Money::compare($remaining, '0') === 0 ? 'exhausted' : 'active');
            $this->giftVouchers->recordRedemption((int) $voucher['id'], $id, $paymentId, $redeemAmount, (int) $user['id']);
            $this->auditLogs?->record((int) $user['id'], 'gift_voucher.redeemed', 'gift_voucher', (int) $voucher['id'], [
                'balance' => (string) $voucher['balance'],
            ], [
                'balance' => $remaining, 'reservation_id' => $id, 'amount' => $redeemAmount,
            ]);
            return $redeemAmount;
        });
        $this->notifications?->reservationChanged($id, 'paid');
        return $amount;
    }

    // ------------------------------------------------------------------ ndihmëse

    /**
     * @param array<string, mixed> $input
     * @return array{room_id: int, room_type_id: ?int, guest_id: ?int, check_in: string, check_out: string, adults: int,
     *     children: int, notes: ?string, new_guest: ?array<string, ?string>}
     */
    private function validateCreate(array $input, bool $isStaff): array
    {
        $errors = [];
        $today = $this->today();

        try {
            $criteria = AvailabilityService::validateCriteria([
                'check_in' => $input['check_in'] ?? '',
                'check_out' => $input['check_out'] ?? '',
                'guests' => '1',
            ], $today);
        } catch (ValidationException $exception) {
            $errors = $exception->errors();
            $criteria = null;
        }

        $roomId = Input::string($input, 'room_id');
        $roomTypeInput = Input::string($input, 'room_type_id');
        $roomTypeId = null;
        if ($isStaff) {
            if (filter_var($roomId, FILTER_VALIDATE_INT) === false || (int) $roomId < 1) {
                $errors['room_id'] = 'Zgjidhni dhomën.';
            }
        } elseif (filter_var($roomTypeInput, FILTER_VALIDATE_INT) === false || (int) $roomTypeInput < 1) {
            $errors['room_type_id'] = 'Zgjidhni llojin e dhomës.';
        } else {
            $roomTypeId = (int) $roomTypeInput;
            if (trim($roomId) !== '' && (filter_var($roomId, FILTER_VALIDATE_INT) === false || (int) $roomId < 1)) {
                $errors['room_id'] = 'Dhoma e zgjedhur nuk është e vlefshme.';
            }
        }

        $adults = trim(Input::string($input, 'adults'));
        $children = trim(Input::string($input, 'children')) === '' ? '0' : trim(Input::string($input, 'children'));
        if (filter_var($adults, FILTER_VALIDATE_INT) === false || (int) $adults < 1 || (int) $adults > 6) {
            $errors['adults'] = 'Numri i të rriturve duhet të jetë 1–6.';
        }
        if (filter_var($children, FILTER_VALIDATE_INT) === false || (int) $children < 0 || (int) $children > 5) {
            $errors['children'] = 'Numri i fëmijëve duhet të jetë 0–5.';
        }

        $notes = trim(Input::string($input, 'notes'));
        if (mb_strlen($notes) > 1000) {
            $errors['notes'] = 'Shënimet nuk mund të kalojnë 1000 karaktere.';
        }

        $guestId = null;
        $newGuest = null;
        if ($isStaff) {
            $rawGuestId = trim(Input::string($input, 'guest_id'));
            if ($rawGuestId !== '' && $rawGuestId !== 'new') {
                if (filter_var($rawGuestId, FILTER_VALIDATE_INT) === false || (int) $rawGuestId < 1) {
                    $errors['guest_id'] = 'Zgjidhni mysafirin.';
                } else {
                    $guestId = (int) $rawGuestId;
                }
            } else {
                $newGuest = $this->validateNewGuest($input, $errors);
            }
        }

        if ($errors !== []) {
            throw new ValidationException($errors);
        }

        return [
            'room_id' => (int) $roomId,
            'room_type_id' => $roomTypeId,
            'guest_id' => $guestId,
            'check_in' => $criteria['check_in'],
            'check_out' => $criteria['check_out'],
            'adults' => (int) $adults,
            'children' => (int) $children,
            'notes' => $notes === '' ? null : $notes,
            'new_guest' => $newGuest,
        ];
    }

    /**
     * @param array<string, mixed> $input
     * @param array<string, string> $errors
     * @return array<string, ?string>
     */
    private function validateNewGuest(array $input, array &$errors): array
    {
        $guest = [];
        foreach (['first_name' => 80, 'last_name' => 80, 'email' => 150, 'phone' => 30, 'document_number' => 50] as $field => $max) {
            $value = trim(Input::string($input, $field));
            $guest[$field] = $value === '' ? null : $value;
            if (mb_strlen($value) > $max) {
                $errors[$field] = sprintf('Nuk mund të kalojë %d karaktere.', $max);
            }
        }

        if ($guest['first_name'] === null) {
            $errors['first_name'] = 'Shkruani emrin e mysafirit (ose zgjidhni një mysafir ekzistues).';
        }
        if ($guest['last_name'] === null) {
            $errors['last_name'] = 'Shkruani mbiemrin e mysafirit.';
        }
        if ($guest['phone'] === null && $guest['email'] === null) {
            $errors['phone'] = 'Shkruani të paktën telefonin ose email-in për kontakt.';
        }
        if ($guest['email'] !== null && filter_var($guest['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errors['email'] = 'Shkruani një adresë email të vlefshme.';
        }

        return $guest;
    }

    /**
     * @param array{guest_id: ?int, new_guest: ?array<string, ?string>} $data
     */
    private function resolveStaffGuest(array $data): int
    {
        if ($data['guest_id'] !== null) {
            if ($this->guests->find($data['guest_id']) === null) {
                throw new ValidationException(['guest_id' => 'Mysafiri i zgjedhur nuk ekziston.']);
            }

            return $data['guest_id'];
        }

        $guest = $data['new_guest'];

        return $this->guests->createWalkIn(
            (string) $guest['first_name'],
            (string) $guest['last_name'],
            $guest['email'] !== null ? strtolower($guest['email']) : null,
            $guest['phone'],
            $guest['document_number'],
        );
    }

    /**
     * Mysafiri rezervon gjithmonë në emër të vet; guest_id nga klienti injorohet.
     *
     * @param User $user
     */
    private function resolveOwnGuest(array $user): int
    {
        $guest = $this->guests->findByUserId((int) $user['id']);
        if ($guest !== null) {
            return (int) $guest['id'];
        }

        $parts = preg_split('/\s+/', trim($user['name']), 2) ?: [$user['name']];

        return $this->guests->createForUser((int) $user['id'], $parts[0], $parts[1] ?? '-', $user['email']);
    }

    /**
     * @param array<string, mixed> $data
     */
    private function insertWithUniqueCode(array $data): int
    {
        for ($attempt = 1; ; $attempt++) {
            try {
                return $this->reservations->insert(['code' => self::generateCode()] + $data);
            } catch (PDOException $exception) {
                $duplicateCode = ($exception->errorInfo[1] ?? null) === 1062
                    && str_contains($exception->getMessage(), 'uq_reservations_code');
                if (!$duplicateCode || $attempt >= 3) {
                    throw $exception;
                }
            }
        }
    }

    public static function generateCode(): string
    {
        // pa 0/O dhe 1/I që kodi të lexohet lehtë në telefon
        $alphabet = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';
        $code = '';
        for ($i = 0; $i < 8; $i++) {
            $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
        }

        return $code;
    }

    private function lockReservation(int $id): array
    {
        $reservation = $this->reservations->lock($id);
        if ($reservation === null) {
            throw new NotFoundException('Rezervimi nuk u gjet.', 'RESERVATION_NOT_FOUND');
        }

        return $reservation;
    }

    /** @return list<array<string, mixed>> */
    public function stayEvents(int $reservationId): array
    {
        return $this->stayEvents?->forReservation($reservationId) ?? [];
    }

    /** @param array<string, mixed> $details @return array{special_requests:?string,room_condition:?string} */
    private function validateStayEventDetails(array $details): array
    {
        $special = trim((string) ($details['special_requests'] ?? ''));
        $condition = trim((string) ($details['room_condition'] ?? ''));
        $errors = [];
        if (mb_strlen($special) > 1500) $errors['special_requests'] = 'Shënimet nuk mund të kalojnë 1500 karaktere.';
        if (mb_strlen($condition) > 2000) $errors['room_condition'] = 'Gjendja e dhomës nuk mund të kalojë 2000 karaktere.';
        if ($errors !== []) throw new ValidationException($errors);
        return [
            'special_requests' => $special === '' ? null : $special,
            'room_condition' => $condition === '' ? null : $condition,
        ];
    }

    /** @param array<string, mixed> $reservation @param array{special_requests:?string,room_condition:?string} $details */
    private function recordStayEvent(array $reservation, int $actorId, string $event, array $details): void
    {
        if ($this->stayEvents === null) return;
        $reservationId = (int) $reservation['id'];
        $totals = $this->reservations->totals($reservationId);
        $invoiceTotal = Money::add((string) $reservation['total_amount'], $totals['services_total']);
        $balance = $this->balance($reservation);
        $eventId = $this->stayEvents->record([
            'reservation_id' => $reservationId,
            'room_id' => (int) $reservation['room_id'],
            'actor_id' => $actorId,
            'event_type' => $event,
            'special_requests' => $details['special_requests'],
            'room_condition' => $details['room_condition'],
            'invoice_total' => $invoiceTotal,
            'paid_total' => $totals['paid_total'],
            'balance_due' => $balance,
        ]);
        $this->auditLogs?->record($actorId, 'reservation.' . $event, 'reservation_stay_event', $eventId, null, [
            'reservation_id' => $reservationId,
            'room_id' => (int) $reservation['room_id'],
            'event_type' => $event,
            'special_requests' => $details['special_requests'],
            'room_condition' => $details['room_condition'],
            'invoice_total' => $invoiceTotal,
            'paid_total' => $totals['paid_total'],
            'balance_due' => $balance,
        ]);
    }

    private function transition(array $reservation, ReservationStatus $target, ?int $actorId, array $metadata = []): void
    {
        $current = ReservationStatus::from($reservation['status']);
        if (!$current->canTransitionTo($target)) {
            throw new InvalidStatusTransitionException($current, $target);
        }

        $this->reservations->updateStatus(
            (int) $reservation['id'],
            $target->value,
            $target === ReservationStatus::Cancelled ? ($metadata['cancellation_reason'] ?? null) : null,
            $metadata['rejection_reason'] ?? null,
        );
        $this->auditLogs?->record($actorId, 'reservation.status_changed', 'reservation', (int) $reservation['id'], [
            'status' => $current->value,
        ], ['status' => $target->value] + $metadata);
    }

    private function assertNoPendingOnlinePayment(int $reservationId): void
    {
        if (($this->stripePayments ?? new StripePaymentRepository($this->pdo))->hasPending($reservationId)) {
            throw new AppException('Ka një pagesë online në proces. Prisni përfundimin ose skadimin e Checkout para ndryshimit.', 409, null, 'ONLINE_PAYMENT_PENDING');
        }
    }

    /**
     * KF19: mbetur = (netë + shërbime) − pagesa.
     */
    private function balance(array $reservation): string
    {
        $totals = $this->reservations->totals((int) $reservation['id']);

        return Money::sub(
            Money::add(Money::normalize((string) $reservation['total_amount']), Money::normalize($totals['services_total'])),
            Money::normalize($totals['paid_total']),
        );
    }

    /**
     * @param User $user
     */
    private function requireStaff(array $user): void
    {
        if (!self::isStaff($user)) {
            throw new AppException('Ky veprim lejohet vetëm për stafin.', 403, null, 'FORBIDDEN');
        }
    }

    /**
     * @param User $user
     */
    private static function isStaff(array $user): bool
    {
        return in_array($user['role'], ['admin', 'receptionist'], true);
    }

    /**
     * @template T
     * @param callable(): T $callback
     * @return T
     */
    private function transaction(callable $callback): mixed
    {
        $this->pdo->beginTransaction();
        try {
            $result = $callback();
            $this->pdo->commit();

            return $result;
        } catch (PDOException $exception) {
            $this->rollBack();
            throw self::translateTriggerError($exception);
        } catch (Throwable $exception) {
            $this->rollBack();
            throw $exception;
        }
    }

    /**
     * Trigger-at në databazë (012) janë rrjeti i fundit i sigurisë; gabimet e tyre
     * (SQLSTATE 45000) kthehen në të njëjtat përgjigje si kontrollet në PHP.
     */
    private static function translateTriggerError(PDOException $exception): Throwable
    {
        if (($exception->errorInfo[0] ?? $exception->getCode()) !== '45000') {
            return $exception;
        }

        $message = $exception->errorInfo[2] ?? $exception->getMessage();

        return match (true) {
            str_contains($message, 'nuk është më e lirë') => new RoomNotAvailableException(previous: $exception),
            str_contains($message, 'bilanci') => new AppException($message, 422, $exception, 'OUTSTANDING_BALANCE'),
            str_contains($message, 'statusit') => new AppException($message, 422, $exception, 'INVALID_STATUS_TRANSITION'),
            default => new AppException($message, 422, $exception),
        };
    }

    private function rollBack(): void
    {
        if ($this->pdo->inTransaction()) {
            $this->pdo->rollBack();
        }
    }
}
