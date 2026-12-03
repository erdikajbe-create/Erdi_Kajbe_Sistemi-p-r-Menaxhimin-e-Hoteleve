<?php

declare(strict_types=1);

namespace HotelHub\Enums;

enum MaintenanceStatus: string
{
    case Open = 'open';
    case InProgress = 'in_progress';
    case Resolved = 'resolved';
    case Cancelled = 'cancelled';

    public function canTransitionTo(self $target): bool
    {
        return match ($this) {
            self::Open => in_array($target, [self::InProgress, self::Resolved, self::Cancelled], true),
            self::InProgress => in_array($target, [self::Resolved, self::Cancelled], true),
            self::Resolved, self::Cancelled => false,
        };
    }

    public function isActive(): bool
    {
        return in_array($this, [self::Open, self::InProgress], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::Open => 'E hapur',
            self::InProgress => 'Në proces',
            self::Resolved => 'E zgjidhur',
            self::Cancelled => 'E anuluar',
        };
    }
}
