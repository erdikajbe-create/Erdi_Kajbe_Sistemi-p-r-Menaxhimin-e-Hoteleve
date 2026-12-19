<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\EmailDeliveryRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\MessageDeliveryRepository;
use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\SurveyRepository;
use Throwable;

final readonly class ReservationNotificationService implements RoomReadyNotification
{
    public function __construct(
        private ReservationRepository $reservations,
        private EmailSender $mailer,
        private ?GuestPreferenceRepository $preferences = null,
        private ?GuestMessageSender $messaging = null,
        private ?MessageDeliveryRepository $messageLogs = null,
        private ?SurveyRepository $surveys = null,
        private string $appUrl = '',
        private ?EmailDeliveryRepository $emailLogs = null,
    ) {}

    public function reservationChanged(int $reservationId, string $event): bool
    {
        $sent = false;
        try {
            $reservation = $this->reservations->find($reservationId);
            if ($reservation === null) return false;
            $language = $reservation['booking_language'];
            [$subject, $status] = $this->copy($event, $language);
            $decision = in_array($event, ['confirmed', 'rejected', 'cancelled'], true)
                ? BookingEmail::compose($reservation, $event) : null;
            $body = $decision?->text ?? $this->professionalEmailBody($reservation, $status, $language);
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

            if ($this->emailLogs === null || $this->emailLogs->claim($reservationId, $event, $recipient, $language)) {
                try {
                    if ($decision !== null) {
                        $decision->send($this->mailer, (string) $recipient);
                    } else {
                        $this->mailer->send((string) $recipient, $subject, $body);
                    }
                    $sent = true;
                    $this->emailLogs?->sent($reservationId, $event);
                } catch (Throwable $exception) {
                    if (!$sent) $this->emailLogs?->failed($reservationId, $event, $exception->getMessage());
                    error_log(sprintf('HotelHub email notification failed (reservation %d, event %s).', $reservationId, $event));
                }
            }

            try { $this->sendGuestMessage($reservation, $event, $status); }
            catch (Throwable) { error_log(sprintf('HotelHub guest message notification failed (reservation %d, event %s).', $reservationId, $event)); }
        } catch (Throwable) {
            error_log(sprintf('HotelHub notification preparation failed (reservation %d, event %s).', $reservationId, $event));
        }
        return $sent;
    }

    public function roomBecameReady(int $roomId): void
    {
        try {
            $reservation = $this->reservations->arrivalForRoom($roomId, date('Y-m-d'));
            if ($reservation === null) return;

            $reservationId = (int) $reservation['id'];
            $userId = (int) ($reservation['guest_user_id'] ?? 0);
            $preference = $userId > 0 ? ($this->preferences?->find($userId) ?? []) : [];
            $language = ($preference['email_language'] ?? 'sq') === 'en' ? 'en' : 'sq';
            $recipient = is_string($reservation['guest_email'] ?? null) ? trim($reservation['guest_email']) : null;
            $subject = $language === 'en' ? 'Your room is ready for check-in' : "Dhoma juaj \u{00EB}sht\u{00EB} gati p\u{00EB}r check-in";
            $name = trim((string) ($reservation['first_name'] ?? ''));
            $body = $language === 'en'
                ? "Hello {$name},\n\nYour room is ready for check-in.\nBooking code: {$reservation['code']}\nRoom: {$reservation['room_number']}\n\nPlease contact reception if you need assistance.\n"
                : "P\u{00EB}rsh\u{00EB}ndetje {$name},\n\nDhoma juaj \u{00EB}sht\u{00EB} gati p\u{00EB}r check-in.\nKodi i rezervimit: {$reservation['code']}\nDhoma: {$reservation['room_number']}\n\nP\u{00EB}r ndihm\u{00EB}, kontaktoni recepsionin.\n";

            if ($this->emailLogs !== null && $this->emailLogs->claim($reservationId, 'room_ready', $recipient, $language, true)) {
                try {
                    $this->mailer->send((string) $recipient, $subject, $body);
                    $this->emailLogs->sent($reservationId, 'room_ready');
                } catch (Throwable $exception) {
                    try { $this->emailLogs->failed($reservationId, 'room_ready', $exception->getMessage()); } catch (Throwable) {}
                    error_log(sprintf('HotelHub room-ready email failed (reservation %d).', $reservationId));
                }
            }

            $this->sendRoomReadyMessage($reservation, $language, $preference);
        } catch (Throwable) {
            error_log(sprintf('HotelHub room-ready notification preparation failed (room %d).', $roomId));
        }
    }

    private function sendRoomReadyMessage(array $reservation, string $language, array $preference): void
    {
        if ($this->preferences === null || $this->messaging === null || $this->messageLogs === null) return;
        $userId = (int) ($reservation['guest_user_id'] ?? 0);
        if ($userId < 1 || (int) ($preference['messaging_consent'] ?? 0) !== 1) return;
        $channel = (string) ($preference['messaging_channel'] ?? '');
        if (!in_array($channel, ['sms', 'whatsapp'], true) || !$this->messaging->isConfigured($channel)) return;
        $phone = preg_replace('/[\\s().-]+/', '', (string) ($reservation['guest_phone'] ?? '')) ?? '';
        if ($phone !== '' && $phone[0] !== '+') $phone = '+' . $phone;
        if ($phone === '') return;
        $code = (string) $reservation['code'];
        $room = (string) $reservation['room_number'];
        $body = $language === 'en'
            ? "Hotel Erdi: your room is ready for check-in. Booking {$code}, room {$room}."
            : "Hotel Erdi: dhoma juaj \u{00EB}sht\u{00EB} gati p\u{00EB}r check-in. Rezervimi {$code}, dhoma {$room}.";
        $key = hash('sha256', $reservation['id'] . ':' . $channel . ':room_ready');
        if (!$this->messageLogs->claimOnce((int) $reservation['id'], $channel, 'room_ready', $key)) return;
        try {
            $result = $this->messaging->send($channel, $phone, $body);
            if ($result['ok']) $this->messageLogs->sentOnce($key, $result['id'] ?? null);
            else $this->messageLogs->failedOnce($key, (string) ($result['error'] ?? 'Message provider delivery failed.'));
        } catch (Throwable $exception) {
            $this->messageLogs->failedOnce($key, $exception->getMessage());
        }
    }

    /** @param array<string, mixed> $reservation */
    private function professionalEmailBody(array $reservation, string $status, string $language): string
    {
        $firstName = trim((string) ($reservation['first_name'] ?? ''));
        $roomType = trim((string) ($reservation['room_type_name'] ?? ''));
        $room = (string) ($reservation['room_number'] ?? '');
        if ($roomType !== '') $room .= ' - ' . $roomType;

        if ($language === 'en') {
            $lines = [
                "Dear {$firstName},", '', $status . '.', '',
                'Reservation details',
                'Booking code: ' . $reservation['code'],
                'Room: ' . $room,
                'Check-in: ' . $reservation['check_in'],
                'Check-out: ' . $reservation['check_out'],
                'Accommodation total: ' . $reservation['total_amount'] . ' EUR', '',
                'Thank you for choosing Hotel Erdi.',
                'For any assistance, please contact our reception team.', '',
                'Kind regards,', 'Hotel Erdi Reception',
            ];
        } else {
            $lines = [
                "I/E nderuar {$firstName},", '', $status . '.', '',
                'Të dhënat e rezervimit',
                'Kodi i rezervimit: ' . $reservation['code'],
                'Dhoma: ' . $room,
                'Data e mbërritjes: ' . $reservation['check_in'],
                'Data e largimit: ' . $reservation['check_out'],
                'Totali i akomodimit: ' . $reservation['total_amount'] . ' EUR', '',
                'Faleminderit që zgjodhët Hotel Erdi.',
                'Për çdo pyetje ose ndihmë të mëtejshme, ju lutemi kontaktoni recepsionin tonë.', '',
                'Me respekt,', 'Recepsioni i Hotel Erdi',
            ];
        }
        return implode("\n", $lines) . "\n";
    }

    /** @return array{string, string} */
    private function copy(string $event, string $language): array
    {
        $messages = [
            'requested' => ['Kërkesa juaj për qëndrim u regjistrua', 'Në pritje të konfirmimit', 'Your booking request was received', 'Pending confirmation'],
            'rejected' => ['Kërkesa u refuzua', 'Kërkesa u refuzua', 'Booking request declined', 'Your booking request was declined'],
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
