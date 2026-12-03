<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Logger;
use HotelHub\Repositories\ReservationRepository;
use Throwable;

final readonly class ReservationNotificationService
{
    public function __construct(private ReservationRepository $reservations, private SmtpMailer $mailer)
    {
    }

    public function reservationChanged(int $reservationId, string $event): void
    {
        try {
            $reservation = $this->reservations->find($reservationId);
            if ($reservation === null || !is_string($reservation['guest_email'] ?? null)
                || filter_var($reservation['guest_email'], FILTER_VALIDATE_EMAIL) === false) {
                return;
            }
            [$subject, $status] = match ($event) {
                'requested' => ['Kërkesa juaj për qëndrim u regjistrua', 'Në pritje të konfirmimit'],
                'confirmed' => ['Rezervimi juaj u konfirmua', 'Konfirmuar'],
                'cancelled' => ['Rezervimi juaj u anulua', 'Anuluar'],
                'paid' => ['Pagesa juaj u pranua', 'Pagesa u regjistrua'],
                default => ['Përditësim i rezervimit tuaj', 'Përditësuar'],
            };
            $body = sprintf(
                "Përshëndetje %s,\n\n%s.\nKodi: %s\nDhoma: %s · %s\nMbërritja: %s\nLargimi: %s\nTotali i dhomës: %s EUR\n\nPër ndihmë kontaktoni Hotel Erdi në 045 957 115.\n",
                $reservation['first_name'], $status, $reservation['code'], $reservation['room_number'],
                $reservation['room_type_name'], $reservation['check_in'], $reservation['check_out'], $reservation['total_amount'],
            );
            $this->mailer->send($reservation['guest_email'], $subject, $body);
        } catch (Throwable $exception) {
            Logger::instance()->error('Email notification failed.', [
                'reservation_id' => $reservationId,
                'event' => $event,
                'exception' => $exception::class,
            ]);
        }
    }
}
