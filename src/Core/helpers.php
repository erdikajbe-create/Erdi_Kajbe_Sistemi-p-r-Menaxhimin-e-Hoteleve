<?php

declare(strict_types=1);

use HotelHub\Core\Csrf;
use HotelHub\Core\Money;
use HotelHub\Enums\ReservationStatus;

if (!function_exists('e')) {
    function e(string|int|float|null $value): string
    {
        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    }
}

if (!function_exists('tr')) {
    function tr(string $text): string
    {
        return \HotelHub\Core\Locale::translate($text);
    }
}

if (!function_exists('money')) {
    function money(string|int|float|null $amount): string
    {
        return Money::format($amount);
    }
}

if (!function_exists('date_al')) {
    function date_al(string $value, bool $withTime = false): string
    {
        try {
            $date = new DateTimeImmutable($value);
        } catch (Throwable) {
            return $value;
        }

        if (\HotelHub\Core\Locale::current() === 'en') {
            return $date->format($withTime ? 'j F Y, H:i' : 'j F Y');
        }
        $months = [
            1 => 'janar', 2 => 'shkurt', 3 => 'mars', 4 => 'prill',
            5 => 'maj', 6 => 'qershor', 7 => 'korrik', 8 => 'gusht',
            9 => 'shtator', 10 => 'tetor', 11 => 'nëntor', 12 => 'dhjetor',
        ];
        $formatted = $date->format('j') . ' ' . $months[(int) $date->format('n')] . ' ' . $date->format('Y');

        return $withTime ? $formatted . ', ' . $date->format('H:i') : $formatted;
    }
}

if (!function_exists('reservation_badge')) {
    function reservation_badge(string $status): string
    {
        $reservationStatus = ReservationStatus::tryFrom($status);
        $label = $status === 'rejected' ? tr('Refuzuar') : ($reservationStatus?->label() ?? $status);

        return '<span class="status-badge status-badge--' . e($status) . '">' . e(tr($label)) . '</span>';
    }
}

if (!function_exists('csrf_field')) {
    function csrf_field(): string
    {
        return '<input type="hidden" name="_csrf" value="' . e(Csrf::token()) . '">';
    }
}

if (!function_exists('field_error')) {
    /** @param array<string, string|list<string>> $errors */
    function field_error(array $errors, string $field): string
    {
        if (!isset($errors[$field])) {
            return '';
        }

        $messages = is_array($errors[$field]) ? $errors[$field] : [$errors[$field]];
        $html = '';
        foreach ($messages as $message) {
            $html .= '<small class="field-error" role="alert">' . e(tr($message)) . '</small>';
        }

        return $html;
    }
}

if (!function_exists('room_type_image_url')) {
    function room_type_image_url(?string $imagePath, ?string $roomTypeName = null): string
    {
        if ($imagePath !== null && preg_match('~^uploads/room-types/[a-f0-9]{32}\.(?:jpg|png|webp)$~', $imagePath) === 1
            && is_file(dirname(__DIR__, 2) . '/public/' . $imagePath)) {
            return '/' . $imagePath;
        }

        $gallery = $roomTypeName === null ? [] : room_type_gallery_urls($roomTypeName);
        if ($gallery !== []) {
            return $gallery[0];
        }

        return '/images/room-placeholder.svg';
    }
}

if (!function_exists('room_type_gallery_urls')) {
    /** @return list<string> */
    function room_type_gallery_urls(string $roomTypeName): array
    {
        $prefix = match (strtolower(trim($roomTypeName))) {
            'single' => 'dhomasingle',
            'double' => 'dhomadouble',
            'familjare', 'family', 'family room' => 'dhomafamiljare',
            'suite' => 'dhomasuite',
            'vip' => 'viproom',
            default => null,
        };
        if ($prefix === null) {
            return [];
        }

        $directory = dirname(__DIR__, 2) . '/public/images/rooms/';
        if ($prefix === 'viproom') {
            return is_file($directory . 'viproom.png') ? ['/images/rooms/viproom.png'] : [];
        }

        $images = [];
        for ($number = 1; $number <= 4; $number++) {
            $filename = $prefix . $number . '.jpeg';
            if (is_file($directory . $filename)) {
                $images[] = '/images/rooms/' . $filename;
            }
        }

        return $images;
    }
}
