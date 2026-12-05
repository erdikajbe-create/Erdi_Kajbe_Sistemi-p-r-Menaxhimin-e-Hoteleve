<?php

declare(strict_types=1);

namespace HotelHub\Services;

final class ParkingAvailability
{
    public static function overlaps(string $start,string $end,string $otherStart,string $otherEnd): bool
    {
        return $start<$otherEnd&&$end>$otherStart;
    }
}
