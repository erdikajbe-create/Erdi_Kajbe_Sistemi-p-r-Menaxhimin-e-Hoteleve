<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Services\AvailabilityService;
use HotelHub\Repositories\RoomTypeRepository;

final readonly class AvailabilityController
{
    public function __construct(private AvailabilityService $availability, private RoomTypeRepository $roomTypes)
    {
    }

    public function index(): void
    {
        $selectedTypeId = filter_var($_GET['room_type_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $selectedRoomType = $selectedTypeId === false || $selectedTypeId === null
            ? null
            : $this->roomTypes->findPublic((int) $selectedTypeId);
        Response::html(View::render('availability/index', [
            'title' => \HotelHub\Core\Locale::translate('Kërko dhoma të lira'),
            'today' => date('Y-m-d'),
            'roomTypes' => $this->roomTypes->publicAll(),
            'selectedRoomType' => $selectedRoomType,
            'selectedRoomTypeId' => $selectedTypeId === false || $selectedTypeId === null ? null : (int) $selectedTypeId,
            'search' => [
                'check_in' => is_string($_GET['check_in'] ?? null) ? $_GET['check_in'] : '',
                'check_out' => is_string($_GET['check_out'] ?? null) ? $_GET['check_out'] : '',
                'guests' => is_string($_GET['guests'] ?? null) ? $_GET['guests'] : '1',
            ],
        ]));
    }

    public function search(): never
    {
        try {
            Response::json(['data' => $this->availability->search($_GET)]);
        } catch (ValidationException $exception) {
            Response::json(['errors' => $exception->errors()], 422);
        }
    }
}
