<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\WaitlistRepository;
use HotelHub\Repositories\AvailabilityRepository;
use Throwable;

final readonly class WaitlistNotificationService
{
    public function __construct(private WaitlistRepository $waitlist, private SmtpMailer $mailer, private ?AvailabilityRepository $availability = null)
    {
    }

    public function advanceExpiredOffers(): int
    {
        $advanced = 0;
        foreach ($this->waitlist->expireDue() as $entry) {
            $roomTypeId = (int) ($entry['offered_room_type_id'] ?? 0);
            if ($roomTypeId < 1 || $this->availability === null) continue;
            $rooms = $this->availability->search((string) $entry['check_in'], (string) $entry['check_out'], (int) $entry['adults']);
            $hasRoom = array_filter($rooms, static fn (array $room): bool => (int) ($room['room_type_id'] ?? 0) === $roomTypeId) !== [];
            if ($hasRoom) {
                $this->roomBecameAvailable((string) $entry['check_in'], (string) $entry['check_out'], $roomTypeId);
                $advanced++;
            }
        }
        return $advanced;
    }

    public function roomBecameAvailable(string $checkIn, string $checkOut, int $roomTypeId): void
    {
        try {
            $entry = $this->waitlist->offerFirstFor($checkIn, $checkOut, $roomTypeId);
            if ($entry === null || filter_var($entry['email'], FILTER_VALIDATE_EMAIL) === false) return;
            $this->mailer->send(
                (string) $entry['email'],
                'U lirua një dhomë për datat tuaja',
                sprintf(
                    "Përshëndetje %s,\n\nU lirua një dhomë për datat %s – %s. Njoftimi është i vlefshëm për 24 orë; dhoma nuk rezervohet automatikisht dhe disponueshmëria do të verifikohet kur të dërgoni kërkesën. Kyçuni dhe kontrolloni këtu: %s/availability?check_in=%s&check_out=%s\n",
                    $entry['name'], $checkIn, $checkOut, rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost'), '/'),
                    rawurlencode($checkIn), rawurlencode($checkOut),
                ),
            );
        } catch (Throwable $exception) {
            error_log('HotelHub waitlist notification failed: ' . $exception->getMessage());
        }
    }

    /** Notify the FIFO waitlist for dates that became bookable after inventory changed. */
    public function roomTypeInventoryChanged(int $roomTypeId): void
    {
        if ($this->availability === null) return;
        foreach ($this->waitlist->waitingPeriodsForType($roomTypeId) as $period) {
            $rooms = $this->availability->search($period['check_in'], $period['check_out'], (int) $period['adults'], $roomTypeId);
            if (($rooms[0]['is_available'] ?? false) === true) {
                $this->roomBecameAvailable($period['check_in'], $period['check_out'], $roomTypeId);
            }
        }
    }
}
