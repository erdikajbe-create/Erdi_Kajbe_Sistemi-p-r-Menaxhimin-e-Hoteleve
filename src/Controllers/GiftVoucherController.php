<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Input;
use HotelHub\Core\Money;
use HotelHub\Core\Response;
use HotelHub\Core\StayRules;
use HotelHub\Core\View;
use HotelHub\Repositories\GiftVoucherRepository;

final readonly class GiftVoucherController
{
    public function __construct(private GiftVoucherRepository $vouchers)
    {
    }

    public function index(): void
    {
        Auth::requireRole('admin');
        Response::html(View::render('vouchers/index', [
            'title' => 'Kuponët dhuratë', 'vouchers' => $this->vouchers->all(),
        ]));
    }

    public function create(): void
    {
        $user = Auth::requireRole('admin');
        Csrf::verifyRequest();
        $amount = trim(Input::string($_POST, 'amount'));
        $expiry = trim(Input::string($_POST, 'expires_on'));
        if (!Money::isValid($amount) || Money::compare($amount, '0') <= 0 || ($expiry !== '' && !StayRules::isValidDate($expiry))) {
            Flash::add('error', 'Shuma ose data e skadimit nuk është e vlefshme.');
            Response::redirect('/admin/vouchers');
        }
        $code = $this->vouchers->create(bin2hex(random_bytes(16)), Money::normalize($amount), $expiry ?: null, (int) $user['id']);
        Flash::add('success', 'Kuponi u krijua. Kodi: ' . $code);
        Response::redirect('/admin/vouchers');
    }
}
