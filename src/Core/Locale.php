<?php

declare(strict_types=1);

namespace HotelHub\Core;

final class Locale
{
    private const SUPPORTED = ['sq', 'en'];

    public static function current(): string
    {
        $locale = $_SESSION['_locale'] ?? $_COOKIE['hotelhub_locale'] ?? 'sq';
        return \in_array($locale, self::SUPPORTED, true) ? $locale : 'sq';
    }

    public static function set(string $locale): void
    {
        if (!\in_array($locale, self::SUPPORTED, true)) {
            $locale = 'sq';
        }
        $_SESSION['_locale'] = $locale;
        setcookie('hotelhub_locale', $locale, [
            'expires' => time() + 31536000, 'path' => '/',
            'secure' => isset($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off',
            'httponly' => true, 'samesite' => 'Lax',
        ]);
    }

    public static function translate(string $text): string
    {
        if (self::current() !== 'en') {
            return $text;
        }
        static $dictionary = [
            'Kryefaqja' => 'Home', 'Dhomat' => 'Rooms', 'Shërbimet' => 'Services', 'Galeria' => 'Gallery', 'Rreth nesh' => 'About', 'Kontakt' => 'Contact', 'Pyetje' => 'FAQs',
            'Hyr' => 'Sign in', 'Regjistrohu' => 'Register', 'Rezervo tani' => 'Book now', 'Llogaria ime' => 'My account', 'Rezervimet e mia' => 'My bookings', 'Hap panelin' => 'Open dashboard', 'Dil' => 'Sign out',
            'Disponueshmëria' => 'Availability', 'Kërko dhoma të lira' => 'Find available rooms', 'Data e mbërritjes' => 'Check-in date', 'Data e largimit' => 'Check-out date', 'Mysafirë' => 'Guests', 'Kërko' => 'Search', 'Kërko disponueshmërinë' => 'Check availability',
            'Rezervo qëndrimin' => 'Book your stay', 'Kontrollo datat' => 'Check dates', 'Dhomat tona' => 'Our rooms', 'Elegancë në çdo detaj.' => 'Elegance in every detail.', 'Shiko disponueshmërinë' => 'Check availability', 'Rezervo' => 'Book',
            'Përvojë e përzgjedhur' => 'A curated experience', 'Më shumë se një qëndrim.' => 'More than a stay.', 'Shërbime premium' => 'Premium services', 'Momente të Hotel Erdi.' => 'Moments at Hotel Erdi.', 'Planifikoni me qetësi.' => 'Plan with confidence.', 'Pyetje të shpeshta' => 'Frequently asked questions',
            'Raportet' => 'Reports', 'Vlerësimet' => 'Reviews', 'Vlerësimet e mysafirëve' => 'Guest reviews', 'Dashboard' => 'Dashboard', 'Rezervimet' => 'Reservations', 'Llojet e dhomave' => 'Room types', 'Stafi' => 'Staff',
            'Detajet' => 'Details', 'Rezervo qëndrimin →' => 'Book your stay →', 'Kontrollo disponueshmërinë' => 'Check availability', 'Fillo bisedë të re' => 'Start a new chat',
            'Shërbimet shtesë' => 'Extra services', 'Paneli' => 'Dashboard', 'Nga data' => 'From date', 'Deri më' => 'Through date', 'Përditëso' => 'Update', 'Eksporto Excel (CSV)' => 'Export Excel (CSV)', 'Shkarko PDF' => 'Download PDF',
            'Rezervime të nisura në periudhë' => 'Reservations starting in period', 'Pagesa të pranuara' => 'Payments received', 'Zënia e dhomave' => 'Room occupancy', 'Pagesat sipas muajit' => 'Payments by month', 'Paguar' => 'Paid', 'Bilanci i mbetur' => 'Balance due',
            'Asistenti AI' => 'AI assistant', 'Shkruani mesazhin…' => 'Write a message…',
            'Zgjidhni periudhë të vlefshme deri në një vit.' => 'Choose a valid date range of up to one year.',
            'Ofertat speciale' => 'Special offers', 'Lista e pritjes' => 'Waiting list',
            'Kërkesat e mysafirëve' => 'Guest requests',
        ];
        return $dictionary[$text] ?? $text;
    }
}
