<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\NotFoundException;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\GuestExperienceRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\ReviewRepository;
use HotelHub\Repositories\UserRepository;
use HotelHub\Services\InvoiceService;

final readonly class GuestHistoryController
{
    public function __construct(
        private UserRepository $users,
        private ReservationRepository $reservations,
        private InvoiceService $invoices,
        private ReviewRepository $reviews,
        private GuestPreferenceRepository $preferences,
        private GuestExperienceRepository $experience,
    ) {
    }

    public function show(string $id): void
    {
        Auth::requireRole('admin', 'receptionist');
        $user = $this->users->findById((int) $id);
        if ($user === null || $user['role'] !== 'guest') throw new NotFoundException('Profili i mysafirit nuk u gjet.');
        $this->experience->logProfileView((int)$user['id'],(int)Auth::user()['id']);
        $rows = $this->reservations->search([], (int) $user['id'], 500);
        foreach ($rows as &$row) $row['invoice'] = $this->invoices->forReservation($row);
        unset($row);
        $reviews = $this->reviews->forReservations(array_map(static fn (array $row): int => (int) $row['id'], $rows));
        $preferences = $this->preferences->find((int) $user['id']);
        $celebrationInStay = false;
        if ((int) $preferences['celebration_opt_in'] === 1) {
            $celebrationDates = array_filter([
                is_string($preferences['birthday'] ?? null) ? substr($preferences['birthday'], 5) : null,
                is_string($preferences['anniversary'] ?? null) ? substr($preferences['anniversary'], 5) : null,
            ]);
            foreach ($rows as $row) {
                if (!in_array($row['status'], ['confirmed', 'checked_in'], true)) continue;
                $day = new \DateTimeImmutable($row['check_in']);
                $end = new \DateTimeImmutable($row['check_out']);
                for (; $day < $end; $day = $day->modify('+1 day')) {
                    if (in_array($day->format('m-d'), $celebrationDates, true)) $celebrationInStay = true;
                }
            }
        }
        Response::html(View::render('guests/history', [
            'title' => 'Historiku i mysafirit', 'guest' => $user, 'reservations' => $rows,
            'reviews' => $reviews, 'preferences' => $preferences, 'celebrationInStay' => $celebrationInStay,
            'vipProfile' => $this->experience->vipForUser((int)$user['id']),
            'canManageVip'=>\HotelHub\Enums\RolePermissions::allows(Auth::user()['role'],'guest_experience.manage'),
        ]));
    }
}
