<?php

declare(strict_types=1);

namespace HotelHub\Controllers;

use HotelHub\Core\Locale;
use HotelHub\Core\Response;
use HotelHub\Core\View;
use HotelHub\Exceptions\NotFoundException;
use HotelHub\Repositories\RoomTypeRepository;

final readonly class PublicRoomTypeController
{
    public function __construct(private RoomTypeRepository $roomTypes) {}

    public function index(): void
    {
        Response::html(View::render('public/room-types', [
            'title' => tr('Llojet e dhomave'),
            'roomTypes' => $this->roomTypes->publicAll(),
        ]));
    }

    public function show(string $id): void
    {
        $typeId = filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
        $roomType = $typeId === false ? null : $this->roomTypes->findPublic((int) $typeId);
        if ($roomType === null) {
            throw new NotFoundException('Ky lloj dhome nuk u gjet.', 'ROOM_TYPE_NOT_FOUND');
        }

        $displayName = Locale::current() === 'en' && trim((string) ($roomType['name_en'] ?? '')) !== ''
            ? trim((string) $roomType['name_en'])
            : $roomType['name'];
        $description = Locale::current() === 'en'
            ? trim((string) ($roomType['description_en'] ?? ''))
            : trim((string) ($roomType['description'] ?? ''));
        if ($description === '') {
            $description = trim((string) ($roomType['description'] ?? ''));
        }

        Response::html(View::render('public/room-type', [
            'title' => $displayName . ' · Hotel Erdi',
            'roomType' => $roomType,
            'displayName' => $displayName,
            'description' => $description,
        ]));
    }
}
