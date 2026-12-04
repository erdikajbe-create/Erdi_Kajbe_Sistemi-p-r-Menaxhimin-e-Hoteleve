<?php

declare(strict_types=1);

namespace HotelHub\Services;

interface EmailSender
{
    public function send(string $to, string $subject, string $body): void;
}
