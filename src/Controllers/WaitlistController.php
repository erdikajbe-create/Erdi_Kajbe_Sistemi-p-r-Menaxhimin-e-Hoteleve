<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Auth;
use HotelHub\Core\Csrf;
use HotelHub\Core\Flash;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Services\WaitlistService;

final readonly class WaitlistController
{
    public function __construct(private WaitlistService $waitlist, private RoomTypeRepository $roomTypes)
    {
    }

    public function store(): void
    {
        $user = Auth::requireRole('guest');
        Csrf::verifyRequest();
        try {
            $this->waitlist->join($_POST, $user);
        } catch (ValidationException $exception) {
            Flash::add('error', implode(' ', $exception->errors()));
            Response::redirect('/availability');
        }
        Flash::add('success', 'U regjistruat në listën e pritjes. Do t’ju njoftojmë nëse lirohet një dhomë.');
        Response::redirect('/availability');
    }

    public function index(): void
    {
        Auth::requireRole('admin', 'receptionist');
        Response::html(View::render('waitlist/index', [
            'title' => 'Lista e pritjes', 'entries' => $this->waitlist->all(),
        ]));
    }
}
