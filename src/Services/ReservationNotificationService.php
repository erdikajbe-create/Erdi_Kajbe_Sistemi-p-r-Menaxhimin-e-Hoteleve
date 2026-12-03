<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\EmailDeliveryRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\MessageDeliveryRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\SurveyRepository;
use Throwable;

final readonly class ReservationNotificationService
{
    public function __construct(
        private ReservationRepository $reservations,
        private SmtpMailer $mailer,
        private ?GuestPreferenceRepository $preferences = null,
        private ?TwilioMessagingService $messaging = null,
        private ?MessageDeliveryRepository $messageLogs = null,
        private ?SurveyRepository $surveys = null,
        private string $appUrl = '',
        private ?EmailDeliveryRepository $emailLogs = null,
    ) {}

    public function reservationChanged(int $reservationId, string $event): void
    {
        try {
            $reservation = $this->reservations->find($reservationId);
            if ($reservation === null) return;
            $userId = (int) ($reservation['guest_user_id'] ?? 0);
            $preference = $userId > 0 ? ($this->preferences?->find($userId) ?? []) : [];
            $language = ($preference['email_language'] ?? 'sq') === 'en' ? 'en' : 'sq';
            [$subject, $status] = $this->copy($event, $language);
            $body = $this->emailBody($reservation, $status, $language);
            if ($event === 'checked_out' && $this->surveys !== null) {
                try {
                    $token = $this->surveys->issue((int) $reservation['id']);
                    if ($token !== null) {
                        $body .= ($language === 'en' ? "\nRate your stay (link expires in 30 days): " : "\nVlerësoni qëndrimin (lidhja skadon pas 30 ditësh): ")
                            . rtrim($this->appUrl, '/') . '/survey/' . $token . "\n";
                    }
                } catch (Throwable) {
                    error_log(sprintf('HotelHub survey link preparation failed (reservation %d).', $reservationId));
                }
            }
            $rawRecipient = $reservation['guest_email'] ?? null;
            $recipient = is_string($rawRecipient) ? trim($rawRecipient) : null;

            if ($this->emailLogs !== null) {
                try {
                    if ($this->emailLogs->claim($reservationId, $event, $recipient, $language)) {
                        $this->mailer->send((string) $recipient, $subject, $body);
                        $this->emailLogs->sent($reservationId, $event);
                    }
                } catch (Throwable $exception) {
                    try { $this->emailLogs->failed($reservationId, $event, $exception->getMessage()); } catch (Throwable) {}
                    error_log(sprintf('HotelHub email notification failed (reservation %d, event %s).', $reservationId, $event));
                }
            }

            try { $this->sendGuestMessage($reservation, $event, $status); }
            catch (Throwable) { error_log(sprintf('HotelHub guest message notification failed (reservation %d, event %s).', $reservationId, $event)); }
        } catch (Throwable) {
            error_log(sprintf('HotelHub notification preparation failed (reservation %d, event %s).', $reservationId, $event));
        }
    }

    /** @param array<string, mixed> $reservation */
    private function emailBody(array $reservation, string $status, string $language): string
    {
        $firstName = trim((string) ($reservation['first_name'] ?? ''));
        $roomType = trim((string) ($reservation['room_type_name'] ?? ''));
        if ($language === 'en') {
            $lines = [
                "Hello {$firstName},", '', $status . '.',
                'Booking code: ' . $reservation['code'],
                'Room: ' . $reservation['room_number'] . ($roomType !== '' ? ' · ' . $roomType : ''),
                'Arrival: ' . $reservation['check_in'], 'Departure: ' . $reservation['check_out'],
                'Room total: ' . $reservation['total_amount'] . ' EUR', '',
                'For assistance, contact Hotel Erdi reception.',
            ];
        } else {
            $lines = [
                "Përshëndetje {$firstName},", '', $status . '.',
                'Kodi i rezervimit: ' . $reservation['code'],
                'Dhoma: ' . $reservation['room_number'] . ($roomType !== '' ? ' · ' . $roomType : ''),
                'Mbërritja: ' . $reservation['check_in'], 'Largimi: ' . $reservation['check_out'],
                'Totali i dhomës: ' . $reservation['total_amount'] . ' EUR', '',
                'Për ndihmë kontaktoni recepsionin e Hotel Erdi.',
            ];
        }
        return implode("\n", $lines) . "\n";
    }

    /** @return array{string, string} */
    private function copy(string $event, string $language): array
    {
        $messages = [
            'requested' => ['Kërkesa juaj për qëndrim u regjistrua', 'Në pritje të konfirmimit', 'Your booking request was received', 'Pending confirmation'],
            'confirmed' => ['Rezervimi juaj u konfirmua', 'Rezervimi u konfirmua', 'Your reservation is confirmed', 'Your reservation has been confirmed'],
            'cancelled' => ['Rezervimi juaj u anulua', 'Rezervimi u anulua', 'Your reservation was cancelled', 'Your reservation has been cancelled'],
            'paid' => ['Pagesa juaj u pranua', 'Pagesa u regjistrua', 'Your payment was received', 'Payment recorded'],
            'no_show' => ['Përditësim i rezervimit tuaj', 'Statusi i rezervimit u përditësua', 'Reservation update', 'Reservation status updated'],
            'checked_out' => ['Qëndrimi përfundoi', 'Qëndrimi juaj përfundoi', 'Your stay is complete', 'Your stay has ended'],
        ];
        $entry = $messages[$event] ?? ['Përditësim i rezervimit tuaj', 'Rezervimi u përditësua', 'Reservation update', 'Your reservation was updated'];
        return $language === 'en' ? [$entry[2], $entry[3]] : [$entry[0], $entry[1]];
    }

    /** @param array<string, mixed> $reservation */
    private function sendGuestMessage(array $reservation, string $event, string $status): void
    {
        if ($this->preferences === null || $this->messaging === null || $this->messageLogs === null) return;
        $userId = (int) ($reservation['guest_user_id'] ?? 0);
        if ($userId < 1) return;
        $preference = $this->preferences->find($userId);
        if ((int) ($preference['messaging_consent'] ?? 0) !== 1) return;
        $channel = (string) ($preference['messaging_channel'] ?? '');
        if (!in_array($channel, ['sms', 'whatsapp'], true)) return;
        $phone = preg_replace('/[\s().-]+/', '', (string) ($reservation['guest_phone'] ?? '')) ?? '';
        if ($phone !== '' && $phone[0] !== '+') $phone = '+' . $phone;
        if ($phone === '') return;
        $message = sprintf('Hotel Erdi: %s. Rezervimi %s, %s–%s.', $status, $reservation['code'], $reservation['check_in'], $reservation['check_out']);
        $result = $this->messaging->send($channel, $phone, $message);
        $this->messageLogs->record((int) $reservation['id'], $channel, $event, $result['ok'] ? 'sent' : 'failed', $result['id'] ?? null, $result['ok'] ? null : 'Message provider delivery failed.');
    }
}
