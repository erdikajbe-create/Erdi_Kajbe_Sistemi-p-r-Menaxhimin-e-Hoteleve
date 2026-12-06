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
        $selectedRoomType = $selectedTypeId === false || $selectedTypeId === null ? null : $this->roomTypes->findPublic((int) $selectedTypeId);
        $selectedRoomTypeId = $selectedRoomType === null ? null : (int) $selectedTypeId;
        $roomTypes = $this->roomTypes->publicAll();
        $today = date('Y-m-d');
        $todayRows = $this->availability->search([
            'check_in' => $today,
            'check_out' => (new \DateTimeImmutable($today))->modify('+1 day')->format('Y-m-d'),
            'guests' => '1',
        ], $today);
        $todayCounts = [];
        foreach ($todayRows as $row) $todayCounts[(int) $row['room_type_id']] = (int) $row['available_count'];
        Response::html(View::render('availability/index', [
            'title' => \HotelHub\Core\Locale::translate('Kërko dhoma të lira'),
            'today' => $today,
            'roomTypes' => $roomTypes,
            'todayCounts' => $todayCounts,
            'selectedRoomType' => $selectedRoomType,
            'selectedRoomTypeId' => $selectedRoomTypeId,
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

    public function freeRooms(): never
    {
        try {
            Response::json(['data' => $this->availability->freeRooms($_GET)]);
        } catch (ValidationException $exception) {
            Response::json(['errors' => $exception->errors()], 422);
        }
    }
}
