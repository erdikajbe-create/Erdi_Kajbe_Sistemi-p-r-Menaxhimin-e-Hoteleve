<?php

declare(strict_types=1);

namespace HotelHub\Services;

interface GuestMessageSender
{
    public function isConfigured(string $channel): bool;

    /** @return array{ok: bool, id?: string, error?: string} */
    public function send(string $channel, string $to, string $body): array;
}
