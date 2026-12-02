<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Csrf;
use HotelHub\Core\Locale;
use HotelHub\Core\Response;

final class LocaleController
{
    public function change(): never
    {
        Csrf::verifyRequest();
        Locale::set(is_string($_POST['locale'] ?? null) ? $_POST['locale'] : 'sq');
        $returnTo = $_POST['return_to'] ?? '/';
        if (!is_string($returnTo) || !str_starts_with($returnTo, '/') || str_starts_with($returnTo, '//') || str_starts_with($returnTo, '/api/')) {
            $returnTo = '/';
        }
        Response::redirect($returnTo);
    }
}
