<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\ReservationRepository;
use HotelHub\Repositories\GuestPreferenceRepository;
use HotelHub\Repositories\MessageDeliveryRepository;
use HotelHub\Repositories\SurveyRepository;
use Throwable;

final readonly class ReservationNotificationService
{
    public function __construct(private ReservationRepository $reservations, private SmtpMailer $mailer, private ?GuestPreferenceRepository $preferences = null, private ?TwilioMessagingService $messaging = null, private ?MessageDeliveryRepository $messageLogs = null, private ?SurveyRepository $surveys = null, private string $appUrl = '')
    {
    }

    public function reservationChanged(int $reservationId, string $event): void
    {
        $reservation = null;
        try {
            $reservation = $this->reservations->find($reservationId);
            if ($reservation === null) return;
            [$subject, $status] = match ($event) {
                'requested' => ['Kërkesa juaj për qëndrim u regjistrua', 'Në pritje të konfirmimit'],
                'confirmed' => ['Rezervimi juaj u konfirmua', 'Konfirmuar'],
                'cancelled' => ['Rezervimi juaj u anulua', 'Anuluar'],
                'paid' => ['Pagesa juaj u pranua', 'Pagesa u regjistrua'],
                'no_show' => ['Përditësim i rezervimit tuaj', 'Statusi i rezervimit u përditësua'],
                'checked_out' => ['Qëndrimi përfundoi', 'Qëndrimi juaj përfundoi'],
                default => ['Përditësim i rezervimit tuaj', 'Përditësuar'],
            };
            $body = sprintf(
                "Përshëndetje %s,\n\n%s.\nKodi: %s\nDhoma: %s · %s\nMbërritja: %s\nLargimi: %s\nTotali i dhomës: %s EUR\n\nPër ndihmë kontaktoni Hotel Erdi në 045 957 115.\n",
                $reservation['first_name'], $status, $reservation['code'], $reservation['room_number'],
                $reservation['room_type_name'], $reservation['check_in'], $reservation['check_out'], $reservation['total_amount'],
            );
            if ($event === 'checked_out' && $this->surveys !== null) {
                $token = $this->surveys->issue((int) $reservation['id']);
                if ($token !== null) $body .= "\nVlerësoni qëndrimin (skadon pas 30 ditësh): " . rtrim($this->appUrl, '/') . '/survey/' . $token . "\n";
            }
        } catch (Throwable $exception) {
            error_log(sprintf('HotelHub notification lookup failed for reservation %d (%s): %s', $reservationId, $event, $exception->getMessage()));
            return;
        }
        if (is_string($reservation['guest_email'] ?? null) && filter_var($reservation['guest_email'], FILTER_VALIDATE_EMAIL) !== false) {
            try { $this->mailer->send($reservation['guest_email'], $subject, $body); }
            catch (Throwable $exception) { error_log(sprintf('HotelHub email notification failed for reservation %d (%s): %s', $reservationId, $event, $exception->getMessage())); }
        }
        try { $this->sendGuestMessage($reservation, $event, $status); }
        catch (Throwable $exception) { error_log(sprintf('HotelHub SMS/WhatsApp notification failed for reservation %d (%s): %s', $reservationId, $event, $exception->getMessage())); }
    }

    /** @param array<string, mixed> $reservation */
    private function sendGuestMessage(array $reservation, string $event, string $status): void
    {
        if ($this->preferences === null || $this->messaging === null || $this->messageLogs === null) return;
        $reservationId = (int) $reservation['id'];
        $userId = (int) ($reservation['guest_user_id'] ?? 0);
        if ($userId < 1) return;
        $preference = $this->preferences->find($userId);
        if ((int) ($preference['messaging_consent'] ?? 0) !== 1) return;
        $channel = (string) ($preference['messaging_channel'] ?? '');
        if (!in_array($channel, ['sms', 'whatsapp'], true)) return;
        $phone = preg_replace('/[\s().-]+/', '', (string) ($reservation['guest_phone'] ?? '')) ?? '';
        if ($phone !== '' && $phone[0] !== '+') $phone = '+' . $phone;
        $result = $this->messaging->send($channel, $phone, sprintf('Hotel Erdi: %s. Rezervimi %s, %s–%s.', $status, $reservation['code'], $reservation['check_in'], $reservation['check_out']));
        $this->messageLogs->record($reservationId, $channel, $event, $result['ok'] ? 'sent' : 'failed', $result['id'] ?? null, $result['error'] ?? null);
    }
}
