<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Input;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\RoomTypeRepository;
use HotelHub\Repositories\WaitlistRepository;

final readonly class WaitlistService
{
    public function __construct(private WaitlistRepository $waitlist, private RoomTypeRepository $roomTypes)
    {
    }

    public function join(array $input, array $user): int
    {
        $criteria = AvailabilityService::validateCriteria([
            'check_in' => Input::string($input, 'check_in'),
            'check_out' => Input::string($input, 'check_out'),
            'guests' => Input::string($input, 'guests'),
        ]);
        $roomType = trim(Input::string($input, 'room_type_id'));
        $roomTypeId = null;
        if ($roomType !== '') {
            if (filter_var($roomType, FILTER_VALIDATE_INT) === false || (int) $roomType < 1) {
                throw new ValidationException(['room_type_id' => 'Zgjidhni llojin e dhomës.']);
            }
            $found = false;
            foreach ($this->roomTypes->all() as $type) {
                if ((int) $type['id'] === (int) $roomType) $found = true;
            }
            if (!$found) throw new ValidationException(['room_type_id' => 'Lloji i dhomës nuk ekziston.']);
            $roomTypeId = (int) $roomType;
        }
        return $this->waitlist->create((int) $user['id'], $roomTypeId, $criteria['check_in'], $criteria['check_out'], (int) $criteria['guests']);
    }

    public function all(): array
    {
        return $this->waitlist->all();
    }
}
