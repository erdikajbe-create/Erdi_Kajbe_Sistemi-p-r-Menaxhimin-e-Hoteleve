<?php

declare(strict_types=1);

namespace HotelHub\Enums;

enum HousekeepingStatus: string
{
    case NeedsCleaning = 'needs_cleaning';
    case InCleaning = 'in_cleaning';
    case Ready = 'ready';

    public function label(): string
    {
        return match ($this) {
            self::NeedsCleaning => 'Duhet pastruar',
            self::InCleaning => 'Në pastrim',
            self::Ready => 'Gati',
        };
    }
}
