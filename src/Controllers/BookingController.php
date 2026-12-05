<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\AppException;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\EventManagementRepository;
use HotelHub\Services\EventManagementService;
use Throwable;

final readonly class BookingController
{
    public function __construct(
        private EventManagementService $events,
        private EventManagementRepository $repository,
    ) {
    }

    public function options(): void
    {
        $user = Auth::user();
        $isFrontDesk = is_array($user) && in_array($user['role'] ?? '', ['admin', 'receptionist'], true);
        $canManageEvents = Auth::can('events.manage');
        $canViewEventFinance = Auth::can('events.financial');
        Response::html(View::render('booking/options', [
            'title' => 'Zgjidhni çfarë dëshironi të rezervoni',
            'roomUrl' => $isFrontDesk ? '/reservations/create' : '/availability',
            'eventUrl' => $canManageEvents ? '/admin/events#bookings' : ($canViewEventFinance ? '/admin/events' : '/events/request'),
            'isStaff' => Auth::isStaff(),
            'user' => $user,
        ]));
    }

    public function eventRequest(): void
    {
        $spaces = array_values(array_filter(
            $this->repository->spaces(),
            static fn (array $space): bool => $space['status'] === 'active',
        ));
        $preferredSpaceId = null;
        $preferredCode = strtoupper(trim((string) ($_GET['hall'] ?? '')));
        foreach ($spaces as $space) {
            if (($space['code'] ?? '') === $preferredCode) {
                $preferredSpaceId = (int) $space['id'];
                break;
            }
        }

        Response::html(View::render('booking/event-request', [
            'title' => 'Kërkesë për sallë eventi',
            'spaces' => $spaces,
            'preferredSpaceId' => $preferredSpaceId,
            'user' => Auth::user(),
            'minDateTime' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Belgrade')))->modify('+1 hour')->format('Y-m-d\TH:i'),
        ]));
    }

    public function submitEventRequest(): never
    {
        Csrf::verifyRequest();

        if (trim((string) ($_POST['company_website'] ?? '')) !== '') {
            Flash::add('success', 'Kërkesa juaj u dërgua. Recepsioni do t’ju kontaktojë për konfirmim.');
            Response::redirect('/events/request');
        }

        $now = time();
        $attempts = array_values(array_filter(
            $_SESSION['_event_inquiry_attempts'] ?? [],
            static fn (mixed $at): bool => is_int($at) && $at > $now - 1800,
        ));
        if (count($attempts) >= 4) {
            Flash::add('error', 'U arrit kufiri i kërkesave. Provo sërish pas pak ose telefono recepsionin.');
            Response::redirect('/events/request');
        }

        try {
            $this->events->createPublicInquiry($_POST);
            $attempts[] = $now;
            $_SESSION['_event_inquiry_attempts'] = $attempts;
            Flash::add('success', 'Kërkesa juaj u dërgua. Nuk është rezervim i konfirmuar; recepsioni do t’ju kontaktojë.');
        } catch (ValidationException) {
            Flash::add('error', 'Kontrolloni të dhënat e kërkesës dhe provoni sërish.');
        } catch (AppException $exception) {
            Flash::add('error', $exception->getMessage());
        } catch (Throwable) {
            Flash::add('error', 'Kërkesa nuk u ruajt. Provoni sërish ose kontaktoni recepsionin.');
        }

        Response::redirect('/events/request');
    }
}
