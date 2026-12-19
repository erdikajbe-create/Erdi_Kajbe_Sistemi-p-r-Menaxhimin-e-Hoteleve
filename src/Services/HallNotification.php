<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\EventManagementRepository;
use Throwable;

final class HallNotification
{
    /** Only called after the locked status transition has committed. */
    public static function send(EventManagementRepository $events, ?EmailSender $mailer, int $id, string $event): bool
    {
        $sent = false;
        try {
            $booking = $events->notificationDetails($id);
            $email = trim((string) $booking['organizer_email']);
            if ($mailer !== null && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                BookingEmail::compose($booking, $event, true)->send($mailer, $email);
                $sent = true;
            }
        } catch (Throwable) {
            error_log("HotelHub hall email failed (booking $id, event $event).");
        }
        try {
            $events->recordNotification($id, $event, $booking['booking_language'] ?? 'sq', $sent);
        } catch (Throwable) {
            error_log("HotelHub hall email log failed (booking $id, event $event).");
        }
        return $sent;
    }
}
