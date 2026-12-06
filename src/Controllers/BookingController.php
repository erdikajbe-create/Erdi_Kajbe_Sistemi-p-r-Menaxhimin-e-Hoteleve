<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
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
        $oldInput = is_array($_SESSION['_event_inquiry_old'] ?? null) ? $_SESSION['_event_inquiry_old'] : [];
        $formErrors = is_array($_SESSION['_event_inquiry_errors'] ?? null) ? $_SESSION['_event_inquiry_errors'] : [];
        $formNotice = is_string($_SESSION['_event_inquiry_notice'] ?? null) ? $_SESSION['_event_inquiry_notice'] : '';
        unset($_SESSION['_event_inquiry_old'], $_SESSION['_event_inquiry_errors'], $_SESSION['_event_inquiry_notice']);

        $preferredSpaceId = isset($oldInput['space_id']) ? (int) $oldInput['space_id'] : null;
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
            'oldInput' => $oldInput,
            'formErrors' => $formErrors,
            'formNotice' => $formNotice,
            'scripts' => ['/js/event-booking.js'],
            'user' => Auth::user(),
            'minDateTime' => (new \DateTimeImmutable('now', new \DateTimeZone('Europe/Belgrade')))->modify('+1 hour')->format('Y-m-d\TH:i'),
        ]));
    }

    public function checkEventAvailability(): never
    {
        $spaceId = filter_var(Input::string($_GET, 'space_id'), FILTER_VALIDATE_INT);
        $startsValue = Input::string($_GET, 'starts_at');
        $endsValue = Input::string($_GET, 'ends_at');
        $timezone = new \DateTimeZone('Europe/Belgrade');
        $starts = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $startsValue, $timezone);
        $ends = \DateTimeImmutable::createFromFormat('!Y-m-d\\TH:i', $endsValue, $timezone);
        if ($spaceId === false || $spaceId < 1 || !$starts || !$ends || $starts->format('Y-m-d\\TH:i') !== $startsValue || $ends->format('Y-m-d\\TH:i') !== $endsValue || $starts >= $ends || ($ends->getTimestamp() - $starts->getTimestamp()) > 7 * 86400) {
            Response::json(['available' => false, 'reason' => 'invalid'], 422);
        }

        $reason = $this->repository->spaceDateAvailability((int) $spaceId, $starts->format('Y-m-d H:i:s'), $ends->format('Y-m-d H:i:s'));
        Response::json(['available' => $reason === null, 'reason' => $reason]);
    }

    public function submitEventRequest(): never
    {
        Csrf::verifyRequest();

        if (trim((string) ($_POST['company_website'] ?? '')) !== '') {
            Flash::add('success', 'Kërkesa juaj u dërgua. Recepsioni do t’ju kontaktojë për konfirmim.');
            Response::redirect('/events/request');
        }

        $now = time();
        $returnToForm = false;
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
            Flash::add('success', 'Kërkesa u regjistrua dhe data mbahet për sallën derisa stafi ta shqyrtojë. Rezervimi konfirmohet pas ofertës dhe miratimit nga hoteli.');
        } catch (ValidationException $exception) {
            $returnToForm = true;
            $this->rememberInquiryInput($_POST);
            $errors = $exception->errors();
            $messages = [
                'space_id' => 'Zgjidh një sallë aktive.',
                'attendees' => 'Shkruaj numrin e pjesëmarrësve nga 1 deri në 2000.',
                'starts_at' => 'Kontrollo datën dhe orarin e eventit; fillimi duhet të jetë në të ardhmen dhe kohëzgjatja deri në 7 ditë.',
                'title' => 'Shkruaj titullin e eventit (maksimumi 180 karaktere).',
                'event_type' => 'Zgjidh llojin e eventit.',
                'organizer_name' => 'Shkruaj emrin e personit kontaktues.',
                'organizer_email' => 'Shkruaj një adresë emaili të vlefshme.',
                'organizer_phone' => 'Numri i telefonit duhet të ketë maksimumi 40 karaktere.',
                'access_requirements' => 'Detajet e eventit mund të kenë maksimumi 1500 karaktere.',
            ];
            foreach ($messages as $field => $message) {
                if (isset($errors[$field])) {
                    $errors[$field] = $message;
                }
            }
            $_SESSION['_event_inquiry_errors'] = $errors;
        } catch (AppException $exception) {
            $returnToForm = true;
            $this->rememberInquiryInput($_POST);
            $_SESSION['_event_inquiry_notice'] = $exception->getMessage();
        } catch (Throwable) {
            $returnToForm = true;
            $this->rememberInquiryInput($_POST);
            $_SESSION['_event_inquiry_notice'] = 'Kërkesa nuk u ruajt. Provo përsëri ose kontakto recepsionin.';
        }

        Response::redirect($returnToForm ? '/events/request#request-form' : '/events/request');
    }

    private function rememberInquiryInput(array $input): void
    {
        $fields = ['space_id','attendees','starts_at','ends_at','title','event_type','organizer_name','organization','organizer_email','organizer_phone','access_requirements'];
        $safe = [];
        foreach ($fields as $field) {
            $value = Input::string($input, $field);
            if ($value !== '') {
                $safe[$field] = $value;
            }
        }
        $_SESSION['_event_inquiry_old'] = $safe;
    }
}
