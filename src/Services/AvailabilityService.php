<?php

declare(strict_types=1);

namespace HotelHub\Services;

use HotelHub\Core\Validator;
use HotelHub\Exceptions\ValidationException;
use HotelHub\Repositories\AvailabilityRepository;

final readonly class AvailabilityService
{
    public function __construct(private AvailabilityRepository $availability, private ?PricingService $pricing = null)
    {
    }

    /**
     * @param array<string, mixed> $input
     * @return list<array<string, int|string>>
     */
    public function search(array $input, ?string $today = null): array
    {
        $validated = self::validateCriteria($input, $today);

        $rows = $this->availability->search(
            $validated['check_in'],
            $validated['check_out'],
            (int) $validated['guests'],
            self::roomTypeFilter($input),
        );
        return $this->addPricing($rows, $validated['check_in'], $validated['check_out']);
    }

    public function roomsForDates(array $input, ?string $today = null): array
    {
        $validated = self::validateCriteria($input, $today);
        $rows = $this->availability->roomsForDates(
            $validated['check_in'], $validated['check_out'], (int) $validated['guests'], self::roomTypeFilter($input),
        );
        return $this->addPricing($rows, $validated['check_in'], $validated['check_out']);
    }

    /** @param array<string, mixed> $input @return list<array<string, mixed>> */
    public function freeRooms(array $input, ?string $today = null): array
    {
        $validated = self::validateCriteria($input, $today);
        $roomTypeId = self::roomTypeFilter($input);
        $rooms = $this->availability->freeRooms(
            $validated['check_in'], $validated['check_out'], (int) $validated['guests'], $roomTypeId,
        );
        $groups = [];
        foreach ($rooms as $room) {
            $typeId = (int) $room['room_type_id'];
            if (!isset($groups[$typeId])) {
                $groups[$typeId] = [
                    'room_type_id' => $typeId,
                    'room_type_name' => $room['room_type_name'],
                    'room_type_name_en' => $room['room_type_name_en'],
                    'capacity' => $room['capacity'],
                    'base_price' => $room['base_price'],
                    'image_path' => $room['image_path'],
                    'nights' => \HotelHub\Core\StayRules::nights($validated['check_in'], $validated['check_out']),
                    'available_count' => 0,
                    'is_available' => true,
                    'rooms' => [],
                ];
            }
            $groups[$typeId]['rooms'][] = [
                'room_id' => $room['room_id'], 'number' => $room['number'], 'floor' => $room['floor'],
            ];
            $groups[$typeId]['available_count']++;
        }
        return $this->addPricing(array_values($groups), $validated['check_in'], $validated['check_out']);
    }

    /** @param array<string, mixed> $input */
    private static function roomTypeFilter(array $input): ?int
    {
        $value = $input['room_type_id'] ?? '';
        if ($value === '' || $value === null) return null;
        if ((!is_string($value) && !is_int($value)) || filter_var($value, FILTER_VALIDATE_INT) === false || (int) $value < 1) {
            throw new ValidationException(['room_type_id' => 'Lloji i dhomës nuk është i vlefshëm.']);
        }
        return (int) $value;
    }

    /** @param list<array<string, mixed>> $rows @return list<array<string, mixed>> */
    private function addPricing(array $rows, string $checkIn, string $checkOut): array
    {
        if ($this->pricing === null) return $rows;
        $quotes = [];
        foreach ($rows as &$row) {
            $key = (int) $row['room_type_id'] . '|' . (string) $row['base_price'];
            $quote = $quotes[$key] ??= $this->pricing->quote((int) $row['room_type_id'], (string) $row['base_price'], $checkIn, $checkOut);
            $row['total_amount'] = $quote['total'];
            $row['subtotal_amount'] = $quote['subtotal'];
            $row['discount_amount'] = $quote['discount'];
            $row['discount_label'] = $quote['discount_label'];
            $row['nightly_rates'] = $quote['nightly_rates'];
            $row['image_url'] = \room_type_image_url($row['image_path'] ?? null, $row['room_type_name'] ?? null);
            unset($row['image_path']);
        }
        unset($row);
        return $rows;
    }

    /**
     * Validon kriteret e kërkimit dhe rezervimit me të njëjtat rregulla.
     *
     * @param array<string, mixed> $input
     * @return array{check_in: string, check_out: string, guests: string}
     */
    public static function validateCriteria(array $input, ?string $today = null): array
    {
        $validated = Validator::validate($input, [
            'check_in' => 'required|date',
            'check_out' => 'required|date|after:check_in',
            'guests' => 'required|integer|positive|max_value:6',
        ]);

        $today ??= (new \DateTimeImmutable('today'))->format('Y-m-d');
        if ($validated['check_in'] < $today) {
            throw new ValidationException(['check_in' => 'Data e mbërritjes nuk mund të jetë në të kaluarën.']);
        }

        return $validated;
    }
}
