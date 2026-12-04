<?php

declare(strict_types=1);

namespace HotelHub\Services;

interface RoomReadyNotification
{
    public function roomBecameReady(int $roomId): void;
}
