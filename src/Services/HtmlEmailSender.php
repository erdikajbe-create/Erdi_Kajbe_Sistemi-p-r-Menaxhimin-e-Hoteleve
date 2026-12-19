<?php

declare(strict_types=1);

namespace HotelHub\Services;

interface HtmlEmailSender extends EmailSender
{
    public function sendHtml(string $to, string $subject, string $text, string $html): void;
}
