<?php

declare(strict_types=1);

namespace HotelHub\Enums;

enum UserRole: string
{
    case Admin = 'admin';
    case Receptionist = 'receptionist';
    case Guest = 'guest';
    case Housekeeping = 'housekeeping';
    case Maintenance = 'maintenance';
    case Finance = 'finance';

    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Receptionist => 'Recepsionist',
            self::Guest => 'Mysafir',
            self::Housekeeping => 'Pastrimi',
            self::Maintenance => 'Mirëmbajtja',
            self::Finance => 'Financa',
        };
    }
}
