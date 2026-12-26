<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Services\InvoiceService;
use HotelHub\Services\ReservationService;

final readonly class AccountController
{
    public function __construct(private ReservationService $reservations, private InvoiceService $invoices, private GuestPreferenceRepository $preferences)
    {
    }

    public function index(): void
    {
        $user = Auth::requireRole('guest');
        $page = $this->reservations->pageFor(Input::safeValues($_GET), $user);
        $reservations = [];
        foreach ($page['reservations'] as $row) {
            $reservations[] = $row + ['invoice' => $this->invoices->forReservation($row)];
        }
        Response::html(View::render('account/index', [
            'title' => 'Llogaria ime', 'reservations' => $reservations, 'today' => date('Y-m-d'),
            'page' => $page['page'], 'hasNext' => $page['hasNext'],
            ...$this->reservations->accountStats((int) $user['id']),
            'preferences' => $this->preferences->find((int) $user['id']),
        ]));
    }

    public function updatePreferences(): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $food = trim(Input::string($_POST, 'food_preferences'));
        $birthday = trim(Input::string($_POST, 'birthday'));
        $anniversary = trim(Input::string($_POST, 'anniversary'));
        $consent = isset($_POST['celebration_opt_in']);
        $messagingConsent = isset($_POST['messaging_consent']);
        $channel = Input::string($_POST, 'messaging_channel');
        $emailLanguage = Input::string($_POST, 'email_language');
        if ($emailLanguage === '') $emailLanguage = 'sq';
        $errors = [];
        if (mb_strlen($food) > 1000) $errors[] = 'Preferencat nuk mund të kalojnë 1000 karaktere.';
        if ($messagingConsent && !in_array($channel, ['sms', 'whatsapp'], true)) $errors[] = 'Zgjidhni SMS ose WhatsApp.';
        if (!in_array($emailLanguage, ['sq', 'en'], true)) $errors[] = 'Zgjidhni gjuhën e email-eve.';
        foreach (['Ditëlindja' => $birthday, 'Përvjetori' => $anniversary] as $label => $date) {
            if ($date !== '' && !\HotelHub\Core\StayRules::isValidDate($date)) $errors[] = $label . ' nuk është datë e vlefshme.';
        }
        if ($errors !== []) {
            Flash::add('error', implode(' ', $errors));
            Response::redirect('/account');
        }
        $this->preferences->save(
            (int) $user['id'], $food === '' ? null : $food,
            $consent && $birthday !== '' ? $birthday : null,
            $consent && $anniversary !== '' ? $anniversary : null,
            $consent,
            $messagingConsent,
            $messagingConsent ? $channel : null,
            $emailLanguage,
            actorId: (int) $user['id'],
        );
        Flash::add('success', 'Preferencat u ruajtën.');
        Response::redirect('/account');
    }

    public function updateStayPreferences(): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        $userId = (int) $user['id'];
        $current = $this->preferences->find($userId);

        if (isset($_POST['clear_stay_preferences'])) {
            $this->preferences->clearStayPreferences($userId, $userId);
            Flash::add('success', 'Preferencat e qëndrimit u fshinë.');
            Response::redirect('/account');
        }

        $stay = [
            'pillow_type' => trim(Input::string($_POST, 'pillow_type')),
            'room_temperature' => trim(Input::string($_POST, 'room_temperature')),
            'allergies' => trim(Input::string($_POST, 'allergies')),
            'housekeeping_preference' => trim(Input::string($_POST, 'housekeeping_preference')),
            'service_schedule' => trim(Input::string($_POST, 'service_schedule')),
            'other_preferences' => trim(Input::string($_POST, 'other_preferences')),
            'share_preferences' => isset($_POST['share_preferences']),
        ];
        $limits = [
            'pillow_type' => 80,
            'allergies' => 1000,
            'housekeeping_preference' => 500,
            'service_schedule' => 250,
            'other_preferences' => 1000,
        ];
        foreach ($limits as $key => $max) {
            if (mb_strlen($stay[$key]) > $max) {
                throw new \HotelHub\Exceptions\AppException('Një preferencë e qëndrimit është tepër e gjatë.', 422);
            }
        }
        if (
            $stay['room_temperature'] !== ''
            && (!is_numeric($stay['room_temperature'])
                || (float) $stay['room_temperature'] < 12
                || (float) $stay['room_temperature'] > 30)
        ) {
            throw new \HotelHub\Exceptions\AppException('Temperatura e dhomës duhet të jetë 12–30 °C.', 422);
        }

        $this->preferences->save(
            $userId,
            $current['food_preferences'] ?: null,
            $current['birthday'],
            $current['anniversary'],
            (bool) $current['celebration_opt_in'],
            (bool) $current['messaging_consent'],
            $current['messaging_channel'],
            $current['email_language'],
            $stay,
            $userId,
        );
        Flash::add('success', 'Preferencat e qëndrimit u ruajtën.');
        Response::redirect('/account');
    }
}
