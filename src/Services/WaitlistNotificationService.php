<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Repositories\WaitlistRepository;
use HotelHub\Repositories\AvailabilityRepository;
use Throwable;

final readonly class WaitlistNotificationService
{
    public function __construct(private WaitlistRepository $waitlist, private EmailSender $mailer, private ?AvailabilityRepository $availability = null)
    {
    }

    public function advanceExpiredOffers(): int
    {
        $advanced = 0;
        foreach ($this->waitlist->expireDue() as $entry) {
            $roomTypeId = (int) ($entry['offered_room_type_id'] ?? 0);
            if ($roomTypeId > 0 && $this->roomBecameAvailable($entry['check_in'], $entry['check_out'], $roomTypeId)) {
                $advanced++;
            }
        }
        return $advanced;
    }

    public function roomBecameAvailable(string $checkIn, string $checkOut, int $roomTypeId): bool
    {
        try {
            if ($this->availability === null || $checkIn < date('Y-m-d')) return false;
            // Eligibility for each party is checked when selecting the next entry.
            $rooms = $this->availability->search($checkIn, $checkOut, 1, $roomTypeId);
            if (($rooms[0]['is_available'] ?? false) !== true) return false;
            $entry = $this->waitlist->offerFirstFor($checkIn, $checkOut, $roomTypeId);
            if ($entry === null) return false;
            $this->mailer->send(
                (string) $entry['email'],
                'U lirua një dhomë për datat tuaja',
                sprintf(
                    "Përshëndetje %s,\n\nU lirua një dhomë për datat %s – %s. Njoftimi është i vlefshëm për 24 orë; dhoma nuk rezervohet automatikisht dhe disponueshmëria do të verifikohet kur të dërgoni kërkesën. Kyçuni dhe kontrolloni këtu: %s/availability?check_in=%s&check_out=%s\n",
                    $entry['name'], $checkIn, $checkOut, rtrim((string) ($_ENV['APP_URL'] ?? 'http://localhost'), '/'),
                    rawurlencode($checkIn), rawurlencode($checkOut),
                ),
            );
            return true;
        } catch (Throwable $exception) {
            if (isset($entry['id'])) {
                try {
                    $this->waitlist->restoreUndeliveredOffer((int) $entry['id'], $roomTypeId);
                } catch (Throwable $restoreError) {
                    error_log('HotelHub waitlist restoration failed: ' . $restoreError->getMessage());
                }
            }
            error_log('HotelHub waitlist notification failed: ' . $exception->getMessage());
            return false;
        }
    }

    /** Notify the FIFO waitlist for dates that became bookable after inventory changed. */
    public function roomTypeInventoryChanged(int $roomTypeId): void
    {
        if ($this->availability === null) return;
        foreach ($this->waitlist->waitingPeriodsForType($roomTypeId) as $period) {
            $this->roomBecameAvailable($period['check_in'], $period['check_out'], $roomTypeId);
        }
    }
}
